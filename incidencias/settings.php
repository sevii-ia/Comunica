<?php
/**
 * Comunica+ local Moodle plugin component.
 *
 * @package    local_incidencias
 * @copyright  2026 Comunica+
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    $settings = new admin_settingpage(
        'local_incidencias_settings',
        get_string('settings', 'local_incidencias')
    );

    $settings->add(new admin_setting_configcheckbox(
        'local_incidencias/speechenabled',
        get_string('speechenabled', 'local_incidencias'),
        get_string('speechenableddesc', 'local_incidencias'),
        0
    ));

    $settings->add(new admin_setting_configtext(
        'local_incidencias/speechserviceurl',
        get_string('speechserviceurl', 'local_incidencias'),
        get_string('speechserviceurldesc', 'local_incidencias'),
        '',
        PARAM_URL,
        256
    ));

    $ADMIN->add('localplugins', $settings);
}
