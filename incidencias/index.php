<?php
/**
 * Comunica+ local Moodle plugin component.
 *
 * @package    local_incidencias
 * @copyright  2026 Comunica+
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

require_login();

if (local_incidencias_user_is_profesor()) {
    redirect(new moodle_url('/local/incidencias/profesor/index.php'));
}

if (local_incidencias_user_is_student()) {
    redirect(new moodle_url('/local/incidencias/alumno/index.php'));
}

throw new moodle_exception(
    'nopermissions',
    'error',
    new moodle_url('/'),
    get_string('permission_incident_system', 'local_incidencias')
);
