# Guía rápida de Eolo Web CMS 2.6

Borrador para evaluación de la serie candidata. La validación comercial permanece pendiente.

## Primer acceso

Entra en el panel con la cuenta creada en el instalador. Abre Configuración para revisar el nombre del sitio, el idioma y el correo. En Identidad Visual configura colores, logos y tipografías. Guarda y revisa la portada y una página interna en escritorio y móvil. Usa Menús para ordenar los enlaces de navegación.

## Páginas y contenido

1. En Páginas elige crear una página, escribe un título y revisa su URL.
2. Abre el constructor, añade un Hero y las secciones necesarias. Sube imágenes a Medios y asigna textos alternativos que describan su función.
3. Guarda el borrador y abre la vista previa. Publica cuando corresponda mostrar los cambios a los visitantes. Si necesitas volver a un estado previo, revisa el historial de la página.
4. En Blog añade un artículo, verifica el resumen y la portada antes de publicar. En Formularios define campos y prueba el envío y el registro de respuestas con datos ficticios.
5. Revisa título, descripción y URL en el panel SEO. Activa solo las Apps que el sitio usa y comprueba las páginas que dependan de ellas.

## Respaldo y mantenimiento

Crea una copia en Respaldos y verifica su integridad. Conserva una copia fuera del directorio público y resguarda por separado la clave de cifrado de la instalación. Prueba la restauración en una copia de ensayo. Consulta [Instalación en cPanel](INSTALL-cpanel.md), [Actualización](UPDATE-cpanel.md), [Seguridad](SECURITY.md) y [Recuperación](RECUPERACION.md).

## Referencia técnica

El núcleo, Twig y las dependencias viven en `app/` y `vendor/`. La configuración privada vive en `config/`. Los datos de ejecución se escriben en `storage/`; medios públicos en `uploads/`. Conserva las reglas Apache de la raíz y de medios. En una estructura dividida, sitúa el núcleo y los datos privados fuera de la raíz pública. Configura las tareas de retención y auditoría mediante cron si el alojamiento las ofrece. Comprueba en el usuario PHP del hosting sus permisos y límites de subida antes de aplicar un incremental.
