<?php

namespace Tests\Feature;

use App\Auth\TokenTools;
use App\Models\Role;
use App\Models\Sapeur;
use App\Models\Organisation;
use App\Models\Domaine;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class SensitiveOperationsLoggingTest extends TestCase
{
    public function testReactivatingAnAccountIsLogged(): void
    {
        Mail::fake();
        Log::spy();
        $sis = Organisation::firstOrCreate(
            ['org_key' => 'test'],
            ['nom' => 'Test SIS', 'abreviation' => 'TST', 'domaine_id' => Domaine::where('code', 'sis')->value('id')]
        );
        $this->fakeSapeursActifs(['test' => [1 => '']]);

        $user = User::factory()->create([
            'admin' => false,
            'pending_deactivation_at' => now()->subDays(31),
            'disabled_at' => now()->subDay(),
        ]);
        $this->linkSapeur($user, $sis, 1);

        $this->artisan('users:process-deactivation')->assertExitCode(0);

        Log::shouldHaveReceived('info')->withArgs(
            fn ($message, $context) => str_contains($message, 'réactiv') && ($context['user_id'] ?? null) === $user->id
        )->once();
    }

    public function testDisablingAnAccountIsLogged(): void
    {
        Mail::fake();
        Log::spy();
        $this->fakeSapeursActifs([]);

        $user = User::factory()->create([
            'admin' => false,
            'pending_deactivation_at' => now()->subDays(31),
        ]);

        $this->artisan('users:process-deactivation')->assertExitCode(0);

        Log::shouldHaveReceived('info')->withArgs(
            fn ($message, $context) => str_contains($message, 'désactiv') && ($context['user_id'] ?? null) === $user->id
        )->once();
    }

    public function testAdminOrganisationsAccessIsLogged(): void
    {
        Log::spy();
        $admin = User::factory()->create(['admin' => true]);
        $token = TokenTools::createAccessToken($admin, [], [], []);

        $this->withHeaders(['Authorization' => "Bearer $token"])
            ->getJson('/api/v1/admin/organisations?domaine=sis')
            ->assertStatus(200);

        Log::shouldHaveReceived('info')->withArgs(
            fn ($message, $context) => ($context['actor_id'] ?? null) === $admin->id && ($context['domaine'] ?? null) === 'sis'
        )->once();
    }

    public function testCreatingARoleIsLogged(): void
    {
        Log::spy();
        $sis = Organisation::factory()->create(['org_key' => 'test-role-log']);
        $user = User::factory()->create();
        $token = TokenTools::createAccessToken($user, ['test-role-log' => ['utilisateur.config']], [], []);

        $this->withHeaders(['Sis-Key' => 'test-role-log', 'Authorization' => "Bearer $token"])
            ->postJson('/api/v1/roles', ['nom' => 'Nouveau rôle', 'description' => 'Rôle de test', 'organisation_id' => $sis->id])
            ->assertStatus(201);

        Log::shouldHaveReceived('info')->withArgs(
            fn ($message, $context) => ($context['actor_id'] ?? null) === $user->id && ($context['organisation_id'] ?? null) === $sis->id
        )->once();
    }

    public function testAssigningARoleToAUserIsLogged(): void
    {
        Log::spy();
        $sis = Organisation::factory()->create(['org_key' => 'test-userrole-log']);
        $role = Role::create(['nom' => 'Rôle', 'organisation_id' => $sis->id]);
        $targetUser = User::factory()->create();
        $this->linkSapeur($targetUser, $sis, 1);
        $manager = User::factory()->create();
        $token = TokenTools::createAccessToken($manager, ['test-userrole-log' => ['utilisateur.modification']], [], []);

        $this->withHeaders(['Sis-Key' => 'test-userrole-log', 'Authorization' => "Bearer $token"])
            ->postJson("/api/v1/roles/{$role->id}/users", ['user_id' => (string) $targetUser->id])
            ->assertStatus(201);

        Log::shouldHaveReceived('info')->withArgs(
            fn ($message, $context) => ($context['actor_id'] ?? null) === $manager->id
                && ($context['role_id'] ?? null) === $role->id
                && ($context['user_id'] ?? null) === $targetUser->id
        )->once();
    }

    public function testPromotingAUserToAdminIsLogged(): void
    {
        Log::spy();
        $admin = User::factory()->create(['admin' => true]);
        $user = User::factory()->create(['admin' => false]);

        $this->withHeaders($this->adminHeaders($admin))
            ->patchJson("/api/v1/admin/users/{$user->id}", ['email' => $user->email, 'name' => $user->name, 'admin' => true])
            ->assertOk();

        $this->assertTrue($user->fresh()->admin);
        $this->assertAdminActionLogged($admin, ['user_id' => $user->id, 'admin' => true, 'champs_modifies' => ['admin']]);
    }

    public function testDeletingAUserIsLogged(): void
    {
        Log::spy();
        $admin = User::factory()->create(['admin' => true]);
        $user = User::factory()->create();

        $this->withHeaders($this->adminHeaders($admin))->deleteJson("/api/v1/admin/users/{$user->id}")->assertNoContent();

        $this->assertAdminActionLogged($admin, ['user_id' => $user->id]);
    }

    public function testAdminRoleAssignmentAndRemovalAreLogged(): void
    {
        Log::spy();
        $admin = User::factory()->create(['admin' => true]);
        $user = User::factory()->create();
        $role = Role::create(['nom' => 'Rôle', 'organisation_id' => Organisation::factory()->create()->id]);
        $headers = $this->adminHeaders($admin);

        $this->withHeaders($headers)
            ->postJson('/api/v1/admin/user-roles', ['user_id' => $user->id, 'role_id' => $role->id])
            ->assertCreated();
        $userRoleId = UserRole::where('user_id', $user->id)->value('id');
        $this->withHeaders($headers)->deleteJson("/api/v1/admin/user-roles/{$userRoleId}")->assertNoContent();

        $this->assertAdminActionLogged($admin, ['user_id' => $user->id, 'role_id' => $role->id], 2);
    }

    public function testAdminRoleUpdateAndDeletionAreLogged(): void
    {
        Log::spy();
        $admin = User::factory()->create(['admin' => true]);
        $sis = Organisation::factory()->create();
        $role = Role::create(['nom' => 'Rôle', 'organisation_id' => $sis->id]);
        $headers = $this->adminHeaders($admin);

        $this->withHeaders($headers)
            ->putJson("/api/v1/admin/roles/{$role->id}", ['nom' => 'Renommé', 'description' => 'Test', 'organisation_id' => $sis->id])
            ->assertOk();
        $this->withHeaders($headers)->deleteJson("/api/v1/admin/roles/{$role->id}")->assertNoContent();

        $this->assertAdminActionLogged($admin, ['role_id' => $role->id, 'organisation_id' => $sis->id], 2);
    }

    public function testDeletingASapeurLinkIsLogged(): void
    {
        Log::spy();
        $admin = User::factory()->create(['admin' => true]);
        $user = User::factory()->create();
        $sis = Organisation::factory()->create();
        $this->linkSapeur($user, $sis, 12);
        $linkId = Sapeur::where('user_id', $user->id)->value('id');

        $this->withHeaders($this->adminHeaders($admin))->deleteJson("/api/v1/admin/sapeurs/{$linkId}")->assertNoContent();

        $this->assertAdminActionLogged($admin, ['user_id' => $user->id, 'organisation_id' => $sis->id, 'sapeur_id' => 12]);
    }

    public function testCreatingAndUpdatingAnOrganisationAreLogged(): void
    {
        Log::spy();
        $admin = User::factory()->create(['admin' => true]);
        $headers = $this->adminHeaders($admin);

        $organisationId = $this->withHeaders($headers)
            ->postJson('/api/v1/admin/organisations', ['org_key' => 'test-org-log', 'nom' => 'SIS', 'mobile' => false])
            ->assertCreated()
            ->json('data.id');
        $this->withHeaders($headers)
            ->putJson("/api/v1/admin/organisations/{$organisationId}", ['nom' => 'SIS renommé', 'mobile' => false])
            ->assertOk();

        $this->assertAdminActionLogged($admin, ['organisation_id' => $organisationId], 2);
    }

    /**
     * @return array<string, string>
     */
    private function adminHeaders(User $admin): array
    {
        return ['Authorization' => 'Bearer ' . TokenTools::createAccessToken($admin, [], [], [])];
    }

    /**
     * @param array<string, mixed> $expectedContext
     */
    private function assertAdminActionLogged(User $admin, array $expectedContext, int $times = 1): void
    {
        $expectedContext['actor_id'] = $admin->id;

        Log::shouldHaveReceived('info')->withArgs(
            fn ($message, $context = []) => array_intersect_key($context, $expectedContext) == $expectedContext
        )->times($times);
    }

    protected function fakeSapeursActifs(array $data): void
    {
        Http::fake([
            '*/api/v2/identites-actives*' => Http::response(['data' => $data]),
        ]);
    }

    protected function linkSapeur(User $user, Organisation $sis, int $sapeurId, array $attributes = []): void
    {
        Sapeur::insert(array_merge([
            'sapeur_id' => $sapeurId,
            'organisation_id' => $sis->id,
            'user_id' => $user->id,
        ], $attributes));
    }
}
