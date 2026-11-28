# Comunica+

Moodle `local_incidencias` plugin for student reports, teacher follow-up and anonymous NaviLens reports.

## Installation

1. Open **Site administration**.
2. Go to **Plugins → Install plugins**.
3. Upload the `local_incidencias_<version>.zip` package.
4. Complete the Moodle upgrade.

The plugin is installed at `local/incidencias/`.

Core workflows do not require Docker, Python, FastAPI or Whisper.

## Optional speech-to-text

Speech-to-text is disabled by default. Configure it at **Site administration → Plugins → Local plugins → Comunica+ settings** by enabling the checkbox and entering the external service base URL. The plugin calls `<configured-url>/transcribe`.

Leave the feature disabled or the URL blank when the service is unavailable. The text area remains usable and the microphone control is disabled.

## Uninstall

Use the standard Moodle **Plugins overview → local_incidencias → Uninstall** flow. Moodle removes the plugin-owned database objects and configuration.
