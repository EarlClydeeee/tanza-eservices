<?php

use App\Exceptions\WorkflowException;
use App\Http\Middleware\EnsureActive;
use App\Http\Middleware\EnsureContactVerified;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [SecurityHeaders::class, EnsureActive::class]);
        $middleware->alias(['role' => EnsureRole::class, 'contact' => EnsureContactVerified::class]);
        // Check the role before looking up records, so no one can probe which ones exist.
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: EnsureRole::class);
        $middleware->preventRequestForgery(except: ['webhooks/*']);
        $middleware->redirectGuestsTo('/login');
        $middleware->redirectUsersTo(fn (Request $request) => $request->user()->homePath());
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontReport(WorkflowException::class);
        $exceptions->render(fn (WorkflowException $e, Request $request) => back()->withInput()->with('error', $e->getMessage()));
        $exceptions->dontFlash(['password', 'password_confirmation', 'current_password', 'code']);
    })->create();
