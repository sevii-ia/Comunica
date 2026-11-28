<?php

function local_incidencias_get_config() {
    return [
        'estados' => [
            'abierta'    => 'Pendiente',
            'en_proceso' => 'En seguimiento',
            'resuelta'   => 'Completado',
        ],

        'gravedades' => [
            'grave'    => 'Rojo · Prioritario',
            'moderada' => 'Amarillo · Observación',
            'leve'     => 'Verde · Normal',
        ],

        'colores' => [
            'rojo'     => ['etiqueta' => 'Rojo · Prioritario', 'bd' => 'grave'],
            'amarillo' => ['etiqueta' => 'Amarillo · Observación', 'bd' => 'moderada'],
            'verde'    => ['etiqueta' => 'Verde · Normal', 'bd' => 'leve'],
        ],

        'prioridad' => [
            'grave'    => 3,
            'moderada' => 2,
            'leve'     => 1,
        ],

        'clases' => [
            'grave'    => 'rojo',
            'moderada' => 'amarillo',
            'leve'     => 'verde',
        ],
    ];
}
