<?php

declare(strict_types=1);

use App\Modules\IdentityAccess\Models\User;
use App\Support\Geo\Country;
use App\Support\Money\Currency;
use App\Support\Money\Money;
use Illuminate\Support\Facades\DB;

/*
| Pays et devises d'Afrique de l'Ouest — décision D2 du 30/11/2026 (docs/02).
*/

const WEST_AFRICA = ['BJ', 'BF', 'CV', 'CI', 'GM', 'GH', 'GN', 'GW', 'LR', 'ML', 'MR', 'NE', 'NG', 'SN', 'SL', 'TG'];

it('prend en charge les 16 pays d’Afrique de l’Ouest, chacun avec une devise et un fuseau valides', function (): void {
    expect(Country::codes())->toEqualCanonicalizing(WEST_AFRICA);

    $timezones = DateTimeZone::listIdentifiers(DateTimeZone::ALL);
    foreach (WEST_AFRICA as $code) {
        $country = Country::of($code);
        expect(Currency::isSupported($country->currency->code))->toBeTrue()
            ->and($timezones)->toContain($country->timezone)
            ->and($country->dialCode)->toMatch('/^\+2\d\d$/');
    }

    expect(Country::of('tg')->currency->code)->toBe('XOF')
        ->and(Country::of('TG')->timezone)->toBe('Africa/Lome')
        ->and(Country::isSupported('FR'))->toBeFalse()
        ->and(fn () => Country::of('XX'))->toThrow(InvalidArgumentException::class);
});

it('gère les nouvelles devises avec leurs décimales ISO 4217', function (string $code, string $decimal, int $minor): void {
    expect(Money::fromDecimal($decimal, $code)->amount)->toBe($minor)
        ->and(Currency::of($code)->minorUnits)->toBe(2);
})->with([
    ['CVE', '1250.50', 125050],
    ['GMD', '75.25', 7525],
    ['LRD', '300.00', 30000],
    ['MRU', '40.10', 4010],
    ['SLE', '22.99', 2299],
]);

it('garde l’interface alignée sur la liste du serveur (miroir resources/js/shared/countries.ts)', function (): void {
    $source = (string) file_get_contents(base_path('resources/js/shared/countries.ts'));
    preg_match_all("/\{ code: '([A-Z]{2})', currency: '([A-Z]{3})', timezone: '([^']+)', dial: '([^']+)' \}/", $source, $m, PREG_SET_ORDER);

    $front = [];
    foreach ($m as [, $code, $currency, $timezone, $dial]) {
        $front[$code] = [$currency, $timezone, $dial];
    }

    $back = [];
    foreach (Country::codes() as $code) {
        $country = Country::of($code);
        $back[$code] = [$country->currency->code, $country->timezone, $country->dialCode];
    }

    expect($front)->toEqual($back);

    // Les devises proposées par le formulaire sont exactement celles du serveur.
    $form = (string) file_get_contents(base_path('resources/js/pro/components/EstablishmentFields.vue'));
    preg_match('/const currencies = \[(.*?)\];/s', $form, $list);
    preg_match_all("/'([A-Z]{3})'/", $list[1] ?? '', $codes);
    expect($codes[1])->toEqualCanonicalizing(Currency::supportedCodes());
});

it('enregistre le pays de l’établissement, facultatif et contrôlé (D2)', function (): void {
    $user = User::factory()->create();
    $payload = ['name' => 'Chez Kodjo', 'type' => 'restaurant', 'timezone' => 'Africa/Lome', 'currency' => 'XOF', 'locale' => 'fr'];

    $created = $this->actingAs($user, 'sanctum')->postJson(api('/establishments'), [...$payload, 'country' => 'tg', 'phone' => '+228 90 12 34 56'])
        ->assertCreated()
        ->assertJsonPath('data.country', 'TG')
        ->assertJsonPath('data.currency', 'XOF')
        ->assertJsonPath('data.phone', '+22890123456')
        ->json('data');

    $this->actingAs($user, 'sanctum')->postJson(api('/establishments'), [...$payload, 'name' => 'Ailleurs', 'country' => 'FR'])
        ->assertUnprocessable()->assertJsonValidationErrors('country');
    $this->actingAs($user, 'sanctum')->postJson(api('/establishments'), [...$payload, 'name' => 'Sans pays'])
        ->assertCreated()->assertJsonPath('data.country', null);

    $this->actingAs($user, 'sanctum')->patchJson(api("/establishments/{$created['id']}"), ['country' => 'bj'])
        ->assertOk()->assertJsonPath('data.country', 'BJ');
    $this->actingAs($user, 'sanctum')->patchJson(api("/establishments/{$created['id']}"), ['country' => null])
        ->assertOk()->assertJsonPath('data.country', null);

    expect(DB::table('audit_logs')->where('action', 'establishment.updated')->latest('created_at')->value('before_snapshot'))->toContain('"country"');
});
