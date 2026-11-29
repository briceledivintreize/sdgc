<?php

declare(strict_types=1);

use App\Support\Errors\BusinessRuleViolation;
use Illuminate\Support\Facades\Route;

/*
| Toute erreur de l'API est rendue au format RFC 9457 (cahier §15.1 :
| « réponses d'erreur cohérentes »).
*/

beforeEach(function (): void {
    Route::prefix('api/v1/_test')->middleware('api')->group(function (): void {
        Route::post('validation', fn () => request()->validate(['name' => ['required', 'string']]));
        Route::get('business', fn () => throw new BusinessRuleViolation(
            'product_unavailable', 'Le produit n’est plus disponible.', 422, ['product_ids' => ['abc']],
        ));
        Route::get('crash', fn () => throw new RuntimeException('détail interne secret'));
        Route::get('forbidden', fn () => abort(403));
    });
});

it('rend une erreur de validation en 422 problem+json avec le détail des champs', function (): void {
    $this->postJson('/api/v1/_test/validation', [])
        ->assertStatus(422)
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJson([
            'type' => 'urn:sgdc:problem:validation_failed',
            'status' => 422,
            'code' => 'validation_failed',
        ])
        ->assertJsonStructure(['title', 'detail', 'errors' => ['name']]);
});

it('rend une violation de règle métier avec son code stable et son contexte', function (): void {
    $this->getJson('/api/v1/_test/business')
        ->assertStatus(422)
        ->assertJson([
            'code' => 'product_unavailable',
            'detail' => 'Le produit n’est plus disponible.',
            'context' => ['product_ids' => ['abc']],
        ]);
});

it('ne divulgue pas le détail d’une erreur interne hors mode debug', function (): void {
    config(['app.debug' => false]);

    $response = $this->getJson('/api/v1/_test/crash')
        ->assertStatus(500)
        ->assertJson(['code' => 'server_error']);

    expect($response->getContent())->not->toContain('détail interne secret')
        ->and($response->json())->not->toHaveKey('debug');
});

it('rend 404 pour une route d’API inconnue', function (): void {
    $this->getJson('/api/v1/n-existe-pas')
        ->assertStatus(404)
        ->assertJson(['code' => 'not_found']);
});

it('rend 403 en problem+json', function (): void {
    $this->getJson('/api/v1/_test/forbidden')
        ->assertStatus(403)
        ->assertJson(['code' => 'forbidden']);
});
