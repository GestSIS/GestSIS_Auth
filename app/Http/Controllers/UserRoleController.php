<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\Organisation;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class UserRoleController extends Controller
{
    /**
     * Return all roles of a given SIS
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function index(Request $request)
    {
        // Checks pour sisId
        $sisKey = $request->header('Org-Key') ?? $request->header('Sis-Key', Null);
        $organisation = Organisation::where('org_key', $sisKey)->first();
        if (is_null($organisation)) {
            return response()->json(['message' => "Invalid sis key"], 403);
        }

        return response()->json([
            "data" => Role::with(["userRoles"])->where("roles.organisation_id", '=', $organisation->id)->get()
        ]);
    }

    /**
     * Update all the roles for a given user and provided SIS
     */
    public function updateRoles(Request $request, int $userId): JsonResponse
    {
        // Checks pour sisId
        $sisKey = $request->header('Org-Key') ?? $request->header('Sis-Key', Null);
        $organisation = Organisation::where('org_key', $sisKey)->first();
        if (is_null($organisation)) {
            return response()->json(['message' => "Invalid sis key"], 403);
        }

        if (!User::inOrganisation($organisation->id)->whereKey($userId)->exists()) {
            return response()->json(['message' => "Utilisateur introuvable dans ce SIS"], 404);
        }

        $roles = DB::table('user_roles')->join('roles', 'roles.id', '=', 'user_roles.role_id')
            ->where("user_roles.user_id", '=', $userId)
            ->where("roles.organisation_id", '=', $organisation->id)
            ->pluck('user_roles.role_id')
            ->toArray();

        $data = $request->validate([
            'roles.*' => 'nullable|integer|min:1|distinct|exists:roles,id',
        ]);
        $providedRoles = [];
        if (array_key_exists('roles', $data)) {
            $providedRoles = array_map(function ($id) {
                return intval($id);
            }, array_values($data['roles']));
        }

        // Verify all provided roles belong to the current SIS
        if (!empty($providedRoles)) {
            $validRoleCount = Role::whereIn('id', $providedRoles)
                ->where('organisation_id', '=', $organisation->id)
                ->count();
            if ($validRoleCount !== count($providedRoles)) {
                return response()->json(['message' => "One or more roles do not belong to this SIS"], 403);
            }
        }

        // Rôles à supprimer
        $rolesToRemove = array_diff($roles, $providedRoles);
        UserRole::where('user_id', '=', $userId)->whereIn('role_id', $rolesToRemove)->delete();

        // Rôles à ajouter
        $rolesToAdd = array_diff($providedRoles, $roles);
        $data = array_map(fn($roleId) => ['role_id' => $roleId, 'user_id' => $userId], $rolesToAdd);
        UserRole::insert($data);

        if (!empty($rolesToAdd) || !empty($rolesToRemove)) {
            Log::info('Rôles d\'un utilisateur mis à jour', [
                'actor_id' => Auth::id(),
                'user_id' => $userId,
                'organisation_id' => $organisation->id,
                'roles_ajoutes' => array_values($rolesToAdd),
                'roles_retires' => array_values($rolesToRemove),
            ]);
        }

        // $roles
        $roleIds = Role::where('roles.organisation_id', '=', $organisation->id)->pluck('id')->toArray();
        $user = UserRole::where('user_id', $userId)->whereIn('user_roles.role_id', $roleIds)->get();
        return response()->json(["data" => $user]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request, int $roleId): JsonResponse
    {
        // Checks pour sisId
        $sisKey = $request->header('Org-Key') ?? $request->header('Sis-Key', Null);
        $organisation = Organisation::where('org_key', $sisKey)->first();
        if (is_null($organisation)) {
            return response()->json(['message' => "Invalid sis key"], 403);
        }

        $data = $request->validate([
            'user_id' => 'required|string|min:1',
        ]);

        $role = Role::find($roleId);
        if (is_null($role)) {
            return response()->json(['message' => "Role not found"], 404);
        }
        if ($role->organisation_id != $organisation->id) {
            return response()->json(['message' => "Ce rôle n'appartient pas à ce SIS"], 403);
        }

        if (!User::inOrganisation($organisation->id)->whereKey($data['user_id'])->exists()) {
            return response()->json(['message' => "Utilisateur introuvable dans ce SIS"], 404);
        }

        // Ajout
        $userRole = new UserRole();
        $userRole->user_id = $data['user_id'];
        $userRole->role_id = $roleId;
        $userRole->save();

        Log::info('Rôle attribué à un utilisateur', [
            'actor_id' => Auth::id(),
            'role_id' => $roleId,
            'user_id' => (int) $data['user_id'],
            'organisation_id' => $organisation->id,
        ]);

        return response()->json(['data' => $userRole], 201);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, int $roleId, int $userRoleId): JsonResponse
    {
        // Checks pour sisId
        $sisKey = $request->header('Org-Key') ?? $request->header('Sis-Key', Null);
        $organisation = Organisation::where('org_key', $sisKey)->first();
        if (is_null($organisation)) {
            return response()->json(['message' => "Invalid sis key"], 403);
        }

        $role = Role::find($roleId);
        if (is_null($role)) {
            return response()->json(['message' => "Role not found"], 404);
        }
        if ($role->organisation_id != $organisation->id) {
            return response()->json(['message' => "Ce rôle n'appartient pas à ce SIS"], 403);
        }

        // Modification
        $userRole = UserRole::where('role_id', '=', $roleId)->where('id', '=', $userRoleId)->first();
        UserRole::where('role_id', '=', $roleId)->where('id', '=', $userRoleId)->limit(1)->delete();

        Log::info('Rôle retiré à un utilisateur', [
            'actor_id' => Auth::id(),
            'role_id' => $roleId,
            'user_id' => $userRole?->user_id,
            'organisation_id' => $organisation->id,
        ]);

        return response()->json(null, 204);
    }
}
