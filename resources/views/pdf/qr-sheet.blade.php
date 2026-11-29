<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>QR Codes — {{ $establishmentName }}</title>
    <style>
        /* A4 : 2 colonnes × 3 rangées par page. Police DejaVu Sans (accents) fournie par dompdf. */
        @page { margin: 12mm; }
        body { font-family: "DejaVu Sans", sans-serif; color: #1c1917; margin: 0; }
        table.grid { width: 100%; border-collapse: separate; border-spacing: 6mm; }
        td.card {
            width: 50%; height: 82mm; vertical-align: top; text-align: center;
            border: 0.6mm dashed #a8a29e; border-radius: 3mm; padding: 4mm;
        }
        .establishment { font-size: 11pt; font-weight: bold; }
        .area { font-size: 8.5pt; color: #57534e; margin-top: 1mm; }
        .table-name { font-size: 20pt; font-weight: bold; margin: 2mm 0; }
        .qr { width: 44mm; height: 44mm; }
        .hint { font-size: 8pt; margin-top: 1.5mm; }
        .url { font-size: 6pt; color: #57534e; word-wrap: break-word; margin-top: 1mm; }
        .test { color: #b91c1c; font-weight: bold; font-size: 10pt; letter-spacing: 1mm; }
        .page-break { page-break-after: always; }
    </style>
</head>
<body>
@foreach (array_chunk($cards, 6) as $pageIndex => $page)
    <table class="grid">
        @foreach (array_chunk($page, 2) as $row)
            <tr>
                @foreach ($row as $card)
                    <td class="card">
                        @if ($card['isTest'])<div class="test">QR DE TEST — NE PAS POSER EN SALLE</div>@endif
                        <div class="establishment">{{ $establishmentName }}</div>
                        <div class="area">{{ $card['area'] }}</div>
                        <div class="table-name">{{ $card['label'] }} {{ $card['name'] }}</div>
                        <img class="qr" src="data:image/png;base64,{{ $card['png'] }}" alt="QR Code {{ $card['label'] }} {{ $card['name'] }}">
                        <div class="hint">Scannez pour consulter le menu et commander</div>
                        <div class="url">{{ $card['url'] }}</div>
                    </td>
                @endforeach
                @if (count($row) === 1)<td></td>@endif
            </tr>
        @endforeach
    </table>
    @if (! $loop->last)<div class="page-break"></div>@endif
@endforeach
</body>
</html>
