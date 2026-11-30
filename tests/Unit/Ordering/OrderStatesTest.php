<?php

declare(strict_types=1);

use App\Modules\Ordering\Services\BusinessDay;
use App\Modules\Ordering\States\OrderItemStatus as Item;
use App\Modules\Ordering\States\OrderStatus as S;
use App\Modules\Ordering\States\OrderStatusDeriver;
use App\Modules\Ordering\States\TicketStatus as T;

/*
| États d'une commande — cahier §7.1, §7.2 ; règles R76, R80.
*/

it('autorise exactement les transitions de R80, complétées en Phase 5 (R88, R89, R95)', function (): void {
    $expected = [
        'submitted' => ['accepted', 'rejected'],
        'accepted' => ['in_preparation', 'partially_ready', 'ready', 'on_hold', 'cancelled'],
        'in_preparation' => ['partially_ready', 'ready', 'on_hold', 'cancelled'],
        'partially_ready' => ['ready', 'partially_delivered', 'cancelled'],
        'ready' => ['out_for_delivery', 'partially_delivered', 'delivered', 'cancelled'],
        'out_for_delivery' => ['partially_delivered', 'delivered'],
        'partially_delivered' => ['delivered'],
        'on_hold' => ['accepted', 'in_preparation', 'cancelled'],
        'delivered' => ['closed'],
        'rejected' => [],
        'cancelled' => [],
        'closed' => [],
    ];

    foreach (S::cases() as $from) {
        $allowed = array_map(fn (S $s): string => $s->value, $from->allowedTransitions());
        expect($allowed)->toBe($expected[$from->value], "depuis {$from->value}");

        foreach (S::cases() as $to) {
            expect($from->canTransitionTo($to))->toBe(in_array($to->value, $expected[$from->value], true));
        }
    }
});

it('identifie les statuts finaux et ceux qui exigent un motif', function (): void {
    expect(array_map(fn (S $s): string => $s->value, array_values(array_filter(S::cases(), fn (S $s): bool => $s->isFinal()))))
        ->toBe(['rejected', 'cancelled', 'closed'])
        ->and(S::requiresReason(S::Rejected))->toBeTrue()
        ->and(S::requiresReason(S::Cancelled))->toBeTrue()
        ->and(S::requiresReason(S::OnHold))->toBeTrue()
        ->and(S::requiresReason(S::Accepted))->toBeFalse();
});

it('interdit de revenir en arrière sur une ligne', function (): void {
    expect(Item::Ready->canTransitionTo(Item::InPreparation))->toBeFalse()
        ->and(Item::Delivered->allowedTransitions())->toBe([])
        ->and(Item::Pending->canTransitionTo(Item::InPreparation))->toBeTrue();
});

it('déduit le statut global des lignes, en ignorant les lignes annulées (§7.2)', function (array $items, ?S $expected): void {
    expect(OrderStatusDeriver::derive($items))->toBe($expected);
})->with([
    'aucune ligne active' => [[Item::Cancelled], null],
    'tout en attente' => [[Item::Pending, Item::Pending], null],
    'une en préparation' => [[Item::Pending, Item::InPreparation], S::InPreparation],
    'une prête' => [[Item::Ready, Item::InPreparation], S::PartiallyReady],
    'toutes prêtes' => [[Item::Ready, Item::Ready, Item::Cancelled], S::Ready],
    'une servie' => [[Item::Delivered, Item::Ready], S::PartiallyDelivered],
    'toutes servies' => [[Item::Delivered, Item::Cancelled, Item::Delivered], S::Delivered],
]);

it('rattache une commande de nuit à la journée de la veille avant la bascule (R76)', function (string $at, string $cutoff, string $expected): void {
    expect(BusinessDay::dateFor(new DateTimeImmutable($at), $cutoff))->toBe($expected);
})->with([
    ['2026-03-11 02:00', '05:00', '2026-03-10'],
    ['2026-03-11 04:59', '05:00', '2026-03-10'],
    ['2026-03-11 05:00', '05:00', '2026-03-11'],
    ['2026-03-11 23:59', '05:00', '2026-03-11'],
    ['2026-03-01 00:30', '05:00', '2026-02-28'],
    ['2026-03-11 00:00', '00:00', '2026-03-11'],
]);

it('déduit le statut d’un ticket de ses lignes (R93)', function (array $items, T $expected): void {
    expect(T::fromItems($items))->toBe($expected);
})->with([
    'tout en attente' => [[Item::Pending, Item::Pending], T::Pending],
    'une commencée' => [[Item::Pending, Item::InPreparation], T::InPreparation],
    'une prête sur deux' => [[Item::Ready, Item::Pending], T::InPreparation],
    'toutes prêtes' => [[Item::Ready, Item::Ready, Item::Cancelled], T::Ready],
    'plus aucune ligne active' => [[Item::Cancelled, Item::Cancelled], T::Cancelled],
]);
