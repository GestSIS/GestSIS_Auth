<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\UserRole;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class AdminUserRoleController extends Controller
{
    /**
     * Modification d'un user_role
     */
    public function store(Request $request): JsonResponse
    {

        $data = $request->validate([
            'role_id' => 'required|integer|exists:roles,id',
            'user_id' => 'required|integer|exists:users,id',
        ]);

        $existing = UserRole::where('user_id', $data['user_id'])
            ->where('role_id', $data['role_id'])
            ->first();

        if ($existing !== null) {
            return response()->json([
                'message' => 'Cet utilisateur a déjà ce rôle.',
                'errors' => ['role_id' => ['Cet utilisateur a déjà ce rôle.']],
            ], 422);
        }

        $userRole = UserRole::create($data);

        Log::info('Rôle attribué à un utilisateur (admin)', [
            'actor_id' => Auth::id(),
            'role_id' => $userRole->role_id,
            'user_id' => $userRole->user_id,
            'ip' => $request->ip(),
        ]);

        return response()->json(['data' => $userRole], 201);
    }

    /**
     * Suppression d'un Role
     */
    public function destroy(Request $request, int $userRoleId): JsonResponse
    {
        $userRole = UserRole::find($userRoleId);
        UserRole::where('id', '=', $userRoleId)->delete();

        Log::info('Rôle retiré à un utilisateur (admin)', [
            'actor_id' => Auth::id(),
            'role_id' => $userRole?->role_id,
            'user_id' => $userRole?->user_id,
            'ip' => $request->ip(),
        ]);

        return response()->json(null, 204);
    }
}
