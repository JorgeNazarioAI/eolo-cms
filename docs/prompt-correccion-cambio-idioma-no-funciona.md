# PROMPT — CORREGIR EL CAMBIO DE IDIOMA DEL PANEL

## Incidencia observada

Al cambiar el idioma individual desde Configuración, el formulario vuelve a `/admin/config?error=1` y el menú lateral permanece en español. El comportamiento se ha observado especialmente al seleccionar inglés o portugués. La incidencia debe reproducirse y su causa debe confirmarse antes de aplicar una corrección.

## Objetivo

Corregir el cambio de idioma del panel para que español, inglés y portugués se apliquen al usuario que los selecciona, permanezcan activos tras la redirección, navegación y recarga, y se recuperen al iniciar una sesión posterior. El menú y el resto de la interfaz deben reflejar la selección. El idioma global debe conservar un alcance distinto de la preferencia individual.

## Contexto del código que debe volver a verificarse

- `LanguageService::getAvailableLanguages()` enumera `es`, `en` y `pt`.
- `ConfigController::updateLanguage()` guarda `config_language.default_lang`, actualiza `users.language`, escribe `$_SESSION['user_lang']` y redirige. Actualmente ambas operaciones de guardado pueden acabar en la misma URL `?error=1`, de modo que ese parámetro no identifica por sí solo cuál falló.
- `index.php` inicializa las traducciones desde `$_SESSION['user_lang']` o desde el idioma global resuelto.
- `AuthenticationService::grantFullSession()` rellena `user_lang` desde la preferencia de la cuenta o el idioma global.
- La plantilla del panel obtiene los textos traducidos mediante el servicio común. Revisa también el renderizado y los archivos heredados de plantilla.

Verifica que las rutas, implementaciones y archivos sigan vigentes en el checkout actual. No des por confirmado el diagnóstico a partir de este resumen.

## Procedimiento

1. Registra rama, versión, estado local de Git y archivos relacionados ya modificados. Preserva los cambios preexistentes. No restaures, sobrescribas ni prepares archivos para commit.
2. Reproduce el fallo en entorno local con una cuenta ficticia y datos de ensayo. No cambies el idioma de la cuenta real del usuario.
3. Determina si falla la escritura de `config_language`, la actualización de `users.language`, la asignación de sesión, la inicialización de `LanguageService`, el catálogo JSON o el renderizado del menú. Inspecciona el resultado de cada paso sin registrar credenciales, tokens ni datos personales.
4. Haz que los errores permitan distinguir el campo o persistencia que falló, con mensajes útiles para el usuario y registros técnicos seguros. No informes éxito si una de las escrituras requeridas falló. Evita guardar parcialmente global y usuario sin detectarlo ni comunicarlo.
5. Valida los códigos de idioma contra la lista permitida antes de guardar preferencias, cargar archivos o importar/exportar catálogos. Rechaza valores inesperados de manera segura.
6. Corrige la causa mínima que explique el fallo. Confirma que cambiar el idioma individual se aplica inmediatamente después de la redirección y no depende de cerrar sesión. Asegura que una cuenta no cambie el idioma de otra.
7. Comprueba el ciclo español → inglés → portugués → español en el menú y vistas internas, con navegación, enlaces, recarga, nueva pestaña y nuevo inicio de sesión. Comprueba por separado el idioma global con una sesión sin preferencia individual.
8. Verifica catálogos y fallback para que las claves ausentes no reviertan toda la interfaz a español ni dejen residuos del idioma anterior. Confirma que las plantillas no mezclen cadenas fijas con cadenas traducidas en las pantallas corregidas.
9. Añade pruebas para reproducción, éxito, errores de guardado, persistencia entre solicitudes, preferencia de usuario, configuración global, retorno al idioma anterior y aislamiento entre cuentas. Usa almacenamiento y cuentas ficticias.
10. Ejecuta pruebas específicas y la suite local. Revisa los tres idiomas en las áreas tocadas, en escritorio y móvil, incluidos nombres accesibles y estados de error. Informa resultados exactos y deja explícito todo lo no probado.

## Criterios de aceptación

- Seleccionar inglés o portugués no devuelve `?error=1` en condiciones válidas y el menú cambia al idioma elegido en la solicitud siguiente.
- La preferencia individual permanece al navegar, recargar, abrir otra pestaña e iniciar otra sesión.
- Al volver a español, la interfaz retorna completamente a español, sin residuos de las selecciones anteriores.
- Cambiar el idioma global no sobrescribe la preferencia individual de cuentas existentes.
- Los errores de persistencia se muestran de manera específica y no se presenta una operación parcial como exitosa.
- Los valores no admitidos se rechazan sin construir rutas de archivos desde entradas arbitrarias.
- Las pruebas registran exactamente qué idiomas, pantallas y recorridos se validaron.

## Restricciones

- Trabaja solo en el checkout local y usa cuentas y datos ficticios.
- No cambies la base habitual ni ejecutes migraciones destructivas.
- No hagas commits, push, publicación, despliegue ni promoción de versión.
- No inicies otra etapa o prompt.
- Conserva los cambios locales existentes y documenta cualquier bloqueo que impida completar una prueba.

## Entrega

Informa rama y versión inicial, causa confirmada, evidencia que la sustenta, archivos modificados, comportamiento antes y después, idiomas y áreas probadas, resultados exactos de las pruebas y pendientes. Distingue claramente entre un fallo reproducido, una hipótesis y un caso que no pudo probarse.
