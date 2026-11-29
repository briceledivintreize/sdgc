<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Les tests PHP ne dépendent pas d'un build frontend.
        $this->withoutVite();

        // Les requêtes simulent l'application web (domaine « stateful » de Sanctum),
        // comme le fait un navigateur : session et cookie d'authentification.
        $this->withHeader('Referer', 'http://localhost');
    }

    /**
     * En production, chaque requête repart de services « scoped » neufs (contexte
     * tenant, permissions mémorisées). On reproduit cela entre deux requêtes d'un
     * même test pour ne jamais tester un état qui n'existe pas en réalité.
     *
     * {@inheritdoc}
     */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $this->app?->forgetScopedInstances();

        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
    }
}
