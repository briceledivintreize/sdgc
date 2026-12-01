<?php

declare(strict_types=1);

namespace App\Modules\Establishments\Http\Requests;

use App\Modules\IdentityAccess\Contracts\Authorizer;
use App\Modules\IdentityAccess\Contracts\Permission;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;

final class UpdateEstablishmentRequest extends FormRequest
{
    /** docs/17 : la permission est vérifiée AVANT la validation (403 plutôt que 422). */
    public function authorize(): bool
    {
        return app(Authorizer::class)->can(
            (string) $this->user()?->getAuthIdentifier(),
            Permission::EstablishmentUpdate,
            app(TenantContext::class)->requireEstablishmentId(),
        );
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return EstablishmentRules::fields(creating: false);
    }

    /** @return array<string, mixed> */
    public function normalized(): array
    {
        return EstablishmentRules::normalize($this->validated());
    }
}
