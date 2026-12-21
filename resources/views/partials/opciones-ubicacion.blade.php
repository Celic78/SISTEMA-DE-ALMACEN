@foreach (['Edificios' => 0, 'Áreas externas' => 1, 'Ubicaciones archivadas' => 2] as $grupo => $tipo)
    @php($opciones = $tipo === 2 ? $ubicaciones->whereNotNull('baja_en') : $ubicaciones->whereNull('baja_en')->where('es_area_externa', $tipo))
    @if ($opciones->isNotEmpty())
        <optgroup label="{{ $grupo }}">
            @foreach ($opciones as $ubicacion)
                <option value="{{ $ubicacion->getKey() }}" @selected((string) $seleccion === (string) $ubicacion->getKey())>{{ $ubicacion->nombre }}</option>
            @endforeach
        </optgroup>
    @endif
@endforeach
