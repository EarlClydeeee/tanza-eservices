<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class EnsureContactVerified
{
    public function handle(Request $request, Closure $next)
    {
        return $request->user()->hasVerifiedContact() ? $next($request) : redirect()->route('verify');
    }
}
