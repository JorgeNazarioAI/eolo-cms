# Asistente editorial

La App prepara propuestas locales con `MockEditorialProvider`. El adaptador no realiza solicitudes de red. Los cambios aceptados se guardan como borradores mediante los servicios de páginas, blog y catálogo. Ningún endpoint publica contenido.

La experiencia de identidad visual usa `MockVisualProposalProvider` (`mock-visual-v1`) y el mismo registro de uso/cuotas. Acepta un encargo confirmado, extrae colores de un logo elegido por ID dentro de la biblioteca local y prepara tres alternativas. Los medios marcados se exponen al adaptador mediante tokens opacos y metadatos de título/alt; el servidor resuelve esos tokens a IDs seleccionados y activos. Solo los campos de imagen explícitamente declarados por `SectionSchema` pueden usar esas referencias. Las operaciones de página se limitan a tipos registrados y campos declarados; la App puede optar por campos de texto con `section_api` 1.1. Se pueden editar los campos propuestos, revisar ajustes responsive permitidos y reordenar operaciones nuevas antes de guardar el lote como borrador.

Las solicitudes de identidad visual se pueden cancelar mientras el registro permanezca pendiente o propuesto. La cancelación compite de forma atómica con el guardado de la propuesta; si la aceptación ya se confirmó, la solicitud informa que terminó y conserva su resultado. El lote de secciones tiene un punto de reversión cifrado; la identidad aceptada se guarda como borrador del sistema de diseño, donde se puede revisar o descartar.

## Límites del piloto

- Solo admite campos declarados por cada editor y validados en servidor.
- Las solicitudes requieren POST, CSRF, rol EDITOR y confirmación explícita.
- El uso se limita a 20 solicitudes por editor al día y 200 por sitio al mes. El presupuesto del proveedor simulado es USD 0.
- El registro de uso conserva metadatos y conteos, sin texto fuente ni propuestas.
- Las instantáneas para restauración se cifran y caducan a los 30 días.
- La aceptación reclama atómicamente la propuesta para impedir doble aplicación concurrente.
- La vista previa de identidad es una maqueta local de portada/página interna a 390, 768 y 1440 px; no sustituye la revisión en el editor, la vista previa real del sitio ni la página publicada de ensayo.
- La cancelación no revierte cambios aceptados ni publicados y no publica contenido.

Las claves de un futuro proveedor tienen un campo reservado en la configuración protegida, pero no se solicitan ni se utilizan. Activar proveedores reales requerirá una etapa separada, revisión de privacidad y autorización explícita.

Las pruebas automatizadas no sustituyen la revisión editorial ni las pruebas de navegador y base de ensayo descritas en el informe de implementación.

## Creación guiada de sitios (App 1.2.0)

La pantalla **Crear sitio guiado** ofrece recetas locales en español, inglés y portugués para servicios profesionales, comercio con catálogo y empresas industriales. No consulta un proveedor de IA ni descarga recursos. Las recetas identifican procedencia y licencia, emplean texto ficticio cuando falta información y muestran si la App Catálogo está activa; si no lo está, usan `product_gallery` del núcleo.

El encargo, el mapa y el resultado se cifran en las tablas `editorial_guided_site_batches` y `editorial_guided_site_operations`, creadas por `migrations/003_guided_site_batches.php`. La actualización local de esta App requiere la versión 1.2.0 y su migración. Las rutas y textos se pueden editar, las páginas se aprueban una por una y el lote crea únicamente páginas en borrador y elementos de navegación inactivos. Los datos de contacto permanecen fuera del contenido hasta que la persona editora marca su inclusión; los productos de ensayo se guardan como borradores sin precio, imagen ni publicación.

La reversión comprueba la versión y huella de cada página, menú, producto e identidad que creó el lote. Si otro editor cambia un recurso, se detiene sin borrar ese cambio. Para recuperar el trabajo, abre el lote guardado y revisa el mensaje; si hay un conflicto de edición, conserva ambos estados y resuelve el contenido desde las pantallas habituales del CMS. No fuerces la reversión ni borres las filas del lote mientras existan recursos asociados.

La vista previa del asistente sirve para revisar contenido y anchos orientativos; la publicación sigue en el flujo habitual y siempre requiere una persona autorizada. La validación de navegador contra la instalación MAMP activa, la vista previa real de las tres recetas y la validación comercial en cPanel se documentan por separado en `reports/implementacion-3.0.0-RC2.md`.
