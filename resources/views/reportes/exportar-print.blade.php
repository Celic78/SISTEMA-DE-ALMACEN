<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $titulo }} · SIRE-M</title>
    <style>
        :root {
            color-scheme: light;
            --ink: #283236;
            --muted: #5d696d;
            --teal: #477c7b;
            --sage: #a9bdb0;
            --line: #d8e1dc;
            --zebra: #f5f8f6;
        }

        * { box-sizing: border-box; }
        body {
            margin: 0 auto;
            max-width: 1480px;
            padding: 28px;
            background: #f1f4f2;
            color: var(--ink);
            font: 13px/1.45 Arial, "Helvetica Neue", sans-serif;
        }
        .sheet {
            padding: 28px;
            background: #fff;
            border: 1px solid var(--line);
        }
        .masthead {
            display: flex;
            align-items: center;
            gap: 12px;
            padding-bottom: 14px;
            border-bottom: 2px solid var(--sage);
        }
        .brand-mark {
            display: grid;
            width: 38px;
            height: 38px;
            place-items: center;
            border: 1px solid var(--sage);
            border-radius: 50%;
            color: var(--teal);
            font-size: 12px;
            font-weight: 700;
            letter-spacing: .04em;
        }
        .brand-name { margin: 0; color: var(--teal); font-size: 15px; letter-spacing: .06em; }
        .brand-caption { margin: 1px 0 0; color: var(--muted); font-size: 11px; }
        h1 { margin: 22px 0 5px; font-size: 21px; line-height: 1.25; }
        .report-caption { margin: 0 0 16px; color: var(--muted); }
        .summary {
            display: flex;
            flex-wrap: wrap;
            gap: 8px 24px;
            margin: 0 0 20px;
            padding: 10px 12px;
            border: 1px solid var(--line);
            border-left: 3px solid var(--sage);
            color: var(--muted);
        }
        .summary strong { color: var(--ink); font-weight: 600; }
        .generated-at, .folio { font-family: Consolas, "Courier New", monospace; font-variant-numeric: tabular-nums; }
        .actions { display: flex; justify-content: flex-end; margin: 0 0 14px; }
        .actions button {
            padding: 9px 14px;
            border: 1px solid var(--teal);
            border-radius: 5px;
            background: #fff;
            color: var(--teal);
            font: inherit;
            font-weight: 600;
            cursor: pointer;
        }
        .registro { break-inside: avoid; margin: 0 0 10px; border: 1px solid #bacfc8; }
        .registro h2 { margin: 0; padding: 5px 9px; background: #edf3ef; color: var(--teal); font-size: 11pt; }
        .registro dl { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); margin: 0; }
        .registro dl div { padding: 4px 9px; border-top: 1px solid #d6e2dc; }
        .registro dt { font-weight: bold; color: #354648; }
        .registro dd { margin: 2px 0 0; overflow-wrap: break-word; }
        .registro .descripcion { grid-column: 1 / -1; }
        @media screen and (max-width: 760px) { .registro dl { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        .table-wrap { width: 100%; overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; table-layout: auto; }
        thead { display: table-header-group; }
        tr { break-inside: avoid; page-break-inside: avoid; }
        th, td {
            padding: 7px 8px;
            border: 1px solid var(--line);
            text-align: left;
            vertical-align: top;
            overflow-wrap: anywhere;
        }
        th { background: #edf3ef; color: #354648; font-size: 11px; font-weight: 700; }
        tbody tr:nth-child(even) { background: var(--zebra); }
        td.centered { text-align: center; font-variant-numeric: tabular-nums; }
        td.numeric { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
        .empty { padding: 18px; color: var(--muted); text-align: center; }
        .report-privacy { color: var(--ink); font-size: 9pt; line-height: 1.4; break-inside: avoid; }

        @page {
            size: A4 landscape;
            margin: 14mm 12mm 18mm;
            @bottom-left {
                color: #5d696d;
                content: "SIRE-M · Sistema de Reportes Escolares y Mantenimiento";
                font: 8pt Arial, sans-serif;
            }
            @bottom-right {
                color: #5d696d;
                content: "Página " counter(page) " de " counter(pages);
                font: 8pt Consolas, "Courier New", monospace;
            }
        }

        @media screen and (max-width: 760px) {
            body { padding: 10px; }
            .sheet { padding: 16px; }
            .masthead { align-items: flex-start; }
            .summary { display: grid; gap: 4px; }
        }

        @media print {
            body { max-width: none; padding: 0; background: #fff; font-size: 9pt; }
            .sheet { padding: 0; border: 0; }
            .actions { display: none; }
            .masthead { padding-bottom: 8px; }
            h1 { margin-top: 12px; font-size: 16pt; }
            .summary { margin-bottom: 10px; padding: 6px 8px; }
            th { background: #edf3ef !important; color: #283236 !important; print-color-adjust: exact; -webkit-print-color-adjust: exact; }
            tbody tr:nth-child(even) { background: #f5f8f6 !important; print-color-adjust: exact; -webkit-print-color-adjust: exact; }
            th, td { padding: 5px 6px; }
            .table-wrap { overflow: visible; }
            a { color: inherit; text-decoration: none; }
        }
    </style>
</head>
<body>
    <main class="sheet">
        <header class="masthead">
            <span class="brand-mark" aria-hidden="true">S-M</span>
            <div>
                <p class="brand-name">SIRE-M</p>
                <p class="brand-caption">Sistema de Reportes Escolares y Mantenimiento</p>
            </div>
        </header>

        <h1>{{ $titulo }}</h1>
        <p class="report-caption">Reporte generado para consulta y validación institucional.</p>
        <section class="summary" aria-label="Datos del reporte">
            <span><strong>Generado por:</strong> {{ $generadoPor }}</span>
            <span class="generated-at"><strong>Fecha y hora:</strong> {{ now()->setTimezone('America/Mexico_City')->format('d/m/Y H:i') }}</span>
            <span><strong>Registros:</strong> {{ count($filas) }}</span>
        </section>

        @include('partials.privacidad-reporte')
        <div class="actions"><button type="button" onclick="window.print()">Imprimir o guardar como PDF</button></div>
        @if (count($encabezados) > 10 && count($filas))
            @foreach ($filas as $fila)
                <section class="registro">
                    <h2>{{ $encabezados[0] }} {{ $fila[0] }}</h2>
                    <dl>
                        @foreach ($encabezados as $indice => $campo)
                            @continue($indice === 0)
                            <div @class(['descripcion' => $campo === 'Descripción'])>
                                <dt>{{ $campo }}</dt>
                                <dd>{{ $fila[$indice] ?? '—' }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </section>
            @endforeach
        @else
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        @foreach ($encabezados as $encabezado)
                            <th scope="col">{{ $encabezado }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @forelse ($filas as $fila)
                        <tr>
                            @foreach ($fila as $indice => $valor)
                                @php
                                    $encabezado = mb_strtolower((string) ($encabezados[$indice] ?? ''));
                                    $claseCelda = in_array($encabezado, ['folio', 'folio del reporte', 'orden', 'fecha', 'fecha del reporte', 'fecha de cierre'], true)
                                        ? 'centered'.(str_contains($encabezado, 'folio') ? ' folio' : '')
                                        : (in_array($encabezado, ['cantidad', 'monto', 'costo', 'total'], true) ? 'numeric' : '');
                                @endphp
                                <td class="{{ $claseCelda }}">{{ $valor ?? '—' }}</td>
                            @endforeach
                        </tr>
                    @empty
                        <tr><td class="empty" colspan="{{ count($encabezados) }}">No hay registros en el periodo solicitado.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @endif
    </main>
</body>
</html>
