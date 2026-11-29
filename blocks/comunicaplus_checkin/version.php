<?php
/**
 * Comunica+ Dashboard check-in block component.
 *
 * @package    block_comunicaplus_checkin
 * @copyright  2026 Comunica+
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$plugin->component = 'block_comunicaplus_checkin';
$plugin->version = 2026112904;
$plugin->requires = 2024042200;
$plugin->maturity = MATURITY_ALPHA;
$plugin->release = 'v0.1';
$plugin->dependencies = [
    'local_incidencias' => 2026112906,
];
