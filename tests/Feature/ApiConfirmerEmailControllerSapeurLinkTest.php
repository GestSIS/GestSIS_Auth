<?php

namespace Tests\Feature;

use App\Models\Domaine;
use App\Models\Organisation;
use App\Models\Sapeur;
use App\Models\User;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ApiConfirmerEmailControllerSapeurLinkTest extends TestCase
{
    private function registerWithAKnownSapeurEmail(string $email = 'nouveau@example.com'): void
    {
        Mail::fake();

        $this->postJson('/api/v1/register', [
            'name' => 'Nouveau Sapeur',
            'email' => $email,
            'password' => 'a-very-long-password',
            'password_confirmation' => 'a-very-long-password',
            'domaine_code' => 'sis',
        ]);
    }

    private function extractSentCode(): string
    {
        $captured = null;
        Mail::assertSent(\App\Mail\ConfirmationEmail::class, function ($mail) use (&$captured) {
            $captured = $mail->code;
            return true;
        });

        $this->assertNotNull($captured);

        return $captured;
    }

    public function testConfirmingEmailLinksSapeurByOrganisationOrgKey(): void
    {
        $organisation = Organisation::factory()->create(['org_key' => 'confirm-link']);
        // confirmerEmail() iterates $response['data'] as $sisKey => $sapeurId -- an
        // associative map of every SIS this email is a known sapeur in, not a scalar.
        Http::fake(['*/api/v2/email-validate*' => Http::response(['data' => ['confirm-link' => 42]])]);
        $this->registerWithAKnownSapeurEmail('confirme-lien@example.com');
        $user = User::where('email', 'confirme-lien@example.com')->first();
        $plainCode = $this->extractSentCode();

        $this->postJson('/api/v1/confirmer-email', ['email' => 'confirme-lien@example.com', 'code' => $plainCode])
            ->assertOk();

        $this->assertDatabaseHas('sapeurs', ['organisation_id' => $organisation->id, 'sapeur_id' => 42, 'user_id' => $user->id]);
    }

    public function testConfirmingEmailDoesNotLinkASapeurAlreadyLinkedToAnotherAccount(): void
    {
        $taken = Organisation::factory()->create(['org_key' => 'confirm-taken']);
        $free = Organisation::factory()->create(['org_key' => 'confirm-free']);
        $owner = User::factory()->create();
        $former = User::factory()->create();
        Sapeur::insert([
            ['sapeur_id' => 42, 'organisation_id' => $taken->id, 'user_id' => $owner->id, 'deactivated_at' => null],
            // Un lien coupé ne bloque pas un nouveau compte
            ['sapeur_id' => 43, 'organisation_id' => $free->id, 'user_id' => $former->id, 'deactivated_at' => now()],
        ]);
        Http::fake(['*/api/v2/email-validate*' => Http::response(['data' => ['confirm-taken' => 42, 'confirm-free' => 43]])]);
        $this->mock(ExceptionHandler::class)->shouldReceive('report')->once();

        $this->registerWithAKnownSapeurEmail('deja-lie@example.com');
        $user = User::where('email', 'deja-lie@example.com')->first();

        $this->postJson('/api/v1/confirmer-email', ['email' => 'deja-lie@example.com', 'code' => $this->extractSentCode()])
            ->assertOk();

        $this->assertDatabaseMissing('sapeurs', ['organisation_id' => $taken->id, 'user_id' => $user->id]);
        $this->assertDatabaseHas('sapeurs', ['organisation_id' => $free->id, 'sapeur_id' => 43, 'user_id' => $user->id]);
    }

    public function testConfirmingEmailLinksSapeursAcrossMultipleDomaines(): void
    {
        $eca = Domaine::where('code', 'eca')->firstOrFail();
        $eca->update(['email_validate_url' => 'https://eca.test/email-validate']);
        $sisOrg = Organisation::factory()->create(['org_key' => 'confirm-link']);
        $ecaOrg = Organisation::factory()->create(['org_key' => 'other-org', 'domaine_id' => $eca->id]);

        Http::fake([
            '*/api/v2/email-validate*' => Http::response(['data' => ['confirm-link' => 42]]),
            'https://eca.test/email-validate*' => Http::response(['data' => ['other-org' => 7]]),
        ]);
        $this->registerWithAKnownSapeurEmail('confirme-multi@example.com');
        $user = User::where('email', 'confirme-multi@example.com')->first();
        $plainCode = $this->extractSentCode();

        $this->postJson('/api/v1/confirmer-email', ['email' => 'confirme-multi@example.com', 'code' => $plainCode])
            ->assertOk();

        $this->assertDatabaseHas('sapeurs', ['organisation_id' => $sisOrg->id, 'sapeur_id' => 42, 'user_id' => $user->id]);
        $this->assertDatabaseHas('sapeurs', ['organisation_id' => $ecaOrg->id, 'sapeur_id' => 7, 'user_id' => $user->id]);
    }

    public function testConfirmingEmailStillLinksASucceedingDomaineWhenAnotherFails(): void
    {
        $eca = Domaine::where('code', 'eca')->firstOrFail();
        $eca->update(['email_validate_url' => 'https://eca.test/email-validate']);
        $sisOrg = Organisation::factory()->create(['org_key' => 'confirm-link']);

        Http::fake([
            '*/api/v2/email-validate*' => Http::response(['data' => ['confirm-link' => 42]]),
            'https://eca.test/email-validate*' => Http::response(['error' => 'boom'], 500),
        ]);
        $this->mock(ExceptionHandler::class, fn($mock) => $mock->shouldReceive('report')->once());
        $this->registerWithAKnownSapeurEmail('confirme-partiel@example.com');
        $user = User::where('email', 'confirme-partiel@example.com')->first();
        $plainCode = $this->extractSentCode();

        $this->postJson('/api/v1/confirmer-email', ['email' => 'confirme-partiel@example.com', 'code' => $plainCode])
            ->assertOk();

        $this->assertDatabaseHas('sapeurs', ['organisation_id' => $sisOrg->id, 'sapeur_id' => 42, 'user_id' => $user->id]);
    }
}
