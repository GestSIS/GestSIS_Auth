<?php

namespace Tests\Feature;

use App\Auth\TokenTools;
use App\Models\User;
use Tests\TestCase;

/**
 * Le front rafraîchit le jeton sur tout 401 : un refus de permission avec un
 * jeton valide doit donc répondre 403 (ou 400 sans SIS), jamais 401.
 */
class JwtTokenValidatorRoleStatusTest extends TestCase
{
    public function testInvalidTokenIsUnauthorized(): void
    {
        $this->withHeaders(['Sis-Key' => 'hs', 'Authorization' => 'Bearer invalide'])
            ->getJson('/api/v1/users')
            ->assertStatus(401);
    }

    public function testMissingSisKeyIsBadRequest(): void
    {
        $token = TokenTools::createAccessToken(User::factory()->create(), ['hs' => ['utilisateur.lecture']], [], []);

        $this->withHeaders(['Authorization' => "Bearer $token"])
            ->getJson('/api/v1/users')
            ->assertStatus(400)
            ->assertJsonPath('message', 'Sis non sélectionné');
    }

    public function testNoRightsOnSisIsForbidden(): void
    {
        $token = TokenTools::createAccessToken(User::factory()->create(), ['autre' => ['utilisateur.lecture']], [], []);

        $this->withHeaders(['Sis-Key' => 'hs', 'Authorization' => "Bearer $token"])
            ->getJson('/api/v1/users')
            ->assertStatus(403)
            ->assertJsonPath('message', 'Aucun droit pour ce sis');
    }

    public function testMissingRoleIsForbidden(): void
    {
        $token = TokenTools::createAccessToken(User::factory()->create(), ['hs' => ['cours.lecture']], [], []);

        $this->withHeaders(['Sis-Key' => 'hs', 'Authorization' => "Bearer $token"])
            ->getJson('/api/v1/users')
            ->assertStatus(403);
    }
}
