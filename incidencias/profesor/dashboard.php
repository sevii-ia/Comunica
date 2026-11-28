<?php

function local_incidencias_calculate_metrics($incidencias, $config) {

    $contadores = [
        'rojo' => 0,
        'amarillo' => 0,
        'verde' => 0,
    ];

    $alumnosRaw = [];
    $concentracionRaw = [];

    foreach ($incidencias as $i) {

        $alumnoId = !empty($i->alumnoasociado)
            ? (int)$i->alumnoasociado
            : (int)($i->alumnocreaincidencia ?? 0);

        // Cada incidencia suma individualmente.
        $clase = $config['clases'][$i->gravedad] ?? null;

        if ($clase !== null) {
            $contadores[$clase]++;
        }

        // Agrupar por grupo.
        $grupo = $i->groupname ?: 'Grupo #' . $i->grupoid;

        if (!isset($concentracionRaw[$grupo])) {
            $concentracionRaw[$grupo] = [
                'nombre' => $grupo,
                'total' => 0,
                'maxima' => 'leve',
            ];
        }

        $concentracionRaw[$grupo]['total']++;

        // Guardar gravedad máxima del grupo.
        if (($config['prioridad'][$i->gravedad] ?? 0) >
            ($config['prioridad'][$concentracionRaw[$grupo]['maxima']] ?? 0)) {

            $concentracionRaw[$grupo]['maxima'] = $i->gravedad;
        }

        // Guardar evolución semanal del alumno.
        if ($alumnoId > 0) {
            local_incidencias_update_student_week($alumnosRaw, $i, $alumnoId, $config);
        }
    }

    return [
        'resumen' => [
            'diasrojo' => $contadores['rojo'],
            'diasamarillo' => $contadores['amarillo'],
            'diasverde' => $contadores['verde'],
            'total' => count($incidencias),
        ],
        'alumnosRaw' => $alumnosRaw,
        'concentracionRaw' => $concentracionRaw,
    ];
}

function local_incidencias_update_student_week(
    &$alumnosRaw,
    $i,
    $alumnoId,
    $config
) {

    if (!isset($alumnosRaw[$alumnoId])) {

        $nombre = !empty($i->alumnoasociado)
            ? trim($i->asoc_firstname . ' ' . $i->asoc_lastname)
            : trim($i->alumno_firstname . ' ' . $i->alumno_lastname);

        $alumnosRaw[$alumnoId] = [
            'nombre' => $nombre ?: 'Alumno #' . $alumnoId,
            'semanas' => array_fill(0, 6, null),
        ];
    }

    $semanasAtras = (int)floor(
        (time() - $i->timecreated) / (7 * DAYSECS)
    );

    $indice = 5 - min(5, max(0, $semanasAtras));

    $actual = $alumnosRaw[$alumnoId]['semanas'][$indice];

    if ($actual === null ||
        ($config['prioridad'][$i->gravedad] ?? 0) >
        ($config['prioridad'][$actual] ?? 0)) {

        $alumnosRaw[$alumnoId]['semanas'][$indice] = $i->gravedad;
    }
}

function local_incidencias_build_notices($incidencias, $config) {

    $avisos = [];

    foreach ($incidencias as $i) {

        if (!empty($i->alumnocreaincidencia)) {
            $persona = trim($i->alumno_firstname . ' ' . $i->alumno_lastname);
            $persona = $persona ?: 'Alumno #' . $i->alumnocreaincidencia;

        } elseif (!empty($i->profesorcreaincidencia)) {
            $nombre = trim($i->prof_firstname . ' ' . $i->prof_lastname);
            $persona = 'Docente: ' . ($nombre ?: 'Profesor #' . $i->profesorcreaincidencia);

        } else {
            $persona = 'Registro anónimo';
        }

        if (!empty($i->alumnoasociado)) {
            $nombre = trim($i->asoc_firstname . ' ' . $i->asoc_lastname);
            $persona .= ' → Alumno: ' . ($nombre ?: 'Alumno #' . $i->alumnoasociado);
        }

        $grupo = ($i->cursosname ? $i->cursosname . ' · ' : '')
            . ($i->groupname ?: 'Grupo #' . $i->grupoid);

        $descripcion = preg_replace(
            '/^\[Reportado por:.*?\]\s*/u',
            '',
            (string)$i->incidencias
        );

        $avisos[] = [
            'id' => (int)$i->id,
            'persona' => $persona,
            'estado' => $i->estado,
            'estadolabel' => $config['estados'][$i->estado]
                ?? ucfirst(str_replace('_', ' ', $i->estado)),
            'clasegravedad' => $config['clases'][$i->gravedad] ?? 'verde',
            'gravedadlabel' => $config['gravedades'][$i->gravedad]
                ?? ucfirst($i->gravedad),
            'descripcion' => trim(strip_tags($descripcion)),
            'grupo' => $grupo,
            'fecha' => userdate($i->timecreated, '%d/%m/%Y %H:%M'),
        ];
    }

    return $avisos;
}

function local_incidencias_build_students($alumnosRaw, $config) {

    $alumnos = [];

    foreach ($alumnosRaw as $alumno) {

        $semanas = [];

        foreach ($alumno['semanas'] as $senal) {
            $semanas[] = [
                'clase' => $senal !== null
                    ? ($config['clases'][$senal] ?? 'verde')
                    : 'blanco',
                'titulo' => $senal !== null
                    ? ($config['gravedades'][$senal] ?? 'Verde · Normal')
                    : 'Sin incidencias registradas',
            ];
        }

        $alumnos[] = [
            'nombre' => $alumno['nombre'],
            'semanas' => $semanas,
        ];
    }

    return $alumnos;
}

function local_incidencias_build_concentration($concentracionRaw, $config) {

    uasort($concentracionRaw, function($a, $b) {
        return $b['total'] <=> $a['total'];
    });

    $concentracion = [];

    foreach ($concentracionRaw as $zona) {

        $concentracion[] = [
            'nombre' => $zona['nombre'],
            'totaltexto' => $zona['total'] .
                ($zona['total'] === 1 ? ' registro' : ' registros'),
            'clase' => $config['clases'][$zona['maxima']] ?? 'verde',
        ];
    }

    return $concentracion;
}

function local_incidencias_build_week_labels() {

    $labels = [];

    for ($i = 0; $i < 6; $i++) {
        $labels[] = [
            'label' => 'S' . ($i + 1),
            'fecha' => userdate(
                time() - ((5 - $i) * 7 * DAYSECS),
                '%d/%m'
            ),
        ];
    }

    return $labels;
}

function local_incidencias_build_selectors(
    $grupos,
    $grupoSeleccionado,
    $colores,
    $colorSeleccionado
) {

    $gruposSelect = [];

    foreach ($grupos as $grupo) {
        $gruposSelect[] = [
            'id' => (int)$grupo->id,
            'name' => format_string($grupo->name),
            'selected' => $grupoSeleccionado === (int)$grupo->id,
        ];
    }

    $coloresSelect = [];

    foreach ($colores as $valor => $info) {
        $coloresSelect[] = [
            'valor' => $valor,
            'etiqueta' => $info['etiqueta'],
            'selected' => $colorSeleccionado === $valor,
        ];
    }

    return [
        'grupos' => $gruposSelect,
        'colores' => $coloresSelect,
    ];
}

function local_incidencias_dashboard_data(
    $user,
    $esAdmin,
    $grupoSeleccionado,
    $colorSeleccionado
) {

    $config = local_incidencias_get_config();

    // Obtener y validar grupos.
    $grupos = local_incidencias_get_groups($user, $esAdmin);

    if ($grupoSeleccionado > 0 && !isset($grupos[$grupoSeleccionado])) {
        $grupoSeleccionado = 0;
    }

    // Consultar incidencias.
    if (!isset($config['colores'][$colorSeleccionado])) {
        $colorSeleccionado = '';
    }

    $incidencias = local_incidencias_get_incidences(
        $user,
        $esAdmin,
        $grupoSeleccionado,
        $colorSeleccionado,
        $config['colores']
    );

    // Calcular métricas.
    $metricas = local_incidencias_calculate_metrics($incidencias, $config);

    // Preparar el resto de datos.
    $avisos = local_incidencias_build_notices($incidencias, $config);

    $alumnos = local_incidencias_build_students(
        $metricas['alumnosRaw'],
        $config
    );

    $concentracion = local_incidencias_build_concentration(
        $metricas['concentracionRaw'],
        $config
    );

    $selectores = local_incidencias_build_selectors(
        $grupos,
        $grupoSeleccionado,
        $config['colores'],
        $colorSeleccionado
    );

    $nombreGrupo = $grupoSeleccionado > 0
        ? format_string($grupos[$grupoSeleccionado]->name)
        : 'Todos los grupos';

    return [
        'docentenombre' => fullname($user),
        'nombregrupo' => $nombreGrupo,
        'crearurl' => (new moodle_url('/local/incidencias/profesor/crear.php'))->out(false),
        'formurl' => (new moodle_url('/local/incidencias/profesor/index.php'))->out(false),

        'grupos' => $selectores['grupos'],
        'colores' => $selectores['colores'],

        'resumen' => $metricas['resumen'],
        'totalincidencias' => count($incidencias),

        'tieneavisos' => !empty($avisos),
        'avisos' => $avisos,

        'tienealumnos' => !empty($alumnos),
        'alumnos' => $alumnos,
        'semanalabels' => local_incidencias_build_week_labels(),

        'tieneconcentracion' => !empty($concentracion),
        'concentracion' => $concentracion,
    ];
}