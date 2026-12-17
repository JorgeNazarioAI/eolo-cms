# PROMPT — AUDITORÍA Y COMPLETADO DE IDIOMAS EN TODO EL CMS

## Objetivo

Revisar una por una las pantallas y acciones del panel administrativo de Eolo Web CMS para que la interfaz cambie de forma completa y coherente entre español, inglés y portugués. La selección ya cambia partes de la navegación, pero algunas pantallas conservan etiquetas, tablas, botones, ayudas, confirmaciones y errores en español.

El alcance es la localización de la interfaz existente. No se debe traducir automáticamente el contenido creado por los usuarios.

## Contexto técnico inicial

Confirma este contexto en el checkout antes de editar:

- El checkout observado estaba en la rama `security/protect-installer`, versión `2.8.0-RC1`.
- `LanguageService` carga los catálogos `app/Languages/es.json`, `en.json` y `pt.json`. El español completa claves ausentes en inglés o portugués, por lo que una pantalla incompleta puede mezclar idiomas sin mostrar un error.
- La preferencia global y la individual se guardan en la base de datos y la selección activa también se conserva en la sesión.
- Las traducciones comunes de la interfaz pertenecen a los catálogos JSON del CMS. El sistema también permite sobrescrituras en `storage/languages`. La base de datos contiene preferencias y contenido operativo del CMS.
- En Formularios ya se observaron cadenas fijadas en español en `FormsController`, sus plantillas y `FormFieldRules`. Algunos ejemplos son títulos de página, encabezados de tabla, acciones, mensajes de guardado y validaciones. Comprueba el resto de vistas y controladores para detectar el alcance completo.

No supongas que la paridad de claves entre JSON equivale a cobertura de traducción.

## Distinción de datos

Antes de cambiar cada cadena, clasifícala como interfaz del CMS o contenido de usuario:

- Las etiquetas del panel, nombres de columnas, acciones, ayudas, mensajes del sistema, validaciones, estados y nombres visibles de tipos incorporados son interfaz y deben usar el sistema de traducción.
- Los nombres, títulos y descripciones de formularios creados por usuarios, etiquetas y opciones de campos personalizadas, respuestas recibidas, títulos de páginas, artículos, productos y demás contenido almacenado son datos del usuario. Deben seguir mostrándose como fueron guardados.
- La preferencia de idioma y el contenido funcional de usuarios pueden residir en la base de datos. Las traducciones de interfaz siguen los catálogos del CMS, salvo que ya exista una función administrativa específica de traducciones personalizadas. No migres los catálogos de interfaz a tablas por inferencia.
- Si una cadena predeterminada de interfaz se guardó históricamente en una fila de la base, identifica si es un valor inicial del sistema o texto personalizado. Traduce en tiempo de presentación solo los valores identificados de forma segura como valores del sistema. No traduzcas por coincidencia de texto ni alteres respuestas o contenido personalizado.

## 1. Línea base y protección del checkout

1. Registra rama, versión, estado local de Git y archivos relacionados ya modificados. Hay cambios locales preexistentes. Consérvalos y evita restaurarlos, sobrescribirlos o preparar archivos para commit.
2. Revisa el flujo de idioma desde el selector y la configuración hasta el bootstrap, la sesión, el perfil de usuario y el idioma global.
3. Comprueba el idioma activo después de guardar, de la redirección, al navegar a una vista interna, al recargar y al volver a iniciar sesión. Cambia en ciclo español → inglés → portugués → español.
4. Distingue las pruebas que pueden hacerse sin base de datos de las que requieren persistencia. Usa solo una base aislada y cuentas ficticias para pruebas con MySQL. No leas ni modifiques filas de usuarios reales.

## 2. Auditoría pantalla por pantalla

Construye un inventario de rutas administrativas y recorre cada pantalla con datos representativos en español, inglés y portugués. Incluye la navegación lateral, encabezado, pestañas, contenido principal, tablas, filtros, formularios, botones, menús, modales, notificaciones, errores, estados vacíos, ayuda y nombres accesibles.

Revisa como mínimo:

- Configuración e identidad visual.
- Inicio, páginas, categorías y constructor de secciones.
- Medios, menús, iconografía y papelera.
- Blog, categorías, comentarios y editor.
- Formularios en todos sus recorridos descritos abajo.
- Usuarios, permisos, auditoría, seguridad, respaldos y mantenimiento.
- Apps, incluidas las pantallas de ajustes que estén instaladas.
- SEO, redirecciones, errores 404, sistema y actualizaciones.

Para cada ruta registra idioma seleccionado, textos que no cambian, origen de esos textos, archivo responsable, corrección prevista y resultado posterior. Revisa también las respuestas JSON y los mensajes mostrados por JavaScript. Una traducción correcta del menú no cuenta como validación de la pantalla abierta.

### Recorrido obligatorio de Formularios

Prueba la lista, creación, edición del formulario, constructor de campos, respuestas, papelera, restauración, eliminación, filtros y cambios de estado. Incluye:

- Encabezados de tablas, filtros, contadores, estados, acciones, botones y ayudas.
- Tipos de campo incorporados, etiquetas de propiedades, opciones predeterminadas y accesibilidad.
- Mensajes AJAX, errores del servidor, confirmaciones, avisos, envío o reintento de correo, paginación y estados vacíos.
- Validaciones para campos obligatorios, correo, URL, fecha, teléfono, consentimiento y opciones, en los tres idiomas.
- Exportación CSV. Clasifica por separado los encabezados funcionales exportados y los valores de campos creados por el usuario. Conserva el contenido de las respuestas.
- Formulario público y sus mensajes de envío, solo hasta donde sea necesario para asegurar que la localización del panel no alteró su comportamiento.

Usa formularios y campos ficticios. No edites formularios reales ni envíes correos o respuestas a servicios reales.

## 3. Revisión de traducciones

- Confirma JSON válido y compara claves faltantes y sobrantes entre los tres idiomas.
- Comprueba valores vacíos, valores que quedaron literalmente en español, placeholders, interpolaciones, pluralización, mayúsculas, acentos y cadenas HTML permitidas.
- Busca cadenas visibles fijadas en español en Twig, PHP, JavaScript y HTML, incluidos textos de controladores y servicios como `FormsController` y `FormFieldRules`.
- Usa el español como referencia de significado. Redacta inglés y portugués naturales y consistentes, sin traducciones palabra por palabra que cambien el sentido.
- Mantén las claves existentes cuando correspondan. Añade claves compartidas donde una misma cadena de interfaz se repita. No uses etiquetas traducidas como valores persistidos de enums o estados internos.
- Evita los mensajes silenciosos que devuelven el nombre de una clave o recurren a español sin que las pruebas detecten la ausencia. Conserva un fallback definido para instalaciones incompletas y haz que la falta de traducción sea detectable.
- Revisa atributos `aria-label`, `title`, texto accesible de iconos, confirmaciones de acciones y mensajes de error, además del texto visible.

## 4. Corrección y cobertura

- Corrige la causa por la que cada texto de interfaz ignora el idioma activo. Usa `LanguageService` y el mecanismo común del CMS, sin crear un segundo sistema de traducción.
- Localiza también respuestas JSON de controladores y errores generados por servicios. No traduzcas respuestas, opciones o etiquetas personalizadas que el usuario guardó en la base.
- Añade pruebas automatizadas para cobertura y estructura de los catálogos, placeholders, fallback, detección de cadenas fijadas y renderizado de cada recorrido corregido.
- Añade pruebas de integración con almacenamiento aislado para confirmar persistencia de idioma global e individual, sesión, autenticación y aislamiento entre cuentas cuando aplique.
- Prueba cada cambio en español, inglés y portugués, y vuelve a español para comprobar el retorno. Revisa escritorio y móvil, texto largo, tablas, foco, nombres accesibles, acciones y ausencia de desbordamientos.

## 5. Criterios de aceptación

- Todas las áreas declaradas como revisadas se muestran en el idioma activo, incluidos encabezados, tablas, acciones, validaciones, confirmaciones y elementos accesibles.
- La lista de navegación y el contenido de las pantallas coinciden en idioma después de cada cambio, redirección, navegación y recarga probados.
- Se puede cambiar repetidamente entre español, inglés y portugués, y volver a español sin residuos visibles del idioma anterior.
- Las traducciones de interfaz usan los catálogos del CMS. Las preferencias se persisten según el diseño actual. No se cambia el contenido personalizado ni se traduce automáticamente información del usuario.
- Las pruebas detectan claves o cadenas incompletas, y registran pantallas efectivamente revisadas. No se declara cobertura total basándose solo en igualdad de claves.
- La suite y los recorridos completados quedan reportados con resultados exactos, fallos y limitaciones.

## Restricciones

- Trabaja solo en el checkout local y en datos ficticios o una base aislada de ensayo.
- No modifiques la base habitual ni datos reales de usuarios, formularios o respuestas.
- No ejecutes migraciones destructivas, no hagas commits, push, publicación, despliegue ni promoción de versión.
- No inicies otro prompt o etapa.
- Conserva los cambios locales existentes y documenta cualquier prueba que no pueda ejecutarse.

## Entrega

Informa rama y versión inicial, causa de los textos que no respetaban el idioma, rutas y áreas revisadas, archivos modificados, decisiones entre interfaz y contenido de usuario, pruebas y resultados exactos, y pendientes. Distingue cada recorrido probado de las áreas que solo se inspeccionaron. No cambies la versión del CMS sin autorización posterior.
