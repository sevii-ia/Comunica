<?php
/**
 * Comunica+ local Moodle plugin component.
 *
 * @package    local_incidencias
 * @copyright  2026 Comunica+
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
namespace local_incidencias\local\hooks;

defined('MOODLE_INTERNAL') || die();

class navigation {
    public static function extend_primary(\core\hook\navigation\primary_extend $hook): void {
        if (!isloggedin() || isguestuser()) {
            return;
        }

        $primarynav = $hook->get_primaryview();
        $primarynav->add(
            get_string('teacher_navigation', 'local_incidencias'),
            new \moodle_url('/local/incidencias/index.php'),
            \navigation_node::TYPE_CUSTOM,
            null,
            'local_incidencias_seguimiento'
        );
    }
}
