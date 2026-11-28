<?php

defined('MOODLE_INTERNAL') || die();

$string['pluginname'] = 'Comunica+';
$string['settings'] = 'Comunica+ settings';
$string['speechenabled'] = 'Enable speech-to-text';
$string['speechenableddesc'] = 'Enable optional microphone transcription for the public report form. The main plugin flows do not require this service.';
$string['speechserviceurl'] = 'Speech service URL';
$string['speechserviceurldesc'] = 'Base HTTP(S) URL of the external transcription service. The plugin calls its /transcribe endpoint. Leave blank when speech-to-text is disabled.';

$string['privacy:metadata:local_incidencias'] = 'Course-scoped incidences and their participant relationships.';
$string['privacy:metadata:local_incidencias:cursoid'] = 'The course containing the incidence.';
$string['privacy:metadata:local_incidencias:incidencias'] = 'The incidence description or history text.';
$string['privacy:metadata:local_incidencias:gravedad'] = 'The incidence severity.';
$string['privacy:metadata:local_incidencias:estado'] = 'The incidence status.';
$string['privacy:metadata:local_incidencias:alumnocreaincidencia'] = 'The Moodle user id of the student who created the incidence, when applicable.';
$string['privacy:metadata:local_incidencias:profesorcreaincidencia'] = 'The Moodle user id of the teacher who created the incidence, when applicable.';
$string['privacy:metadata:local_incidencias:alumnoasociado'] = 'The Moodle user id of the student associated with the incidence, when applicable.';
$string['privacy:metadata:local_incidencias:timecreated'] = 'The time when the incidence was created.';
$string['privacy:metadata:local_incidencias:timemodified'] = 'The time when the incidence was last changed.';
$string['privacy:metadata:local_incidencias:timeresolved'] = 'The time when the incidence was marked resolved.';
$string['privacy:metadata:local_incidencias:modifiedby'] = 'The Moodle user who last changed the incidence.';
$string['privacy:metadata:local_incidencias:resolvedby'] = 'The Moodle user who marked the incidence resolved.';

$string['privacy:metadata:local_incidencias_navilens'] = 'Anonymous incidences submitted through the public Navilens flow, with optional operational assignment.';
$string['privacy:metadata:local_incidencias_navilens:ubicacion'] = 'The public Navilens location code.';
$string['privacy:metadata:local_incidencias_navilens:motivo'] = 'The reason selected in the public Navilens form.';
$string['privacy:metadata:local_incidencias_navilens:causa'] = 'The cause selected in the public Navilens form.';
$string['privacy:metadata:local_incidencias_navilens:texto'] = 'Optional text submitted in the public Navilens form.';
$string['privacy:metadata:local_incidencias_navilens:timecreated'] = 'The time when the public Navilens incidence was created.';
$string['privacy:metadata:local_incidencias_navilens:estado'] = 'The operational status of the Navilens incidence.';
$string['privacy:metadata:local_incidencias_navilens:cursoid'] = 'The explicitly assigned course, when an administrator has scoped the report.';
$string['privacy:metadata:local_incidencias_navilens:timemodified'] = 'The time when the Navilens incidence was last managed.';
$string['privacy:metadata:local_incidencias_navilens:timeresolved'] = 'The time when the Navilens incidence was marked resolved.';
$string['privacy:metadata:local_incidencias_navilens:managedby'] = 'The Moodle user who last managed the Navilens incidence.';

$string['privacy:metadata:speech_service'] = 'The anonymous speech service receives temporary audio for transcription and returns text to the browser. Audio is not stored by this plugin.';
$string['privacy:metadata:speech_service:audio'] = 'Temporary audio submitted for speech-to-text processing.';
$string['privacy:metadata:speech_service:transcription'] = 'The transcription returned by the speech service.';
$string['privacy:path_incidents'] = 'Incidents';
