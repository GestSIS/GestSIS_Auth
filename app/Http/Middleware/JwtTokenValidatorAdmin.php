<?php

namespace App\Http\Middleware;

use Closure;
use App\Auth\TokenTools;
use App\Models\User;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class JwtTokenValidatorAdmin
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return mixed
     */
    public function handle(Request $request, Closure $next, ...$roles)
    {
        try {
            $token = TokenTools::validateToken($request->bearerToken());
        } catch (Exception $e) {
            return response()->json(["message" => "Accès refusé"], 401);
        }

        // 401 réservé au jeton invalide ou au compte inactif (le front rafraîchit alors le jeton) ;
        // un utilisateur authentifié mais non admin reçoit un 403.
        if ($token->data->admin !== true) {
            return response()->json(["message" => "Accès refusé"], 403);
        }

        // Recharge depuis la DB (contrairement au seul claim JWT) pour ne pas
        // laisser un compte désactivé, ou un admin rétrogradé, garder l'accès
        // admin jusqu'à l'expiration naturelle du token (60 min).
        $user = User::findActive($token->data->id);
        if ($user === null) {
            return response()->json(["message" => "Accès refusé"], 401);
        }
        if (!$user->admin) {
            return response()->json(["message" => "Accès refusé"], 403);
        }

        Auth::setUser($user);

        return $next($request);
    }
}
