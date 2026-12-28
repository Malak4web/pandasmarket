<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AdminTokenAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        // 1. Check Bearer token (hashed SHA-256 in DB)
        $bearer = $request->bearerToken();
        if ($bearer) {
            $hashed = hash('sha256', $bearer);
            $user = User::where('api_token', $hashed)->where('is_admin', true)->first();
            if ($user) {
                $request->setUserResolver(fn () => $user);
                return $next($request);
            }
        }

        // 2. Fallback: authenticated admin web session
        if ($request->user() && $request->user()->is_admin) {
            return $next($request);
        }

        return response()->json([
            'ok' => false,
            'message' => 'غير مصرح بالدخول — يرجى تسجيل الدخول بحساب الأدمن أولاً.',
        ], 401);
    }
}
