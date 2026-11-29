# Arquitectura actual de Comunica+

## Alcance

Comunica+ es un plugin local de Moodle con componente `local_incidencias`.
La implementación actual combina páginas PHP tradicionales, plantillas
Mustache con JavaScript inline, Moodle DML, Moodle Cache y las APIs de voz del
navegador.

El repositorio también contiene un servicio FastAPI basado en Whisper. Ese
servicio se conserva como integración legacy/development y no participa en el
dictado activo del formulario público.

## Mapa de componentes

```text
Usuario autenticado o informante anónimo
        │
        ▼
Entry point Moodle
  alumno/*.php | profesor/*.php | publico.php
        │
        ├── require_login / guest check / sesskey
        ├── autorización por curso y capability existente
        ├── lib.php, publiclib.php, profesor/queries.php
        │
        ├── Moodle DML ───────────────┐
        ├── Moodle Cache (público)     │
        ├── Moodle Privacy API        │
        └── navegador: TTS/STT        │
                                      ▼
                         Base de datos Moodle
                         local_incidencias
                         local_incidencias_navilens
                                      │
                                      ▼
                         Mustache / redirect / notice
```

## Puntos de entrada

- `incidencias/index.php`: entrada general del plugin y navegación hacia el
  área disponible para el usuario.
- `incidencias/alumno/index.php`: consulta del área del alumno.
- `incidencias/alumno/crear.php`: creación guiada de una incidencia del alumno.
- `incidencias/profesor/index.php`: entrada al panel docente.
- `incidencias/profesor/dashboard.php`: preparación de datos del panel.
- `incidencias/profesor/crear.php`: selección del curso y del alumno para una
  incidencia docente.
- `incidencias/profesor/seguimiento.php`: formulario y creación del seguimiento
  docente.
- `incidencias/profesor/incidencia.php`: detalle y operaciones sobre una
  incidencia existente.
- `incidencias/profesor/historial.php`: historial completo paginado con filtros
  y acciones por registro.
- `incidencias/profesor/estado_curso.php`: matriz completa de seis semanas,
  paginada por alumno.
- `incidencias/profesor/eliminar.php`: confirmación y eliminación POST de una
  incidencia normal, exclusiva para site administrators.
- `incidencias/profesor/navilens.php`: gestión docente/administrativa de avisos
  NaviLens.
- `incidencias/publico.php`: formulario público anónimo para NaviLens.
- `incidencias/speech.php`: endpoint separado de transcripción legacy; no es
  llamado por el flujo browser actual.
- `blocks/comunicaplus_checkin/block_comunicaplus_checkin.php`: bloque nativo
  del Dashboard que enlaza al flujo existente de creación del alumno.

## Capas y responsabilidades

### Páginas PHP

Las páginas validan parámetros, cargan contexto Moodle, comprueban acceso,
procesan POST con `sesskey`, consultan o escriben datos y renderizan una
plantilla. No existe un framework MVC separado.

### Lógica compartida

- `incidencias/lib.php`: autorización por curso, labels, estados, transiciones
  y recursos compartidos del plugin.
- `incidencias/publiclib.php`: rate limiting, replay guard y helpers del flujo
  público; también contiene el helper de la URL del servicio speech legacy.
- `incidencias/profesor/queries.php`: consultas del dashboard y filtros
  docentes.
- `incidencias/classes/local/hooks/navigation.php`: integración de navegación
  Moodle.
- `incidencias/classes/privacy/provider.php`: exportación, anonimización y
  eliminación conforme a Moodle Privacy API.

### Presentación

Las vistas están en `incidencias/templates/`. Incluyen Mustache, CSS de la
interfaz y JavaScript para pasos guiados, filtros, TTS y dictado público.
El bloque del Dashboard tiene su propia hoja `blocks/comunicaplus_checkin/styles.css`
y no inyecta markup mediante JavaScript.

### Bloque del Dashboard

`block_comunicaplus_checkin` solo declara el formato `my` y depende de
`local_incidencias`. En cada render comprueba `isloggedin()`, invitado,
site administrator y `local_incidencias_user_is_student()`. Si el usuario no
es un actor estudiante válido, devuelve contenido vacío. Para un estudiante
renderiza tres enlaces a `alumno/crear.php` con `initialmood` allowlisted.
La página `alumno/crear.php` vuelve a validar ese parámetro y únicamente lo
usa para inicializar la primera pantalla del JavaScript; la gravedad final se
envía y valida dentro del flujo existente.

## Modelo de datos

`incidencias/db/install.xml` define dos tablas del plugin. Moodle añade el
prefijo configurado al nombre físico.

### `local_incidencias`

Contiene `cursoid`, `incidencias`, `gravedad`, `estado`, referencias opcionales
al alumno y profesor creadores, `alumnoasociado`, `timecreated`,
`timemodified`, `timeresolved`, `modifiedby` y `resolvedby`. Tiene índices para
curso, combinación de estado/gravedad y alumno asociado.

### `local_incidencias_navilens`

Contiene `ubicacion`, `motivo`, `causa`, `texto` opcional, `timecreated`,
`estado`, `cursoid` opcional, `timemodified`, `timeresolved` y `managedby`.
Tiene índices para estado y curso. Un aviso sin curso es el estado operativo
de entrada para la gestión administrativa posterior.

No hay una tabla propia de archivos, fotos, grabaciones o transcripciones.
Tampoco hay un upload activo mediante Moodle File API en los flujos actuales.

## Autorización y límites de confianza

Los accesos autenticados llaman a `require_login()` y rechazan al usuario
guest. El área del alumno calcula cursos donde el usuario está matriculado y
tiene relación de estudiante. El área docente calcula cursos mediante
`mod/assign:grade`. Los site administrators reciben el bypass explícito que
implementan esas funciones.

Las escrituras autenticadas comprueban `sesskey` y vuelven a validar curso,
usuario asociado, relación de estudiante y capability antes de escribir. Los
detalles docentes no se consideran autorizados por conocer un `id`: primero se
comprueba el alcance de curso.

No se define una capability propia en `incidencias/db/access.php`; el modelo
docente reutiliza la capability estándar `mod/assign:grade`.

## Flujos de ejecución

## Límites frontend/backend y endpoints

Las acciones del plugin son páginas Moodle PHP con formularios y redirects;
no se ha encontrado `db/services.php`, una clase `external_*` ni un endpoint
AJAX de Moodle para las incidencias. El JavaScript de las plantillas controla
pasos, filtros, estados de voz y dictado, pero las mutaciones de datos se
envían a las páginas PHP correspondientes.

La única llamada HTTP externa conservada es la de `incidencias/speech.php`
hacia `/transcribe` del servicio FastAPI legacy. El flujo browser activo no la
ejecuta.

### Alumno: crear incidencia

```text
Alumno autenticado
  → alumno/crear.php
  → comprobar matrícula, rol student y curso permitido
  → procesar POST + sesskey + gravedad permitida
  → insertar local_incidencias
  → estado abierta, alumno creador y alumno asociado
  → redirect / mensaje Moodle
```

### Profesor: crear seguimiento

```text
Profesor con mod/assign:grade
  → profesor/crear.php
  → seleccionar curso y alumno activo con rol student
  → profesor/seguimiento.php
  → comprobar capability, pertenencia y sesskey
  → insertar local_incidencias
  → estado abierta, profesor creador y alumno asociado
  → detalle / panel docente
```

### Profesor/admin: gestionar incidencia

```text
Panel o detalle
  → profesor/incidencia.php
  → filtrar por cursos autorizados
  → leer estado actual
  → validar transición permitida
  → actualizar estado y campos de auditoría
  → renderizar el detalle o volver al panel
```

### NaviLens anónimo

```text
Código NaviLens en URL/GET
  → publico.php
  → validar formato, rate limit y replay guard
  → mostrar formulario público
  → POST con token/guard del flujo
  → insertar local_incidencias_navilens sin usuario Moodle creador
  → estado abierta
  → administración/asignación posterior desde profesor/navilens.php
```

La validación actual comprueba el formato del código recibido. No hay llamada a
un registro externo de NaviLens.

## Ciclo de vida de incidencias

Las transiciones válidas definidas por el código son:

```text
abierta     → en_proceso, resuelta
en_proceso  → abierta, resuelta
resuelta    → en_proceso
```

La actualización comprueba el estado esperado en la sentencia condicional y
mantiene `timemodified`, `timeresolved`, `modifiedby` y `resolvedby` según la
operación. La eliminación normal solo está disponible para site administrators
mediante `profesor/eliminar.php`: el endpoint acepta POST, exige `sesskey`,
recomprueba `is_siteadmin()` y borra únicamente la fila de
`local_incidencias`. No elimina usuarios, cursos ni avisos NaviLens.

El dashboard muestra un preview de cinco incidencias y diez alumnos ordenados
por actividad relevante. Las páginas de historial y estado completo usan
`COUNT` más `LIMIT/OFFSET` y conservan los filtros autorizados.

## Voz en el navegador

### Text-to-Speech

Las tres plantillas activas con botón `Escuchar` son:

- `templates/alumno/alumno_seguimiento.mustache`;
- `templates/profesor/profesor_seguimiento.mustache`;
- `templates/publico_navilens_incidencias.mustache`.

Cada botón crea un `SpeechSynthesisUtterance`, cancela una lectura anterior,
mantiene `aria-pressed`, limpia el estado en `onend`/`onerror` y espera a
`voiceschanged` cuando la lista aún no está disponible. La locale se resuelve
por contenido en cada activación:

```text
lang más cercano al target
  → data-content-locale del template
  → document.documentElement.lang
  → navigator.language
  → locale normalizada
  → voz exacta
  → misma lengua base
  → fallback del navegador mediante utterance.lang
```

El template recibe `contentlang` desde `current_language()`. No hay autoplay.
Los diagnósticos se activan únicamente si el documento tiene
`data-comunica-speech-debug="1"`; en ese caso se usa `console.debug`.

### Speech-to-Text

Solo el formulario público NaviLens tiene control de dictado activo. Usa
`SpeechRecognition` o `webkitSpeechRecognition`, procesa resultados finales e
intermedios y añade el texto final al textarea editable. El flujo de browser no
crea Blob, no usa MediaRecorder, no llama a `speech.php` y no sube audio al
plugin.

## Servicio legacy de Whisper

`speech/app.py` expone un servicio FastAPI que acepta audio multipart y usa
`faster-whisper`. `docker-compose.yml` lo arranca como servicio opcional de
desarrollo. `incidencias/speech.php` actúa como endpoint Moodle legacy hacia
ese servicio y conserva la configuración `speechenabled`/
`speechserviceurl`.

Las referencias están aisladas del flujo browser actual. El servicio no debe
considerarse requisito del plugin instalado ni fuente del transcript actual.

