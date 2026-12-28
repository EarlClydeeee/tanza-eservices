<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;

class PasswordController extends Controller
{
    public function request()
    {
        return view('auth.forgot');
    }

    public function email(Request $request)
    {
        $data = $request->validate(['email' => 'required|email']);
        Password::sendResetLink(['email' => strtolower($data['email']), 'is_active' => true]);

        // The same reply for every address, so no one can test who has an account.
        return back()->with('sent', true);
    }

    public function edit(Request $request, string $token)
    {
        return view('auth.reset', ['token' => $token, 'email' => $request->query('email')]);
    }

    public function update(Request $request)
    {
        $data = $request->validate(['token' => 'required', 'email' => 'required|email', 'password' => ['required', 'confirmed', PasswordRule::defaults()]]);
        $data['email'] = strtolower($data['email']);
        $user = null;
        $status = Password::reset($data + ['password_confirmation' => $request->input('password_confirmation')], function (User $u, string $password) use (&$user) {
            // Reading the emailed link also proves that the address works.
            $u->forceFill(['password' => $password, 'remember_token' => Str::random(60), 'email_verified_at' => $u->email_verified_at ?? now()])->save();
            DB::table('sessions')->where('user_id', $u->id)->delete();
            AuditLog::record('password.reset', 'user:'.$u->id, user: $u);
            $user = $u;
        });
        if ($status !== Password::PASSWORD_RESET) {
            return back()->withInput($request->only('email'))->withErrors(['email' => 'This link has expired or was already used. Ask for a new one.']);
        }

        return redirect()->route($user->isResident() ? 'login' : 'staff.login')->with('toast', 'Your password is set. Log in to continue.');
    }
}
