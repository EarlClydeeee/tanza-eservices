<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Resident;
use App\Services\Notifier;
use Illuminate\Http\Request;

class ResidentVerificationController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()->canVerifyResidents(), 404);
        $search = trim((string) $request->query('q'));
        $residents = Resident::with('barangay', 'user')
            ->when($search !== '', fn ($q) => $q->whereRaw("(first_name || ' ' || last_name) ILIKE ?", ['%'.addcslashes($search, '%_\\').'%']))
            ->orderByRaw('verified_at IS NOT NULL')->orderBy('created_at')->paginate(25)->withQueryString();

        return view('staff.residents', ['residents' => $residents, 'search' => $search]);
    }

    public function verify(Request $request, Resident $resident, Notifier $notifier)
    {
        abort_unless($request->user()->canVerifyResidents(), 404);
        $request->validate(['checked' => 'accepted'], ['accepted' => 'Confirm that you checked the ID.']);
        if (! $resident->verified_at) {
            $resident->forceFill(['verified_at' => now(), 'verified_by' => $request->user()->id])->save();
            AuditLog::record('resident.verified', 'resident:'.$resident->id);
            $notifier->send($resident->user, 'Your account is verified. Offices can now release documents to you.', '/my/profile');
        }

        return back()->with('toast', $resident->fullName().' is verified.');
    }
}
