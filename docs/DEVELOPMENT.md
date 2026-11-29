# Desarrollo y mantenimiento

## Organización del repositorio

```text
local/incidencias/ plugin Moodle local
mod/            código auxiliar/experimental relacionado con Moodle
speech/         servicio FastAPI + faster-whisper legacy
scripts/        empaquetado y verificaciones del repositorio
dist/           artefactos ZIP generados
docs/           documentación de arquitectura, instalación y uso
```

Dentro de `local/incidencias/`, las páginas se separan por flujo (`alumno/`,
`profesor/` y raíz pública), mientras que `templates/` contiene las vistas
Mustache con interacción JavaScript.

## Convenciones del código actual

- Las páginas cargan el contexto Moodle antes de consultar o escribir.
- La autenticación se hace con `require_login()` en flujos autenticados.
- Las mutaciones POST usan `require_sesskey()` o la comprobación equivalente
  del flujo.
- Las consultas usan Moodle DML y parámetros, no SQL interpolado para valores
  de usuario.
- Las etiquetas visibles se obtienen mediante `get_string()` y se mantienen en
  `lang/en/` y `lang/es/`.
- Los datos de plantilla se pasan a Mustache desde el PHP que controla cada
  página.
- El acceso a registros se limita al curso calculado por las funciones de
  autorización antes de consultar o modificar.

## Cambios de templates y JavaScript

El JavaScript activo está embebido en las plantillas Mustache. Si se modifica
un bloque:

1. Mantener `type="button"` en controles que no envían formularios.
2. Mantener estados accesibles mediante `aria-live` y `aria-pressed` donde ya
   existan.
3. Escapar contenido dinámico antes de insertarlo como texto.
4. Mantener headings, labels, botones nativos y foco semántico para VoiceOver,
   TalkBack y NVDA.
5. Mantener separado el dictado STT del comportamiento del lector de pantalla.
6. No añadir lectura TTS personalizada, botones `Escuchar`/`Parar` ni habla
   automática.
7. Preservar `aria-live` para los estados de dictado donde ya exista.

El STT público usa directamente `SpeechRecognition` o
`webkitSpeechRecognition`. No reintroducir MediaRecorder, Blob, FormData ni la
llamada a `speech.php` en el flujo browser actual sin una decisión explícita de
arquitectura.

## Base de datos

La fuente de instalación es `local/incidencias/db/install.xml`. Las dos tablas
principales son:

- `local_incidencias`: incidencias asociadas a un curso, con descripción,
  gravedad, estado, referencias de usuarios y timestamps de ciclo de vida.
- `local_incidencias_navilens`: avisos públicos con ubicación, motivo, causa,
  texto opcional, estado, curso asignado y usuario gestor.

Si se cambia el esquema, la migración debe implementarse con el mecanismo
XMLDB de Moodle y probarse en una instalación existente; no basta con cambiar
`install.xml`.

## Tests y verificaciones disponibles

Tests Moodle PHPUnit presentes:

```text
local/incidencias/tests/lifecycle_test.php
local/incidencias/tests/privacy/provider_test.php
```

No hay suite de navegador JavaScript en el repositorio. Sin una instalación
Moodle con PHPUnit no se puede ejecutar aquí una prueba completa de request,
DB, permisos o renderizado.

Comprobaciones estáticas útiles desde PowerShell:

```powershell
# Extraer los bloques JavaScript de las tres plantillas y validarlos con Node.

# Comprobar whitespace accidental en el diff.
git diff --check

# Generar el paquete Moodle.
powershell.exe -NoProfile -ExecutionPolicy Bypass `
  -File .\scripts\build-plugin-package.ps1
```

El script de package valida la estructura del ZIP y excluye tests, `leng/`,
metadata git y el servicio speech del plugin empaquetado.

## Versionado y release

El número efectivo se toma de `local/incidencias/version.php`:

```php
$plugin->component = 'local_incidencias';
$plugin->version   = YYYYMMDDXX;
```

Tras cambios instalables se debe incrementar la versión, construir el ZIP y
comprobar que el archivo generado coincide con esa versión. El repositorio no
incluye una pipeline CI ni un workflow de deployment identificado.

## Legacy speech

Los siguientes elementos forman una implementación conservada y no el camino
activo de dictado:

- `local/incidencias/speech.php`;
- `local/incidencias/publiclib.php::local_incidencias_speech_service_url()`;
- opciones `speechenabled` y `speechserviceurl`;
- `speech/app.py`;
- `speech/Dockerfile`;
- `speech/requirements.txt`;
- servicio `speech` en `docker-compose.yml`.

No se marcan como código sin referencias: sus callers y dependencias existen.
Sí deben tratarse como legacy/development porque el formulario público actual
usa la API de reconocimiento del navegador y no los llama.

## Dependencias externas

- Moodle core y sus APIs de contexto, DML, Cache, Privacy, File/Output donde
  Moodle las proporcione; el flujo actual no tiene un upload activo de archivos
  de incidencia.
- API browser `SpeechRecognition` para dictado opcional.
- FastAPI, Uvicorn, python-multipart y faster-whisper solo para el servicio
  speech legacy/development.
- MariaDB en el entorno Docker local.

## Checklist de cambio seguro

Antes de entregar un cambio:

1. Confirmar callers de cada función modificada con búsqueda de referencias.
2. Confirmar que las claves nuevas existen en inglés y español.
3. Revisar que la autorización se ejecuta antes de la consulta sensible.
4. Revisar `sesskey` en cada POST autenticado.
5. Ejecutar los tests Moodle disponibles si hay Moodle configurado.
6. Validar sintaxis JavaScript de las plantillas modificadas.
7. Ejecutar `git diff --check`.
8. Regenerar el ZIP y revisar su contenido.

