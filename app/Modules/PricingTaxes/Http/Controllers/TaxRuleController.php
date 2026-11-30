<?php

declare(strict_types=1);

namespace App\Modules\PricingTaxes\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\IdentityAccess\Contracts\Permission;
use App\Modules\PricingTaxes\Actions\DeleteTaxRule;
use App\Modules\PricingTaxes\Actions\SaveTaxRule;
use App\Modules\PricingTaxes\Models\TaxRule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Règles de taxe de l'établissement (R58 à R61). */
final class TaxRuleController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorizeFor($request, Permission::CatalogView);

        return new JsonResponse([
            'data' => TaxRule::query()->orderByDesc('is_default')->orderBy('name')->get()
                ->map(fn (TaxRule $r): array => self::present($r))->values(),
        ]);
    }

    public function store(Request $request, SaveTaxRule $save): JsonResponse
    {
        $actorId = $this->authorizeFor($request, Permission::TaxesManage);

        return new JsonResponse(['data' => self::present($save($actorId, null, self::validated($request, creating: true)))], 201);
    }

    public function update(Request $request, string $establishment, string $taxRule, SaveTaxRule $save): JsonResponse
    {
        $actorId = $this->authorizeFor($request, Permission::TaxesManage);

        return new JsonResponse(['data' => self::present($save($actorId, $this->find($taxRule), self::validated($request, creating: false)))]);
    }

    public function destroy(Request $request, string $establishment, string $taxRule, DeleteTaxRule $delete): JsonResponse
    {
        $actorId = $this->authorizeFor($request, Permission::TaxesManage);
        $delete($actorId, $this->find($taxRule));

        return new JsonResponse(null, 204);
    }

    /** @return array{name?: string, rate_basis_points?: int, is_default?: bool, status?: string} */
    private static function validated(Request $request, bool $creating): array
    {
        $required = $creating ? 'required' : 'sometimes';
        $data = $request->validate([
            'name' => [$required, 'string', 'min:1', 'max:80'],
            // Taux en pourcentage décimal, deux décimales au plus : « 19.25 ».
            'rate' => [$required, 'string', 'regex:/^\d{1,3}([.,]\d{1,2})?$/'],
            'is_default' => ['sometimes', 'boolean:strict'],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
        ]);

        if (isset($data['rate'])) {
            [$units, $decimals] = array_pad(explode('.', str_replace(',', '.', $data['rate'])), 2, '0');
            $basisPoints = (int) $units * 100 + (int) str_pad($decimals, 2, '0');

            if ($basisPoints > 10_000) {
                throw ValidationException::withMessages(['rate' => 'Le taux ne peut pas dépasser 100 %.']);
            }

            $data['rate_basis_points'] = $basisPoints;
            unset($data['rate']);
        }

        /** @var array{name?: string, rate_basis_points?: int, is_default?: bool, status?: string} */
        return $data;
    }

    /** @return array<string, mixed> */
    private static function present(TaxRule $rule): array
    {
        return [
            'id' => $rule->id,
            'name' => $rule->name,
            'rate' => $rule->ratePercent(),
            'rate_basis_points' => $rule->rate_basis_points,
            'is_default' => $rule->is_default,
            'status' => $rule->status,
        ];
    }

    private function find(string $id): TaxRule
    {
        return (Str::isUuid($id) ? TaxRule::query()->find($id) : null) ?? throw new NotFoundHttpException;
    }

    private function authorizeFor(Request $request, Permission $permission): string
    {
        $userId = (string) $request->user()?->getAuthIdentifier();
        $this->authorizer()->authorize($userId, $permission, $this->tenant()->requireEstablishmentId());

        return $userId;
    }
}
