# App de referencia: Horario de atención

App local de ejemplo para el SDK de secciones API 1.x. No instala paquetes ni usa datos comerciales. El tipo `app_eolo-schedule_weekly_hours` ofrece días ordenables, hora de apertura/cierre, estado cerrado y nota opcional.

## Ensayo local

1. Copia la carpeta completa a una copia local del CMS bajo `apps/eolo-schedule`.
2. Comprueba que el CMS satisface `requires.cms`, instala y activa la App desde `Admin > Apps` como `SUPER_ADMIN`.
3. En una página ficticia, añade “Horario de atención”, edita y ordena los días, guarda el borrador y publica desde el flujo habitual del CMS.
4. Revisa preview y publicación en escritorio y móvil. Desactiva/reactiva la App y confirma que el bloque vuelve con los mismos datos.

La App no tiene migraciones ni tabla propia. La persistencia, historial, permisos, publicación y caché pertenecen al núcleo. Desactivar no borra instancias; desinstalar tampoco purga su contenido.

## Crear un segundo tipo

Usa otro valor `name`, conserva `schema_version`, declara campos con límites, y crea sus vistas bajo `views/sections/`. Los CSS y JS deben estar en `assets/` y declararse en `resources`. Añade pruebas para entradas inválidas, versión incompatible, vista ausente, registro duplicado, App inactiva/reactivada y página con 40 bloques.

Al cambiar el formato, no eleves `schema_version` hasta disponer de una conversión explícita, copia de seguridad y reversión ensayadas. La versión actual bloquea la escritura cuando detecta un marcador de esquema distinto.

Consulta [`docs/app-sections-sdk.md`](../../docs/app-sections-sdk.md) para el contrato completo y sus límites de seguridad.
