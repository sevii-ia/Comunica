<?php
defined('MOODLE_INTERNAL') || die();

function local_incidencias_extend_navigation(global_navigation $navigation) {
    if (isloggedin() && !isguestuser()) {
        $node = $navigation->add(
            get_string('pluginname', 'local_incidencias'),
            new moodle_url('/local/incidencias/index.php'),
            navigation_node::TYPE_CUSTOM,
            null,
            'local_incidencias',
            new pix_icon('i/report', '')
        );
        $node->showinflatnavigation = true;
    }
}

/**
 * Comprueba si el usuario actual es docente (con permisos de evaluación o gestión)
 * en al menos un curso o es administrador del sitio. Si no lo es, bloquea el acceso.
 *
 * @throws moodle_exception
 */
function local_incidencias_require_profesor(): void {
    global $USER;

    require_login();

    // El administrador del sitio siempre tiene acceso.
    if (is_siteadmin($USER->id)) {
        return;
    }

    // Comprueba si el usuario tiene capacidad docente en algún curso.
    $cursosdocente = get_user_capability_course(
        'mod/assign:grade',
        $USER->id,
        false,
        'id'
    );

    if (empty($cursosdocente)) {
        throw new moodle_exception(
            'nopermissions',
            'error',
            new moodle_url('/'),
            'acceder al panel del equipo docente'
        );
    }
}