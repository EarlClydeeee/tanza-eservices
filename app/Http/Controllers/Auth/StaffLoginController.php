<?php

namespace App\Http\Controllers\Auth;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\TwoFactor;
use App\Support\LoginLimiter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class StaffLoginController extends Controller
{
    public function create()
    {
        return view('auth.staff-login');
    }

    public function store(Request $request)
    {
        $data = $request->validate(['email' => 'required|email', 'password' => 'required|string']);
        $data['email'] = strtolower($data['email']);
        $limiter = new LoginLimiter($data['email'], $request->ip());
        $limiter->check();
        $valid = Auth::validate($data + ['is_active' => true, fn ($q) => $q->where('role', '!=', Role::Resident->value)]);
        if (! $valid) {
            $limiter->fail();
        }
        $request->session()->regenerate();
        $request->session()->put('staff_login', ['id' => User::where('email', $data['email'])->value('id'), 'at' => time()]);

        return redirect()->route('staff.code');
    }

    public function code(Request $request, TwoFactor $twoFactor)
    {
        if (! $user = $this->pending($request)) {
            return redirect()->route('staff.login');
        }
        $setup = $user->two_factor_confirmed_at === null;
        if ($setup) {
            $twoFactor->ensureSecret($user);
        }

        return view('auth.staff-code', ['setup' => $setup, 'qr' => $setup ? $twoFactor->qrSvg($user) : null, 'secret' => $setup ? $user->two_factor_secret : null]);
    }

    public function verify(Request $request, TwoFactor $twoFactor)
    {
        if (! $user = $this->pending($request)) {
            return redirect()->route('staff.login');
        }
        $code = $request->validate(['code' => 'required|digits:6'], ['code.*' => 'Enter the 6-digit code.'])['code'];
        $limiter = new LoginLimiter('code:'.$user->id, $request->ip());
        $limiter->check('code');
        if (! $twoFactor->check($user, $code)) {
            AuditLog::record('login.code_failed', 'user:'.$user->id, user: $user);
            $limiter->fail('code', 'That code is not correct. Wait for a new one and try again.');
        }
        $limiter->clear();
        (new LoginLimiter($user->email, $request->ip()))->clear();
        $request->session()->forget('staff_login');
        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put('two_factor_user', $user->id);
        AuditLog::record('login.staff', 'user:'.$user->id);

        return redirect()->intended($user->homePath());
    }

    /** The person who passed the password step in the last 10 minutes. */
    private function pending(Request $request): ?User
    {
        $login = $request->session()->get('staff_login');

        return $login && $login['at'] > time() - 600 ? User::where('is_active', true)->find($login['id']) : null;
    }
}
