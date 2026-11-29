<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Configuration Pest
|--------------------------------------------------------------------------
| Les tests Feature tournent sur PostgreSQL (base sgdc_testing) : contraintes,
| JSONB, verrous et ON CONFLICT doivent être testés sur le vrai moteur
| (docs/01-architecture.md §15).
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

pest()->extend(TestCase::class)->in('Unit');
