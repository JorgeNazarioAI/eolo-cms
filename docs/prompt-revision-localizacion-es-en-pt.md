# PROMPT — REVISIÓN Y ACTUALIZACIÓN DE IDIOMAS DEL CMS

## Objetivo

Audita y completa la localización de la interfaz administrativa de Eolo Web CMS en español, inglés y portugués. El idioma que selecciona cada usuario debe mantenerse de forma coherente en todas las áreas del panel, incluidas páginas, secciones, artículos, catálogo, Apps, ajustes, SEO, formularios, menús, avisos, diálogos, validaciones y estados vacíos.

## Alcance

1. Registra rama, versión, estado de Git y cambios locales antes de editar. Conserva los cambios preexistentes y limita el trabajo a traducciones, resolución de idioma, componentes y pruebas de localización.
2. Recorre el CMS para localizar texto visible fijado en español, traducciones ausentes, claves sin uso, traducciones inconsistentes y errores al cambiar entre idiomas. Incluye plantillas Twig, PHP, JavaScript, atributos accesibles, mensajes de servidor, notificaciones, contenido de menús del panel, modales y formularios.
3. Sigue el flujo de selección de idioma desde configuración hasta todas las vistas. Comprueba persistencia al navegar, recargar, cerrar sesión y volver a entrar según el comportamiento existente. Revisa inglés y portugués además de español, y verifica el idioma de respaldo cuando una clave no existe.
4. Completa los catálogos de traducción existentes sin cambiar la estructura de claves ni eliminar claves válidas. Mantén nombres de claves, variables, interpolaciones, etiquetas HTML permitidas y formato. Asegura que textos equivalentes usen la misma terminología y tono en los tres idiomas.
5. Traduce la interfaz del CMS. No traduzcas títulos, descripciones, slugs, contenido editorial, nombres de productos, campos creados por usuarios, nombres comerciales ni otros datos almacenados por el usuario. No cambies datos de la base para hacer pasar la revisión.
6. Corrige la causa de los textos que ignoran el idioma seleccionado. Evita duplicar catálogos de traducción o introducir cadenas visibles nuevas fijadas a un solo idioma. Conserva compatibilidad con la arquitectura y las convenciones actuales.
7. Añade cobertura automatizada para detectar claves faltantes, claves extra inesperadas, placeholders distintos y cadenas administrativas fijadas fuera del sistema de traducción en las áreas revisadas. Incluye pruebas de cambio de idioma en las pantallas afectadas.
8. Verifica visualmente las áreas modificadas en español, inglés y portugués, en escritorio y móvil. Revisa textos largos, botones, navegación, tablas, campos, avisos, foco, nombres accesibles y desbordamientos. Cambia de idioma y regresa al idioma anterior para comprobar consistencia.
9. Ejecuta las pruebas específicas y la suite disponible. Informa las pruebas no ejecutadas, fallidas o afectadas por dependencias externas. No presentes como validado un idioma o flujo que no se haya comprobado.

## Restricciones

- Trabaja únicamente en el checkout local y en datos ficticios o una base aislada de ensayo cuando una prueba requiera persistencia.
- No modifiques la base habitual, no ejecutes migraciones destructivas ni borres datos.
- No hagas commits, push, publicación, despliegue ni promoción de versión.
- No inicies otro prompt o etapa de desarrollo.
- Si el estado local impide una comparación segura, conserva los archivos y documenta la limitación. No restaures ni sobrescribas cambios preexistentes.

## Criterios de aceptación

- El selector de idioma afecta a la interfaz completa de las áreas cubiertas y se mantiene tras la navegación y recarga previstas por la aplicación.
- Español, inglés y portugués tienen las mismas claves requeridas y placeholders compatibles.
- No hay texto funcional administrativo visible en un idioma distinto al seleccionado en las pantallas probadas, salvo nombres propios o contenido editorial del usuario.
- Los errores, confirmaciones, ayudas, etiquetas accesibles y estados dinámicos también respetan el idioma activo.
- La interfaz conserva legibilidad y operación en los tamaños probados, sin cortes ni desbordamientos introducidos por traducciones más largas.
- Las pruebas automatizadas y verificaciones manuales quedan documentadas con resultados exactos.

## Entrega

Resume los archivos tocados, áreas revisadas, problemas encontrados, decisiones terminológicas, cobertura automatizada, tamaños y navegadores comprobados, resultados exactos de la suite y pendientes. Distingue los cambios efectivamente implementados de las áreas que solo fueron inspeccionadas. No cambies la versión del CMS como parte de esta tarea sin autorización expresa posterior.
