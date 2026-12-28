<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Office;
use App\Models\Service;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ServiceController extends Controller
{
    public function index()
    {
        return view('admin.services', ['services' => Service::with('office')->orderBy('name')->get()]);
    }

    public function edit(Service $service)
    {
        return view('admin.service', ['service' => $service, 'offices' => Office::orderBy('name')->get()]);
    }

    public function update(Request $request, Service $service)
    {
        $data = $request->validate([
            'description' => 'required|string|max:500',
            'office_id' => 'required|integer|exists:offices,id',
            'processing_days' => 'required|integer|min:0|max:365',
            'fee_type' => ['required', Rule::in(array_keys(Service::FEE_TYPES))],
            'fee' => 'nullable|string|max:20',
            'requirements' => 'nullable|string|max:3000',
        ]);
        $fee = Money::parse($data['fee'] ?? '') ?? 0;
        $needsFee = in_array($data['fee_type'], ['fixed', 'per_copy'], true);
        if ($needsFee && $fee === 0) {
            return back()->withInput()->withErrors(['fee' => 'Enter an amount like 150 or 150.50.']);
        }
        if ($data['fee_type'] === 'per_copy' && ! collect($service->fields)->contains('key', 'number_of_copies')) {
            return back()->withInput()->withErrors(['fee_type' => 'This form does not ask for a number of copies.']);
        }
        $requirements = collect(preg_split('/\R/', $data['requirements'] ?? ''))->map(fn ($l) => trim($l))->filter()->map(fn ($l) => [
            'label' => trim(preg_replace('/\(optional\)$/i', '', $l)), 'optional' => (bool) preg_match('/\(optional\)$/i', $l),
        ])->filter(fn ($r) => $r['label'] !== '')->unique('label')->values()->all();

        $service->fill([
            'description' => $data['description'], 'office_id' => $data['office_id'], 'processing_days' => $data['processing_days'],
            'fee_type' => $data['fee_type'], 'fee_centavos' => $needsFee ? $fee : 0, 'requirements' => $requirements,
            'online' => $service->kind !== 'browse' && $request->boolean('online'),
        ]);
        $changes = $service->getDirty();
        $service->save();
        if ($changes) {
            AuditLog::record('service.updated', $service->slug, $changes);
        }

        return redirect()->route('admin.services.index')->with('toast', $service->name.' was updated. Requests already sent keep their old fee and requirements.');
    }
}
