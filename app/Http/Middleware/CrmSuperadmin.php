<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CrmSuperadmin
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->attributes->get('crmUser')?->role !== 'superadmin') {
            return response()->json(['error' => 'hanya superadmin yang boleh'], 403);
        }

        return $next($request);
    }
}
