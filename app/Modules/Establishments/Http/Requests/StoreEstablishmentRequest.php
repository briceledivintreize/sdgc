<?php

declare(strict_types=1);

namespace App\Modules\Establishments\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class StoreEstablishmentRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            ...EstablishmentRules::fields(creating: true),
            'organization_id' => ['sometimes', 'nullable', 'uuid'],
            'organization_name' => ['sometimes', 'nullable', 'string', 'min:2', 'max:160'],
        ];
    }

    /** @return array<string, mixed> */
    public function normalized(): array
    {
        return EstablishmentRules::normalize($this->validated());
    }
}
