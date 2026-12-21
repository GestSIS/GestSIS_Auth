<?php

namespace Tests\Feature;

use App\Auth\TokenTools;
use App\Models\Role;
use App\Models\Organisation;
use App\Models\Sapeur;
use App\Models\User;
use App\Models\UserRole;
use Tests\TestCase;

class UserRoleControllerOrganisationTest extends TestCase
{
    public function testAssignRoleToUserStillWorksWithSisKeyHeaderUnchanged(): void
    {
        $sis = Organisation::factory()->create(['org_key' => 'test-userrole-ctrl']);
        $role = Role::create(['nom' => 'Rôle', 'organisation_id' => $sis->id]);
        $targetUser = User::factory()->create();
        $this->linkSapeur($targetUser, $sis);
        $manager = User::factory()->create();
        $token = TokenTools::createAccessToken($manager, ['test-userrole-ctrl' => ['utilisateur.modification']], [], []);

        $response = $this->withHeaders(['Sis-Key' => 'test-userrole-ctrl', 'Authorization' => "Bearer $token"])
            ->postJson("/api/v1/roles/{$role->id}/users", ['user_id' => (string) $targetUser->id]);

        $response->assertStatus(201);
        $this->assertDatabaseHas('user_roles', ['user_id' => $targetUser->id, 'role_id' => $role->id]);
    }

    /**
     * Attribuer un rôle à un compte étranger au SIS le ferait apparaître, nom et
     * email compris, dans la liste des utilisateurs du SIS.
     */
    public function testCannotAssignARoleToAUserOfAnotherSis(): void
    {
        $sis = Organisation::factory()->create(['org_key' => 'test-role-own']);
        $otherSis = Organisation::factory()->create(['org_key' => 'test-role-other']);
        $role = Role::create(['nom' => 'Rôle', 'organisation_id' => $sis->id]);
        $foreignUser = User::factory()->create();
        $this->linkSapeur($foreignUser, $otherSis);
        UserRole::create([
            'user_id' => $foreignUser->id,
            'role_id' => Role::create(['nom' => 'Rôle', 'organisation_id' => $otherSis->id])->id,
        ]);
        $headers = $this->managerHeaders('test-role-own');

        $this->withHeaders($headers)
            ->postJson("/api/v1/roles/{$role->id}/users", ['user_id' => (string) $foreignUser->id])
            ->assertStatus(404);
        $this->withHeaders($headers)
            ->postJson("/api/v1/users/{$foreignUser->id}/roles", ['roles' => [$role->id]])
            ->assertStatus(404);

        $this->assertDatabaseMissing('user_roles', ['user_id' => $foreignUser->id, 'role_id' => $role->id]);
        $this->withHeaders($headers)->getJson('/api/v1/users')
            ->assertOk()
            ->assertJsonMissing(['email' => $foreignUser->email]);
    }

    public function testAnUnknownUserGetsTheSameAnswerAsAUserOfAnotherSis(): void
    {
        $sis = Organisation::factory()->create(['org_key' => 'test-role-unknown']);
        $role = Role::create(['nom' => 'Rôle', 'organisation_id' => $sis->id]);
        $unknownId = User::max('id') + 1000;
        $headers = $this->managerHeaders('test-role-unknown');

        $this->withHeaders($headers)
            ->postJson("/api/v1/roles/{$role->id}/users", ['user_id' => (string) $unknownId])
            ->assertStatus(404);
        $this->withHeaders($headers)
            ->postJson("/api/v1/users/{$unknownId}/roles", ['roles' => [$role->id]])
            ->assertStatus(404);
    }

    public function testRolesOfASapeurOfTheSisCanBeUpdated(): void
    {
        $sis = Organisation::factory()->create(['org_key' => 'test-role-sapeur']);
        $role = Role::create(['nom' => 'Rôle', 'organisation_id' => $sis->id]);
        $user = User::factory()->create();
        $this->linkSapeur($user, $sis);

        $this->withHeaders($this->managerHeaders('test-role-sapeur'))
            ->postJson("/api/v1/users/{$user->id}/roles", ['roles' => [$role->id]])
            ->assertOk();

        $this->assertDatabaseHas('user_roles', ['user_id' => $user->id, 'role_id' => $role->id]);
    }

    /**
     * Compte sans fiche sapeur dans le SIS, mais qui y a déjà un rôle (attribué
     * par l'admin) : le SIS continue de gérer ses droits.
     */
    public function testRolesOfAUserWithoutSapeurButWithARoleInTheSisCanBeUpdated(): void
    {
        $sis = Organisation::factory()->create(['org_key' => 'test-role-nosap']);
        $currentRole = Role::create(['nom' => 'Actuel', 'organisation_id' => $sis->id]);
        $newRole = Role::create(['nom' => 'Nouveau', 'organisation_id' => $sis->id]);
        $user = User::factory()->create();
        UserRole::create(['user_id' => $user->id, 'role_id' => $currentRole->id]);

        $this->withHeaders($this->managerHeaders('test-role-nosap'))
            ->postJson("/api/v1/users/{$user->id}/roles", ['roles' => [$newRole->id]])
            ->assertOk();

        $this->assertDatabaseHas('user_roles', ['user_id' => $user->id, 'role_id' => $newRole->id]);
        $this->assertDatabaseMissing('user_roles', ['user_id' => $user->id, 'role_id' => $currentRole->id]);
    }

    /**
     * @return array<string, string>
     */
    private function managerHeaders(string $sisKey): array
    {
        $token = TokenTools::createAccessToken(User::factory()->create(), [$sisKey => ['utilisateur.modification', 'utilisateur.lecture']], [], []);

        return ['Sis-Key' => $sisKey, 'Authorization' => "Bearer $token"];
    }

    private function linkSapeur(User $user, Organisation $organisation): void
    {
        Sapeur::insert(['sapeur_id' => 1, 'organisation_id' => $organisation->id, 'user_id' => $user->id]);
    }
}
