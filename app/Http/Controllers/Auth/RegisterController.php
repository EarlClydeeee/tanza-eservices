<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Barangay;
use App\Models\User;
use App\Services\ContactVerifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;

class RegisterController extends Controller
{
    public function create()
    {
        return view('auth.register', ['barangays' => Barangay::orderBy('name')->get()]);
    }

    public function store(Request $request, ContactVerifier $verifier)
    {
        $request->merge(['email' => strtolower(trim((string) $request->input('email'))), 'mobile' => self::mobile($request->input('mobile'))]);
        $data = $request->validate([
            'first_name' => 'required|string|max:80',
            'last_name' => 'required|string|max:80',
            'email' => 'required|email|max:190|unique:users,email',
            'mobile' => ['required', 'regex:/^09\d{9}$/'],
            'password' => ['required', Password::defaults()],
            'birth_date' => 'required|date|before:today|after:1900-01-01',
            'barangay_id' => 'required|exists:barangays,id',
            'street' => 'required|string|max:190',
            'channel' => 'required|in:email,sms',
            'consent' => 'accepted',
        ], ['mobile.regex' => 'Enter a mobile number like 0917 123 4567.', 'consent.accepted' => 'Tick this box to continue.']);

        $user = DB::transaction(function () use ($data) {
            $user = User::create(['name' => "{$data['first_name']} {$data['last_name']}"] + array_intersect_key($data, array_flip(['email', 'mobile', 'password'])));
            $user->resident()->create(array_intersect_key($data, array_flip(['first_name', 'last_name', 'birth_date', 'barangay_id', 'street'])) + [
                'consented_at' => now(), 'consent_version' => config('tanza.privacy_version'),
            ]);

            return $user;
        });
        Auth::login($user);
        $request->session()->regenerate();
        $verifier->send($user, $data['channel']);

        return redirect()->route('verify');
    }

    /** Turns +63 917..., 63917..., and 0917-... into 0917... */
    public static function mobile(?string $value): string
    {
        return preg_replace('/^63/', '0', preg_replace('/\D/', '', (string) $value));
    }
}
