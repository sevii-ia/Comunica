<?php
require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

require_login();

try {
    // Si tiene permisos de docente o es administrador, no lanza excepción y entra al panel de profesor.
    local_incidencias_require_profesor();
    redirect(new moodle_url('/local/incidencias/profesor/index.php'));
} catch (moodle_exception $e) {
    // Si no tiene permisos docentes, es un alumno: redirige a su panel.
    redirect(new moodle_url('/local/incidencias/alumno/index.php'));
}