<?php

namespace App\Http\Controllers;

use App\Services\LtsTenantImpersonationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class LtsTenantImpersonationExitController extends Controller
{
    public function __invoke(Request $request, LtsTenantImpersonationService $impersonation): RedirectResponse
    {
        return $impersonation->end($request);
    }
}
