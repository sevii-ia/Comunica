# Comunica+

## Descripción

Comunica+ es un plugin local de Moodle (`local_incidencias`) para comunicar,
registrar y acompañar incidencias escolares dentro del contexto educativo.
No es un sistema genérico de tickets: su alcance organizativo y de acceso es
el curso de Moodle.

El plugin ofrece una interfaz orientada a alumnado, profesorado y accesibilidad
para que una situación pueda comunicarse con pocas decisiones, quede registrada
en el curso correspondiente y pueda recibir seguimiento posterior.

## Objetivo del proyecto

El objetivo es facilitar que un alumno pueda comunicar cómo se encuentra o qué
ha ocurrido, y que el equipo docente pueda registrar seguimiento, consultar el
historial y gestionar el estado de las incidencias.

El flujo público NaviLens permite comunicar un aviso anónimo desde una
ubicación identificada por código y deja su asignación operativa posterior al
administrador o al profesorado autorizado del curso.

## Problema que resuelve

Comunica+ aborda situaciones en las que una comunicación escolar necesita ser:

- sencilla para un alumno;
- visible solo dentro del alcance educativo adecuado;
- accesible mediante teclado, lectores de pantalla y objetivos táctiles grandes;
- accionable por el profesorado mediante seguimiento y estados;
- posible desde un punto público accesible sin exigir autenticación al
  informante.

## Funcionalidades

- Área del alumno con consulta de registros mediante cards responsive.
- Flujo guiado de seguimiento del alumno, con una pregunta por paso.
- Registro de seguimiento por parte del profesor para un alumno activo del
  curso.
- Panel docente con incidencias, métricas, evolución semanal y avisos NaviLens.
- Preview compacto de cinco incidencias y diez alumnos relevantes, con páginas
  completas paginadas.
- Gestión de estados `abierta`, `en_proceso` y `resuelta`.
- Eliminación de incidencias normales exclusivamente por site administrators,
  con confirmación y POST protegido por `sesskey`.
- Flujo público NaviLens anónimo con perspectiva, causa, ubicación y texto
  opcional.
- Asignación de avisos NaviLens a un curso por parte del administrador.
- Controles semánticos compatibles con los lectores de pantalla del sistema.
- Dictado opcional mediante `SpeechRecognition` o
  `webkitSpeechRecognition` en el formulario público.
- Fallback manual cuando el navegador no ofrece reconocimiento de voz.
- Traducciones Moodle en inglés y español.
- Integración con Moodle Privacy API.
- Bloque nativo de Moodle para el Dashboard con acceso rápido a “¿Cómo estoy hoy?” para alumnado autorizado.

## Roles

La implementación actual no define una capability propia en
`db/access.php`. Usa relaciones y capabilities existentes de Moodle:

### Alumno

El usuario debe estar autenticado, no ser invitado, estar matriculado
activamente en el curso y tener una relación de rol `student` por arquetipo o
shortname. Un usuario autenticado sin esa relación no obtiene acceso automático
al área del alumno.

### Profesor

El acceso docente se calcula mediante la capability `mod/assign:grade` en el
contexto del curso. El profesorado solo consulta y gestiona incidencias de
cursos en los que tiene esa capability.

### Administrador

El site administrator tiene bypass explícito en los puntos de acceso
implementados. Puede consultar los cursos del panel docente y gestionar avisos
NaviLens sin asignar.

### Invitado y usuario genérico

Los flujos autenticados requieren login. El usuario invitado y un usuario
autenticado sin relación de alumno o capability docente son rechazados.

## Flujo del alumno

1. El alumno entra en el área de Comunica+.
2. Moodle comprueba la matrícula activa y la relación de estudiante.
3. El alumno consulta sus registros en cards responsive dentro de su alcance.
4. En el flujo de creación selecciona cómo se encuentra y responde a las
   preguntas guiadas.
5. Puede añadir una nota opcional editable.
6. El formulario envía `cursoid`, gravedad, historia y nota con `sesskey`.
7. El plugin crea una incidencia `abierta` asociada al propio alumno.

## Flujo del profesor

1. El profesor entra en el panel docente.
2. Moodle obtiene los cursos donde tiene `mod/assign:grade`.
3. Puede filtrar por curso y nivel de gravedad.
4. Puede elegir un alumno activo con relación `student`.
5. Registra un seguimiento guiado para ese alumno.
6. El registro se crea en `local_incidencias` con el profesor como creador y
   el alumno como persona asociada.
7. Desde el detalle puede ejecutar únicamente las transiciones permitidas.

## Estados y ciclo de vida

Las claves almacenadas en la base de datos son:

| Clave | Etiqueta visible |
|---|---|
| `abierta` | Pendiente |
| `en_proceso` | En seguimiento |
| `resuelta` | Resuelta |

Transiciones permitidas por el código:

```text
abierta     → en_proceso, resuelta
en_proceso  → abierta, resuelta
resuelta    → en_proceso
```

No existe una transición directa `resuelta → abierta`. Para reabrir una
incidencia resuelta hay que devolverla primero a `en_proceso`.

## NaviLens

### Envío público

`local/incidencias/publico.php` muestra un flujo público accesible por código
NaviLens. El código se valida sintácticamente; el código no se verifica contra
un registro externo de NaviLens.

El informante selecciona si le ha ocurrido a él o lo ha visto, qué situación ha
observado y un texto opcional adicional. La fila se guarda en
`local_incidencias_navilens` con estado `abierta`, sin usuario Moodle creador.

### Rate limiting y replay guard

El flujo público aplica límites por origen y globales mediante Moodle Cache.
También utiliza una huella temporal para rechazar envíos equivalentes
repetidos.

### Alcance y visibilidad

- Un aviso sin curso asignado es visible para el site administrator.
- Un aviso asignado a un curso es visible para profesorado con
  `mod/assign:grade` en ese curso.
- El administrador puede asignar un aviso a un curso desde la pantalla de
  gestión NaviLens.
- Una vez asignado, el aviso sigue el mismo ciclo de estados operativo.

## Accesibilidad

La interfaz está diseñada con prácticas orientadas a WCAG 2.2 AA, sin afirmar
certificación formal. Entre las medidas implementadas se encuentran:

- navegación por teclado y botones con `type="button"` explícito;
- foco visible y movimiento de foco al cambiar de paso;
- encabezados, labels, `aria-labelledby`, `aria-describedby` y `aria-pressed`;
- mensajes de estado con `role="status"` y `aria-live`;
- objetivos táctiles grandes y flujo de una pregunta por paso donde aplica;
- soporte de forced colors y reduced motion en las hojas de estilo existentes;
- compatibilidad con VoiceOver, TalkBack y NVDA mediante semántica HTML nativa;
- fallback de entrada manual para el dictado no disponible;
- texto generado escapado en los puntos de inserción dinámicos.

## Arquitectura

```text
Navegador
   │
   ├── SpeechRecognition ── dictado opcional del formulario público
   │
   ▼
Moodle
└── local_incidencias
    ├── alumno/       ── consulta y creación de seguimiento del alumno
    ├── profesor/     ── panel, creación y gestión docente
    ├── publico.php   ── envío anónimo NaviLens
    ├── templates/    ── Mustache y JavaScript de interacción
    ├── classes/      ── navegación y Privacy API
    ├── db/           ── XMLDB, upgrade, hooks y caches
    └── lang/         ── inglés y español
           │
           ▼
       Base de datos Moodle
       ├── local_incidencias
       └── local_incidencias_navilens
```

El servicio Whisper/FastAPI que aparece en el repositorio es legacy/development
únicamente. No es un requisito del flujo normal del plugin ni recibe audio del
dictado activo.

## Estructura del proyecto

```text
local/
└── incidencias/
    ├── alumno/             # páginas y estilos del alumnado
    ├── profesor/           # páginas, consultas, panel y gestión docente
    ├── templates/          # Mustache y JavaScript inline
    ├── classes/            # navegación y Moodle Privacy API
    ├── db/                 # install.xml, upgrade, caches y hooks
    ├── lang/en, lang/es/   # language packs
    ├── publiclib.php      # rate limiting y helpers del flujo público
    ├── publico.php        # flujo NaviLens anónimo
    ├── lib.php            # acceso, lifecycle, labels y strings JS
    ├── settings.php       # configuración legacy del servicio externo
    ├── speech.php         # endpoint legacy de transcripción
    └── tests/              # tests Moodle PHPUnit
scripts/
├── build-plugin-package.ps1
└── build-block-package.ps1
blocks/
└── comunicaplus_checkin/  # bloque del Dashboard / Área personal
speech/
├── app.py                 # servicio legacy FastAPI + faster-whisper
├── Dockerfile
└── requirements.txt
docker-compose.yml         # entorno local Moodle/MariaDB/phpMyAdmin/speech
```

## Requisitos

El `version.php` declara:

```text
component: local_incidencias
requires: 2024042200
maturity: MATURITY_ALPHA
release: v0.5
```

El requisito exacto de Moodle es el build `2024042200` declarado por el
plugin. El repositorio no declara un mínimo de PHP independiente; se debe usar
la versión de PHP soportada por esa versión de Moodle.

Para el plugin normal se necesita Moodle con acceso a su base de datos y a sus
servicios estándar. El dictado depende de las APIs del navegador y es una
mejora opcional; la lectura del contenido la proporciona el lector de pantalla
del sistema cuando el usuario lo utiliza.

## Instalación en Moodle

1. Genera o descarga `dist/local_incidencias_<version>.zip`.
2. En Moodle abre **Administración del sitio → Plugins → Instalar plugins**.
3. Sube el ZIP.
4. Confirma que el tipo de plugin es **Local**.
5. Continúa con la actualización de la base de datos de Moodle.

La estructura interna correcta del archivo es:

```text
incidencias/
└── version.php
```

La ruta final de instalación es `<moodle>/local/incidencias/`.

### Actualización

Sube un nuevo ZIP con la versión incrementada y completa el procedimiento de
actualización de Moodle. No se debe copiar el contenido dentro de una segunda
carpeta `incidencias/incidencias/`.

## Configuración

El plugin no necesita configuración externa para sus flujos principales.

La página de ajustes conserva `speechenabled` y `speechserviceurl` para el
endpoint legacy `speech.php`. El dictado activo usa directamente
`SpeechRecognition` del navegador y no utiliza esos ajustes.

## Accesibilidad y voz

Comunica+ usa headings, labels, botones nativos, foco visible y estados
`aria-live` para funcionar con lectores de pantalla del sistema como VoiceOver,
TalkBack y NVDA. No incluye una capa propia de lectura TTS ni botones
`Escuchar`/`Parar`; el usuario puede utilizar la función de lectura de su
lector de pantalla.

### Speech-to-Text

El formulario público NaviLens usa `window.SpeechRecognition` o
`window.webkitSpeechRecognition`. Los resultados finales se añaden al textarea
y los resultados intermedios se anuncian en el estado accesible. Si el
navegador no soporta la API, el campo manual sigue funcionando. El navegador o
su proveedor puede procesar la voz fuera del dispositivo; el plugin no afirma
que el reconocimiento sea siempre local.

### Archivos, fotos y audio

Los flujos actuales de incidencias no tienen un campo activo de foto, archivo
adjunto ni almacenamiento mediante Moodle File API. El dictado browser tampoco
sube un archivo de audio. El endpoint `speech.php` conserva una ruta legacy que
acepta audio temporal para el servicio Whisper, pero no es llamado por el flujo
actual de NaviLens.

## Desarrollo local

El `docker-compose.yml` proporciona un entorno de desarrollo con MariaDB 11.4,
Moodle mediante `erseco/alpine-moodle:latest`, phpMyAdmin y un servicio
separado legacy basado en FastAPI y faster-whisper.

El servicio speech no es requisito de producción ni del flujo normal actual.
La imagen de Moodle usa `http://localhost:8080` y monta `./incidencias` en
`/var/www/html/public/local/incidencias`.

No se detecta una integración activa con una API externa de NaviLens, un
servicio remoto de autenticación o un almacenamiento de archivos externo. Las
integraciones de voz activas son APIs del navegador; FastAPI/faster-whisper es
la integración legacy descrita arriba.

## Seguridad

Las protecciones implementadas incluyen:

- autorización por curso para alumnado y profesorado;
- bypass explícito solo para site administrators donde está implementado;
- `sesskey` en acciones autenticadas que cambian estado o crean registros;
- validación server-side de parámetros y estados permitidos;
- consultas SQL con parámetros Moodle y listas de cursos calculadas en el
  servidor;
- control de acceso genérico para evitar distinguir registro inexistente de
  registro no autorizado;
- rate limiting y replay guard en el endpoint público;
- escaping de valores planos y formato controlado del texto mostrado;
- actualización condicional del lifecycle para rechazar estados obsoletos.

## Privacidad

`classes/privacy/provider.php` integra Moodle Privacy API.

El plugin puede almacenar curso, descripción, gravedad y estado de una
incidencia; relaciones opcionales con alumno creador, profesor creador, alumno
asociado, usuario modificador y usuario que resolvió; timestamps; y ubicación,
motivo, causa, texto, curso asignado y usuario gestor de un aviso NaviLens.

Los datos de las tablas son course-scoped cuando existe curso. Los avisos
NaviLens sin asignar se gestionan en el contexto del sistema para el
administrador. La integración Privacy API anonimiza relaciones de usuario
cuando corresponde y elimina datos de plugin al borrar el contexto completo
del curso. Esto no constituye una certificación GDPR.

## Testing

El repositorio contiene tests Moodle PHPUnit en:

```text
local/incidencias/tests/lifecycle_test.php
local/incidencias/tests/privacy/provider_test.php
```

Cubren transiciones de estado, alcance por curso, acceso docente, acceso
NaviLens, escaping y Privacy API. No hay una suite JavaScript de navegador en
este repositorio. Los tests requieren ejecutarse dentro de una instalación
Moodle compatible y con su runner PHPUnit configurado.

## Empaquetado del plugin

Desde PowerShell en la raíz del repositorio:

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass `
  -File .\scripts\build-plugin-package.ps1
```

El script lee la versión de `local/incidencias/version.php` y genera
`dist/local_incidencias_<version>.zip`. También valida que el primer entry sea
`incidencias/`, que no exista un wrapper duplicado y que el paquete no incluya
tests, `leng/`, metadata git ni el servicio `speech/`.

El bloque del Dashboard se empaqueta por separado con:

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass `
  -File .\scripts\build-block-package.ps1
```

Esto genera `dist/block_comunicaplus_checkin_<version>.zip` con la raíz
`comunicaplus_checkin/`.

## Limitaciones conocidas

- La versión del plugin es alpha (`MATURITY_ALPHA`).
- La lectura del contenido depende del lector de pantalla y de la configuración
  de accesibilidad del sistema.
- SpeechRecognition no está disponible en todos los navegadores y puede usar
  un proveedor del navegador.
- La validación NaviLens actual valida el formato del código, no una registry
  externa de autenticidad.
- El código Whisper/FastAPI sigue presente como legacy/dev y requiere sus
  propias dependencias Python si se ejecuta manualmente.
- No hay capability propia de `local_incidencias`; el acceso docente depende de
  `mod/assign:grade`.

## Licencia

Copyright (C) 2026 Vsevolod Zyabkin.

Comunica+ se distribuye bajo la licencia **GNU General Public License v3.0 o posterior (GPL-3.0-or-later)**.

Esto permite usar, estudiar, modificar y redistribuir el software bajo los términos de la GNU GPL.

Consulta el archivo [LICENSE](LICENSE) para ver el texto completo de la licencia.
