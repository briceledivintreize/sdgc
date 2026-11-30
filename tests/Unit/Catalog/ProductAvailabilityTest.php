<?php

declare(strict_types=1);

use App\Modules\Catalog\Services\ProductAvailability;

/*
| Disponibilité d'un produit — règles R49 à R51.
| 2026-12-04 est un vendredi (jour ISO 5).
*/

function at(string $datetime): DateTimeImmutable
{
    return new DateTimeImmutable($datetime, new DateTimeZone('Africa/Douala'));
}

it('donne la raison de l’indisponibilité, dans l’ordre', function (string $status, bool $categoriesActive, string $expected): void {
    expect(ProductAvailability::check($status, $categoriesActive, [], [], at('2026-12-04 12:00')))->toBe($expected);
})->with([
    ['available', true, ProductAvailability::AVAILABLE],
    ['hidden', true, ProductAvailability::NOT_PUBLISHED],
    ['sold_out', true, ProductAvailability::SOLD_OUT],
    ['available', false, ProductAvailability::CATEGORY_HIDDEN],
]);

it('est disponible à toute heure sans plage horaire (R50)', function (): void {
    expect(ProductAvailability::withinWindows([], at('2026-12-04 03:00')))->toBeTrue();
});

it('respecte une plage dans la journée, borne de fin exclue', function (string $time, bool $expected): void {
    $lunch = [['weekday' => 5, 'starts_at' => '11:30', 'ends_at' => '15:00']];

    expect(ProductAvailability::withinWindows($lunch, at("2026-12-04 {$time}")))->toBe($expected);
})->with([
    ['11:29', false],
    ['11:30', true],
    ['14:59', true],
    ['15:00', false],
]);

it('ne s’applique qu’au jour indiqué', function (): void {
    $fridayLunch = [['weekday' => 5, 'starts_at' => '11:30', 'ends_at' => '15:00']];

    // Samedi 5 décembre à midi.
    expect(ProductAvailability::withinWindows($fridayLunch, at('2026-12-05 12:00')))->toBeFalse();
});

it('gère une plage qui franchit minuit et appartient au jour de début (lounge du vendredi 22:00 à 04:00)', function (string $datetime, bool $expected): void {
    $fridayNight = [['weekday' => 5, 'starts_at' => '22:00', 'ends_at' => '04:00']];

    expect(ProductAvailability::withinWindows($fridayNight, at($datetime)))->toBe($expected);
})->with([
    'vendredi 21:59' => ['2026-12-04 21:59', false],
    'vendredi 22:00' => ['2026-12-04 22:00', true],
    'samedi 02:30' => ['2026-12-05 02:30', true],
    'samedi 04:00' => ['2026-12-05 04:00', false],
    'vendredi 02:30 (nuit de jeudi)' => ['2026-12-04 02:30', false],
]);

it('franchit correctement la fin de semaine (dimanche → lundi)', function (): void {
    $sundayNight = [['weekday' => 7, 'starts_at' => '23:00', 'ends_at' => '02:00']];

    // Lundi 7 décembre à 01:00.
    expect(ProductAvailability::withinWindows($sundayNight, at('2026-12-07 01:00')))->toBeTrue();
});

it('accepte plusieurs plages', function (): void {
    $windows = [
        ['weekday' => 5, 'starts_at' => '11:30', 'ends_at' => '15:00'],
        ['weekday' => 5, 'starts_at' => '19:00', 'ends_at' => '23:00'],
    ];

    expect(ProductAvailability::withinWindows($windows, at('2026-12-04 20:00')))->toBeTrue()
        ->and(ProductAvailability::withinWindows($windows, at('2026-12-04 17:00')))->toBeFalse();
});

it('réserve un produit aux zones autorisées (R51)', function (): void {
    $now = at('2026-12-04 12:00');

    expect(ProductAvailability::check('available', true, [], ['vip'], $now, 'vip'))->toBe(ProductAvailability::AVAILABLE)
        ->and(ProductAvailability::check('available', true, [], ['vip'], $now, 'terrasse'))->toBe(ProductAvailability::AREA_NOT_ALLOWED)
        ->and(ProductAvailability::check('available', true, [], [], $now, 'terrasse'))->toBe(ProductAvailability::AVAILABLE);
});
