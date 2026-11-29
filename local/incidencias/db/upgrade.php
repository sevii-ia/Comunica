<?php
/**
 * Comunica+ local Moodle plugin component.
 *
 * @package    local_incidencias
 * @copyright  2026 Comunica+
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
defined('MOODLE_INTERNAL') || die();

/**
 * Upgrade the local_incidencias plugin schema and preserve existing records.
 *
 * @param int $oldversion Previous plugin version.
 * @return bool
 */
function xmldb_local_incidencias_upgrade($oldversion) {
    global $DB;

    $dbman = $DB->get_manager();

    if ($oldversion < 2026112700) {
        $table = new xmldb_table('local_incidencias');

        if ($dbman->table_exists($table)) {
            $migratinglegacy = $dbman->field_exists($table, new xmldb_field('groupid'));

            // Remove the old foreign keys before renaming their fields.
            $oldkeys = [
                ['groupid'],
                ['userid'],
                ['teacherid'],
            ];
            if ($migratinglegacy) {
                foreach ($oldkeys as $fields) {
                    $key = new xmldb_key('', XMLDB_KEY_FOREIGN, $fields);
                    $keyname = $dbman->find_key_name($table, $key);
                    if ($keyname) {
                        $dbman->drop_key($table, $key);
                    }
                }
            }

            $renames = [
                'groupid' => 'grupoid',
                'descripcion' => 'incidencias',
                'userid' => 'alumnocreaincidencia',
                'teacherid' => 'profesorcreaincidencia',
            ];
            foreach ($renames as $oldname => $newname) {
                $oldfield = new xmldb_field($oldname);
                if ($dbman->field_exists($table, $oldfield) && !$dbman->field_exists($table, new xmldb_field($newname))) {
                    $dbman->rename_field($table, $oldfield, $newname);
                }
            }

            // Add the new fields as nullable until the legacy rows are populated.
            $cursoid = new xmldb_field('cursoid', XMLDB_TYPE_INTEGER, '10', null, false);
            if (!$dbman->field_exists($table, $cursoid)) {
                $dbman->add_field($table, $cursoid);
            }

            $alumnoasociado = new xmldb_field('alumnoasociado', XMLDB_TYPE_INTEGER, '10', null, false);
            if (!$dbman->field_exists($table, $alumnoasociado)) {
                $dbman->add_field($table, $alumnoasociado);
            }

            // The current schema requires every incident to point to a real course.
            // Do not invent a course when the legacy group can no longer be resolved.
            $legacyrecords = $DB->get_records_sql(
                "SELECT id, grupoid
                   FROM {local_incidencias}
                  WHERE cursoid IS NULL"
            );
            foreach ($legacyrecords as $legacyrecord) {
                $group = $DB->get_record('groups', ['id' => $legacyrecord->grupoid], 'id, courseid');
                if (!$group) {
                    throw new upgrade_exception(
                        'local_incidencias',
                        2026112700,
                        'Legacy incident migration stopped: one or more records reference a missing group.'
                    );
                }

                $legacyrecord->cursoid = $group->courseid;
                $DB->update_record('local_incidencias', $legacyrecord);
            }

            $studentrecords = $DB->get_records_sql(
                "SELECT id, alumnocreaincidencia
                   FROM {local_incidencias}
                  WHERE alumnoasociado IS NULL
                    AND alumnocreaincidencia IS NOT NULL"
            );
            foreach ($studentrecords as $studentrecord) {
                $studentrecord->alumnoasociado = $studentrecord->alumnocreaincidencia;
                $DB->update_record('local_incidencias', $studentrecord);
            }

            $cursoid = new xmldb_field('cursoid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $dbman->change_field_notnull($table, $cursoid);

            $newkeys = [
                ['fk_cursoid', ['cursoid'], 'course', ['id']],
                ['fk_grupoid', ['grupoid'], 'groups', ['id']],
                ['fk_alumnocreaincidencia', ['alumnocreaincidencia'], 'user', ['id']],
                ['fk_profesorcreaincidencia', ['profesorcreaincidencia'], 'user', ['id']],
                ['fk_alumnoasociado', ['alumnoasociado'], 'user', ['id']],
            ];
            foreach ($newkeys as [$name, $fields, $reftable, $reffields]) {
                $key = new xmldb_key($name, XMLDB_KEY_FOREIGN, $fields, $reftable, $reffields);
                if (!$dbman->find_key_name($table, $key)) {
                    $dbman->add_key($table, $key);
                }
            }
        }

        upgrade_plugin_savepoint(true, 2026112700, 'local', 'incidencias');
    }

    if ($oldversion < 2026112703) {
        $table = new xmldb_table('local_incidencias_navilens');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $table->add_field('navilensid', XMLDB_TYPE_CHAR, '100', null, XMLDB_NOTNULL);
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

        if ($dbman->table_exists($table) && $dbman->field_exists($table, $oldfield)
                && !$dbman->field_exists($table, new xmldb_field('ubicacion'))) {
            $dbman->rename_field($table, $oldfield, 'ubicacion');
        }

        upgrade_plugin_savepoint(true, 2026112704, 'local', 'incidencias');
    }

    if ($oldversion < 2026112710) {
        $table = new xmldb_table('local_incidencias');
        if ($dbman->table_exists($table)) {
            $indexes = [
                ['curso_grupo_idx', ['cursoid', 'grupoid']],
                ['estado_gravedad_idx', ['estado', 'gravedad']],
                ['alumnoasociado_idx', ['alumnoasociado']],
            ];
            foreach ($indexes as [$name, $fields]) {
                $index = new xmldb_index($name, XMLDB_INDEX_NOTUNIQUE, $fields);
                if (!$dbman->find_index_name($table, $index)) {
                    $dbman->add_index($table, $index);
                }
            }
        }

        upgrade_plugin_savepoint(true, 2026112710, 'local', 'incidencias');
    }

    if ($oldversion < 2026112800) {
        $table = new xmldb_table('local_incidencias');
        if ($dbman->table_exists($table) && $dbman->field_exists($table, new xmldb_field('gravedad'))) {
            $gravedad = new xmldb_field(
                'gravedad',
                XMLDB_TYPE_CHAR,
                '50',
                null,
                XMLDB_NOTNULL,
                false,
                'leve'
            );
            $dbman->change_field_default($table, $gravedad);
        }

        upgrade_plugin_savepoint(true, 2026112800, 'local', 'incidencias');
    }

    if ($oldversion < 2026112810) {
        $table = new xmldb_table('local_incidencias');
        if ($dbman->table_exists($table)) {
            $fields = [
                ['timemodified', XMLDB_TYPE_INTEGER, '10'],
                ['timeresolved', XMLDB_TYPE_INTEGER, '10'],
                ['modifiedby', XMLDB_TYPE_INTEGER, '10'],
                ['resolvedby', XMLDB_TYPE_INTEGER, '10'],
            ];
            foreach ($fields as [$name, $type, $length]) {
                $field = new xmldb_field($name, $type, $length, null, false);
                if (!$dbman->field_exists($table, $field)) {
                    $dbman->add_field($table, $field);
                }
            }

            $keys = [
                ['fk_modifiedby', ['modifiedby'], 'user', ['id']],
                ['fk_resolvedby', ['resolvedby'], 'user', ['id']],
            ];
            foreach ($keys as [$name, $fields, $reftable, $reffields]) {
                $key = new xmldb_key($name, XMLDB_KEY_FOREIGN, $fields, $reftable, $reffields);
                if (!$dbman->find_key_name($table, $key)) {
                    $dbman->add_key($table, $key);
                }
            }
        }

        upgrade_plugin_savepoint(true, 2026112810, 'local', 'incidencias');
    }

    if ($oldversion < 2026112811) {
        $table = new xmldb_table('local_incidencias_navilens');
        if ($dbman->table_exists($table)) {
            $fields = [
                ['estado', XMLDB_TYPE_CHAR, '50', 'abierta'],
                ['cursoid', XMLDB_TYPE_INTEGER, '10', null],
                ['grupoid', XMLDB_TYPE_INTEGER, '10', null],
                ['timemodified', XMLDB_TYPE_INTEGER, '10', null],
                ['timeresolved', XMLDB_TYPE_INTEGER, '10', null],
                ['managedby', XMLDB_TYPE_INTEGER, '10', null],
            ];
            foreach ($fields as [$name, $type, $length, $default]) {
                $field = new xmldb_field($name, $type, $length, null, $name === 'estado', false, $default);
                if (!$dbman->field_exists($table, $field)) {
                    $dbman->add_field($table, $field);
                }
            }

            $keys = [
                ['fk_cursoid', ['cursoid'], 'course', ['id']],
                ['fk_grupoid', ['grupoid'], 'groups', ['id']],
                ['fk_managedby', ['managedby'], 'user', ['id']],
            ];
            foreach ($keys as [$name, $fields, $reftable, $reffields]) {
                $key = new xmldb_key($name, XMLDB_KEY_FOREIGN, $fields, $reftable, $reffields);
                if (!$dbman->find_key_name($table, $key)) {
                    $dbman->add_key($table, $key);
                }
            }

            $index = new xmldb_index('estado_idx', XMLDB_INDEX_NOTUNIQUE, ['estado']);
            if (!$dbman->find_index_name($table, $index)) {
                $dbman->add_index($table, $index);
            }
            $index = new xmldb_index('scope_idx', XMLDB_INDEX_NOTUNIQUE, ['cursoid', 'grupoid']);
            if (!$dbman->find_index_name($table, $index)) {
                $dbman->add_index($table, $index);
            }
        }

        upgrade_plugin_savepoint(true, 2026112811, 'local', 'incidencias');
    }

    if ($oldversion < 2026112812) {
        $groupfields = [
            'local_incidencias' => [
                'field' => new xmldb_field('grupoid'),
                'indexes' => ['curso_grupo_idx'],
                'newindex' => ['curso_idx', ['cursoid']],
            ],
            'local_incidencias_navilens' => [
                'field' => new xmldb_field('grupoid'),
                'indexes' => ['scope_idx'],
                'newindex' => ['curso_idx', ['cursoid']],
            ],
        ];

        foreach ($groupfields as $tablename => $definition) {
            $table = new xmldb_table($tablename);
            if (!$dbman->table_exists($table)) {
                continue;
            }

            $groupfield = $definition['field'];
            if ($dbman->field_exists($table, $groupfield)) {
                $foreignkey = new xmldb_key('', XMLDB_KEY_FOREIGN, ['grupoid']);
                $foundkey = $dbman->find_key_name($table, $foreignkey);
                if ($foundkey) {
                    $dbman->drop_key($table, new xmldb_key($foundkey, XMLDB_KEY_FOREIGN, ['grupoid']));
                }
            }

            foreach ($definition['indexes'] as $indexname) {
                $index = new xmldb_index($indexname, XMLDB_INDEX_NOTUNIQUE, ['cursoid', 'grupoid']);
                $foundindex = $dbman->find_index_name($table, $index);
                if ($foundindex) {
                    $dbman->drop_index($table, new xmldb_index($foundindex, XMLDB_INDEX_NOTUNIQUE, ['cursoid', 'grupoid']));
                }
            }

            if ($dbman->field_exists($table, $groupfield)) {
                $dbman->drop_field($table, $groupfield);
            }

            [$newindexname, $newindexfields] = $definition['newindex'];
            $newindex = new xmldb_index($newindexname, XMLDB_INDEX_NOTUNIQUE, $newindexfields);
            if (!$dbman->find_index_name($table, $newindex)) {
                $dbman->add_index($table, $newindex);
            }
        }

        upgrade_plugin_savepoint(true, 2026112812, 'local', 'incidencias');
    }

    return true;
}
