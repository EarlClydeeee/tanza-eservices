<?php

namespace App\Http\Controllers\Staff;

use App\Enums\RequestStatus as S;
use App\Http\Controllers\Controller;
use App\Models\ServiceRequest;
use App\Services\RequestWorkflow;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class RequestController extends Controller
{
    public function overview(Request $request)
    {
        $counts = ServiceRequest::visibleTo($request->user())->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $waiting = ServiceRequest::visibleTo($request->user())->with('user')->whereIn('status', [S::Submitted, S::InReview])->orderBy('due_on')->orderBy('id')->take(10)->get();

        return view('staff.overview', ['counts' => $counts, 'waiting' => $waiting, 'office' => $request->user()->office]);
    }

    public function index()
    {
        return view('staff.requests');
    }

    public function show(Request $request, string $reference)
    {
        return view('staff.request', ['request' => $this->find($request, $reference)->load('history.user', 'documents', 'user.resident.barangay', 'bills')]);
    }

    public function decide(Request $request, string $reference, RequestWorkflow $workflow)
    {
        $found = $this->find($request, $reference);
        $data = $request->validate(['action' => 'required|in:review,approve,return,decline,complete', 'note' => 'nullable|string|max:2000', 'fee' => 'nullable|string|max:20']);
        $note = trim($data['note'] ?? '');
        if ($note === '' && in_array($data['action'], ['return', 'decline'], true)) {
            throw ValidationException::withMessages(['note' => 'Tell the resident why.']);
        }
        $fee = isset($data['fee']) ? Money::parse($data['fee']) : null;
        if ($data['action'] === 'approve' && $found->feeCentavos() === null && $fee === null) {
            throw ValidationException::withMessages(['fee' => 'Enter an amount like 1500 or 1500.50. Enter 0 if there is no fee.']);
        }
        $staff = $request->user();
        $updated = match ($data['action']) {
            'review' => $workflow->startReview($found, $staff),
            'approve' => $workflow->approve($found, $staff, $note, $fee),
            'return' => $workflow->returnForFixes($found, $staff, $note),
            'decline' => $workflow->decline($found, $staff, $note),
            'complete' => $workflow->complete($found, $staff, $note),
        };

        return redirect()->route('staff.request', $reference)->with('toast', 'Request updated: '.$updated->status->label().'.');
    }

    private function find(Request $request, string $reference): ServiceRequest
    {
        return ServiceRequest::visibleTo($request->user())->where('reference', $reference)->firstOrFail();
    }
}
