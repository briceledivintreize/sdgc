<?php

declare(strict_types=1);

namespace App\Modules\QrAccess\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Establishments\Contracts\EstablishmentDirectory;
use App\Modules\FloorManagement\Contracts\TableDirectory;
use App\Modules\FloorManagement\Data\TableData;
use App\Modules\IdentityAccess\Contracts\Permission;
use App\Modules\QrAccess\Actions\GenerateQrCode;
use App\Modules\QrAccess\Actions\MarkQrCodesPrinted;
use App\Modules\QrAccess\Actions\RevokeQrCode;
use App\Modules\QrAccess\Models\TableQrToken;
use App\Modules\QrAccess\Services\QrRenderer;
use App\Modules\QrAccess\States\QrKind;
use App\Support\Errors\BusinessRuleViolation;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Gestion des QR Codes de l'établissement courant (cahier §5.4 ; règles R32 à R38). */
final class QrCodeController extends Controller
{
    /** Le rendu est sans état : il peut être injecté dans le constructeur. */
    public function __construct(private readonly QrRenderer $renderer) {}

    /** QR actifs, avec leur adresse (prévisualiser et tester la destination, §5.4). */
    public function index(Request $request): JsonResponse
    {
        $this->authorizeQr($request);

        return new JsonResponse([
            'data' => TableQrToken::query()->where('status', 'active')->orderBy('generated_at')->get()
                ->map(fn (TableQrToken $qr): array => $this->present($qr))->values(),
        ]);
    }

    public function store(Request $request, string $establishment, string $table, GenerateQrCode $generate): JsonResponse
    {
        $actorId = $this->authorizeQr($request);
        $data = $request->validate(['kind' => ['sometimes', Rule::enum(QrKind::class)]]);

        if (! Str::isUuid($table)) {
            throw new NotFoundHttpException;
        }

        $qr = $generate($actorId, $table, QrKind::from($data['kind'] ?? QrKind::Production->value));

        return new JsonResponse(['data' => $this->present($qr)], 201);
    }

    public function destroy(Request $request, string $establishment, string $qrCode, RevokeQrCode $revoke): JsonResponse
    {
        $actorId = $this->authorizeQr($request);
        $revoke($actorId, $this->find($qrCode, activeOnly: false)->id);

        return new JsonResponse(null, 204);
    }

    /** Téléchargement individuel, en SVG (impression) ou PNG. */
    public function image(Request $request, string $establishment, string $qrCode, TableDirectory $tables): Response
    {
        $this->authorizeQr($request);
        $format = $request->validate(['format' => ['sometimes', Rule::in(['svg', 'png'])]])['format'] ?? 'svg';
        $qr = $this->find($qrCode, activeOnly: true);
        $url = $this->renderer->url($qr->plainToken());
        $table = $tables->find($qr->table_id);

        $filename = Str::slug('qr-'.($table->displayName ?? 'table').($qr->kind === QrKind::Test ? '-test' : '')).'.'.$format;

        return new Response(
            $format === 'png' ? $this->renderer->png($url) : $this->renderer->svg($url),
            200,
            [
                'Content-Type' => $format === 'png' ? 'image/png' : 'image/svg+xml',
                'Content-Disposition' => ($request->boolean('download') ? 'attachment' : 'inline').'; filename="'.$filename.'"',
                'Cache-Control' => 'no-store',
            ],
        );
    }

    public function markPrinted(Request $request, MarkQrCodesPrinted $mark): JsonResponse
    {
        $actorId = $this->authorizeQr($request);
        $data = $request->validate([
            'qr_code_ids' => ['required', 'array', 'min:1', 'max:500'],
            'qr_code_ids.*' => ['required', 'uuid', 'distinct'],
        ]);

        return new JsonResponse(['data' => ['marked' => $mark($actorId, $data['qr_code_ids'])]]);
    }

    /** Planche PDF imprimable, en lot (§5.4). Sans table_ids : toutes les tables ayant un QR actif du type demandé. */
    public function sheet(Request $request, TableDirectory $tables, EstablishmentDirectory $establishments): Response
    {
        $this->authorizeQr($request);
        $data = $request->validate([
            'kind' => ['sometimes', Rule::enum(QrKind::class)],
            'table_ids' => ['sometimes', 'array', 'max:500'],
            'table_ids.*' => ['uuid'],
        ]);
        $kind = QrKind::from($data['kind'] ?? QrKind::Production->value);

        $codes = TableQrToken::query()
            ->where('status', 'active')
            ->where('kind', $kind)
            ->when(isset($data['table_ids']), fn ($q) => $q->whereIn('table_id', $data['table_ids']))
            ->get();

        if ($codes->isEmpty()) {
            throw new BusinessRuleViolation('no_qr_codes', 'Aucun QR Code actif à imprimer pour cette sélection.', 422);
        }

        $establishment = $establishments->find($this->tenant()->requireEstablishmentId());

        $cards = $codes
            ->map(function (TableQrToken $qr) use ($tables): ?array {
                $table = $tables->find($qr->table_id);

                return $table === null ? null : ['qr' => $qr, 'table' => $table];
            })
            ->filter()
            ->sortBy(fn (array $c): string => $c['table']->areaName.'|'.$c['table']->displayName, SORT_NATURAL)
            ->map(fn (array $c): array => $this->card($c['qr'], $c['table']))
            ->values()
            ->all();

        $pdf = Pdf::loadView('pdf.qr-sheet', [
            'establishmentName' => $establishment->name ?? '',
            'cards' => $cards,
            'isTest' => $kind === QrKind::Test,
        ])->setPaper('a4');

        $filename = Str::slug('qr-'.($establishment->slug ?? 'etablissement').($kind === QrKind::Test ? '-test' : '')).'.pdf';

        return new Response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'no-store',
        ]);
    }

    /** @return array<string, mixed> */
    private function card(TableQrToken $qr, TableData $table): array
    {
        $url = $this->renderer->url($qr->plainToken());

        return [
            'area' => $table->areaName,
            'label' => $table->typeLabel,
            'name' => $table->displayName,
            'url' => $url,
            'png' => base64_encode($this->renderer->png($url, scale: 8)),
            'isTest' => $qr->kind === QrKind::Test,
        ];
    }

    /** @return array<string, mixed> */
    private function present(TableQrToken $qr): array
    {
        return [
            'id' => $qr->id,
            'table_id' => $qr->table_id,
            'kind' => $qr->kind->value,
            'version' => $qr->token_version,
            'status' => $qr->status,
            'url' => $qr->isActive() ? $this->renderer->url($qr->plainToken()) : null,
            'generated_at' => $qr->generated_at->toIso8601ZuluString(),
            'printed_at' => $qr->printed_at?->toIso8601ZuluString(),
        ];
    }

    private function find(string $id, bool $activeOnly): TableQrToken
    {
        // Le scope tenant rend introuvable un QR d'un autre établissement.
        $qr = Str::isUuid($id) ? TableQrToken::query()->find($id) : null;

        if ($qr === null) {
            throw new NotFoundHttpException;
        }

        if ($activeOnly && ! $qr->isActive()) {
            throw new BusinessRuleViolation('qr_code_revoked', 'Ce QR Code est révoqué : il ne peut plus être téléchargé.', 409);
        }

        return $qr;
    }

    private function authorizeQr(Request $request): string
    {
        $userId = (string) $request->user()?->getAuthIdentifier();
        $this->authorizer()->authorize($userId, Permission::QrManage, $this->tenant()->requireEstablishmentId());

        return $userId;
    }
}
