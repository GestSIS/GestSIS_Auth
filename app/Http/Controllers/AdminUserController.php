<?php

namespace App\Http\Controllers;

use App\Models\LegacyRefreshToken;
use App\Models\PasswordResetToken;
use Illuminate\Http\Request;
use App\Models\User;
use App\Models\Sapeur;
use App\Models\UserRole;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class AdminUserController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $users = $this->adminUserQuery()->get()->makeVisible(User::ADMIN_ONLY_ATTRIBUTES);
        return response()->json(["data" => $users]);
    }

    /**
     * `two_factor_enabled` : au moins une méthode 2FA confirmée (TOTP ou clé
     * WebAuthn), même définition que User::hasTwoFactorEnabled().
     * `two_factor_enabled_at` : confirmation de la plus ancienne méthode encore
     * active (une méthode retirée est supprimée, sans historique).
     *
     * @return Builder<User>
     */
    private function adminUserQuery(): Builder
    {
        return User::with(['userRoles', 'sapeur'])->withExists([
            'twoFactorMethods as two_factor_enabled' => fn (Builder $methods) => $methods->whereNotNull('confirmed_at'),
        ])
            ->withMin('twoFactorMethods as two_factor_enabled_at', 'confirmed_at')
            ->withCasts(['two_factor_enabled_at' => 'datetime']);
    }

    /**
     * Modification d'un utilisateur
     */
    public function update(Request $request, int $userId): JsonResponse
    {
        $user = User::find($userId);
        if ($user == null) {
            return response()->json(['message' => "Utilisateur inexistant"], 404);
        }

        $data = $request->validate([
            'email' => 'required|email',
            'name' => 'required|string|min:1',
            'admin' => 'required|boolean',
        ]);

        $user->fill($data);
        $user->admin = $data['admin'];
        $changedFields = array_keys($user->getDirty());
        $user->save();

        Log::info('Utilisateur modifié (admin)', [
            'actor_id' => Auth::id(),
            'user_id' => $user->id,
            'champs_modifies' => $changedFields,
            'admin' => $user->admin,
            'ip' => $request->ip(),
        ]);

        return response()->json(['data' => $this->adminUserQuery()->find($userId)?->makeVisible(User::ADMIN_ONLY_ATTRIBUTES)]);
    }

    public function show(Request $request, int $userId): JsonResponse
    {
        $user = $this->adminUserQuery()->find($userId);
        if ($user == null) {
            return response()->json(['message' => "Utilisateur inexistant"], 404);
        }
        return response()->json(['data' => $user->makeVisible(User::ADMIN_ONLY_ATTRIBUTES)]);
    }

    /**
     * Suppression d'un utilisateur
     */
    public function destroy(Request $request, int $userId): JsonResponse
    {
        // Les sessions (auth_sessions) suivent la suppression du compte (cascade).
        LegacyRefreshToken::where('user_id', '=', $userId)->delete();
        UserRole::where('user_id', '=', $userId)->delete();
        Sapeur::where('user_id', '=', $userId)->delete();
        PasswordResetToken::where('user_id', '=', $userId)->delete();
        User::where('id', '=', $userId)->delete();

        Log::info('Utilisateur supprimé (admin)', [
            'actor_id' => Auth::id(),
            'user_id' => $userId,
            'ip' => $request->ip(),
        ]);

        return response()->json(null, 204);
    }
}
