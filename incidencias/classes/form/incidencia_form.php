<?php
namespace local_incidencias\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

class incidencia_form extends \moodleform {

    public function definition() {
        global $DB, $USER;

        $mform = $this->_form;
        $perfil = $this->_customdata['perfil'] ?? 'alumno';

        $mform->addElement('hidden', 'perfil', $perfil);
        $mform->setType('perfil', PARAM_ALPHA);

        // 1. Grupo (obligatorio).
        $grupos = $DB->get_records_menu('groups', null, 'name ASC', 'id, name');
        if (empty($grupos)) {
            $grupos = [0 => 'No hay grupos creados en Moodle'];
        }
        $mform->addElement('select', 'groupid', 'Grupo *', $grupos);
        $mform->addRule('groupid', 'Debes seleccionar un grupo válido', 'required', null, 'client');
        $mform->addRule('groupid', 'Debes seleccionar un grupo válido', 'nonzero', null, 'client');

        // 2. Identificador según rol.
        if ($perfil === 'alumno') {
            $mform->addElement('text', 'userid', 'AlumnoId (Tu ID de usuario)');
            $mform->setType('userid', PARAM_INT);
            $mform->setDefault('userid', $USER->id);
            $mform->addRule('userid', 'El AlumnoId debe ser numérico', 'numeric', null, 'client');
        } else {
            $mform->addElement('text', 'teacherid', 'ProfesorId (Tu ID de usuario)');
            $mform->setType('teacherid', PARAM_INT);
            $mform->setDefault('teacherid', $USER->id);
            $mform->addRule('teacherid', 'El ProfesorId debe ser numérico', 'numeric', null, 'client');
        }

        // 3. Gravedad (obligatorio).
        $gravedades = [
            'leve'     => 'Leve',
            'moderada' => 'Moderada',
            'grave'    => 'Grave',
        ];
        $mform->addElement('select', 'gravedad', 'Gravedad *', $gravedades);
        $mform->addRule('gravedad', 'La gravedad es obligatoria', 'required', null, 'client');

        // 4. Estado (obligatorio).
        $estados = [
            'abierta'    => 'Abierta',
            'en_proceso' => 'En proceso',
            'resuelta'   => 'Resuelta',
        ];
        $mform->addElement('select', 'estado', 'Estado *', $estados);
        $mform->setDefault('estado', 'abierta');
        $mform->addRule('estado', 'El estado es obligatorio', 'required', null, 'client');

        // 5. Descripción (opcional).
        $mform->addElement('textarea', 'descripcion', 'Descripción (opcional)', ['rows' => 4, 'cols' => 50]);
        $mform->setType('descripcion', PARAM_TEXT);

        $this->add_action_buttons(true, 'Guardar incidencia');
    }
}