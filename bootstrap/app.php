<?php

use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetClinicianPreviewLockDuration;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\ValidateIntendedUrl;
use Illuminate\Auth\Middleware\RedirectIfAuthenticated;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: env('TRUSTED_PROXIES'));

        $middleware->trimStrings(except: ['notes', 'entry_notes.*', 'entries.*.note', 'dental.medication', 'dental.follow_up', 'edits.instructions.*']);
        $middleware->web(prepend: [SecurityHeaders::class], append: [ValidateIntendedUrl::class]);
        $middleware->prependToPriorityList(StartSession::class, SetClinicianPreviewLockDuration::class);
        $middleware->prependToPriorityList(
            before: [AuthenticatesRequests::class, RedirectIfAuthenticated::class, SubstituteBindings::class],
            prepend: SetLocale::class,
        );
        $middleware->redirectGuestsTo(fn (Request $request) => route('login'));
        $middleware->redirectUsersTo(fn (Request $request) => route('dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
