<?php
// Carga la configuración global de Moodle y la librería del plugin.
require_once(__DIR__ . '/../../../config.php');
require_once(__DIR__ . '/../lib.php');

// Exige inicio de sesión en Moodle.
require_login();

// Configuración de la página en Moodle.
$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/incidencias/alumno/index.php'));
$PAGE->set_title('Mi seguimiento');
$PAGE->set_heading('Mi seguimiento');

// Parámetros opcionales de filtro.
$filtroGravedad = optional_param('gravedad', '', PARAM_ALPHA);
$filtroEstado   = optional_param('estado', '', PARAM_ALPHA);

$gravedadesValidas = [
    ''         => 'Todas las gravedades',
    'leve'     => 'Verde · Leve',
    'moderada' => 'Amarillo · Moderada',
    'grave'    => 'Rojo · Grave',
];

$estadosValidos = [
    ''           => 'Todos los estados',
    'abierta'    => 'Pendiente',
    'en_proceso' => 'En seguimiento',
    'resuelta'   => 'Completado',
];

if (!array_key_exists($filtroGravedad, $gravedadesValidas)) {
    $filtroGravedad = '';
}
if (!array_key_exists($filtroEstado, $estadosValidos)) {
    $filtroEstado = '';
}

// =========================================================================
// 1. CONSULTA A BASE DE DATOS (creadas por el alumno o asociadas a él)
// =========================================================================
$where = ['(i.alumnocreaincidencia = :uid1 OR i.alumnoasociado = :uid2)'];
$params = [
    'uid1' => $USER->id,
    'uid2' => $USER->id,
];

if ($filtroGravedad !== '') {
    $where[] = 'i.gravedad = :gravedad';
    $params['gravedad'] = $filtroGravedad;
}

if ($filtroEstado !== '') {
    $where[] = 'i.estado = :estado';
    $params['estado'] = $filtroEstado;
}

$sql = "SELECT i.*,
               c.shortname AS cursosname,
               g.name AS groupname,
               up.firstname AS prof_firstname,
               up.lastname AS prof_lastname
          FROM {local_incidencias} i
     LEFT JOIN {course} c ON c.id = i.cursoid
     LEFT JOIN {groups} g ON g.id = i.grupoid
     LEFT JOIN {user} up ON up.id = i.profesorcreaincidencia
         WHERE " . implode(' AND ', $where) . "
      ORDER BY i.timecreated DESC";

$registros = $DB->get_records_sql($sql, $params);

// =========================================================================
// 2. SALIDA HTML CON COMPONENTES NATIVOS DE MOODLE
// =========================================================================
echo $OUTPUT->header();

$crearUrl = new moodle_url('/local/incidencias/alumno/crear.php');
$formUrl  = new moodle_url('/local/incidencias/alumno/index.php');

echo html_writer::start_div('container-fluid py-3');

// Cabecera con saludo y botón para crear seguimiento/incidencia.
echo html_writer::start_div('d-flex justify-content-between align-items-center flex-wrap mb-3');
echo html_writer::tag(
    'p',
    'Hola, ' . s(fullname($USER)) . '. Aquí puedes consultar tus seguimientos o registrar uno nuevo.',
    ['class' => 'text-muted mb-2 mb-md-0']
);
echo html_writer::link($crearUrl, '+ Nuevo seguimiento', ['class' => 'btn btn-primary']);
echo html_writer::end_div();

// Formulario de filtros rápidos.
echo html_writer::start_tag('form', [
    'method' => 'get',
    'action' => $formUrl->out(false),
    'class'  => 'card card-body bg-light mb-4',
]);
echo html_writer::start_div('row align-items-end');

// Selector de gravedad.
echo html_writer::start_div('col-md-5 mb-2 mb-md-0');
echo html_writer::tag('label', 'Nivel / Color', ['for' => 'filtro-gravedad', 'class' => 'font-weight-bold']);
echo html_writer::select($gravedadesValidas, 'gravedad', $filtroGravedad, false, [
    'id'    => 'filtro-gravedad',
    'class' => 'form-control custom-select',
]);
echo html_writer::end_div();

// Selector de estado.
echo html_writer::start_div('col-md-5 mb-2 mb-md-0');
echo html_writer::tag('label', 'Estado', ['for' => 'filtro-estado', 'class' => 'font-weight-bold']);
echo html_writer::select($estadosValidos, 'estado', $filtroEstado, false, [
    'id'    => 'filtro-estado',
    'class' => 'form-control custom-select',
]);
echo html_writer::end_div();

// Botón filtrar.
echo html_writer::start_div('col-md-2');
echo html_writer::tag('button', 'Filtrar', ['type' => 'submit', 'class' => 'btn btn-secondary btn-block']);
echo html_writer::end_div();

echo html_writer::end_div();
echo html_writer::end_tag('form');

// Listado de registros.
if (empty($registros)) {
    echo $OUTPUT->notification(
        'Todavía no tienes registros de seguimiento con los filtros seleccionados.',
        \core\output\notification::NOTIFY_INFO
    );
} else {
    $table = new html_table();
    $table->head = ['Fecha', 'Curso · Grupo', 'Gravedad', 'Estado', 'Registrado por', 'Detalle'];
    $table->attributes['class'] = 'table table-striped table-hover generaltable';

    foreach ($registros as $reg) {
        // Normaliza cualquier valor heredado 'media' a 'moderada'.
        $gravedad = ($reg->gravedad === 'media') ? 'moderada' : $reg->gravedad;

        if ($gravedad === 'grave') {
            $badgeGravedad = html_writer::tag('span', 'Rojo · Grave', ['class' => 'badge badge-danger p-2']);
        } elseif ($gravedad === 'moderada') {
            $badgeGravedad = html_writer::tag('span', 'Amarillo · Moderada', ['class' => 'badge badge-warning p-2']);
        } else {
            $badgeGravedad = html_writer::tag('span', 'Verde · Leve', ['class' => 'badge badge-success p-2']);
        }

        $estadoTexto = $estadosValidos[$reg->estado] ?? ucfirst(str_replace('_', ' ', $reg->estado));

        if (!empty($reg->alumnocreaincidencia) && (int)$reg->alumnocreaincidencia === (int)$USER->id) {
            $origen = 'Creado por ti';
        } elseif (!empty($reg->profesorcreaincidencia)) {
            $nombreProf = trim($reg->prof_firstname . ' ' . $reg->prof_lastname);
            $origen = 'Docente' . ($nombreProf !== '' ? ': ' . s($nombreProf) : '');
        } else {
            $origen = 'Centro';
        }

        $cursoGrupo = ($reg->cursosname ? format_string($reg->cursosname) . ' · ' : '')
            . ($reg->groupname ? format_string($reg->groupname) : 'General');

        $detalle = preg_replace('/^\[Reportado por:.*?\]\s*/u', '', (string)$reg->incidencias);
        $detalle = s(trim(strip_tags($detalle)));

        $table->data[] = [
            userdate($reg->timecreated, '%d/%m/%Y %H:%M'),
            $cursoGrupo,
            $badgeGravedad,
            s($estadoTexto),
            $origen,
            $detalle,
        ];
    }

    echo html_writer::table($table);
}

echo html_writer::end_div();
echo $OUTPUT->footer();
