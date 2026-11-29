<?php
/**
 * Comunica+ local Moodle plugin component.
 *
 * @package    local_incidencias
 * @copyright  2026 Comunica+
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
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

/**
 * Register the language strings used by the inline interactive flows.
 *
 * This uses Moodle's normal string cache; it is not a second translation
 * system. The templates retrieve the registered values through M.util.
 *
 * @return void
 */
function local_incidencias_require_js_strings(): void {
    global $PAGE;

    $PAGE->requires->strings_for_js([
        'action_back', 'action_change_answers',
        'action_change_student', 'action_send_now', 'action_save_followup',
        'student_adult_tutor', 'student_adult_orientation', 'student_adult_family',
        'student_q_good', 'student_q_recess_with', 'student_q_talk', 'student_q_talk_today',
        'student_q_regular', 'student_q_what_happened', 'student_q_what_now',
        'student_q_where_now', 'student_q_tell_who', 'student_hint_face',
        'student_hint_drawing', 'student_option_play', 'student_option_friends',
        'student_option_learn', 'student_option_home', 'student_option_alone',
        'student_option_did_not_go_out', 'student_option_no_thanks',
        'student_option_class', 'student_option_playground', 'student_option_hall',
        'student_option_dining', 'student_option_bus', 'student_option_home_place',
        'student_option_laugh', 'student_option_push', 'student_option_insults',
        'student_option_afraid', 'student_option_argument',
        'student_option_nervous', 'student_option_tired', 'student_option_dont_know',
        'student_option_something_else', 'student_option_talk_adult',
        'student_option_quiet_place', 'student_option_tell_what',
        'student_option_not_now', 'student_summary_good', 'student_summary_good_detail',
        'student_summary_recess', 'student_summary_talk', 'student_summary_regular',
        'student_summary_where', 'student_summary_what', 'student_summary_support',
        'student_summary_quiet', 'student_summary_not_now', 'student_summary_tell',
        'student_label_add_more', 'student_placeholder_comment', 'student_comment_help',
        'student_title_thanks', 'student_message_ready', 'student_note_wait',
        'student_note_no_explain', 'student_message_contact', 'student_note_ask_help',
        'student_note_shared', 'student_message_glad', 'student_ok',
        'student_ok_no_problem', 'student_message_quiet', 'student_message_not_now',
        'student_hint_support', 'student_title_thanks_short', 'student_today_title',
        'severity_green_short', 'severity_yellow_short', 'severity_red_short',
        'teacher_adult_tutor', 'teacher_adult_orientation', 'teacher_adult_family',
        'teacher_followup_question', 'teacher_followup_priority',
        'teacher_q_good', 'teacher_q_recess_with', 'teacher_q_talk',
        'teacher_q_regular', 'teacher_q_what_happened', 'teacher_q_what_now',
        'teacher_q_where_now', 'teacher_q_treat', 'teacher_q_talk_who',
        'teacher_hint_face', 'teacher_hint_choose_need', 'teacher_hint_option',
        'teacher_action_talk_adult', 'teacher_action_quiet_place',
        'teacher_action_tell_what', 'teacher_action_not_now', 'teacher_summary_badge_red',
        'teacher_summary_badge_yellow', 'teacher_summary_badge_green',
        'teacher_option_play', 'teacher_option_friends', 'teacher_option_learn',
        'teacher_option_home', 'teacher_option_alone', 'teacher_option_did_not_go_out',
        'teacher_option_no_thanks', 'teacher_option_class', 'teacher_option_playground',
        'teacher_option_hall', 'teacher_option_dining', 'teacher_option_bus',
        'teacher_option_home_place', 'teacher_option_laughed', 'teacher_option_argument',
        'teacher_option_nervous', 'teacher_option_tired', 'teacher_option_dont_know',
        'teacher_option_push', 'teacher_option_isolation', 'teacher_option_insults',
        'teacher_option_afraid', 'teacher_option_other', 'teacher_option_outside',
        'teacher_summary_good', 'teacher_summary_positive', 'teacher_summary_recess',
        'teacher_summary_talk', 'teacher_summary_regular', 'teacher_summary_place',
        'teacher_summary_reason', 'teacher_summary_priority', 'teacher_summary_quiet',
        'teacher_summary_observation', 'teacher_summary_what', 'teacher_summary_where',
        'teacher_summary_referral',
        'teacher_summary_title', 'teacher_summary_hint', 'teacher_history_label',
        'teacher_history_help',
        'public_dictate', 'dictation_start', 'dictation_stop',
        'dictation_listening', 'dictation_interim', 'dictation_finalizing',
        'dictation_ready', 'dictation_no_speech', 'dictation_microphone_denied',
        'dictation_unavailable', 'dictation_error',
    ], 'local_incidencias');
}

/**
 * Return course ids where the user has a student role relationship and is enrolled.
 *
 * @param int|null $userid User id, or current user when omitted.
 * @return int[]
 */
function local_incidencias_get_student_course_ids(?int $userid = null): array {
    global $DB, $USER;

    $userid = $userid ?? (int)$USER->id;
    $records = $DB->get_records_sql(
        "SELECT DISTINCT ctx.instanceid AS courseid
           FROM {context} ctx
           JOIN {role_assignments} ra ON ra.contextid = ctx.id AND ra.userid = :userid
           JOIN {role} r ON r.id = ra.roleid
          WHERE ctx.contextlevel = :contextcourse
            AND (r.archetype = 'student' OR r.shortname = 'student')",
        [
            'userid' => $userid,
            'contextcourse' => CONTEXT_COURSE,
        ]
    );

    $courseids = [];
    foreach ($records as $record) {
        $courseid = (int)$record->courseid;
        $context = context_course::instance($courseid);
        if (is_enrolled($context, $userid, '', true)) {
            $courseids[] = $courseid;
        }
    }

    return array_values(array_unique($courseids));
}

/**
 * Return whether the current user is a student in at least one course.
 *
 * @return bool
 */
function local_incidencias_user_is_student(): bool {
    global $USER;

    require_login();

    return !isguestuser() && !empty(local_incidencias_get_student_course_ids((int)$USER->id));
}

/**
 * Require the current user to be an enrolled student actor.
 *
 * @return void
 * @throws moodle_exception
 */
function local_incidencias_require_student(): void {
    if (!local_incidencias_user_is_student()) {
        throw new moodle_exception(
            'nopermissions',
            'error',
            new moodle_url('/'),
            get_string('permission_student_area', 'local_incidencias')
        );
    }
}

/**
 * Return course ids where a non-admin teacher has the required capability.
 *
 * @param int $userid User id.
 * @return int[]
 */
function local_incidencias_get_teacher_course_ids(int $userid): array {
    $courses = get_user_capability_course('mod/assign:grade', $userid, false);
    $courseids = [];

    if (empty($courses)) {
        return [];
    }

    foreach ($courses as $course) {
        $courseids[] = (int)(is_object($course) ? $course->id : $course);
    }

    return array_values(array_unique(array_filter($courseids)));
}

/**
 * Check teacher capability in a specific course context.
 *
 * @param int $userid User id.
 * @param int $courseid Course id.
 * @return bool
 */
function local_incidencias_user_can_teacher_course(int $userid, int $courseid): bool {
    global $DB;

    if ($courseid <= 0 || !$DB->record_exists('course', ['id' => $courseid])) {
        return false;
    }

    if (is_siteadmin($userid)) {
        return true;
    }

    return has_capability(
        'mod/assign:grade',
        context_course::instance($courseid),
        $userid,
        false
    );
}

/**
 * Require teacher capability in one course.
 *
 * @param int $courseid Course id.
 * @return void
 * @throws moodle_exception
 */
function local_incidencias_require_teacher_course_access(int $courseid): void {
    global $USER;

    require_login();

    if (!local_incidencias_user_can_teacher_course((int)$USER->id, $courseid)) {
        throw new moodle_exception(
            'nopermissions',
            'error',
            new moodle_url('/'),
            get_string('permission_requested_course', 'local_incidencias')
        );
    }
}

/**
 * Check whether the current user has teacher access anywhere.
 *
 * @return bool
 */
function local_incidencias_user_is_profesor(): bool {
    global $USER;

    require_login();

    if (isguestuser()) {
        return false;
    }

    if (is_siteadmin($USER->id)) {
        return true;
    }

    return !empty(local_incidencias_get_teacher_course_ids((int)$USER->id));
}

/**
 * Require access to the teacher area.
 *
 * @throws moodle_exception
 */
function local_incidencias_require_profesor(): void {
    if (!local_incidencias_user_is_profesor()) {
        throw new moodle_exception(
            'nopermissions',
            'error',
            new moodle_url('/'),
            get_string('permission_teacher_panel', 'local_incidencias')
        );
    }
}

/**
 * Return the server-side incident lifecycle allowlist.
 *
 * Reopening a resolved incident means returning it to follow-up. There is no
 * direct resolved-to-open transition; a record must be actively followed up
 * before it can be considered open again.
 *
 * @return array<string, string[]>
 */
function local_incidencias_allowed_transitions(): array {
    return [
        'abierta' => ['en_proceso', 'resuelta'],
        'en_proceso' => ['abierta', 'resuelta'],
        'resuelta' => ['en_proceso'],
    ];
}

/**
 * Validate one lifecycle transition without trusting client-provided labels.
 *
 * @param string $current Current database status.
 * @param string $requested Requested next status.
 * @return bool
 */
function local_incidencias_validate_transition(string $current, string $requested): bool {
    $transitions = local_incidencias_allowed_transitions();
    return isset($transitions[$current]) && in_array($requested, $transitions[$current], true);
}

/**
 * Return a status label used by the management screens.
 *
 * @param string $status Status key.
 * @return string
 */
function local_incidencias_status_label(string $status): string {
    $labels = [
        'abierta' => 'status_pending',
        'en_proceso' => 'status_inprogress',
        'resuelta' => 'status_resolved',
    ];
    return isset($labels[$status])
        ? get_string($labels[$status], 'local_incidencias')
        : ucfirst(str_replace('_', ' ', $status));
}

/**
 * Return a localized display label for an incident severity key.
 *
 * @param string $severity Severity key stored in the database.
 * @return string
 */
function local_incidencias_severity_label(string $severity): string {
    $labels = [
        'grave' => 'severity_red_priority',
        'moderada' => 'severity_yellow_observation',
        'leve' => 'severity_green_normal',
    ];
    return isset($labels[$severity])
        ? get_string($labels[$severity], 'local_incidencias')
        : ucfirst($severity);
}

/**
 * Return an action label for a specific allowed transition.
 */
function local_incidencias_transition_label(string $current, string $requested): string {
    $labels = [
        'abierta:en_proceso' => 'transition_start',
        'abierta:resuelta' => 'transition_resolve',
        'en_proceso:abierta' => 'transition_reopen_pending',
        'en_proceso:resuelta' => 'transition_resolve',
        'resuelta:en_proceso' => 'transition_reopen',
    ];
    return isset($labels[$current . ':' . $requested])
        ? get_string($labels[$current . ':' . $requested], 'local_incidencias')
        : local_incidencias_status_label($requested);
}

/**
 * Update one lifecycle row with an optimistic conditional write.
 *
 * Moodle's portable DML API exposes execute() as a boolean and does not expose
 * affected-row counts consistently. The WHERE clause is therefore conditional
 * on the expected status, and the updated audit fields are checked immediately
 * afterwards. A different current status can never be overwritten.
 *
 * @param string $table Controlled plugin table name.
 * @param int $id Record id.
 * @param string $expected Current status captured by the form.
 * @param string $requested Requested next status.
 * @param int $actorid Current Moodle user id.
 * @return bool True when the postcondition confirms this update.
 */
function local_incidencias_update_lifecycle_record(
    string $table,
    int $id,
    string $expected,
    string $requested,
    int $actorid
): bool {
    global $DB;

    $definitions = [
        'local_incidencias' => [
            'actorfield' => 'modifiedby',
            'selectfields' => 'id, estado, timemodified, modifiedby, timeresolved, resolvedby',
        ],
        'local_incidencias_navilens' => [
            'actorfield' => 'managedby',
            'selectfields' => 'id, estado, timemodified, managedby, timeresolved',
        ],
    ];
    if (!isset($definitions[$table])) {
        throw new coding_exception('Unsupported lifecycle table.');
    }
    if (!local_incidencias_validate_transition($expected, $requested)) {
        return false;
    }

    $now = time();
    $timeresolved = $requested === 'resuelta' ? $now : null;
    $resolvedby = $requested === 'resuelta' ? $actorid : null;
    $actorfield = $definitions[$table]['actorfield'];
    $set = [
        'estado = :requestedstatus',
        'timemodified = :timemodified',
        $actorfield . ' = :actorid',
        'timeresolved = :timeresolved',
    ];
    $params = [
        'requestedstatus' => $requested,
        'timemodified' => $now,
        'actorid' => $actorid,
        'timeresolved' => $timeresolved,
        'recordid' => $id,
        'expectedstatus' => $expected,
    ];

    if ($table === 'local_incidencias') {
        $set[] = 'resolvedby = :resolvedby';
        $params['resolvedby'] = $resolvedby;
    }

    $DB->execute(
        'UPDATE {' . $table . '} SET ' . implode(', ', $set)
            . ' WHERE id = :recordid AND estado = :expectedstatus',
        $params
    );

    $record = $DB->get_record($table, ['id' => $id], $definitions[$table]['selectfields']);
    if (!$record
            || $record->estado !== $requested
            || (int)$record->timemodified !== $now
            || (int)$record->{$actorfield} !== $actorid
            || (int)($record->timeresolved ?? 0) !== (int)($timeresolved ?? 0)) {
        return false;
    }

    if ($table === 'local_incidencias'
            && (int)($record->resolvedby ?? 0) !== (int)($resolvedby ?? 0)) {
        return false;
    }

    return true;
}

/**
 * Throw one generic detail-access error for both missing and unauthorized ids.
 *
 * @return never
 */
function local_incidencias_throw_generic_detail_access(): never {
    throw new moodle_exception(
        'nopermissions',
        'error',
        new moodle_url('/'),
        get_string('permission_record', 'local_incidencias')
    );
}

/**
 * Enforce normal incident detail access without exposing authorization reasons.
 */
function local_incidencias_require_detail_access(int $courseid): void {
    try {
        local_incidencias_require_teacher_course_access($courseid);
    } catch (moodle_exception $exception) {
        local_incidencias_throw_generic_detail_access();
    }
}

/**
 * Require site-admin access for destructive normal-incident operations.
 *
 * @return void
 * @throws moodle_exception
 */
function local_incidencias_require_delete_access(): void {
    global $USER;

    require_login();
    if (!is_siteadmin($USER->id)) {
        local_incidencias_throw_generic_detail_access();
    }
}

/**
 * Enforce the separate NaviLens detail policy.
 */
function local_incidencias_require_navilens_access(stdClass $record, bool $esadmin): void {
    if ($esadmin) {
        return;
    }
    if (empty($record->cursoid)) {
        local_incidencias_throw_generic_detail_access();
    }
    local_incidencias_require_detail_access((int)$record->cursoid);
}

/**
 * Escape a plain scalar before inserting it into a detail-page HTML fragment.
 */
function local_incidencias_escape_plain($value): string {
    return s((string)$value);
}
