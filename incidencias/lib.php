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