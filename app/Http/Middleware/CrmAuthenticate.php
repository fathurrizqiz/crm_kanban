<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class CrmAuthenticate
{
    public function handle(Request $request, Closure $next): Response
    {
        $id = $request->session()->get('crm_user_id');
        $version = $request->session()->get('crm_token_version');
        $user = $id ? DB::table('users')->where('id', $id)->first() : null;

        if (! $user || (int) $user->token_version !== (int) $version) {
            $request->session()->forget(['crm_user_id', 'crm_token_version']);

            return response()->json(['error' => 'unauthorized'], 401);
        }

        $request->attributes->set('crmUser', $user);

        return $next($request);
    }
}
