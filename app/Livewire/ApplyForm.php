<?php

namespace App\Livewire;

use App\Enums\RequestStatus;
use App\Exceptions\WorkflowException;
use App\Models\AuditLog;
use App\Models\Barangay;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Services\DocumentStore;
use App\Services\RequestWorkflow;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

/** The application form. It starts a new request, or fixes one that was returned. */
class ApplyForm extends Component
{
    use WithFileUploads;

    #[Locked]
    public int $serviceId;

    #[Locked]
    public ?int $requestId = null;

    #[Locked]
    public string $submissionKey = '';

    #[Locked]
    public int $step = 1;

    /** Form fields and requirements, fixed when the form opens. */
    #[Locked]
    public array $definition = [];

    public array $answers = [];

    /** New files, keyed by requirement number. */
    public array $files = [];

    public ?float $latitude = null;

    public ?float $longitude = null;

    public bool $confirmed = false;

    public function mount(Service $service, ?ServiceRequest $request = null): void
    {
        $this->serviceId = $service->id;
        if ($request?->exists) {
            $this->requestId = $request->id;
            $this->definition = $request->snapshot;
            $this->answers = $request->answers;
        } else {
            $this->definition = $service->snapshot();
            $this->submissionKey = (string) Str::uuid();
            AuditLog::record('application.started', $this->submissionKey, ['service' => $service->slug]);
        }
        foreach ($this->definition['fields'] as $field) {
            $this->answers[$field['key']] ??= '';
        }
    }

    public function next(): void
    {
        $this->validateStep($this->step);
        $this->step = min(4, $this->step + 1);
        $this->dispatch('step-changed');
    }

    public function back(): void
    {
        $this->step = max(1, $this->step - 1);
        $this->dispatch('step-changed');
    }

    public function removeFile(int $index): void
    {
        unset($this->files[$index]);
    }

    public function submit(RequestWorkflow $workflow, DocumentStore $store)
    {
        foreach ([2, 3] as $step) {
            $this->validateStep($step);
        }
        $this->validate(['confirmed' => 'accepted'], ['accepted' => 'Tick this box to continue.']);
        $user = auth()->user();
        // A double tap sends the same key, so it finds the first request.
        if (! $this->requestId && $sent = ServiceRequest::where('submission_key', $this->submissionKey)->where('user_id', $user->id)->first()) {
            return $this->redirectRoute('my.request', $sent);
        }

        try {
            $request = DB::transaction(function () use ($workflow, $store, $user) {
                $answers = $this->cleanAnswers();
                if ($this->requestId) {
                    $request = $workflow->resubmit($this->existing(), $user, $answers);
                } else {
                    $request = $workflow->submit($user, Service::findOrFail($this->serviceId), $answers, $this->submissionKey, $this->latitude, $this->longitude);
                }
                foreach ($this->files as $index => $file) {
                    if ($file instanceof UploadedFile) {
                        $store->store($file, $request, $this->definition['requirements'][$index]['label']);
                    }
                }

                return $request;
            });
        } catch (WorkflowException $e) {
            $this->addError('form', $e->getMessage());

            return null;
        }
        session()->flash('sent', true);

        return $this->redirectRoute('my.request', $request);
    }

    public function render()
    {
        $user = auth()->user()->load('resident.barangay');

        return view('livewire.apply-form', [
            'user' => $user,
            'barangays' => Barangay::orderBy('name')->pluck('name'),
            'uploaded' => $this->uploaded(),
            'isReport' => $this->definition['kind'] === 'report',
        ]);
    }

    private function validateStep(int $step): void
    {
        if ($step === 2) {
            $rules = $labels = [];
            foreach ($this->definition['fields'] as $f) {
                $rule = [$f['required'] ? 'required' : 'nullable'];
                $rules['answers.'.$f['key']] = array_merge($rule, match ($f['type']) {
                    'select' => [Rule::in($f['options'])],
                    'barangay' => [Rule::exists('barangays', 'name')],
                    'number' => ['integer', 'min:1', $f['key'] === 'number_of_copies' ? 'max:20' : 'max:1000000'],
                    'date' => ['date_format:Y-m-d'],
                    'textarea' => ['string', 'max:3000'],
                    default => ['string', 'max:200'],
                });
                $labels['answers.'.$f['key']] = '“'.$f['label'].'”';
            }
            $rules += ['latitude' => 'nullable|numeric|between:-90,90', 'longitude' => 'nullable|numeric|between:-180,180'];
            $this->validate($rules, ['required' => 'Fill in :attribute.', 'in' => 'Choose an option for :attribute.', 'integer' => 'Enter a whole number, 1 or more.', 'min' => 'Enter a whole number, 1 or more.'], $labels);
        }
        if ($step === 3) {
            $this->resetErrorBag();
            $store = app(DocumentStore::class);
            $uploaded = $this->uploaded();
            $this->files = array_intersect_key($this->files, $this->definition['requirements']);
            foreach ($this->definition['requirements'] as $i => $requirement) {
                $file = $this->files[$i] ?? null;
                $problem = match (true) {
                    $file instanceof UploadedFile => $store->problem($file),
                    ! $requirement['optional'] && ! isset($uploaded[$requirement['label']]) => 'This file is still needed.',
                    default => null,
                };
                if ($problem) {
                    $this->addError("files.$i", $problem);
                }
            }
            if ($this->getErrorBag()->isNotEmpty()) {
                $this->step = 3;
                throw ValidationException::withMessages($this->getErrorBag()->toArray());
            }
        }
    }

    /** Keeps only the answers this form asks for. */
    private function cleanAnswers(): array
    {
        $clean = [];
        foreach ($this->definition['fields'] as $f) {
            $clean[$f['key']] = trim((string) ($this->answers[$f['key']] ?? ''));
        }

        return $clean;
    }

    private function existing(): ServiceRequest
    {
        return ServiceRequest::visibleTo(auth()->user())->where('status', RequestStatus::Returned)->findOrFail($this->requestId);
    }

    /** @return array<string, string> Requirement to file name, for files sent earlier. */
    private function uploaded(): array
    {
        return $this->requestId ? ServiceRequest::visibleTo(auth()->user())->findOrFail($this->requestId)->documents()->whereNull('replaced_at')->pluck('original_name', 'type')->all() : [];
    }
}
