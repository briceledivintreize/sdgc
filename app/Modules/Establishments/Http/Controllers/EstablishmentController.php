<?php

declare(strict_types=1);

namespace App\Modules\Establishments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Establishments\Actions\CreateEstablishment;
use App\Modules\Establishments\Actions\UpdateEstablishment;
use App\Modules\Establishments\Http\Requests\StoreEstablishmentRequest;
use App\Modules\Establishments\Http\Requests\UpdateEstablishmentRequest;
use App\Modules\Establishments\Http\Resources\EstablishmentResource;
use App\Modules\Establishments\Models\Establishment;
use App\Modules\IdentityAccess\Contracts\Authorizer;
use App\Modules\IdentityAccess\Contracts\Permission;
use App\Modules\Tenancy\Contracts\Organizations;
use App\Support\Collections\Ids;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class EstablishmentController extends Controller
{
    public function __construct(private readonly Authorizer $authorizer) {}

    /** Établissements accessibles à l'utilisateur connecté. */
    public function index(Request $request, Organizations $organizations): JsonResponse
    {
        $userId = (string) $request->user()?->getAuthIdentifier();
        $ids = $this->authorizer->accessibleEstablishmentIds($userId);

        $establishments = Establishment::query()->whereIn('id', $ids)->orderBy('name')->get();
        $orgs = $organizations->findMany(Ids::of($establishments->pluck('organization_id')));

        return new JsonResponse([
            'data' => $establishments->map(fn (Establishment $e): array => [
                'id' => $e->id,
                'name' => $e->name,
                'slug' => $e->slug,
                'type' => $e->type->value,
                'status' => $e->status,
                'organization' => [
                    'id' => $e->organization_id,
                    'name' => ($orgs[$e->organization_id] ?? null)?->name,
                ],
            ])->values(),
            'can_create_in_organizations' => $this->authorizer->organizationsWhere($userId, Permission::EstablishmentsCreate),
        ]);
    }

    public function store(StoreEstablishmentRequest $request, CreateEstablishment $create): JsonResponse
    {
        $userId = (string) $request->user()?->getAuthIdentifier();
        $establishment = $create($userId, $request->normalized());

        $this->authorizer->flush();

        return (new EstablishmentResource($establishment))
            ->withPermissions($this->authorizer->permissionsIn($userId, $establishment->id))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Request $request, TenantContext $context): EstablishmentResource
    {
        $userId = (string) $request->user()?->getAuthIdentifier();
        $this->authorizer->authorize($userId, Permission::EstablishmentView, $context->requireEstablishmentId());

        $establishment = Establishment::query()->findOrFail($context->requireEstablishmentId());

        return (new EstablishmentResource($establishment))
            ->withPermissions($this->authorizer->permissionsIn($userId, $establishment->id));
    }

    public function update(UpdateEstablishmentRequest $request, TenantContext $context, UpdateEstablishment $update): EstablishmentResource
    {
        $userId = (string) $request->user()?->getAuthIdentifier();
        $this->authorizer->authorize($userId, Permission::EstablishmentUpdate, $context->requireEstablishmentId());

        $establishment = $update(
            $userId,
            Establishment::query()->findOrFail($context->requireEstablishmentId()),
            $request->normalized(),
        );

        return (new EstablishmentResource($establishment))
            ->withPermissions($this->authorizer->permissionsIn($userId, $establishment->id));
    }
}
