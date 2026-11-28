<?php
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
