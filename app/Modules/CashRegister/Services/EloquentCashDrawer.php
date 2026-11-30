<?php

declare(strict_types=1);

namespace App\Modules\CashRegister\Services;

use App\Modules\CashRegister\Contracts\CashDrawer;
use App\Modules\CashRegister\Contracts\CashReports;
use App\Modules\CashRegister\Models\CashMovement;
use App\Modules\CashRegister\Models\CashSession;
use DateTimeInterface;

final class EloquentCashDrawer implements CashDrawer, CashReports
{
    public function lockOpenSessionId(): ?string
    {
        $id = CashSession::query()->where('status', 'open')->lockForUpdate()->value('id');

        return is_string($id) ? $id : null;
    }

    public function record(string $sessionId, string $type, int $amount, string $referenceType, string $referenceId, string $userId, ?string $reason = null): void
    {
        $session = CashSession::query()->findOrFail($sessionId);

        CashMovement::query()->create([
            'establishment_id' => $session->establishment_id,
            'cash_session_id' => $session->id,
            'type' => $type,
            'direction' => CashMovement::DIRECTIONS[$type],
            'amount' => $amount,
            'reason' => $reason,
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'created_by' => $userId,
            'created_at' => now(),
        ]);
    }

    public function closedBetween(DateTimeInterface $from, DateTimeInterface $to): array
    {
        return array_values(CashSession::query()->where('status', 'closed')
            ->where('closed_at', '>=', $from)->where('closed_at', '<', $to)->orderBy('closed_at')->get()
            ->map(fn (CashSession $s): array => [
                'id' => $s->id,
                'closed_at' => $s->closed_at?->toIso8601String() ?? '',
                'expected' => (int) $s->expected_amount,
                'counted' => (int) $s->closing_amount,
                'discrepancy' => (int) $s->discrepancy,
                'note' => $s->closing_note,
            ])->all());
    }

    public function isOpen(): bool
    {
        return CashSession::query()->where('status', 'open')->exists();
    }
}
