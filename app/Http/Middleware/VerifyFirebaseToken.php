<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Kreait\Firebase\Contract\Auth;
use Kreait\Firebase\Exception\Auth\FailedToVerifyToken;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Support\Facades\Log;
class VerifyFirebaseToken
{
    public function __construct(
        private Auth $auth
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();

        if (!$token) {
            return response()->json([
                'message' => 'Unauthorized: Token missing'
            ], 401);
        }

        try {
            $verifiedToken = $this->auth->verifyIdToken($token);

            $request->attributes->set(
                'firebase_uid',
                $verifiedToken->claims()->get('sub')
            );

            $request->attributes->set(
                'firebase_email',
                $verifiedToken->claims()->get('email')
            );

        } catch (\Throwable $e) {

    Log::error('Firebase token verification failed', [
        'error' => $e->getMessage(),
        'exception' => get_class($e),
    ]);

    return response()->json([
        'message' => 'Unauthorized: Invalid token'
    ], 401);
}

        return $next($request);
    }
}
