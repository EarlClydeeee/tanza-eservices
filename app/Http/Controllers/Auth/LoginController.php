<?php

namespace App\Http\Controllers\Auth;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Support\LoginLimiter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class LoginController extends Controller
{
    public function create()
    {
        return view('auth.login');
    }

    public function store(Request $request)
    {
        $data = $request->validate(['email' => 'required|email', 'password' => 'required|string']);
        $data['email'] = strtolower($data['email']);
        $limiter = new LoginLimiter($data['email'], $request->ip());
        $limiter->check();
        if (! Auth::attempt($data + ['role' => Role::Resident->value, 'is_active' => true])) {
            $limiter->fail();
        }
        $limiter->clear();
        $request->session()->regenerate();

        return redirect()->intended('/my');
    }

    public function destroy(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/')->with('toast', 'Logged out.');
    }
}
