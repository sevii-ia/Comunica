# Comunica+

Moodle `local_incidencias` plugin for student reports, teacher follow-up and anonymous NaviLens reports.

## Installation

1. Open **Site administration**.
2. Go to **Plugins → Install plugins**.
3. Upload the `local_incidencias_<version>.zip` package.
4. Complete the Moodle upgrade.

The plugin is installed at `local/incidencias/`.

Core workflows do not require Docker, Python, FastAPI or Whisper.

## Browser dictation

The public NaviLens report form uses the browser `SpeechRecognition` API (or
`webkitSpeechRecognition`) when available. Recognition follows the current
Moodle page language and inserts final transcript segments into the editable
description field. Interim text is announced through the live status region;
no audio file is uploaded by the active plugin flow.

Browsers without speech recognition keep the text field fully usable and hide
the optional dictation control. The old `speech.php`, `speech/` and Docker
speech service remain only as legacy/development artifacts and are not called
by the active dictation flow.

## Uninstall

Use the standard Moodle **Plugins overview → local_incidencias → Uninstall** flow. Moodle removes the plugin-owned database objects and configuration.
