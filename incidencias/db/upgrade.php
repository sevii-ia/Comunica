<?php
defined('MOODLE_INTERNAL') || die();

function xmldb_local_incidencias_upgrade($oldversion) {
    global $DB;

    $dbman = $DB->get_manager();

    if ($oldversion < 2026112703) {
        $table = new xmldb_table('local_incidencias_navilens');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $table->add_field('ubicacion', XMLDB_TYPE_CHAR, '100', null, XMLDB_NOTNULL);
        $table->add_field('motivo', XMLDB_TYPE_CHAR, '50', null, XMLDB_NOTNULL);
        $table->add_field('causa', XMLDB_TYPE_CHAR, '100', null, XMLDB_NOTNULL);
        $table->add_field('texto', XMLDB_TYPE_TEXT, null, null, false);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);

        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        upgrade_plugin_savepoint(true, 2026112703, 'local', 'incidencias');
    }

    if ($oldversion < 2026112704) {
        $table = new xmldb_table('local_incidencias_navilens');
        $oldfield = new xmldb_field('navilensid', XMLDB_TYPE_CHAR, '100', null, XMLDB_NOTNULL);

        if ($dbman->table_exists($table) && $dbman->field_exists($table, $oldfield)) {
            $dbman->rename_field($table, $oldfield, 'ubicacion');
        }

        upgrade_plugin_savepoint(true, 2026112704, 'local', 'incidencias');
    }

    return true;
}
