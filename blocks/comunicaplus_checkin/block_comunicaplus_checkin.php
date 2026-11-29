<?php
/**
 * Comunica+ Dashboard check-in block component.
 *
 * @package    block_comunicaplus_checkin
 * @copyright  2026 Comunica+
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/**
 * Dashboard shortcut for the Comunica+ check-in flows.
 */
class block_comunicaplus_checkin extends block_base {

    /**
     * Set the block title.
     *
     * @return void
     */
    public function init() {
        $this->title = get_string('pluginname', 'block_comunicaplus_checkin');
    }

    /**
     * The block is intended for the Moodle dashboard only.
     *
     * @return array<string, bool>
     */
    public function applicable_formats() {
        return [
            'my' => true,
            'all' => false,
        ];
    }

    /**
     * Render the shortcut for the current Comunica+ actor mode.
     *
     * @return stdClass
     */
    public function get_content() {
        global $CFG, $PAGE, $USER;

        if ($this->content !== null) {
            return $this->content;
        }

        $this->content = new stdClass();
        $this->content->text = '';
        $this->content->footer = '';

        if (!isloggedin() || isguestuser()) {
            return $this->content;
        }

        require_once($CFG->dirroot . '/local/incidencias/lib.php');
        require_once($CFG->dirroot . '/local/incidencias/profesor/queries.php');

        $isdefaultdashboard = $PAGE->url
            && $PAGE->url->get_path() === '/my/indexsys.php';
        $isediting = method_exists($PAGE, 'user_is_editing') && $PAGE->user_is_editing();
        if ($isdefaultdashboard && $isediting) {
            $this->content->text = $this->render_default_dashboard_preview();
            return $this->content;
        }

        $esadmin = is_siteadmin((int)$USER->id);
        if ($esadmin || local_incidencias_user_is_profesor()) {
            $this->content->text = $this->render_teacher_content($esadmin);
            return $this->content;
        }

        if (!function_exists('local_incidencias_user_is_student')
                || !local_incidencias_user_is_student()) {
            return $this->content;
        }

        $choices = [
            [
                'mood' => 'green',
                'icon' => '🙂',
                'label' => get_string('mood_good', 'block_comunicaplus_checkin'),
                'class' => 'is-green',
            ],
            [
                'mood' => 'yellow',
                'icon' => '😐',
                'label' => get_string('mood_regular', 'block_comunicaplus_checkin'),
                'class' => 'is-yellow',
            ],
            [
                'mood' => 'red',
                'icon' => '☹️',
                'label' => get_string('mood_bad', 'block_comunicaplus_checkin'),
                'class' => 'is-red',
            ],
        ];

        $links = '';
        foreach ($choices as $choice) {
            $url = new moodle_url('/local/incidencias/alumno/crear.php');
            $linkcontent = html_writer::tag('span', $choice['icon'], [
                'class' => 'comunicaplus-checkin__icon',
                'aria-hidden' => 'true',
            ]);
            $linkcontent .= html_writer::tag('span', $choice['label'], [
                'class' => 'comunicaplus-checkin__label',
            ]);
            $links .= html_writer::start_tag('form', [
                'method' => 'get',
                'action' => $url->out(false),
                'class' => 'comunicaplus-checkin__choice-form',
            ]);
            $links .= html_writer::tag('button', $linkcontent, [
                'type' => 'submit',
                'name' => 'initialmood',
                'value' => $choice['mood'],
                'class' => 'comunicaplus-checkin__choice ' . $choice['class'],
            ]);
            $links .= html_writer::end_tag('form');
        }

        $titleid = 'comunicaplus-checkin-title-' . $this->instance->id;
        $content = html_writer::start_tag('section', [
            'class' => 'comunicaplus-checkin',
            'aria-labelledby' => $titleid,
        ]);
        $content .= html_writer::tag('h3', get_string('checkin_title', 'block_comunicaplus_checkin'), [
            'id' => $titleid,
            'class' => 'comunicaplus-checkin__title',
        ]);
        $content .= html_writer::tag('p', get_string('checkin_description', 'block_comunicaplus_checkin'), [
            'class' => 'comunicaplus-checkin__description',
        ]);
        $content .= html_writer::start_tag('div', [
            'class' => 'comunicaplus-checkin__choices',
            'role' => 'list',
        ]);
        $content .= $links;
        $content .= html_writer::end_tag('div');
        $content .= html_writer::end_tag('section');

        $this->content->text = $content;
        return $this->content;
    }

    /**
     * Render the teacher/admin selector and shortcut links.
     *
     * @param bool $esadmin Whether the current user is a site administrator.
     * @return string
     */
    private function render_teacher_content(bool $esadmin): string {
        global $USER;

        $courseid = optional_param('comunicaplus_cursoid', 0, PARAM_INT);
        $studentid = optional_param('comunicaplus_alumnoid', 0, PARAM_INT);
        $continuar = optional_param('comunicaplus_continuar', 0, PARAM_BOOL);
        $courses = local_incidencias_get_courses($USER, $esadmin);
        if (!isset($courses[$courseid])) {
            $courseid = 0;
        }

        $students = [];
        if ($courseid > 0) {
            $students = local_incidencias_get_quick_students($USER, $esadmin, $courseid, '', 1000);
        }

        $selectedstudent = null;
        foreach ($students as $student) {
            if ((int)$student->userid === $studentid) {
                $selectedstudent = $student;
                break;
            }
        }
        if (!$selectedstudent) {
            $studentid = 0;
            $continuar = false;
        }

        $courseoptions = [0 => get_string('teacher_select_course', 'block_comunicaplus_checkin')];
        foreach ($courses as $course) {
            $courseoptions[(int)$course->id] = format_string($course->shortname ?: $course->fullname);
        }
        $studentoptions = [0 => get_string('teacher_select_student', 'block_comunicaplus_checkin')];
        foreach ($students as $student) {
            $studentoptions[(int)$student->userid] = fullname($student);
        }

        $titleid = 'comunicaplus-checkin-title-' . $this->instance->id;
        $content = html_writer::start_tag('section', [
            'class' => 'comunicaplus-checkin',
            'aria-labelledby' => $titleid,
        ]);
        $content .= html_writer::tag('h3', get_string('teacher_checkin_title', 'block_comunicaplus_checkin'), [
            'id' => $titleid,
            'class' => 'comunicaplus-checkin__title',
        ]);
        $content .= html_writer::tag('p', get_string('teacher_checkin_description', 'block_comunicaplus_checkin'), [
            'class' => 'comunicaplus-checkin__description',
        ]);
        $content .= html_writer::start_tag('form', [
            'method' => 'get',
            'action' => (new moodle_url('/my/'))->out(false),
            'class' => 'comunicaplus-checkin__teacher-form',
        ]);
        $content .= html_writer::start_tag('label', [
            'for' => 'comunicaplus-checkin-course-' . $this->instance->id,
        ]);
        $content .= html_writer::tag('span', get_string('teacher_course', 'block_comunicaplus_checkin'));
        $content .= html_writer::select($courseoptions, 'comunicaplus_cursoid', $courseid, false, [
            'id' => 'comunicaplus-checkin-course-' . $this->instance->id,
        ]);
        $content .= html_writer::end_tag('label');
        $content .= html_writer::tag('button', get_string('teacher_show_students', 'block_comunicaplus_checkin'), [
            'type' => 'submit',
            'class' => 'comunicaplus-checkin__submit',
        ]);
        $content .= html_writer::end_tag('form');

        if ($courseid <= 0) {
            $content .= html_writer::end_tag('section');
            return $content;
        }

        $content .= html_writer::start_tag('form', [
            'method' => 'get',
            'action' => (new moodle_url('/my/'))->out(false),
            'class' => 'comunicaplus-checkin__teacher-form comunicaplus-checkin__teacher-form--student',
        ]);
        $content .= html_writer::empty_tag('input', [
            'type' => 'hidden',
            'name' => 'comunicaplus_cursoid',
            'value' => $courseid,
        ]);
        $content .= html_writer::start_tag('label', [
            'for' => 'comunicaplus-checkin-student-' . $this->instance->id,
        ]);
        $content .= html_writer::tag('span', get_string('teacher_student', 'block_comunicaplus_checkin'));
        $content .= html_writer::select($studentoptions, 'comunicaplus_alumnoid', $studentid, false, [
            'id' => 'comunicaplus-checkin-student-' . $this->instance->id,
        ]);
        $content .= html_writer::end_tag('label');
        $content .= html_writer::tag('button', get_string(
            $continuar ? 'teacher_change_student' : 'teacher_continue',
            'block_comunicaplus_checkin'
        ), [
            'type' => 'submit',
            'class' => 'comunicaplus-checkin__submit',
            'name' => 'comunicaplus_continuar',
            'value' => $continuar ? '0' : '1',
        ]);
        $content .= html_writer::end_tag('form');

        if ($courseid > 0 && empty($students)) {
            $content .= html_writer::tag('p', get_string('teacher_no_students', 'block_comunicaplus_checkin'), [
                'class' => 'comunicaplus-checkin__message',
            ]);
        } elseif ($selectedstudent && $continuar) {
            $content .= $this->render_teacher_mood_choices($courseid, $studentid);
        }

        $content .= html_writer::end_tag('section');
        return $content;
    }

    /**
     * Render the neutral preview shown while editing the system dashboard.
     *
     * @return string
     */
    private function render_default_dashboard_preview(): string {
        $titleid = 'comunicaplus-checkin-preview-' . $this->instance->id;
        $content = html_writer::start_tag('section', [
            'class' => 'comunicaplus-checkin',
            'aria-labelledby' => $titleid,
        ]);
        $content .= html_writer::tag('h3', get_string('preview_title', 'block_comunicaplus_checkin'), [
            'id' => $titleid,
            'class' => 'comunicaplus-checkin__title',
        ]);
        $content .= html_writer::tag('p', get_string('preview_intro', 'block_comunicaplus_checkin'), [
            'class' => 'comunicaplus-checkin__description',
        ]);
        $items = [
            get_string('preview_student', 'block_comunicaplus_checkin'),
            get_string('preview_teacher', 'block_comunicaplus_checkin'),
        ];
        $content .= html_writer::start_tag('ul', ['class' => 'comunicaplus-checkin__preview-list']);
        foreach ($items as $item) {
            $content .= html_writer::tag('li', $item);
        }
        $content .= html_writer::end_tag('ul');
        $content .= html_writer::end_tag('section');
        return $content;
    }

    /**
     * Render teacher/admin mood links to the existing seguimiento flow.
     *
     * @param int $courseid Authorized course id.
     * @param int $studentid Validated student id.
     * @return string
     */
    private function render_teacher_mood_choices(int $courseid, int $studentid): string {
        $choices = [
            ['mood' => 'green', 'icon' => '🙂', 'label' => get_string('mood_good', 'block_comunicaplus_checkin'), 'class' => 'is-green'],
            ['mood' => 'yellow', 'icon' => '😐', 'label' => get_string('mood_regular', 'block_comunicaplus_checkin'), 'class' => 'is-yellow'],
            ['mood' => 'red', 'icon' => '☹️', 'label' => get_string('mood_bad', 'block_comunicaplus_checkin'), 'class' => 'is-red'],
        ];
        $links = '';
        foreach ($choices as $choice) {
            $url = new moodle_url('/local/incidencias/profesor/seguimiento.php');
            $linkcontent = html_writer::tag('span', $choice['icon'], [
                'class' => 'comunicaplus-checkin__icon',
                'aria-hidden' => 'true',
            ]);
            $linkcontent .= html_writer::tag('span', $choice['label'], [
                'class' => 'comunicaplus-checkin__label',
            ]);
            $links .= html_writer::start_tag('form', [
                'method' => 'get',
                'action' => $url->out(false),
                'class' => 'comunicaplus-checkin__choice-form',
            ]);
            $links .= html_writer::empty_tag('input', [
                'type' => 'hidden',
                'name' => 'cursoid',
                'value' => $courseid,
            ]);
            $links .= html_writer::empty_tag('input', [
                'type' => 'hidden',
                'name' => 'alumnoid',
                'value' => $studentid,
            ]);
            $links .= html_writer::tag('button', $linkcontent, [
                'type' => 'submit',
                'name' => 'initialmood',
                'value' => $choice['mood'],
                'class' => 'comunicaplus-checkin__choice ' . $choice['class'],
            ]);
            $links .= html_writer::end_tag('form');
        }
        $titleid = 'comunicaplus-checkin-mood-title-' . $this->instance->id;
        $content = html_writer::start_tag('section', [
            'class' => 'comunicaplus-checkin__mood-step',
            'aria-labelledby' => $titleid,
        ]);
        $content .= html_writer::tag('h4', get_string('teacher_mood_title', 'block_comunicaplus_checkin'), [
            'id' => $titleid,
            'class' => 'comunicaplus-checkin__mood-title',
            'tabindex' => '-1',
        ]);
        $content .= html_writer::start_tag('div', [
            'class' => 'comunicaplus-checkin__choices',
            'role' => 'list',
            'aria-label' => get_string('teacher_choose_mood', 'block_comunicaplus_checkin'),
        ]);
        $content .= $links;
        $content .= html_writer::end_tag('div');
        $content .= html_writer::end_tag('section');
        $content .= html_writer::script(
            "(function(){var h=document.getElementById('" . $titleid . "');"
            . "if(h){h.focus({preventScroll:true});}})();"
        );
        return $content;
    }
}
