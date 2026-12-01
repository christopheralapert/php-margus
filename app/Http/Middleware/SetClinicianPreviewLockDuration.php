<?php

namespace App\Http\Middleware;

use App\Http\Requests\Clinician\GenerateLeafletRequest;
use App\Services\Clinician\GenerationTimeout;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class SetClinicianPreviewLockDuration
{
    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();
        $lockSeconds = $route->locksFor();
        $waitSeconds = $route->waitsFor();
        $route->block(GenerationTimeout::forProcedures(GenerateLeafletRequest::submittedProcedureCount($request)), $waitSeconds);

        try {
            return $next($request);
        } finally {
            $route->block($lockSeconds, $waitSeconds);
        }
    }
}
