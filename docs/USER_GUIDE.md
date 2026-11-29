# Guía de uso de Comunica+

## Alumno

### Acceso

El alumno debe iniciar sesión, estar matriculado activamente en el curso y
tener una relación de estudiante reconocida por el plugin. El usuario invitado
no puede usar el área autenticada.

### Consultar incidencias

Desde el área del alumno se pueden consultar los registros disponibles del
propio usuario en cards responsive. La página no muestra filtros porque el
alcance ya está limitado a sus propios registros.

### Crear una incidencia

1. Abrir el flujo guiado de seguimiento.
2. Avanzar por las preguntas de una en una.
3. Seleccionar la gravedad disponible: leve, moderada o grave.
4. Revisar y editar la nota opcional.
5. Enviar el formulario.

El registro se crea en estado `abierta`, con el alumno como creador y como
persona asociada. La petición autenticada incluye la clave de sesión de
Moodle.

### Acceso desde Área personal

El bloque **Comunica+ · ¿Cómo estoy hoy?** ofrece accesos directos a las tres
opciones iniciales del flujo. Solo aparece para usuarios autenticados que son
actores estudiante válidos según `local_incidencias`; el bloque no crea
incidencias por sí mismo.

### Escuchar contenido

El botón `Escuchar` inicia Text-to-Speech para el bloque de contenido asociado.
No se inicia automáticamente. El botón puede detener una lectura en curso.
La locale se resuelve desde el contenido Comunica+ y después desde el idioma
de Moodle/navegador; por eso una página Moodle en inglés no debe cambiar por sí
sola el idioma de un bloque español.

## Profesor

### Acceso

El profesor necesita `mod/assign:grade` en el curso. La capability se usa como
modelo de acceso docente; el plugin no define una capability propia.

### Panel

El panel permite consultar incidencias de los cursos autorizados y aplicar los
filtros disponibles de curso, gravedad y estado. Las métricas y la evolución
se preparan en `profesor/dashboard.php` y `profesor/queries.php`.

### Crear seguimiento para un alumno

1. Abrir la creación docente.
2. Seleccionar un curso permitido.
3. Seleccionar un alumno activo con relación `student`.
4. Completar el flujo guiado y la gravedad.
5. Enviar con la clave de sesión vigente.

El registro se guarda con el profesor como creador y el alumno como asociado,
inicialmente en `abierta`.

### Leer y actualizar una incidencia

Desde el detalle docente se consulta una incidencia solo dentro de un curso
autorizado. El estado puede cambiar siguiendo la máquina definida por el
plugin:

```text
abierta     → en_proceso, resuelta
en_proceso  → abierta, resuelta
resuelta    → en_proceso
```

Para volver desde `resuelta` hasta `abierta` se pasa primero por
`en_proceso`. El código actualiza los timestamps y usuarios de modificación o
resolución según la operación.

Las operaciones de gestión están protegidas por comprobaciones de acceso y
`sesskey`. No hay un flujo AJAX público para modificar incidencias.

### Historial completo y eliminación administrativa

El panel muestra solo una vista previa de cinco registros. Cuando hay más,
`Ver todos los seguimientos` abre el historial completo con filtros de curso,
nivel/color, estado y paginación.

Solo el site administrator ve la acción `Eliminar`. El flujo abre una
confirmación y después envía un POST con `sesskey`; el endpoint vuelve a
comprobar el rol administrativo y elimina únicamente la incidencia normal.
El profesorado y el alumnado no pueden ejecutar esa acción.

## Administrador

El site administrator dispone de los bypass explícitos implementados para
consultar cursos y gestionar avisos NaviLens no asignados. El alcance exacto es
el que aplican las funciones de autorización del plugin; no es una capability
global nueva.

Desde la gestión NaviLens puede asignar un aviso a un curso. Una vez asignado,
el acceso operativo corresponde al profesorado que tiene `mod/assign:grade` en
ese curso.

El estado completo del curso también se puede abrir desde `Ver estado
completo`. La página mantiene la matriz de seis semanas, ordena por actividad
relevante y pagina los alumnos; el panel principal muestra como máximo diez filas.

## Flujo NaviLens público

### Enviar un aviso

1. Abrir el formulario público desde el código NaviLens.
2. Indicar la ubicación y la información guiada que corresponda.
3. Elegir la perspectiva y la causa/situación disponibles.
4. Añadir texto libre opcional.
5. Enviar el aviso.

El envío es anónimo respecto a usuarios Moodle y se guarda en
`local_incidencias_navilens` con estado `abierta`. El plugin aplica rate limit y
replay guard mediante Moodle Cache.

El código NaviLens se valida por formato. La implementación actual no llama a
una API o registry externo de NaviLens.

### Dictado

Si el navegador ofrece `SpeechRecognition` o `webkitSpeechRecognition`, aparece
el control opcional de dictado. El resultado final se añade al campo de texto y
el texto se puede editar manualmente antes de enviar. Los resultados
intermedios se presentan como estado temporal accesible.

Si la API no está disponible, el botón no se muestra y el textarea manual
continúa funcionando. La implementación activa no sube un archivo de audio al
plugin.

## Text-to-Speech

Los botones `Escuchar` están disponibles en los flujos que contienen lectura
guiada. Se comportan así:

- una activación inicia o detiene la lectura;
- una lectura nueva cancela la anterior;
- el estado se refleja con `aria-pressed`;
- el navegador elige fallback si no hay una voz exacta;
- no se reproduce nada sin una acción del usuario.

Para diagnosticar la selección de locale/voz en desarrollo, se puede activar
manualmente en la consola del navegador:

```javascript
document.documentElement.dataset.comunicaSpeechDebug = '1';
```

Con esa marca el código produce mensajes `console.debug`; por defecto no hay
ruido de consola.

## Privacidad visible para el usuario

Las incidencias autenticadas quedan asociadas a un contexto de curso y pueden
contener descripción, gravedad, estado y relaciones con usuarios. Los avisos
públicos no llevan usuario Moodle creador, pero pueden incluir ubicación y
texto libre. La retención final depende de las políticas del sitio Moodle y de
la gestión de administradores.

