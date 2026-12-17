# Eolo Web CMS

## 2.7.0-RC2 · Edición visual del constructor

- La selección de secciones se sincroniza entre la vista previa en vivo y el listado. El editor conserva la selección y la posición al actualizar la vista previa y ofrece un modo visitante para probar las interacciones.
- Los formularios habituales siguen gestionando textos, medios, acciones y diseño. El constructor anuncia los cambios pendientes, confirma el borrador guardado y muestra el estado de la publicación.
- Los controles de movimiento y cierre admiten teclado. Un fallo recuperable permite reintentar y un conflicto de versión conserva los valores de la pestaña.

Validado en local. Quedan pendientes la prueba auditiva con VoiceOver, el recorrido con tres editores y la validación comercial en cPanel.

## 2.7.0-RC1 · Arquitectura del constructor

- El editor, la vista pública y el análisis SEO consultan el catálogo central de plantillas. El análisis vuelve a incluir los acordeones.
- Las 16 secciones nativas exponen el contrato interno v1. Se conservan los cinco alias históricos y el formato almacenado de 2.6.
- Las Apps activas con capacidad de constructor pueden registrar bloques de contenido enriquecido mediante el adaptador del núcleo.
- La página carga una sola vez el CSS, el JavaScript y el visor aunque incluya varias galerías.

## Implementación 05 · En validación sobre 2.6.0-RC3

- Seguridad abre el panel con el último diagnóstico de archivos fechado. Las comprobaciones HTTP se ejecutan bajo demanda.
- El Centro SEO agrupa lecturas de metadatos y evita escrituras de puntuaciones sin cambios. El análisis conserva sus reglas y resultados.
- La caché publica archivos completos de forma atómica. El Blog reutiliza la caché de categorías, etiquetas y artículos recientes.

## Implementación 04 · En validación sobre 2.6.0-RC3

- Los formularios de contacto asocian etiquetas y campos, muestran el resultado mediante una región de estado y usan una sola columna a 480 px o menos.
- Las tarjetas mantienen su tamaño visual y ajustan el nivel del encabezado al de la sección. El visor de galerías abre como diálogo nativo, gestiona el foco y respeta la reducción de movimiento.
- El gestor de Páginas incorpora nombres accesibles en acciones y se adapta a pantallas estrechas. La tabla de Usuarios desplaza sus columnas dentro de su contenedor.

## 2.6.0-RC3 · Candidato validado localmente

- Mejorado el contraste de los enlaces de cabecera en modo automático. Corregida la selección de los logos de reserva para fondos claros y oscuros.
- El editor de Identidad Visual guarda la paleta en una transacción y rechaza formularios desactualizados. La caché de páginas se invalida después de confirmar el guardado.
- Verificadas localmente las cabeceras clásica y extendida y la edición con dos cuentas y caché activa. La validación comercial en cPanel queda pendiente.

## 2.6.0-RC2 · Candidato validado localmente

La validación de instalación, actualización, bloqueo del asistente y restauración en cPanel queda pendiente.

- PHPMailer actualizado a 7.5.0 y OTPHP a 11.6.0. Composer Audit pasó de nueve avisos a cero en el archivo de bloqueo actualizado.
- Apache limita el acceso web de las Apps a sus recursos públicos, protege las carpetas de trabajo y bloquea extensiones ejecutables en nombres compuestos de Apps y medios.
- Los fallos de correo registran un diagnóstico general sin guardar el cuerpo del mensaje ni la respuesta original del transporte.
- El esquema compartido por instalación y actualización crea la tabla que conserva el estado de licencia entre solicitudes y durante interrupciones del servicio.

## 2.6.0-RC1 · Candidato local

- La distribución y el instalador usan una fuente de versión común. El actualizador, el catálogo firmado y las aplicaciones reconocen el formato de candidato y lo ordenan antes de la versión final.
- La publicación por CLI conserva el slug de la página editada, aplica las mismas reservas de rutas que la publicación web y mantiene las comprobaciones de colisiones y revisiones.
- El formulario y la portada aplican el mismo límite de desenfoque para cada tipo de Hero. Las pruebas verifican también la recuperación de secciones y el uso de colores manuales en Personas.
- La prueba de cabecera en Chrome verifica el cambio de logo al cruzar 992 y 993 px, el desplazamiento y la recuperación del estado inicial. Twig versiona los archivos CSS y JavaScript con su fecha de modificación también cuando la raíz pública está separada.

- Actualizadas las bibliotecas Twig, OTPHP y SVG Sanitizer. La auditoría de dependencias se ejecuta por CLI y el panel lee el resultado con su fecha y archivo de dependencias asociado.
- El escaneo de integridad requiere una operación administrativa con CSRF. La retención de auditoría usa una tarea programada. HTTPS y HSTS comparten el criterio de confianza de la cookie de sesión.
- Las vistas administrativas muestran el estado de las credenciales de mantenimiento y SMTP. El operador puede conservarlas o reemplazarlas mediante los controles correspondientes. El modo SMTP se normaliza a `encryption`.
- La instalación nueva y la preparación de MySQL para pruebas comparten el esquema. Las actualizaciones protegen la ejecución concurrente y registran el checksum del SQL aplicado.
- Formularios desde navegadores externos con autorización de vida corta habilitada por formulario y origen. El envío del sitio conserva su CSRF de sesión.
- Edición de redirecciones con Twig y retorno al listado activo. Registro declarativo de método y rol en rutas sensibles y en las operaciones del CRM.
- Editor de artículos con Tiptap local, biblioteca de medios compartida, HTML saneado y borradores privados con control de versión.
- Vista previa del constructor con selección de secciones y tema. Reordenamiento con ratón, teclado y pantalla táctil mediante un controlador local. Avisos y preferencias del panel compartidos.
- Tema público configurable desde Identidad Visual y traducciones de recuperación de acceso, editor y controles relacionados en ES, EN y PT.
- Catálogo de actualizaciones firmado y validación de la fecha de expiración de licencias cuando figura en el documento firmado. Actualizaciones verificadas con una clave independiente de licencias e integridad.

## 2.5 · 27 de noviembre de 2026

- Instalador para cPanel y distribución completa con verificación de integridad. [Publicación 2.5](https://github.com/JorgeNazarioAI/eolo-cms/releases/tag/v2.5)
