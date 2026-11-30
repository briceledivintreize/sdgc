<?php

declare(strict_types=1);

namespace App\Modules\Ordering\Services;

use App\Modules\Catalog\Contracts\CatalogReader;
use App\Modules\Catalog\Data\OrderableOption;
use App\Modules\Catalog\Data\OrderableProduct;
use App\Modules\PricingTaxes\Contracts\TaxCalculator;
use App\Modules\PricingTaxes\Contracts\TaxRules;
use App\Support\Money\Money;
use DateTimeImmutable;

/**
 * Validation et chiffrage des lignes, côté serveur uniquement (R72 à R74).
 * Les prix éventuellement envoyés par le navigateur ne sont jamais lus.
 */
final readonly class OrderLineBuilder
{
    public const DEFAULT_MAX_QUANTITY = 99;

    public const NOTE_MAX_LENGTH = 200;

    /** Raisons d'indisponibilité (code items_unavailable, scénario 6). */
    public const AVAILABILITY_REASONS = [
        'product_not_found', 'not_published', 'sold_out', 'category_hidden', 'outside_hours',
        'area_not_allowed', 'option_unavailable', 'not_routable',
    ];

    public function __construct(
        private CatalogReader $catalog,
        private TaxRules $taxRules,
        private TaxCalculator $taxes,
    ) {}

    /**
     * @param  list<array{product_id: string, quantity: int, option_ids: list<string>, note: string|null}>  $items
     * @return array{lines: list<array<string, mixed>>, violations: list<array{index: int, product_id: string, reason: string, group?: string}>}
     */
    public function build(array $items, DateTimeImmutable $at, ?string $areaId, bool $allowNotes, bool $pricesIncludeTax): array
    {
        $products = $this->catalog->orderable(array_map(fn (array $i): string => $i['product_id'], $items));
        $lines = [];
        $violations = [];

        foreach ($items as $index => $item) {
            $product = $products[$item['product_id']] ?? null;
            $fail = function (string $reason, ?string $group = null) use (&$violations, $index, $item): void {
                $violation = ['index' => $index, 'product_id' => $item['product_id'], 'reason' => $reason];

                if ($group !== null) {
                    $violation['group'] = $group;
                }

                $violations[] = $violation;
            };

            if ($product === null) {
                $fail('product_not_found');

                continue;
            }

            $reason = $this->catalog->unavailableReason($product, $at, $areaId);

            if ($reason !== null) {
                $fail($reason);

                continue;
            }

            if ($product->stationId === null) {
                $fail('not_routable');

                continue;
            }

            if ($item['quantity'] > ($product->maxQuantity ?? self::DEFAULT_MAX_QUANTITY)) {
                $fail('quantity_exceeded');

                continue;
            }

            if ($item['note'] !== null && ! $allowNotes) {
                $fail('note_not_allowed');

                continue;
            }

            [$options, $optionError] = self::selectOptions($product, $item['option_ids']);

            if ($optionError !== null) {
                $fail($optionError['reason'], $optionError['group'] ?? null);

                continue;
            }

            $unit = Money::of($product->basePrice, $product->currency);

            foreach ($options as $selected) {
                $unit = $unit->add(Money::of($selected['option']->priceDelta, $product->currency));
            }

            $lineTotal = $unit->multiply($item['quantity']);
            $rate = $this->taxRules->rateFor($product->taxRuleId);

            $lines[] = [
                'product_id' => $product->id,
                'product_name_snapshot' => $product->name,
                'quantity' => $item['quantity'],
                'unit_price_snapshot' => $unit->amount,
                'options_snapshot' => array_map(fn (array $s): array => [
                    'group' => $s['group'],
                    'option_id' => $s['option']->id,
                    'name' => $s['option']->name,
                    'price_delta' => $s['option']->priceDelta,
                ], $options),
                'note' => $item['note'],
                'line_total' => $lineTotal->amount,
                'tax_rate_basis_points' => $rate,
                'line_tax' => $this->taxes->taxFor($lineTotal, $rate, $pricesIncludeTax)->amount,
                'preparation_station_id' => $product->stationId,
                'currency' => $product->currency,
            ];
        }

        return ['lines' => $lines, 'violations' => $violations];
    }

    /**
     * R72 : options du produit, disponibles, sans doublon, bornes de chaque groupe respectées.
     *
     * @param  list<string>  $optionIds
     * @return array{0: list<array{group: array<string, string>, option: OrderableOption}>, 1: array{reason: string, group?: string}|null}
     */
    private static function selectOptions(OrderableProduct $product, array $optionIds): array
    {
        if (count($optionIds) !== count(array_unique($optionIds))) {
            return [[], ['reason' => 'option_duplicate']];
        }

        $remaining = array_flip($optionIds);
        $selected = [];

        foreach ($product->optionGroups as $group) {
            $chosen = array_values(array_filter($group->options, fn (OrderableOption $o): bool => isset($remaining[$o->id])));

            foreach ($chosen as $option) {
                unset($remaining[$option->id]);

                if (! $option->available) {
                    return [[], ['reason' => 'option_unavailable', 'group' => $group->id]];
                }

                $selected[] = ['group' => $group->name, 'option' => $option];
            }

            $min = $group->isRequired ? max(1, $group->minSelections) : $group->minSelections;

            if (count($chosen) < $min) {
                return [[], ['reason' => 'option_group_min', 'group' => $group->id]];
            }

            if (count($chosen) > $group->maxSelections) {
                return [[], ['reason' => 'option_group_max', 'group' => $group->id]];
            }
        }

        // Option inconnue ou d'un autre produit.
        if ($remaining !== []) {
            return [[], ['reason' => 'option_invalid']];
        }

        return [$selected, null];
    }
}
