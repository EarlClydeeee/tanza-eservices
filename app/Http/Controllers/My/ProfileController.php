<?php

namespace App\Http\Controllers\My;

use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Barangay;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;

class ProfileController extends Controller
{
    public function edit(Request $request)
    {
        return view('my.profile', ['user' => $request->user(), 'resident' => $request->user()->resident, 'barangays' => Barangay::orderBy('name')->get()]);
    }

    public function update(Request $request)
    {
        $user = $request->user();
        $request->merge(['mobile' => RegisterController::mobile($request->input('mobile'))]);
        $data = $request->validate([
            'first_name' => 'required|string|max:80',
            'last_name' => 'required|string|max:80',
            'mobile' => ['required', 'regex:/^09\d{9}$/'],
            'birth_date' => 'required|date|before:today|after:1900-01-01',
            'barangay_id' => 'required|integer|exists:barangays,id',
            'street' => 'required|string|max:190',
        ], ['mobile.regex' => 'Enter a mobile number like 0917 123 4567.']);

        $lostIdentity = DB::transaction(function () use ($request, $user, $data) {
            $resident = $user->resident;
            $resident->fill(array_diff_key($data, ['mobile' => 1]) + ['notify_email' => $request->boolean('notify_email'), 'notify_sms' => $request->boolean('notify_sms')]);
            // An office checked these against an ID, so a change needs a new check.
            $changed = $resident->verified_at && $resident->isDirty(['first_name', 'last_name', 'birth_date']);
            if ($changed) {
                $resident->forceFill(['verified_at' => null, 'verified_by' => null]);
                AuditLog::record('resident.unverified', 'resident:'.$resident->id, ['reason' => 'name or birth date changed']);
            }
            $resident->save();
            $user->fill(['name' => $resident->fullName(), 'mobile' => $data['mobile']]);
            if ($user->isDirty('mobile') && $user->email_verified_at) {
                $user->mobile_verified_at = null;
            } elseif ($user->isDirty('mobile')) {
                abort(422, 'Confirm your email before changing your mobile number.');
            }
            $user->save();

            return $changed;
        });

        return back()->with('toast', $lostIdentity ? 'Changes saved. An office must verify your new details.' : 'Changes saved.');
    }

    public function password(Request $request)
    {
        $data = $request->validate(['current_password' => 'required|current_password', 'password' => ['required', 'confirmed', Password::defaults()]], ['current_password' => 'This is not your current password.']);
        $request->user()->update(['password' => $data['password']]);
        DB::table('sessions')->where('user_id', $request->user()->id)->where('id', '!=', $request->session()->getId())->delete();
        AuditLog::record('password.changed', 'user:'.$request->user()->id);

        return back()->with('toast', 'Password changed. Other devices were logged out.');
    }
}
