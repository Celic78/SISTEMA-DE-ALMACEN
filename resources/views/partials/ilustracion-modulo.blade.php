<div class="module-illustration" aria-hidden="true">
    <span class="module-illustration-orbit"></span>
    <span class="module-illustration-object">
        @include('partials.inicio-icono', ['icono' => $figura])
    </span>
    <span class="module-illustration-detail">
        @include('partials.inicio-icono', ['icono' => $detalle ?? 'terminadas'])
    </span>
</div>
