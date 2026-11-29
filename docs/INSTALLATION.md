# Instalación y operación local

## Requisitos

- Moodle compatible con `requires = 2024042200`.
- Acceso de administrador para instalar un plugin local.
- PHP, base de datos y extensiones soportadas por la versión de Moodle.
- Navegador moderno para el dictado opcional STT; la lectura depende del lector
  de pantalla del sistema.

El plugin declara `MATURITY_ALPHA` y release `v0.5`. El repositorio no fija
una versión de PHP separada de Moodle.

## Instalación desde ZIP

1. Ejecutar el empaquetador desde la raíz del repositorio:

   ```powershell
   powershell.exe -NoProfile -ExecutionPolicy Bypass `
     -File .\scripts\build-plugin-package.ps1
   ```

2. Tomar `dist/local_incidencias_<version>.zip`.
3. En Moodle abrir **Administración del sitio → Plugins → Instalar plugins**.
4. Subir el ZIP y confirmar que el tipo es **Local**.
5. Completar la actualización de la base de datos que solicite Moodle.

## Bloque del Dashboard “¿Cómo estoy hoy?”

El bloque es un plugin Moodle separado y depende de `local_incidencias`. No se
debe combinar con el ZIP del plugin local.

1. Construir el paquete del bloque desde la raíz del repositorio:

   ```powershell
   powershell.exe -NoProfile -ExecutionPolicy Bypass `
     -File .\scripts\build-block-package.ps1
   ```

2. Tomar `dist/block_comunicaplus_checkin_<version>.zip`.
3. En Moodle abrir **Administración del sitio → Plugins → Instalar plugins**.
4. Subir el ZIP y confirmar que el tipo es **Bloque**.
5. Para configurar la disposición por defecto, abrir **Administración del
   sitio → Apariencia → Página por defecto de Área personal/Dashboard**.
6. Activar la edición, elegir **Añadir un bloque** y seleccionar
   **Comunica+**.
7. Guardar la disposición y pulsar **Restablecer Dashboard para todos los
   usuarios** cuando se quiera aplicar esa disposición a los dashboards
   existentes. Los textos exactos pueden variar ligeramente según la versión
   y el idioma de Moodle.

El bloque solo muestra su contenido a usuarios autenticados que pasan la
misma comprobación de estudiante de `local_incidencias`. Profesores que no
sean también alumnos, invitados, usuarios genéricos y site administrators no
ven el contenido.

Las opciones del bloque enlazan al flujo existente
`/local/incidencias/alumno/crear.php` mediante un parámetro `initialmood`
allowlisted (`green`, `yellow`, `red`). El bloque no crea incidencias ni
duplica las preguntas del flujo.

El ZIP tiene una única carpeta raíz `incidencias/`, que debe instalarse como:

```text
<moodle>/local/incidencias/
```

No se debe producir una ruta anidada como `local/incidencias/incidencias/`.

## Actualización

La versión se declara en `local/incidencias/version.php`. Para actualizar:

1. Incrementar la versión siguiendo la convención de Moodle.
2. Construir un ZIP nuevo.
3. Instalarlo desde la pantalla de plugins.
4. Revisar la pantalla de actualización y purgar cachés de Moodle si la
   interfaz todavía muestra plantillas antiguas.

No hay una migración XMLDB nueva documentada en el estado actual. La estructura
instalada se describe en `docs/ARCHITECTURE.md` y en `local/incidencias/db/install.xml`.

## Configuración actual

Los flujos principales no requieren una API key ni un servicio externo.

La página de ajustes `local/incidencias/settings.php` conserva:

- `speechenabled`;
- `speechserviceurl`.

Esas opciones pertenecen al endpoint legacy `speech.php`. El dictado actual de
NaviLens se ejecuta con la API de voz del navegador y no depende de esas
opciones.

## Entorno Docker de desarrollo

En la raíz se encuentra `docker-compose.yml`. Proporciona:

| Servicio | Uso | Puerto/configuración |
|---|---|---|
| `db` | MariaDB | interno del compose |
| `moodle` | Moodle con el plugin montado | `http://localhost:8080` |
| `phpmyadmin` | inspección local de DB | `http://localhost:8081` |
| `speech` | FastAPI + faster-whisper legacy | interno, puerto 8000 |

El volumen del servicio Moodle monta `./incidencias` en
`/var/www/html/public/local/incidencias`.

El servicio speech construye `./speech`, usa Python 3.11 y las dependencias de
`speech/requirements.txt`. Sus variables actuales incluyen
`WHISPER_MODEL=base`, `WHISPER_COMPUTE_TYPE=int8` y
`WHISPER_DEVICE=cpu`.

El servicio speech no es necesario para instalar o probar los flujos normales
del plugin. Puede requerir descarga de modelos y más recursos que Moodle.

## Operación inicial en Moodle

Tras la instalación:

1. Crear o seleccionar un curso.
2. Matricular un usuario con relación de estudiante para probar el flujo de
   alumno.
3. Dar al usuario docente una capability `mod/assign:grade` en el curso para
   probar el panel de profesor.
4. Abrir la entrada general del plugin desde la navegación Moodle.
5. Para NaviLens, abrir `publico.php` con un código de formato válido. El
   repositorio no consulta un registro externo para verificar el código.

## Empaquetado y validaciones

El script `scripts/build-plugin-package.ps1`:

- lee `$plugin->version` de `local/incidencias/version.php`;
- copia el plugin bajo la carpeta raíz `incidencias/`;
- excluye `leng/`, tests y metadatos de desarrollo;
- elimina mapas, `__pycache__`, `.pyc` y `.DS_Store`;
- excluye el servicio `local/incidencias/speech/` si existiera;
- comprueba la forma del ZIP y evita un wrapper duplicado.

La carpeta `speech/` del repositorio queda fuera del paquete Moodle.

## Diagnóstico básico

### El plugin no aparece como Local

Comprobar que el ZIP contiene `incidencias/version.php` en la primera carpeta
y que no contiene otra carpeta envolvente.

### Lectura del contenido

Comunica+ no incorpora una capa propia de Text-to-Speech. La lectura depende de
la función de accesibilidad del sistema, por ejemplo VoiceOver, TalkBack o
NVDA.

### No aparece el botón de dictado

El control se muestra solo cuando el navegador expone
`SpeechRecognition` o `webkitSpeechRecognition`. El textarea manual sigue
siendo el camino de entrada soportado.

### Se está usando código antiguo

Purgar cachés de Moodle y comprobar que el plugin instalado corresponde al ZIP
recién generado. El código activo de dictado no usa `speech.php`.

## Desinstalación

Usar **Administración del sitio → Plugins → Vista general de plugins** y
desinstalar `local_incidencias` con el procedimiento estándar de Moodle.
La desinstalación elimina las tablas y ajustes propios según las rutinas de
Moodle. Revisar las políticas de retención del sitio antes de hacerlo.

