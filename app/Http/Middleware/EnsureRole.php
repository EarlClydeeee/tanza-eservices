<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles)
    {
        $user = $request->user();
        if (! $user) {
            return redirect()->guest(in_array('resident', $roles, true) ? route('login') : route('staff.login'));
        }
        abort_unless(in_array($user->role->value, $roles, true), 404);
        // Staff sessions exist only after the two-step code.
        abort_if(! $user->isResident() && $request->session()->get('two_factor_user') !== $user->id, 403);

        return $next($request);
    }
}
