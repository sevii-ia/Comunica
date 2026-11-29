<?php
/**
 * Comunica+ local Moodle plugin component.
 *
 * @package    local_incidencias
 * @copyright  2026 Comunica+
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
defined('MOODLE_INTERNAL') || die();

$callbacks = [
    [
        'hook'     => \core\hook\navigation\primary_extend::class,
        'callback' => [\local_incidencias\local\hooks\navigation::class, 'extend_primary'],
    ],
];
