@pushOnce('styles')
    <style>
        .warehouse-table-wrap.compact-register { width: fit-content; }
        .compact-register .warehouse-table { width: auto; min-width: 0; max-width: 100%; }
        .compact-register :is(th, td) {
            padding: .35rem .5rem;
            border-inline-end: 1px solid var(--line);
            vertical-align: top;
        }
        .space-register :is(th, td):nth-child(4) { max-width: 13rem; }
        .space-register :is(th, td):nth-child(6) { max-width: 16rem; }
        .compact-register :is(th, td):last-child { max-width: 12rem; }
        .compact-register .button { padding: .35rem .5rem; font-size: .875rem; }
        .compact-register thead th { background: var(--sidebar); color: var(--sidebar-text); }
        .compact-register tbody tr:nth-child(even) { background: var(--input-fill); }
    </style>
@endPushOnce
