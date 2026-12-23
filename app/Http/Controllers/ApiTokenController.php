<?php

namespace App\Http\Controllers;

use App\Auth\TokenTools;
use App\Auth\StepUpVerifier;
use App\Models\ApiToken;
use App\Models\Organisation;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class ApiTokenController extends Controller
{
    public function __construct(private readonly StepUpVerifier $stepUp)
    {
    }

    /**
     * List all API tokens for the authenticated user.
     * Excludes the actual token value for security.
     */
    public function index(Request $request): JsonResponse
    {
        $user = Auth::user();

        $tokens = ApiToken::where('user_id', $user->id)
            ->with(['permissions:id,nom,api_key', 'allowedOrganisations:id,nom,org_key'])
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function ($token) {
                return [
                    'id' => $token->id,
                    'name' => $token->name,
                    'description' => $token->description,
                    'sapeur_data_access' => $token->sapeur_data_access,
                    'created_at' => $token->created_at,
                    'expires_at' => $token->expires_at,
                    'last_used_at' => $token->last_used_at,
                    'revoked_at' => $token->revoked_at,
                    'revoked_reason' => $token->revoked_reason,
                    'permissions' => $token->permissions->map(fn($p) => [
                        'id' => $p->id,
                        'nom' => $p->nom,
                        'api_key' => $p->api_key,
                    ]),
                    'allowed_organisations' => $token->allowedOrganisations->map(fn($s) => [
                        'id' => $s->id,
                        'nom' => $s->nom,
                        'org_key' => $s->org_key,
                    ]),
                ];
            });

        return response()->json(['data' => $tokens]);
    }

    /**
     * Create a new API token with specified permissions.
     * Returns the plain token only once.
     */
    public function store(Request $request): JsonResponse
    {
        $user = Auth::user();

        // Validate request
        $validated = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
            'expires_in_days' => ['required', 'integer', 'min:1', 'max:365'],
            'sapeur_data_access' => ['boolean'],
            // Un jeton peut ne donner accès qu'aux données du sapeur, sans aucune permission
            'permission_ids' => ['present', 'array', 'required_unless:sapeur_data_access,true'],
            'permission_ids.*' => ['required', 'integer', 'exists:permissions,id'],
            'organisation_ids' => ['nullable', 'array'],
            'organisation_ids.*' => ['required', 'integer', 'exists:organisations,id'],
        ])->validate();
        $permissionIds = $validated['permission_ids'];
        $sapeurDataAccess = $request->boolean('sapeur_data_access');

        // Un jeton d'API (jusqu'à 365 jours) survit au logout et à la
        // révocation des sessions : sa création exige un compte protégé par
        // 2FA et une ré-authentification (mot de passe, + code TOTP si actif),
        // sinon une session volée suffirait à se ménager un accès durable.
        // Les jetons existants ne sont pas affectés.
        if (!$user->hasTwoFactorEnabled()) {
            return response()->json([
                'message' => "Activez la double authentification sur votre compte pour créer un jeton d'API.",
            ], 403);
        }
        $this->stepUp->ensure($request, $user);

        // Check for duplicate token name for this user
        $existingToken = ApiToken::where('user_id', $user->id)
            ->where('name', $validated['name'])
            ->first();

        if ($existingToken && $existingToken->isRevoked()) {
            // Recréer un jeton du même nom est la suite logique d'une révocation :
            // l'entrée révoquée a rempli son rôle d'information, elle laisse la place.
            $existingToken->delete();
            $existingToken = null;
        }

        if ($existingToken) {
            return response()->json([
                'message' => 'Un jeton avec ce nom existe déjà.',
                'errors' => ['name' => ['Un jeton avec ce nom existe déjà.']],
            ], 422);
        }

        // TODO: improve with proper logging
        // Admins can create tokens for any SIS with any permissions
        // Non-admins must have the permissions and SIS access they're assigning
        if (!$user->admin) {
            // Non-admins must specify at least one organisation
            if (empty($validated['organisation_ids'])) {
                return response()->json(['message' => "Vous devez spécifier au moins un SIS pour ce jeton"], 422);
            }

            // Get user's current permissions grouped by SIS
            $userPermissions = User::getPermissions($user->id);

            // Get requested permissions
            $requestedPermissions = Permission::whereIn('id', $permissionIds)->get();
            $requestedPermissionKeys = $requestedPermissions->pluck('api_key')->toArray();

            // Get requested organisations
            $requestedSis = Organisation::whereIn('id', $validated['organisation_ids'])->get();

            // Verify that user has ALL requested permissions in EACH requested organisation
            foreach ($requestedSis as $sis) {
                // Check if user has access to this organisation
                if ($permissionIds !== [] && !isset($userPermissions[$sis->org_key])) {
                    return response()->json(['message' => "Vous n'avez aucune permission pour le SIS : {$sis->nom}"], 403);
                }

                $userSisPermissions = $userPermissions[$sis->org_key] ?? [];

                // Check if user has all requested permissions in this organisation
                $missingPermissions = array_diff($requestedPermissionKeys, $userSisPermissions);

                if (!empty($missingPermissions)) {
                    $missingPermissionNames = $requestedPermissions
                        ->whereIn('api_key', $missingPermissions)
                        ->pluck('nom')
                        ->implode(', ');

                    return response()->json(['message' => "Vous ne disposez pas des permissions suivantes pour le SIS {$sis->nom} : {$missingPermissionNames}"], 403);
                }
            }
        }

        // Lien sapeur exigé dans au moins un des SIS du jeton, sinon l'option ne donnerait accès à rien
        if ($sapeurDataAccess) {
            $sapeurs = User::getSapeurs($user->id);
            if (!empty($validated['organisation_ids'])) {
                $orgKeys = Organisation::whereIn('id', $validated['organisation_ids'])->pluck('org_key')->flip()->all();
                $sapeurs = array_intersect_key($sapeurs, $orgKeys);
            }
            if ($sapeurs === []) {
                $message = "Votre compte n'est lié à aucun sapeur dans les SIS choisis";

                return response()->json(['message' => $message, 'errors' => ['sapeur_data_access' => [$message]]], 422);
            }
        }

        // Get requested permissions for response
        $requestedPermissions = Permission::whereIn('id', $permissionIds)->get();

        // Generate API token
        $tokenData = TokenTools::createApiToken($validated['expires_in_days']);

        // Create token record in database
        $apiToken = new ApiToken();
        $apiToken->user_id = $user->id;
        $apiToken->name = $validated['name'];
        $apiToken->description = $validated['description'] ?? null;
        $apiToken->token = TokenTools::hashToken($tokenData->token); // Hash before storing
        $apiToken->sapeur_data_access = $sapeurDataAccess;
        $apiToken->expires_at = $tokenData->expire;
        $apiToken->save();

        // Attach permissions to token
        $apiToken->permissions()->attach($permissionIds);

        // Attach organisation restrictions if provided
        if (!empty($validated['organisation_ids'])) {
            $apiToken->allowedOrganisations()->attach($validated['organisation_ids']);
        }

        Log::info('API token created', [
            'token_id' => $apiToken->id,
            'user_id' => $user->id,
            'created_by_admin' => $user->admin,
            'name' => $apiToken->name,
            'permissions_count' => count($permissionIds),
            'sapeur_data_access' => $sapeurDataAccess,
            'organisation_restriction' => !empty($validated['organisation_ids']),
            'organisation_count' => count($validated['organisation_ids'] ?? []),
        ]);

        return response()->json([
            'message' => 'Jeton API créé avec succès. Sauvegardez ce jeton en sécurité - il ne sera plus affiché.',
            'data' => [
                'id' => $apiToken->id,
                'name' => $apiToken->name,
                'description' => $apiToken->description,
                'sapeur_data_access' => $apiToken->sapeur_data_access,
                'token' => $tokenData->token, // Send plain token to client ONCE
                'created_at' => $apiToken->created_at,
                'expires_at' => $apiToken->expires_at,
                'last_used_at' => $apiToken->last_used_at,
                'revoked_at' => $apiToken->revoked_at,
                'revoked_reason' => $apiToken->revoked_reason,
                'permissions' => $requestedPermissions->map(fn($p) => [
                    'id' => $p->id,
                    'nom' => $p->nom,
                    'api_key' => $p->api_key,
                ]),
                'allowed_organisations' => !empty($validated['organisation_ids'])
                    ? Organisation::whereIn('id', $validated['organisation_ids'])->get()->map(fn($s) => [
                        'id' => $s->id,
                        'nom' => $s->nom,
                        'org_key' => $s->org_key,
                    ])
                    : [],
            ],
        ], 201);
    }

    /**
     * Revoke (delete) an API token.
     */
    public function destroy(Request $request, ApiToken $apiToken): JsonResponse
    {
        $user = Auth::user();

        // Verify the token belongs to the authenticated user
        if ($apiToken->user_id !== $user->id) {
            return response()->json(['message' => 'Jeton introuvable'], 404);
        }

        $tokenName = $apiToken->name;
        $tokenId = $apiToken->id;
        $apiToken->delete();

        Log::info('API token revoked', [
            'token_id' => $tokenId,
            'user_id' => $user->id,
            'name' => $tokenName,
        ]);

        return response()->json(null, 204);
    }
}
