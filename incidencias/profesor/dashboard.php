<?php

function local_incidencias_calculate_metrics($incidencias, $config): array {
    $contadores = [
        'rojo' => 0,
        'amarillo' => 0,
        'verde' => 0,
    ];
    $alumnosRaw = [];
    $concentracionRaw = [];

    foreach ($incidencias as $incidencia) {
        $alumnoid = !empty($incidencia->alumnoasociado)
            ? (int)$incidencia->alumnoasociado
            : (int)($incidencia->alumnocreaincidencia ?? 0);
        $clase = $config['clases'][$incidencia->gravedad] ?? null;
        if ($clase !== null) {
            $contadores[$clase]++;
        }

        $curso = $incidencia->cursosname ?: get_string('course_number', 'local_incidencias', $incidencia->cursoid);
        if (!isset($concentracionRaw[$curso])) {
            $concentracionRaw[$curso] = [
                'nombre' => $curso,
                'total' => 0,
                'maxima' => 'leve',
            ];
        }
        $concentracionRaw[$curso]['total']++;
        if (($config['prioridad'][$incidencia->gravedad] ?? 0)
                > ($config['prioridad'][$concentracionRaw[$curso]['maxima']] ?? 0)) {
            $concentracionRaw[$curso]['maxima'] = $incidencia->gravedad;
        }

        if ($alumnoid > 0) {
            local_incidencias_update_student_week($alumnosRaw, $incidencia, $alumnoid, $config);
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

function local_incidencias_update_student_week(&$alumnosRaw, $incidencia, $alumnoid, $config): void {
    if (!isset($alumnosRaw[$alumnoid])) {
        $nombre = !empty($incidencia->alumnoasociado)
            ? trim($incidencia->asoc_firstname . ' ' . $incidencia->asoc_lastname)
            : trim($incidencia->alumno_firstname . ' ' . $incidencia->alumno_lastname);
        $alumnosRaw[$alumnoid] = [
            'nombre' => $nombre ?: get_string('student_number', 'local_incidencias', $alumnoid),
            'semanas' => array_fill(0, 6, null),
        ];
    }

    $semanasatras = (int)floor((time() - $incidencia->timecreated) / (7 * DAYSECS));
    $indice = 5 - min(5, max(0, $semanasatras));
    $actual = $alumnosRaw[$alumnoid]['semanas'][$indice];
    if ($actual === null || ($config['prioridad'][$incidencia->gravedad] ?? 0)
            > ($config['prioridad'][$actual] ?? 0)) {
        $alumnosRaw[$alumnoid]['semanas'][$indice] = $incidencia->gravedad;
    }
}

function local_incidencias_build_notices($incidencias, $config, $returnparams = [], bool $esadmin = false): array {
    $avisos = [];
    foreach ($incidencias as $incidencia) {
        if (!empty($incidencia->alumnocreaincidencia)) {
            $persona = trim($incidencia->alumno_firstname . ' ' . $incidencia->alumno_lastname);
            $persona = $persona ?: get_string('student_number', 'local_incidencias', $incidencia->alumnocreaincidencia);
        } else if (!empty($incidencia->profesorcreaincidencia)) {
            $nombre = trim($incidencia->prof_firstname . ' ' . $incidencia->prof_lastname);
            $persona = get_string('teacher_to_student', 'local_incidencias',
                $nombre ?: get_string('teacher_number', 'local_incidencias', $incidencia->profesorcreaincidencia));
        } else {
            $persona = get_string('anonymous_record', 'local_incidencias');
        }

        if (!empty($incidencia->alumnoasociado)) {
            $nombre = trim($incidencia->asoc_firstname . ' ' . $incidencia->asoc_lastname);
            $persona .= ' → ' . get_string('student_to_student', 'local_incidencias',
                $nombre ?: get_string('student_number', 'local_incidencias', $incidencia->alumnoasociado));
        }

        $descripcion = preg_replace('/^\[Reportado por:.*?\]\s*/u', '', (string)$incidencia->incidencias);
        $notice = [
            'id' => (int)$incidencia->id,
            'persona' => $persona,
            'estado' => $incidencia->estado,
            'estadolabel' => $config['estados'][$incidencia->estado]
                ?? ucfirst(str_replace('_', ' ', $incidencia->estado)),
            'clasegravedad' => $config['clases'][$incidencia->gravedad] ?? 'verde',
            'gravedadlabel' => $config['gravedades'][$incidencia->gravedad]
                ?? ucfirst($incidencia->gravedad),
            'descripcion' => trim(strip_tags($descripcion)),
            'curso' => $incidencia->cursosname ?: get_string('course_number', 'local_incidencias', $incidencia->cursoid),
            'fecha' => userdate($incidencia->timecreated, '%d/%m/%Y %H:%M'),
            'gestionarurl' => (new moodle_url('/local/incidencias/profesor/incidencia.php', [
                'id' => (int)$incidencia->id,
            ] + $returnparams))->out(false),
        ];
        if ($esadmin) {
            $notice['puedeborrar'] = true;
            $notice['eliminarurl'] = (new moodle_url('/local/incidencias/profesor/eliminar.php', [
                'id' => (int)$incidencia->id,
            ] + $returnparams))->out(false);
            $notice['eliminarsesskey'] = sesskey();
        }
        $avisos[] = $notice;
    }
    return $avisos;
}

function local_incidencias_build_navilens($avisos, $config, $returnparams = [], bool $esadmin = false): array {
    $result = [];
    foreach ($avisos as $aviso) {
        $scope = !empty($aviso->cursoid)
            ? ($aviso->cursosname ?: get_string('course_number', 'local_incidencias', $aviso->cursoid))
            : get_string('unassigned', 'local_incidencias');
        $notice = [
            'id' => (int)$aviso->id,
            'ubicacion' => $aviso->ubicacion,
            'motivo' => $aviso->motivo,
            'causa' => $aviso->causa,
            'texto' => trim(strip_tags((string)$aviso->texto)),
            'tienetexto' => trim((string)$aviso->texto) !== '',
            'estado' => $aviso->estado,
            'estadolabel' => $config['estados'][$aviso->estado]
                ?? local_incidencias_status_label($aviso->estado),
            'scope' => $scope,
            'fecha' => userdate($aviso->timecreated, '%d/%m/%Y %H:%M'),
            'gestionarurl' => (new moodle_url('/local/incidencias/profesor/navilens.php', [
                'id' => (int)$aviso->id,
            ] + $returnparams))->out(false),
        ];
        if ($esadmin) {
            $notice['puedeborrar'] = true;
            $notice['eliminarurl'] = (new moodle_url('/local/incidencias/profesor/eliminar_navilens.php', [
                'id' => (int)$aviso->id,
            ] + $returnparams))->out(false);
            $notice['eliminarsesskey'] = sesskey();
        }
        $result[] = $notice;
    }
    return $result;
}

function local_incidencias_build_students($alumnosRaw, $config): array {
    $alumnos = [];
    foreach ($alumnosRaw as $alumno) {
        $semanas = [];
        foreach ($alumno['semanas'] as $senal) {
            $semanas[] = [
                'clase' => $senal !== null ? ($config['clases'][$senal] ?? 'verde') : 'blanco',
                'titulo' => $senal !== null
                    ? ($config['gravedades'][$senal] ?? get_string('severity_green_normal', 'local_incidencias'))
                    : get_string('teacher_no_incidents', 'local_incidencias'),
            ];
        }
        $alumnos[] = ['nombre' => $alumno['nombre'], 'semanas' => $semanas];
    }
    return $alumnos;
}

/**
 * Build the same six-week matrix from the shared aggregated query rows.
 */
function local_incidencias_build_weekly_students($rows, $config): array {
    $ranklabels = array_flip($config['prioridad']);
    $alumnos = [];
    foreach ($rows as $row) {
        $semanas = [];
        for ($index = 0; $index < 6; $index++) {
            $rank = (int)($row->{'week' . $index} ?? 0);
            $senal = $rank > 0 ? ($ranklabels[$rank] ?? null) : null;
            $semanas[] = [
                'clase' => $senal !== null ? ($config['clases'][$senal] ?? 'verde') : 'blanco',
                'titulo' => $senal !== null
                    ? ($config['gravedades'][$senal] ?? get_string('severity_green_normal', 'local_incidencias'))
                    : get_string('teacher_no_incidents', 'local_incidencias'),
            ];
        }
        $name = trim(($row->firstname ?? '') . ' ' . ($row->lastname ?? ''));
        $alumnos[] = [
            'nombre' => $name ?: get_string('student_number', 'local_incidencias', $row->studentid),
            'semanas' => $semanas,
        ];
    }
    return $alumnos;
}

function local_incidencias_build_concentration($concentracionRaw, $config): array {
    uasort($concentracionRaw, static function($a, $b) {
        return $b['total'] <=> $a['total'];
    });
    $concentracion = [];
    foreach ($concentracionRaw as $curso) {
        $concentracion[] = [
            'nombre' => $curso['nombre'],
            'totaltexto' => $curso['total'] . ' ' . get_string(
                $curso['total'] === 1 ? 'teacher_records_count_one' : 'teacher_records_count_many',
                'local_incidencias'
            ),
            'clase' => $config['clases'][$curso['maxima']] ?? 'verde',
            'nivel' => $config['gravedades'][$curso['maxima']] ?? ucfirst($curso['maxima']),
        ];
    }
    return $concentracion;
}

function local_incidencias_build_week_labels(): array {
    $labels = [];
    for ($i = 0; $i < 6; $i++) {
        $labels[] = [
            'label' => get_string('teacher_week_short', 'local_incidencias') . ($i + 1),
            'fecha' => userdate(time() - ((5 - $i) * 7 * DAYSECS), '%d/%m'),
        ];
    }
    return $labels;
}

function local_incidencias_build_selectors(
    $cursos,
    $cursoSeleccionado,
    $colores,
    $colorSeleccionado,
    array $estados = [],
    string $estadoSeleccionado = ''
): array {
    $cursosSelect = [];
    foreach ($cursos as $curso) {
        $cursosSelect[] = [
            'id' => (int)$curso->id,
            'name' => format_string($curso->shortname ?: $curso->fullname),
            'selected' => $cursoSeleccionado === (int)$curso->id,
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
    $estadosSelect = [];
    foreach ($estados as $valor => $etiqueta) {
        $estadosSelect[] = [
            'valor' => $valor,
            'etiqueta' => $etiqueta,
            'selected' => $estadoSeleccionado === $valor,
        ];
    }
    return [
        'cursos' => $cursosSelect,
        'colores' => $coloresSelect,
        'estados' => $estadosSelect,
    ];
}

function local_incidencias_build_quick_students($rows): array {
    $students = [];
    $moods = [
        'green' => 'greenurl',
        'yellow' => 'yellowurl',
        'red' => 'redurl',
    ];

    foreach ($rows as $row) {
        $studentid = (int)$row->userid;
        $courseid = (int)$row->courseid;
        $name = trim(($row->firstname ?? '') . ' ' . ($row->lastname ?? ''));
        $student = [
            'nombre' => $name ?: get_string('student_number', 'local_incidencias', $studentid),
            'curso' => format_string($row->cursosname ?: $row->cursofullname),
        ];
        foreach ($moods as $mood => $key) {
            $student[$key] = (new moodle_url('/local/incidencias/profesor/seguimiento.php', [
                'alumnoid' => $studentid,
                'cursoid' => $courseid,
                'initialmood' => $mood,
            ]))->out(false);
        }
        $students[] = $student;
    }

    return $students;
}

function local_incidencias_dashboard_data(
    $user,
    $esAdmin,
    $cursoSeleccionado,
    $colorSeleccionado,
    int $quickCursoSeleccionado = 0,
    string $quickBusqueda = ''
): array {
    $config = local_incidencias_get_config();
    $cursos = local_incidencias_get_courses($user, $esAdmin);
    if ($cursoSeleccionado > 0 && !isset($cursos[$cursoSeleccionado])) {
        $cursoSeleccionado = 0;
    }
    if (!isset($config['colores'][$colorSeleccionado])) {
        $colorSeleccionado = '';
    }
    if ($quickCursoSeleccionado <= 0 && $cursoSeleccionado > 0) {
        $quickCursoSeleccionado = $cursoSeleccionado;
    }
    if ($quickCursoSeleccionado > 0 && !isset($cursos[$quickCursoSeleccionado])) {
        $quickCursoSeleccionado = 0;
    }
    $quickBusqueda = trim($quickBusqueda);
    $quickRows = [];
    if ($quickCursoSeleccionado > 0 && $quickBusqueda !== '') {
        $quickRows = local_incidencias_get_quick_students(
            $user,
            $esAdmin,
            $quickCursoSeleccionado,
            $quickBusqueda,
            20
        );
    }

    $metricas = local_incidencias_get_dashboard_metrics(
        $user,
        $esAdmin,
        $cursoSeleccionado,
        $colorSeleccionado,
        $config['colores'],
        $config
    );
    $totalincidencias = $metricas['resumen']['total'];
    $incidencias = local_incidencias_get_paginated_incidences(
        $user,
        $esAdmin,
        $cursoSeleccionado,
        $colorSeleccionado,
        $config['colores'],
        5
    );
    $navilens = local_incidencias_get_navilens($user, $esAdmin, $cursoSeleccionado);
    $totalalumnos = local_incidencias_count_weekly_students(
        $user,
        $esAdmin,
        $cursoSeleccionado,
        $colorSeleccionado,
        $config['colores']
    );
    $weeklyrows = local_incidencias_get_weekly_students(
        $user,
        $esAdmin,
        $cursoSeleccionado,
        $colorSeleccionado,
        $config['colores'],
        10
    );
    $returnparams = [
        'returncurso' => $cursoSeleccionado,
        'returncolor' => $colorSeleccionado,
        'returnpage' => 'index',
    ];
    $avisos = local_incidencias_build_notices($incidencias, $config, $returnparams, $esAdmin);
    $avisosNavilens = local_incidencias_build_navilens($navilens, $config, $returnparams, $esAdmin);
    $avisosNavilensAbiertos = count(array_filter($navilens, static function($aviso) {
        return in_array($aviso->estado, ['abierta', 'en_proceso'], true);
    }));
    $alumnos = local_incidencias_build_weekly_students($weeklyrows, $config);
    $concentracion = local_incidencias_build_concentration($metricas['concentracionRaw'], $config);
    $selectores = local_incidencias_build_selectors(
        $cursos,
        $cursoSeleccionado,
        $config['colores'],
        $colorSeleccionado
    );
    $quickSelectores = local_incidencias_build_selectors(
        $cursos,
        $quickCursoSeleccionado,
        [],
        ''
    );
    $quickStudents = local_incidencias_build_quick_students($quickRows);
    $nombreCurso = $cursoSeleccionado > 0
        ? format_string($cursos[$cursoSeleccionado]->shortname ?: $cursos[$cursoSeleccionado]->fullname)
        : get_string('all_courses', 'local_incidencias');
    $historialurl = new moodle_url('/local/incidencias/profesor/historial.php', [
        'cursoid' => $cursoSeleccionado,
        'color' => $colorSeleccionado,
    ]);
    $estadocursourl = new moodle_url('/local/incidencias/profesor/estado_curso.php', [
        'cursoid' => $cursoSeleccionado,
        'color' => $colorSeleccionado,
    ]);

    return [
        'docentenombre' => fullname($user),
        'nombrecurso' => $nombreCurso,
        'crearurl' => (new moodle_url('/local/incidencias/profesor/crear.php'))->out(false),
        'formurl' => (new moodle_url('/local/incidencias/profesor/index.php'))->out(false),
        'cursos' => $selectores['cursos'],
        'colores' => $selectores['colores'],
        'quickcursos' => $quickSelectores['cursos'],
        'quickcursoseleccionado' => $quickCursoSeleccionado,
        'quickbusqueda' => $quickBusqueda,
        'quickcourseselected' => $quickCursoSeleccionado > 0,
        'quicksearchactive' => $quickCursoSeleccionado > 0 && $quickBusqueda !== '',
        'quickstudents' => $quickStudents,
        'tienequickstudents' => !empty($quickStudents),
        'resumen' => $metricas['resumen'],
        'totalincidencias' => $totalincidencias,
        'tieneavisos' => !empty($avisos),
        'avisos' => $avisos,
        'tienehistorialcompleto' => $totalincidencias > 5,
        'historialurl' => $historialurl->out(false),
        'tieneavisosnavilens' => !empty($avisosNavilens),
        'avisosnavilens' => $avisosNavilens,
        'totalavisosnavilens' => count($avisosNavilens),
        'avisosnavilensabiertos' => $avisosNavilensAbiertos,
        'tienealumnos' => !empty($alumnos),
        'alumnos' => $alumnos,
        'totalalumnos' => $totalalumnos,
        'alumnostexto' => get_string(
            $totalalumnos === 1 ? 'teacher_students_count_one' : 'teacher_students_count_many',
            'local_incidencias',
            $totalalumnos
        ),
        'tieneestadocompleto' => $totalalumnos > 5,
        'estadocursourl' => $estadocursourl->out(false),
        'semanalabels' => local_incidencias_build_week_labels(),
        'tieneconcentracion' => !empty($concentracion),
        'concentracion' => $concentracion,
    ];
}
