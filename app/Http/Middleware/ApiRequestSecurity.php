<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class ApiRequestSecurity
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('OPTIONS') && $request->is('api/public/*')) {
            $response = response('', 204);
        } elseif (
            ! in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)
            && ! $request->is('api/public/*')
            && $request->header('X-Requested-With') !== 'crm'
        ) {
            $response = response()->json(['error' => 'permintaan ditolak'], 403);
        } else {
            $response = $next($request);
        }

        if (
            in_array($request->method(), ['POST', 'PATCH', 'PUT', 'DELETE'], true)
            && ! $request->is('api/public/*')
            && ! preg_match('#/move$#', $request->path())
            && $response->getStatusCode() < 400
            && ($user = $request->attributes->get('crmUser'))
        ) {
            try {
                $detail = (string) $request->attributes->get('audit_detail', '');
                $path = preg_replace('#^api#', '', $request->path()) ?: '/';
                DB::table('audit_log')->insert([
                    'user_id' => $user->id,
                    'email' => $user->email,
                    'action' => $request->method().' '.$path,
                    'detail' => mb_substr($detail, 0, 500),
                    'ip' => mb_substr((string) $request->ip(), 0, 64),
                    'created_at' => now(),
                ]);
            } catch (Throwable $exception) {
                Log::error('Gagal mencatat audit API.', ['exception' => $exception]);
            }
        }

        $response->headers->set('Cache-Control', 'private, no-store');
        if ($request->is('api/public/*')) {
            $origin = (string) $request->header('Origin', '');
            $allowedOrigins = array_filter(array_map('trim', explode(',', (string) config('crm.cors_origin'))));
            if ($origin !== '' && ($allowedOrigins === [] || in_array($origin, $allowedOrigins, true))) {
                $response->headers->set('Access-Control-Allow-Origin', $allowedOrigins === [] ? '*' : $origin);
                $response->headers->set('Vary', 'Origin');
                $response->headers->set('Access-Control-Allow-Headers', 'Content-Type, X-Booking-Key');
                $response->headers->set('Access-Control-Allow-Methods', 'POST, OPTIONS');
            }
        }

        return $response;
    }
}
