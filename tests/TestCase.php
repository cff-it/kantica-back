<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    // Aucun appel réseau réel pendant les tests (KAN-109 : l'AELF ; avant lui, Google Drive pour les photos) : une requête que
    // le test n'a pas simulée (`Http::fake`) échoue au lieu de partir
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }
}
