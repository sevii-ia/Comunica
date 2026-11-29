<?php
/**
 * Comunica+ local Moodle plugin component.
 *
 * @package    local_incidencias
 * @copyright  2026 Comunica+
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

function local_incidencias_get_config() {
    return [
        'estados' => [
            'abierta'    => get_string('status_pending', 'local_incidencias'),
            'en_proceso' => get_string('status_inprogress', 'local_incidencias'),
            'resuelta'   => get_string('status_resolved', 'local_incidencias'),
        ],

        'gravedades' => [
            'grave'    => get_string('severity_red_priority', 'local_incidencias'),
            'moderada' => get_string('severity_yellow_observation', 'local_incidencias'),
            'leve'     => get_string('severity_green_normal', 'local_incidencias'),
        ],

        'colores' => [
            'rojo'     => ['etiqueta' => get_string('severity_red_priority', 'local_incidencias'), 'bd' => 'grave'],
            'amarillo' => ['etiqueta' => get_string('severity_yellow_observation', 'local_incidencias'), 'bd' => 'moderada'],
            'verde'    => ['etiqueta' => get_string('severity_green_normal', 'local_incidencias'), 'bd' => 'leve'],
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
