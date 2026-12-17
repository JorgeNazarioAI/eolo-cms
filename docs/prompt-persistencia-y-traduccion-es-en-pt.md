# PROMPT — IDIOMAS DEL CMS: TRADUCCIÓN, CAMBIO Y PERSISTENCIA

## Objetivo

Revisar y completar la configuración de idiomas de Eolo Web CMS para que la interfaz administrativa funcione correctamente en español, inglés y portugués. Al elegir un idioma, toda la interfaz cubierta debe cambiar a ese idioma y conservar la preferencia al navegar, recargar o iniciar una sesión posterior. El usuario debe poder alternar repetidamente entre español, inglés y portugués sin que queden etiquetas del idioma anterior ni se pierda su preferencia.

## Contexto técnico que se debe verificar

El checkout contiene catálogos `app/Languages/es.json`, `en.json` y `pt.json`. `LanguageService` ofrece esos idiomas, carga el catálogo base y los archivos personalizados de `storage/languages`, y usa español como respaldo para claves ausentes. La configuración distingue el idioma global (`config_language.default_lang`) del idioma individual de cuenta (`users.language`). El bootstrap lee `$_SESSION['user_lang']`, y la autenticación inicializa esa preferencia desde el perfil o el idioma global.

Confirma estas rutas y comportamientos contra el código vigente antes de asumir que siguen iguales. Trata este contexto como orientación, no como evidencia de que el flujo esté correcto.

En una revisión inicial del checkout del 15 de diciembre de 2026, los tres JSON tenían 863 claves de nivel superior, sin diferencias de conjunto ni valores vacíos. Una comparación preliminar de placeholders comunes encontró cero diferencias. Aun así, 60 valores de `en.json` y 145 de `pt.json` coinciden literalmente con español. Algunos pueden ser términos técnicos o nombres válidos. Revisa cada caso en contexto antes de clasificarlos como traducciones faltantes. La paridad de claves no demuestra que las pantallas estén localizadas.

El método `ConfigController::updateLanguage()` leído en esta revisión guarda `default_lang` y `user_lang` sin una comprobación explícita de pertenencia al conjunto de idiomas disponibles. Revisa también las rutas de importación y exportación de catálogos y valida los códigos antes de usarlos. Corrige esa validación dentro del alcance de localización si sigue ausente.

## 1. Línea base

- Registra la rama, versión, estado local de Git y los archivos ya modificados antes de trabajar. Conserva todo cambio preexistente y evita restaurar, sobrescribir o preparar archivos ajenos a la tarea.
- Revisa la configuración, `LanguageService`, bootstrap, autenticación, almacenamiento de preferencias, vistas y scripts de idioma, catálogos JSON y pruebas existentes.
- Confirma qué diferencia actualmente el idioma predeterminado global de la preferencia individual. Identifica qué roles pueden cambiar cada preferencia y cuál es el alcance de cada una.
- No cambies la base habitual ni los datos de usuarios para ensayar. Si el flujo requiere persistencia, usa una base de ensayo aislada y cuentas ficticias.

## 2. Recorrido funcional obligatorio

Prueba el ciclo completo desde la configuración del panel:

1. Selecciona inglés para la cuenta actual, guarda y comprueba el idioma inmediatamente después de la redirección.
2. Navega a varias áreas, recarga, abre enlaces internos, vuelve al panel de configuración y confirma que inglés sigue seleccionado y activo.
3. Repite el flujo con portugués.
4. Regresa a español y confirma que el cambio funciona sin cerrar sesión.
5. Cierra sesión e inicia otra vez. Comprueba que se recupera el idioma guardado para esa cuenta.
6. Cambia el idioma global y verifica su efecto en una visita o cuenta sin preferencia propia. Asegúrate de que cambiarlo no sobrescriba las preferencias de cuentas existentes.
7. Usa dos cuentas ficticias con idiomas distintos y sesiones independientes. Comprueba que cambiar el idioma de una no cambia el de la otra.
8. Comprueba que el idioma permanece coherente al usar pestañas nuevas y que una sesión antigua no reactiva una selección anterior tras un cambio guardado.
9. Verifica las claves faltantes y la regla de respaldo. Una ausencia debe resolverse de forma predecible y no dejar la interfaz mezclada silenciosamente. Registra cada excepción real.

## 3. Cobertura de traducción

- Comprueba las claves de los tres JSON, JSON válido, claves faltantes y extras, valores vacíos, placeholders y formato. No concluyas que la traducción está completa solo porque los archivos tengan la misma cantidad de claves.
- Recorre las áreas administrativas y busca cadenas visibles fijadas en español en Twig, PHP, JavaScript, HTML, atributos `title`, `aria-label`, avisos, confirmaciones, validaciones, estados vacíos, menús y diálogos.
- Prioriza Configuración, navegación lateral, Inicio, Páginas y sus secciones, Menús, Medios, Blog, Catálogo, Apps, SEO, Formularios, Usuarios, Seguridad, Auditoría, respaldos y actualizaciones.
- Verifica etiquetas y textos generados en cliente después de cambiar de idioma, incluidos diálogos, mensajes asíncronos y formularios dinámicos.
- Traduce la interfaz del CMS. Conserva sin traducir los títulos, descripciones, slugs, contenido editorial, productos y demás valores creados por usuarios, salvo que exista una función explícita de contenido multilingüe.
- Conserva claves, interpolaciones, marcadores, HTML permitido y comportamiento existente. Usa terminología consistente y natural en inglés y portugués.
- Valida que los códigos admitidos para selección, importación o carga sean exactamente los idiomas permitidos por la aplicación. No construyas rutas de archivo a partir de entrada arbitraria.

## 4. Implementación y pruebas

- Corrige la causa del fallo en la resolución, persistencia o renderizado. Reutiliza el sistema de traducción actual, sin crear catálogos paralelos.
- Añade pruebas para igualdad y consistencia estructural de claves, placeholders, idioma faltante, fallback, guardado global, guardado por usuario, persistencia tras una nueva solicitud, autenticación, cambio entre idiomas, retorno a español y aislamiento entre cuentas.
- Añade pruebas de renderizado para las áreas que se corrijan. Asegura que el cambio en cliente también actualice textos accesibles y elementos generados dinámicamente.
- Ejecuta los recorridos de navegador con datos ficticios en español → inglés → portugués → español, incluyendo guardar, navegar y recargar. Revisa escritorio y móvil, tablas, botones, textos largos, errores, diálogos, foco y desbordamiento.
- Ejecuta las pruebas específicas y la suite local disponible. Informa los resultados exactos y explica cualquier prueba omitida, fallo o dependencia indisponible.

## Criterios de aceptación

- El idioma individual elegido se refleja en todas las áreas administrativas cubiertas y persiste después de navegar, recargar y volver a iniciar sesión.
- La preferencia individual y el idioma global tienen efectos diferenciados y previsibles. Cambiar una no altera la otra.
- Una cuenta no modifica el idioma activo de otra cuenta.
- El recorrido de ida y vuelta entre español, inglés y portugués no conserva textos visibles del idioma anterior, salvo contenido propio del usuario o excepciones documentadas.
- Los catálogos mantienen claves y placeholders compatibles, y el fallback funciona de forma comprobada.
- Los idiomas probados no causan cortes, solapamientos ni pérdida de controles en los tamaños verificados.
- Las pruebas documentan la cobertura real. No se declara completa una sección que solo se inspeccionó parcialmente.

## Restricciones

- Trabaja únicamente en el checkout local y usa cuentas o datos ficticios para las pruebas.
- No cambies la base habitual, no ejecutes migraciones destructivas y no alteres contenido real de usuarios.
- No hagas commits, push, publicación, despliegue ni promoción de versión.
- No inicies otra etapa o prompt.
- Si un flujo no puede probarse, implementa las correcciones locales que sí puedan validarse y documenta con precisión lo que queda pendiente.

## Entrega

Informa rama y versión inicial, archivos modificados, comportamiento observado antes y después, idiomas y áreas recorridas, pruebas ejecutadas y resultados exactos, limitaciones y pendientes. Separa las traducciones efectivamente comprobadas de las áreas que solo fueron inspeccionadas. No cambies la versión del CMS sin aprobación expresa posterior.
