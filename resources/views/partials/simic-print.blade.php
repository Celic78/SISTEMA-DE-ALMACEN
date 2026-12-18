<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Bitácora de almacén · SIRE-M</title>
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
            max-width: 1100px;
            padding: 28px;
            background: #f1f4f2;
            color: var(--ink);
            font: 13px/1.45 Arial, "Helvetica Neue", sans-serif;
        }
        .sheet { padding: 28px; background: #fff; border: 1px solid var(--line); }
        .masthead { display: flex; align-items: center; gap: 12px; padding-bottom: 14px; border-bottom: 2px solid var(--sage); }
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
        .summary {
            display: flex;
            flex-wrap: wrap;
            gap: 8px 24px;
            margin: 0 0 18px;
            padding: 10px 12px;
            border: 1px solid var(--line);
            border-left: 3px solid var(--sage);
            color: var(--muted);
        }
        .summary strong { color: var(--ink); font-weight: 600; }
        .mono { font-family: Consolas, "Courier New", monospace; font-variant-numeric: tabular-nums; }
        .actions { display: flex; justify-content: flex-end; margin: 0 0 14px; }
        .actions button { padding: 9px 14px; border: 1px solid var(--teal); border-radius: 5px; background: #fff; color: var(--teal); font: inherit; font-weight: 600; cursor: pointer; }
        .table-wrap { width: 100%; overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; }
        thead { display: table-header-group; }
        tr { break-inside: avoid; page-break-inside: avoid; }
        th, td { padding: 7px 8px; border: 1px solid var(--line); text-align: left; vertical-align: top; overflow-wrap: anywhere; }
        th { background: #edf3ef; color: #354648; font-size: 11px; font-weight: 700; }
        tbody tr:nth-child(even) { background: var(--zebra); }
        td:nth-child(1), td:nth-child(2) { text-align: center; font-variant-numeric: tabular-nums; }
        td:nth-child(1) { font-family: Consolas, "Courier New", monospace; }
        td:nth-child(5) { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
        .badge { display: inline-block; padding: 2px 7px; border: 1px solid var(--sage); border-radius: 12px; color: #315d5b; font-size: 10px; font-weight: 600; }
        .empty { padding: 18px; color: var(--muted); text-align: center; }
        .report-privacy { color: var(--ink); font-size: 9pt; line-height: 1.4; break-inside: avoid; }
        @page {
            size: A4 landscape;
            margin: 14mm 12mm 18mm;
            @bottom-left { color: #5d696d; content: "SIRE-M · Bitácora de almacén"; font: 8pt Arial, sans-serif; }
            @bottom-right { color: #5d696d; content: "Página " counter(page) " de " counter(pages); font: 8pt Consolas, "Courier New", monospace; }
        }
        @media screen and (max-width: 760px) {
            body { padding: 10px; }
            .sheet { padding: 16px; }
            .table-wrap { overflow-x: auto; }
            table { min-width: 720px; }
            .summary { display: grid; gap: 4px; }
        }
        @media print {
            body { max-width: none; padding: 0; background: #fff; font-size: 9pt; }
            .sheet { padding: 0; border: 0; }
            .actions { display: none; }
            h1 { margin-top: 12px; font-size: 16pt; }
            .summary { margin-bottom: 10px; padding: 6px 8px; }
            .table-wrap { overflow: visible; }
            table { min-width: 0; }
            th { background: #edf3ef !important; color: #283236 !important; print-color-adjust: exact; -webkit-print-color-adjust: exact; }
            tbody tr:nth-child(even) { background: #f5f8f6 !important; print-color-adjust: exact; -webkit-print-color-adjust: exact; }
            th, td { padding: 5px 6px; }
            .badge { border-color: #9aafa2; color: #283236; }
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
        <h1>Bitácora de almacén</h1>
        <section class="summary" aria-label="Datos del reporte">
            <span><strong>Fecha de emisión:</strong> <span class="mono">{{ now()->setTimezone('America/Mexico_City')->format('d/m/Y H:i') }}</span></span>
            <span><strong>Generado por:</strong> {{ auth()->user()->name }}</span>
            <span><strong>Periodo:</strong> {{ request('desde', 'Inicio') }} — {{ request('hasta', 'Actual') }}</span>
            <span><strong>Movimientos:</strong> {{ $movimientos->count() }}</span>
        </section>
        @include('partials.privacidad-reporte')
        <div class="actions"><button type="button" onclick="window.print()">Imprimir o guardar como PDF</button></div>
        @include('partials.simic-movements')
        <footer class="brand-caption">Listado de movimientos registrados · SIRE-M</footer>
    </main>
</body>
</html>
