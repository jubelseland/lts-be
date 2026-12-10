<?php

namespace App\Http\Middleware;

use App\Services\LtsTenantActionAuditor;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RecordLtsTenantActions
{
    public function __construct(private readonly LtsTenantActionAuditor $auditor) {}

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $this->auditor->recordRequestAction($request, $response->getStatusCode());

        return $response;
    }
}
