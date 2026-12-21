<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Role;
use App\Models\UserRole;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class AdminRoleController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $roles = Role::with(['permissions'])->get();
        return response()->json(["data" => $roles]);
    }

    /**
     * Modification d'un role
     */
    public function update(Request $request, int $roleId): JsonResponse
    {
        $role = Role::find($roleId);
        if ($role == null) {
            return response()->json(['message' => "Role inexistant"], 404);
        }

        $data = $request->validate([
            'nom' => 'required|string|min:1',
            'description' => 'string|required',
            'organisation_id' => 'required|integer|exists:organisations,id',
            'permissions.*' => 'integer',
        ]);

        $role->update($data);
        $role->save();

        Log::info('Rôle modifié (admin)', [
            'actor_id' => Auth::id(),
            'role_id' => $roleId,
            'organisation_id' => $role->organisation_id,
            'ip' => $request->ip(),
        ]);

        return response()->json(['data' => Role::with(['permissions'])->find($roleId)]);
    }

    public function show(Request $request, int $roleId): JsonResponse
    {
        $role = Role::with(['permissions'])->find($roleId);
        if ($role == null) {
            return response()->json(['message' => "Role inexistant"], 404);
        }
        return response()->json(['data' => $role]);
    }

    /**
     * Suppression d'un Role
     */
    public function destroy(Request $request, int $roleId): JsonResponse
    {
        $role = Role::find($roleId);
        UserRole::where('role_id', '=', $roleId)->delete();
        Role::where('id', '=', $roleId)->delete();

        Log::info('Rôle supprimé (admin)', [
            'actor_id' => Auth::id(),
            'role_id' => $roleId,
            'organisation_id' => $role?->organisation_id,
            'ip' => $request->ip(),
        ]);

        return response()->json(null, 204);
    }
}
