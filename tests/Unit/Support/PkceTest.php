<?php

namespace Tests\Unit\Support;

use App\Support\Pkce;
use PHPUnit\Framework\TestCase;

class PkceTest extends TestCase
{
    // Exemple de l'annexe B de la RFC 7636
    public function test_the_challenge_is_the_base64url_sha256_of_the_verifier(): void
    {
        $this->assertSame(
            'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM',
            Pkce::challenge('dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk'),
        );
    }

    public function test_the_challenge_has_no_padding_and_stays_in_the_url_alphabet(): void
    {
        foreach (['a', 'un vérificateur', str_repeat('z', 128),] as $verifier) {
            $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/', Pkce::challenge($verifier));
        }
    }
}
