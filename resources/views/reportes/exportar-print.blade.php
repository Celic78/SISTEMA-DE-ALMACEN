<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $titulo }} · SIRE-M</title>
    <style>
        body{font:12px Arial,sans-serif;color:#102c36;margin:24px}
        h1{font-size:20px;margin-bottom:6px}p{margin:4px 0 16px;color:#435b64}
        .actions{margin:14px 0}.actions button{padding:9px 14px;border:0;border-radius:6px;background:#123f50;color:#fff;cursor:pointer}
        table{width:100%;border-collapse:collapse}th,td{text-align:left;vertical-align:top;padding:7px;border:1px solid #cbd8dc;overflow-wrap:anywhere}th{background:#e8f0f1}
        @media print{body{margin:8mm}.actions{display:none}thead{display:table-header-group}tr{break-inside:avoid}}
    </style>
</head>
<body>
    <h1>SIRE-M · {{ $titulo }}</h1>
    <p>Generado por {{ $generadoPor }} · {{ now()->setTimezone('America/Mexico_City')->format('d/m/Y H:i') }} · {{ count($filas) }} registros</p>
    <div class="actions"><button type="button" onclick="window.print()">Imprimir o guardar como PDF</button></div>
    <table>
        <thead><tr>@foreach ($encabezados as $encabezado)<th>{{ $encabezado }}</th>@endforeach</tr></thead>
        <tbody>
            @forelse ($filas as $fila)
                <tr>@foreach ($fila as $valor)<td>{{ $valor ?? '—' }}</td>@endforeach</tr>
            @empty
                <tr><td colspan="{{ count($encabezados) }}">No hay registros en el periodo solicitado.</td></tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
