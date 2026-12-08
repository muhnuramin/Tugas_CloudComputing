<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateTelegramGateway
{
    public function handle(Request $request, Closure $next): Response
    {
        $expectedToken = (string) config('services.telegram_gateway.internal_token');
        $providedToken = (string) $request->header('X-Internal-Token');

        if (
            $expectedToken === ''
            || $providedToken === ''
            || ! hash_equals($expectedToken, $providedToken)
        ) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        return $next($request);
    }
}
