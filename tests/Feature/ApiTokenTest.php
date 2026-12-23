<?php

namespace Tests\Feature;

use App\Auth\TokenTools;
use App\Models\ApiToken;
use App\Models\Domaine;
use App\Models\Organisation;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Sapeur;
use App\Models\User;
use App\Models\UserRole;
use App\Models\TwoFactorMethod;
use Carbon\Carbon;
use Tests\TestCase;

class ApiTokenTest extends TestCase
{
    /**
     * Créer un jeton d'API exige un compte protégé par 2FA (+ mot de passe) :
     * une clé WebAuthn suffit, sans code TOTP à fournir.
     */
    private function twoFactorProtectedUser(array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        TwoFactorMethod::factory()->webauthn()->create([
            'user_id' => $user->id,
            'credential_id' => base64_encode('cred-api-token-' . $user->id),
            'public_key' => base64_encode('pk-api-token-' . $user->id),
            'aaguid' => '00000000-0000-0000-0000-000000000000',
            'name' => 'Clé',
        ]);

        return $user;
    }

    /**
     * Test creating an API token with valid permissions.
     */
    public function testCreateApiTokenWithValidPermissions(): void
    {
        // Create a user with permissions
        $user = $this->twoFactorProtectedUser();
        $permission = Permission::first();

        if (!$permission) {
            $this->markTestSkipped('No permissions in database');
        }

        // Create SIS and assign permission to user
        $sis = Organisation::firstOrCreate(
            ['org_key' => 'test'],
            ['nom' => 'Test SIS', 'abreviation' => 'TST', 'domaine_id' => Domaine::where('code', 'sis')->value('id')]
        );
        $role = Role::create(['nom' => 'Test Role', 'organisation_id' => $sis->id]);
        $role->permissions()->attach($permission->id);
        UserRole::create(['user_id' => $user->id, 'role_id' => $role->id]);

        $bearerToken = TokenTools::createAccessToken($user, ['test' => [$permission->api_key]], [], []);

        $params = [
            'name' => 'Test API Token',
            'description' => 'Token for testing purposes',
            'password' => 'password',
            'expires_in_days' => 90,
            'permission_ids' => [$permission->id],
            'organisation_ids' => [$sis->id],
        ];

        $response = $this->withHeaders([
            'Sis-Key' => 'test',
            'Authorization' => 'Bearer ' . $bearerToken,
        ])->postJson('/api/v1/api-tokens', $params);

        $response->assertStatus(201);
        $response->assertJsonStructure([
            'message',
            'data' => [
                'id',
                'name',
                'description',
                'token',
                'expires_at',
                'permissions',
            ],
        ]);

        // Verify token was created in database
        $this->assertDatabaseHas('api_tokens', [
            'user_id' => $user->id,
            'name' => 'Test API Token',
            'description' => 'Token for testing purposes',
        ]);
    }

    /**
     * Test that duplicate token names are rejected.
     */
    public function testCannotCreateDuplicateTokenName(): void
    {
        $user = $this->twoFactorProtectedUser();
        $permission = Permission::first();

        $sis = Organisation::firstOrCreate(
            ['org_key' => 'test'],
            ['nom' => 'Test SIS', 'abreviation' => 'TST', 'domaine_id' => Domaine::where('code', 'sis')->value('id')]
        );
        $role = Role::create(['nom' => 'Test Role', 'organisation_id' => $sis->id]);
        $role->permissions()->attach($permission->id);
        UserRole::create(['user_id' => $user->id, 'role_id' => $role->id]);

        $bearerToken = TokenTools::createAccessToken($user, ['test' => [$permission->api_key]], [], []);

        // Create first token
        $params = [
            'name' => 'My Token',
            'password' => 'password',
            'expires_in_days' => 30,
            'permission_ids' => [$permission->id],
            'organisation_ids' => [$sis->id],
        ];

        $this->withHeaders([
            'Sis-Key' => 'test',
            'Authorization' => 'Bearer ' . $bearerToken,
        ])->postJson('/api/v1/api-tokens', $params);

        // Try to create second token with same name
        $response = $this->withHeaders([
            'Sis-Key' => 'test',
            'Authorization' => 'Bearer ' . $bearerToken,
        ])->postJson('/api/v1/api-tokens', $params);

        $response->assertStatus(422);
        $response->assertJsonPath('errors.name.0', 'Un jeton avec ce nom existe déjà.');
    }

    /**
     * Test exchanging API token for JWT.
     */
    public function testRevokedTokenDoesNotBlockRecreatingATokenWithTheSameName(): void
    {
        $user = $this->twoFactorProtectedUser(['admin' => true]);
        $permission = Permission::first();

        $revoked = ApiToken::create([
            'user_id' => $user->id,
            'name' => 'Integration',
            'token' => TokenTools::hashToken('old-token'),
            'expires_at' => now()->addDays(30),
            'revoked_at' => now(),
            'revoked_reason' => ApiToken::REASON_PASSWORD_RESET,
        ]);

        $bearerToken = TokenTools::createAccessToken($user, [], [], [], true);
        $response = $this->withHeaders(['Authorization' => 'Bearer ' . $bearerToken])
            ->postJson('/api/v1/api-tokens', [
                'name' => 'Integration',
                'password' => 'password',
                'expires_in_days' => 30,
                'permission_ids' => [$permission->id],
            ]);

        $response->assertStatus(201);
        $this->assertDatabaseMissing('api_tokens', ['id' => $revoked->id]);
        $this->assertDatabaseHas('api_tokens', ['user_id' => $user->id, 'name' => 'Integration', 'revoked_at' => null]);
    }

    public function testExchangeApiTokenForJwt(): void
    {
        $user = User::factory()->create();
        $permission = Permission::first();

        $sis = Organisation::firstOrCreate(
            ['org_key' => 'test'],
            ['nom' => 'Test SIS', 'abreviation' => 'TST', 'domaine_id' => Domaine::where('code', 'sis')->value('id')]
        );
        $role = Role::create(['nom' => 'Test Role', 'organisation_id' => $sis->id]);
        $role->permissions()->attach($permission->id);
        UserRole::create(['user_id' => $user->id, 'role_id' => $role->id]);

        // Create an API token directly
        $tokenData = TokenTools::createApiToken(30);
        $apiToken = ApiToken::create([
            'user_id' => $user->id,
            'name' => 'Test Token',
            'token' => TokenTools::hashToken($tokenData->token),
            'expires_at' => $tokenData->expire,
        ]);
        $apiToken->permissions()->attach([$permission->id]);

        // Exchange token for JWT
        $response = $this->postJson('/api/v1/token-auth', [
            'token' => $tokenData->token,
        ]);

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'data' => [
                'accessToken',
                'user',
            ],
        ]);

        // Verify last_used_at was updated
        $apiToken->refresh();
        $this->assertNotNull($apiToken->last_used_at);
    }

    /**
     * Test that token is rejected when user loses ANY permission.
     */
    public function testTokenRejectedWhenUserLosesPermission(): void
    {
        $user = User::factory()->create();
        $permission1 = Permission::first();
        $permission2 = Permission::skip(1)->first();

        if (!$permission1 || !$permission2) {
            $this->markTestSkipped('Not enough permissions in database');
        }

        $sis = Organisation::firstOrCreate(
            ['org_key' => 'test'],
            ['nom' => 'Test SIS', 'abreviation' => 'TST', 'domaine_id' => Domaine::where('code', 'sis')->value('id')]
        );
        $role = Role::create(['nom' => 'Test Role', 'organisation_id' => $sis->id]);
        $role->permissions()->attach([$permission1->id, $permission2->id]);
        $userRole = UserRole::create(['user_id' => $user->id, 'role_id' => $role->id]);

        // Create an API token with both permissions
        $tokenData = TokenTools::createApiToken(30);
        $apiToken = ApiToken::create([
            'user_id' => $user->id,
            'name' => 'Test Token',
            'token' => TokenTools::hashToken($tokenData->token),
            'expires_at' => $tokenData->expire,
        ]);
        $apiToken->permissions()->attach([$permission1->id, $permission2->id]);

        // Verify token works initially
        $response = $this->postJson('/api/v1/token-auth', [
            'token' => $tokenData->token,
        ]);
        $response->assertStatus(200);

        // User loses access by removing their role
        $userRole->delete();

        // Try to exchange token again - should be rejected
        $response = $this->postJson('/api/v1/token-auth', [
            'token' => $tokenData->token,
        ]);

        $response->assertStatus(403);
        $this->assertStringContainsString("n'est plus valide", $response->json('message'));
        $this->assertStringContainsString('perdu les permissions', $response->json('message'));
    }

    /**
     * Test that expired tokens are rejected.
     */
    public function testExpiredTokenRejected(): void
    {
        $user = User::factory()->create();
        $permission = Permission::first();

        // Create an expired API token
        $tokenData = TokenTools::createApiToken(30);
        $apiToken = ApiToken::create([
            'user_id' => $user->id,
            'name' => 'Expired Token',
            'token' => TokenTools::hashToken($tokenData->token),
            'expires_at' => Carbon::now()->subDay(), // Already expired
        ]);
        $apiToken->permissions()->attach([$permission->id]);

        // Try to exchange expired token
        $response = $this->postJson('/api/v1/token-auth', [
            'token' => $tokenData->token,
        ]);

        $response->assertStatus(401);
        $response->assertJsonPath('message', 'Jeton API invalide ou expiré');
    }

    /**
     * Test that invalid tokens are rejected.
     */
    public function testInvalidTokenRejected(): void
    {
        $response = $this->postJson('/api/v1/token-auth', [
            'token' => 'invalid-token-string',
        ]);

        $response->assertStatus(401);
        $response->assertJsonPath('message', 'Jeton API invalide ou expiré');
    }

    /**
     * Test listing user's API tokens.
     */
    public function testListUserTokens(): void
    {
        $user = User::factory()->create();
        $permission = Permission::first();

        $sis = Organisation::firstOrCreate(
            ['org_key' => 'test'],
            ['nom' => 'Test SIS', 'abreviation' => 'TST', 'domaine_id' => Domaine::where('code', 'sis')->value('id')]
        );
        $role = Role::create(['nom' => 'Test Role', 'organisation_id' => $sis->id]);
        $role->permissions()->attach($permission->id);
        UserRole::create(['user_id' => $user->id, 'role_id' => $role->id]);

        $bearerToken = TokenTools::createAccessToken($user, ['test' => [$permission->api_key]], [], []);

        // Create a couple of tokens
        $tokenData1 = TokenTools::createApiToken(30);
        $apiToken1 = ApiToken::create([
            'user_id' => $user->id,
            'name' => 'Token 1',
            'description' => 'First token',
            'token' => TokenTools::hashToken($tokenData1->token),
            'expires_at' => $tokenData1->expire,
        ]);
        $apiToken1->permissions()->attach([$permission->id]);

        $tokenData2 = TokenTools::createApiToken(60);
        $apiToken2 = ApiToken::create([
            'user_id' => $user->id,
            'name' => 'Token 2',
            'description' => 'Second token',
            'token' => TokenTools::hashToken($tokenData2->token),
            'expires_at' => $tokenData2->expire,
        ]);
        $apiToken2->permissions()->attach([$permission->id]);

        // List tokens
        $response = $this->withHeaders([
            'Sis-Key' => 'test',
            'Authorization' => 'Bearer ' . $bearerToken,
        ])->getJson('/api/v1/api-tokens');

        $response->assertStatus(200);
        $response->assertJsonCount(2, 'data');
        $response->assertJsonStructure([
            'data' => [
                '*' => [
                    'id',
                    'name',
                    'description',
                    'created_at',
                    'expires_at',
                    'last_used_at',
                    'permissions',
                ],
            ],
        ]);

        // Verify token values are not exposed
        $tokens = $response->json('data');
        foreach ($tokens as $token) {
            $this->assertArrayNotHasKey('token', $token);
        }
    }

    /**
     * Test revoking an API token.
     */
    public function testRevokeApiToken(): void
    {
        $user = User::factory()->create();
        $permission = Permission::first();

        $sis = Organisation::firstOrCreate(
            ['org_key' => 'test'],
            ['nom' => 'Test SIS', 'abreviation' => 'TST', 'domaine_id' => Domaine::where('code', 'sis')->value('id')]
        );
        $role = Role::create(['nom' => 'Test Role', 'organisation_id' => $sis->id]);
        $role->permissions()->attach($permission->id);
        UserRole::create(['user_id' => $user->id, 'role_id' => $role->id]);

        $bearerToken = TokenTools::createAccessToken($user, ['test' => [$permission->api_key]], [], []);

        // Create a token
        $tokenData = TokenTools::createApiToken(30);
        $apiToken = ApiToken::create([
            'user_id' => $user->id,
            'name' => 'Token to Revoke',
            'token' => TokenTools::hashToken($tokenData->token),
            'expires_at' => $tokenData->expire,
        ]);
        $apiToken->permissions()->attach([$permission->id]);

        // Revoke the token
        $response = $this->withHeaders([
            'Sis-Key' => 'test',
            'Authorization' => 'Bearer ' . $bearerToken,
        ])->deleteJson("/api/v1/api-tokens/{$apiToken->id}");

        $response->assertNoContent();

        // Verify token was deleted
        $this->assertDatabaseMissing('api_tokens', [
            'id' => $apiToken->id,
        ]);

        // Try to use the revoked token
        $exchangeResponse = $this->postJson('/api/v1/token-auth', [
            'token' => $tokenData->token,
        ]);

        $exchangeResponse->assertStatus(401);
    }

    /**
     * Test that users can only revoke their own tokens.
     */
    public function testCannotRevokeOtherUsersTokens(): void
    {
        $user1 = User::factory()->create();
        $user2 = User::factory()->create();
        $permission = Permission::first();

        $sis = Organisation::firstOrCreate(
            ['org_key' => 'test'],
            ['nom' => 'Test SIS', 'abreviation' => 'TST', 'domaine_id' => Domaine::where('code', 'sis')->value('id')]
        );
        $role = Role::create(['nom' => 'Test Role', 'organisation_id' => $sis->id]);
        $role->permissions()->attach($permission->id);
        UserRole::create(['user_id' => $user1->id, 'role_id' => $role->id]);

        $bearerToken = TokenTools::createAccessToken($user1, ['test' => [$permission->api_key]], [], []);

        // Create a token for user2
        $tokenData = TokenTools::createApiToken(30);
        $apiToken = ApiToken::create([
            'user_id' => $user2->id,
            'name' => 'User2 Token',
            'token' => TokenTools::hashToken($tokenData->token),
            'expires_at' => $tokenData->expire,
        ]);
        $apiToken->permissions()->attach([$permission->id]);

        // Try to revoke user2's token as user1
        $response = $this->withHeaders([
            'Sis-Key' => 'test',
            'Authorization' => 'Bearer ' . $bearerToken,
        ])->deleteJson("/api/v1/api-tokens/{$apiToken->id}");

        $response->assertStatus(404);

        // Verify token still exists
        $this->assertDatabaseHas('api_tokens', [
            'id' => $apiToken->id,
        ]);
    }

    /**
     * Test that non-admins must specify at least one SIS.
     */
    public function testNonAdminsMustSpecifySis(): void
    {
        $user = $this->twoFactorProtectedUser();
        $permission = Permission::first();

        $sis = Organisation::firstOrCreate(
            ['org_key' => 'test'],
            ['nom' => 'Test SIS', 'abreviation' => 'TST', 'domaine_id' => Domaine::where('code', 'sis')->value('id')]
        );
        $role = Role::create(['nom' => 'Test Role', 'organisation_id' => $sis->id]);
        $role->permissions()->attach($permission->id);
        UserRole::create(['user_id' => $user->id, 'role_id' => $role->id]);

        $bearerToken = TokenTools::createAccessToken($user, ['test' => [$permission->api_key]], [], []);

        // Try to create token without organisation_ids
        $params = [
            'name' => 'Test Token',
            'password' => 'password',
            'expires_in_days' => 30,
            'permission_ids' => [$permission->id],
        ];

        $response = $this->withHeaders([
            'Sis-Key' => 'test',
            'Authorization' => 'Bearer ' . $bearerToken,
        ])->postJson('/api/v1/api-tokens', $params);

        $response->assertStatus(422);
        $response->assertJson([
            'message' => 'Vous devez spécifier au moins un SIS pour ce jeton',
        ]);
    }

    /**
     * Test that user cannot create token with permissions they don't have in a specific SIS.
     */
    public function testCannotCreateTokenWithMissingPermissionsInSis(): void
    {
        $user = $this->twoFactorProtectedUser();
        $permission1 = Permission::first();
        $permission2 = Permission::skip(1)->first();

        if (!$permission1 || !$permission2) {
            $this->markTestSkipped('Not enough permissions in database');
        }

        // Create two SIS
        $sisA = Organisation::firstOrCreate(
            ['org_key' => 'sis_a'],
            ['nom' => 'SIS A', 'abreviation' => 'SA', 'domaine_id' => Domaine::where('code', 'sis')->value('id')]
        );
        $sisB = Organisation::firstOrCreate(
            ['org_key' => 'sis_b'],
            ['nom' => 'SIS B', 'abreviation' => 'SB', 'domaine_id' => Domaine::where('code', 'sis')->value('id')]
        );

        // User has permission1 in SIS A
        $roleA = Role::create(['nom' => 'Role A', 'organisation_id' => $sisA->id]);
        $roleA->permissions()->attach($permission1->id);
        UserRole::create(['user_id' => $user->id, 'role_id' => $roleA->id]);

        // User has permission1 in SIS B, but NOT permission2
        $roleB = Role::create(['nom' => 'Role B', 'organisation_id' => $sisB->id]);
        $roleB->permissions()->attach($permission1->id);
        UserRole::create(['user_id' => $user->id, 'role_id' => $roleB->id]);

        $bearerToken = TokenTools::createAccessToken($user, [
            'sis_a' => [$permission1->api_key],
            'sis_b' => [$permission1->api_key],
        ], [], []);

        // Try to create token with permission1 AND permission2 for SIS B
        // Should fail because user doesn't have permission2 in SIS B
        $params = [
            'name' => 'Test Token',
            'password' => 'password',
            'expires_in_days' => 30,
            'permission_ids' => [$permission1->id, $permission2->id],
            'organisation_ids' => [$sisB->id],
        ];

        $response = $this->withHeaders([
            'Sis-Key' => 'sis_a',
            'Authorization' => 'Bearer ' . $bearerToken,
        ])->postJson('/api/v1/api-tokens', $params);

        $response->assertStatus(403);
        $response->assertJsonPath(
            'message',
            fn($error) => str_contains($error, $permission2->nom) && str_contains($error, $sisB->nom)
        );
    }

    /**
     * Test that user can create token with permissions they have in all requested SIS.
     */
    public function testCanCreateTokenWithValidPermissionsInMultipleSis(): void
    {
        $user = $this->twoFactorProtectedUser();
        $permission1 = Permission::first();
        $permission2 = Permission::skip(1)->first();

        if (!$permission1 || !$permission2) {
            $this->markTestSkipped('Not enough permissions in database');
        }

        // Create two SIS
        $sisA = Organisation::firstOrCreate(
            ['org_key' => 'sis_a'],
            ['nom' => 'SIS A', 'abreviation' => 'SA', 'domaine_id' => Domaine::where('code', 'sis')->value('id')]
        );
        $sisB = Organisation::firstOrCreate(
            ['org_key' => 'sis_b'],
            ['nom' => 'SIS B', 'abreviation' => 'SB', 'domaine_id' => Domaine::where('code', 'sis')->value('id')]
        );

        // User has both permissions in both SIS
        $roleA = Role::create(['nom' => 'Role A', 'organisation_id' => $sisA->id]);
        $roleA->permissions()->attach([$permission1->id, $permission2->id]);
        UserRole::create(['user_id' => $user->id, 'role_id' => $roleA->id]);

        $roleB = Role::create(['nom' => 'Role B', 'organisation_id' => $sisB->id]);
        $roleB->permissions()->attach([$permission1->id, $permission2->id]);
        UserRole::create(['user_id' => $user->id, 'role_id' => $roleB->id]);

        $bearerToken = TokenTools::createAccessToken($user, [
            'sis_a' => [$permission1->api_key, $permission2->api_key],
            'sis_b' => [$permission1->api_key, $permission2->api_key],
        ], [], []);

        // Create token with both permissions for both SIS - should succeed
        $params = [
            'name' => 'Multi-SIS Token',
            'password' => 'password',
            'expires_in_days' => 30,
            'permission_ids' => [$permission1->id, $permission2->id],
            'organisation_ids' => [$sisA->id, $sisB->id],
        ];

        $response = $this->withHeaders([
            'Sis-Key' => 'sis_a',
            'Authorization' => 'Bearer ' . $bearerToken,
        ])->postJson('/api/v1/api-tokens', $params);

        $response->assertStatus(201);
        $response->assertJsonStructure([
            'message',
            'data' => [
                'id',
                'name',
                'expires_at',
                'permissions',
                'allowed_organisations',
            ],
        ]);

        // Verify the token has both SIS in allowed_organisations
        $tokenInfo = $response->json('data');
        $this->assertCount(2, $tokenInfo['allowed_organisations']);
    }

    /**
     * Sans 2FA, pas de nouveau jeton d'API (un jeton survit au logout et à la
     * révocation des sessions) ; les jetons existants ne sont pas touchés.
     */
    public function testCreatingAnApiTokenRequiresTwoFactorOnTheAccount(): void
    {
        $user = User::factory()->create(['admin' => true]);
        $existing = ApiToken::create([
            'user_id' => $user->id,
            'name' => 'Existant',
            'token' => TokenTools::hashToken('existing-token'),
            'expires_at' => now()->addDays(30),
        ]);

        $response = $this->withHeaders(['Authorization' => 'Bearer ' . TokenTools::createAccessToken($user, [], [], [], true)])
            ->postJson('/api/v1/api-tokens', [
                'name' => 'Nouveau',
                'password' => 'password',
                'expires_in_days' => 30,
                'permission_ids' => [Permission::first()->id],
            ]);

        $response->assertStatus(403);
        $this->assertDatabaseMissing('api_tokens', ['user_id' => $user->id, 'name' => 'Nouveau']);
        $this->assertNull($existing->fresh()->revoked_at);
    }

    public function testCreatingAnApiTokenRequiresThePassword(): void
    {
        $user = $this->twoFactorProtectedUser(['admin' => true]);
        $headers = ['Authorization' => 'Bearer ' . TokenTools::createAccessToken($user, [], [], [], true)];
        $params = [
            'name' => 'Nouveau',
            'expires_in_days' => 30,
            'permission_ids' => [Permission::first()->id],
        ];

        $this->withHeaders($headers)->postJson('/api/v1/api-tokens', $params)->assertStatus(422);
        $this->withHeaders($headers)->postJson('/api/v1/api-tokens', [...$params, 'password' => 'wrong-password'])->assertStatus(422);
        $this->assertDatabaseMissing('api_tokens', ['user_id' => $user->id, 'name' => 'Nouveau']);
    }

    public function testApiTokenRestrictedToOneOrganisationCannotBeUsedForAnother(): void
    {
        $orgA = Organisation::factory()->create();
        $orgB = Organisation::factory()->create();
        $permission = Permission::where('api_key', 'utilisateur.lecture')->firstOrFail();
        $roleA = Role::create(['nom' => 'RA', 'organisation_id' => $orgA->id]);
        $roleA->permissions()->attach($permission->id);
        $user = $this->twoFactorProtectedUser(['admin' => true]);
        UserRole::create(['user_id' => $user->id, 'role_id' => $roleA->id]);
        $token = TokenTools::createAccessToken($user, [], [], []);

        $response = $this->withHeaders(['Authorization' => "Bearer $token"])
            ->postJson('/api/v1/api-tokens', [
                'name' => 'Restricted',
                'password' => 'password',
                'permission_ids' => [$permission->id],
                'organisation_ids' => [$orgA->id],
                'expires_in_days' => 30,
            ]);

        $response->assertStatus(201);
        $response->assertJsonFragment(['org_key' => $orgA->org_key]);
        $this->assertDatabaseHas('api_token_org', ['organisation_id' => $orgA->id]);
        $this->assertDatabaseMissing('api_token_org', ['organisation_id' => $orgB->id]);
    }

    public function testApiTokenRestrictedToOneOrganisationExcludesTheOtherFromTheExchangedJwt(): void
    {
        $orgA = Organisation::factory()->create();
        $orgB = Organisation::factory()->create();
        $permission = Permission::where('api_key', 'utilisateur.lecture')->firstOrFail();
        $roleA = Role::create(['nom' => 'RA', 'organisation_id' => $orgA->id]);
        $roleA->permissions()->attach($permission->id);
        $roleB = Role::create(['nom' => 'RB', 'organisation_id' => $orgB->id]);
        $roleB->permissions()->attach($permission->id);

        $user = $this->twoFactorProtectedUser(['admin' => true]);
        UserRole::create(['user_id' => $user->id, 'role_id' => $roleA->id]);
        UserRole::create(['user_id' => $user->id, 'role_id' => $roleB->id]);
        Sapeur::insert([
            ['sapeur_id' => 42, 'organisation_id' => $orgA->id, 'user_id' => $user->id],
            ['sapeur_id' => 43, 'organisation_id' => $orgB->id, 'user_id' => $user->id],
        ]);
        $sessionToken = TokenTools::createAccessToken($user, [], [], [], true);

        $createResponse = $this->withHeaders(['Authorization' => "Bearer $sessionToken"])
            ->postJson('/api/v1/api-tokens', [
                'name' => 'Restricted',
                'password' => 'password',
                'permission_ids' => [$permission->id],
                'organisation_ids' => [$orgA->id],
                'expires_in_days' => 30,
            ]);
        $createResponse->assertStatus(201);
        $plainToken = $createResponse->json('data.token');

        $authResponse = $this->postJson('/api/v1/token-auth', ['token' => $plainToken]);
        $authResponse->assertOk();

        $claims = TokenTools::validateToken($authResponse->json('data.accessToken'));
        $permissions = (array) $claims->data->permissions;

        $this->assertArrayHasKey($orgA->org_key, $permissions);
        $this->assertArrayNotHasKey($orgB->org_key, $permissions);
        $this->assertSame([], (array) $claims->data->sapeurs);
    }

    /**
     * Compte non-admin lié à un sapeur dans deux SIS avec alertes mobiles.
     *
     * @return array{User, Organisation, Organisation}
     */
    private function sapeurInTwoOrganisations(): array
    {
        $user = $this->twoFactorProtectedUser();
        $organisations = [];
        foreach ([42, 43] as $sapeurId) {
            $organisation = Organisation::factory()->create(['mobile' => true]);
            $role = Role::create(['nom' => "R$sapeurId", 'organisation_id' => $organisation->id]);
            UserRole::create(['user_id' => $user->id, 'role_id' => $role->id]);
            Sapeur::insert(['sapeur_id' => $sapeurId, 'organisation_id' => $organisation->id, 'user_id' => $user->id]);
            $organisations[] = $organisation;
        }

        return [$user, ...$organisations];
    }

    private function createToken(User $user, array $params): \Illuminate\Testing\TestResponse
    {
        $sessionToken = TokenTools::createAccessToken($user, [], [], []);

        return $this->withHeaders(['Authorization' => "Bearer $sessionToken"])
            ->postJson('/api/v1/api-tokens', [
                'name' => 'Sapeur',
                'password' => 'password',
                'expires_in_days' => 30,
                ...$params,
            ]);
    }

    public function testSapeurDataAccessWithoutPermissionIsScopedToTheTokenOrganisations(): void
    {
        [$user, $orgA] = $this->sapeurInTwoOrganisations();

        $response = $this->createToken($user, ['sapeur_data_access' => true, 'permission_ids' => [], 'organisation_ids' => [$orgA->id]]);
        $response->assertCreated()->assertJsonPath('data.sapeur_data_access', true);

        $authResponse = $this->postJson('/api/v1/token-auth', ['token' => $response->json('data.token')]);
        $authResponse->assertOk();

        $data = TokenTools::validateToken($authResponse->json('data.accessToken'))->data;
        $this->assertSame([$orgA->org_key => 42], (array) $data->sapeurs);
        $this->assertSame([$orgA->org_key], (array) $data->mobiles);
        $this->assertSame([], (array) $data->permissions);
    }

    public function testATokenNeedsPermissionsOrSapeurDataAccess(): void
    {
        [$user, $orgA] = $this->sapeurInTwoOrganisations();

        $this->createToken($user, ['permission_ids' => [], 'organisation_ids' => [$orgA->id]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('permission_ids');
    }

    public function testSapeurDataAccessRequiresASapeurInTheChosenOrganisations(): void
    {
        [$user] = $this->sapeurInTwoOrganisations();
        $other = Organisation::factory()->create();

        $this->createToken($user, ['sapeur_data_access' => true, 'permission_ids' => [], 'organisation_ids' => [$other->id]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('sapeur_data_access');
    }
}
