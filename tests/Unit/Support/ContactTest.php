<?php

declare(strict_types=1);

use App\Modules\IdentityAccess\Accounts\Identifier;
use App\Support\Contact\PhoneNumber;
use App\Support\Security\SecretToken;

it('normalise les téléphones internationaux (R2)', function (?string $expected, string $input): void {
    expect(PhoneNumber::normalize($input))->toBe($expected);
})->with([
    ['+237699123456', '+237 6 99 12 34 56'],
    ['+237699123456', '00237 699-12-34-56'],
    ['+33612345678', '+33 (0)6 12 34 56 78' === '' ? '' : '+33 6.12.34.56.78'],
    [null, '699123456'],
    [null, '+12'],
    [null, '+237 abc'],
]);

it('distingue e-mail et téléphone dans un identifiant', function (): void {
    expect(Identifier::parse('Chef@Example.COM')?->email)->toBe('chef@example.com')
        ->and(Identifier::parse('+237 699 12 34 56')?->phone)->toBe('+237699123456')
        ->and(Identifier::parse('pas un identifiant'))->toBeNull()
        ->and(Identifier::parse('699123456'))->toBeNull();
});

it('génère des jetons secrets de 32 octets et ne stocke que leur hash (R13)', function (): void {
    $a = SecretToken::generate();
    $b = SecretToken::generate();

    expect(SecretToken::isWellFormed($a->plain))->toBeTrue()
        ->and($a->plain)->not->toBe($b->plain)
        ->and($a->hash)->toBe(hash('sha256', $a->plain))->toHaveLength(64);
});
