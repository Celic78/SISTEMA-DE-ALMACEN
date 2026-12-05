<?php

return [
    'dias_inhabiles' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('RECOLECCION_DIAS_INHABILES', ''))
    ))),
];
