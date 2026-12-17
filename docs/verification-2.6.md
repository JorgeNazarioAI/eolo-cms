# Validación local de Eolo Web CMS 2.6

## Ejecutar las pruebas

Con el PHP CLI de MAMP y MySQL iniciado, prepara una base exclusiva con datos ficticios en cada corrida. El comando solicita la contraseña en Terminal y el valor queda dentro del subshell.

```zsh
(
  cd /Applications/MAMP/htdocs/eolo-web || exit
  read -rs 'DB_PASS?Contraseña de MySQL de MAMP: '
  printf '\n'
  export DB_PASS DB_HOST=localhost DB_USER=root
  export DB_NAME="eolo_web_test_26_$(date +%Y%m%d_%H%M%S)_$$"
  eolo_php=/Applications/MAMP/bin/php/php8.3.30/bin/php
  "$eolo_php" database/setup.php --test &&
    "$eolo_php" vendor/bin/phpunit --do-not-cache-result --display-skipped --fail-on-skipped
)
```

`database/setup.php --test` comprueba el destino local y el prefijo `eolo_web_test`. Crea la base si hace falta y exige que esté vacía antes de importar el esquema del instalador, la migración incremental y el usuario ficticio. El entorno temporal de PHPUnit contiene sesiones, caché y registros. Los respaldos y paquetes de las pruebas usan directorios independientes.

```sh
php composer.phar lint
php composer.phar i18n:check
php composer.phar test:unit
php composer.phar test:int
php composer.phar audit --locked
git diff --check
npm --prefix tools/blog-editor ci
npm --prefix tools/blog-editor run build
npm --prefix tools/blog-editor test
```

CI prepara MySQL 8.0 y ejecuta las suites con PHP 8.3 y 8.4. El build del editor usa el lock de npm, deja el bundle y las licencias en `js/vendor/` y comprueba en un DOM de prueba la edición, el recorrido del HTML histórico y el reordenamiento con teclado.

## Resultados del 2 de diciembre de 2026

- MAMP con PHP 8.3.30 y MySQL local por TCP. PHPUnit completó 521 pruebas y 1.945 aserciones sin omisiones en una base nueva con datos ficticios.
- El análisis de sintaxis, la paridad de 315 claves ES/EN/PT y la revisión del diff pasaron. Composer y npm de producción informaron cero avisos.
- El ZIP completo y el incremental se verificaron con claves ficticias. El actualizador de 2.5 aplicó el incremental en una copia aislada, conservó la cuenta y el valor SMTP de prueba, creó la tabla de borradores y registró la migración. La segunda aplicación omitió el SQL registrado. El manifiesto firmado de 2.6 pasó la comprobación.
- El panel aislado respondió por HTTP. Se verificaron el inicio de sesión con una cuenta ficticia, la entrega de la barra y del selector de medios, el guardado del borrador, su recuperación y el conflicto 409. El escaneo rechazó el método incorrecto con 405 y la solicitud sin CSRF con 403.
- Pendientes antes de la publicación oficial. Recorrido del panel en navegador con VoiceOver y táctil, medición Lighthouse y validación en cPanel con las claves de publicación.

## Formularios externos

Habilita orígenes por cada slug en `config/config.php`.

```php
define('CMS_HEADLESS_FORM_ORIGINS', ['contacto' => ['https://app.example.test']]);
```

El navegador obtiene una autorización en `GET /api/forms/contacto/token` al cargar el formulario. Para enviar usa `POST /api/forms/contacto/submit` con `Content-Type: application/json` y un objeto con `token`, `fields` y `website` vacío. La autorización caduca a los diez minutos y su identificador se reutiliza al reintentar el mismo envío. La aplicación verifica origen, formulario, caducidad y tamaño antes del flujo común de validación, antispam, persistencia y `form.submitted`. `OPTIONS` responde según el origen y los encabezados permitidos. El formulario nativo conserva su acción `/form/:slug/submit` y CSRF de sesión.

## Estado de los issues

| Issue | Evidencia en la rama y verificación de aceptación |
| --- | --- |
| #1 · Unitarias | Suites separadas. Cobertura de saneado, bloqueo por método, SMTP, catálogo, tema y helpers del CRM en `Release26ControlsTest`. |
| #2 · Integración | Esquema, fixture, sesiones temporales y pruebas de respaldos, firma, rollback, migración y borradores. Requiere la corrida en MySQL. |
| #3 · CI | Matriz PHP 8.3/8.4 con MySQL 8.0 y fallo por omisiones. Contrato de lint, i18n y Composer en el workflow. |
| #4 · Formularios externos | Lista exacta por slug, preflight y autorización efímera en `FormSubmitController` y `HeadlessFormGrant`. Unidad para alcance, caducidad y métodos. |
| #5 · Operaciones administrativas | Escaneo por POST con rol y CSRF, reporte por GET, retención por CLI y HTTPS centralizado. Falta comprobación detrás del proxy del despliegue. |
| #6 · SMTP | `MailService` normaliza `encryption` y acepta `secure` legado. Prueba unitaria con PHPMailer sin red. Falta ejecutar la migración contra MySQL. |
| #7 · Administración | `create-admin-user.php` solicita correo y contraseña definitiva y aplica la política. Setup y semilla de desarrollo excluidos del ZIP. |
| #8 · Migraciones | `SchemaMigrations` comparte ejecución, bloqueo y registro entre instalación, actualización y pruebas. Cobertura de fallo y reintento pendiente de MySQL. |
| #9 · Permisos | Metadatos declarativos en rutas sensibles y mutaciones del CRM. Se mantienen las comprobaciones del controlador. Unidad para métodos y jerarquía. |
| #10 · Composer | `app/Commands/composer-audit.php` publica caché de forma atómica. Panel con estados vigente, vencido, ausente y error. |
| #11 · Redirecciones | Vista Twig con formulario, CSRF y retorno al listado de redirecciones del núcleo o de Eolo SEO. Verificación de flujo en el panel pendiente. |
| #12 · Mantenimiento e integridad | Contraseña sin precarga, confirmación para sustituir o retirar y comprobación de la firma del paquete. Verificada la lógica pura y la compilación con claves ficticias. |
| #13 · Editor | Tiptap local, HTMLPurifier en servidor y DOMPurify en editor. Pruebas con título, leyenda, tabla, imagen y video permitido. |
| #14 · Medios | Parcial y selector compartidos con el constructor. Inserción con texto alternativo o declaración decorativa. Falta prueba real de táctil y foco en el panel. |
| #15 · Borradores | Registro por cuenta y artículo con versión optimista. La integración comprueba aislamiento y conflicto con MySQL. |
| #16 · Barra | Nombre accesible, estado de formato, flechas, diálogos y controles de mayor tamaño táctil. Falta comprobación audible con VoiceOver. |
| #17 · Vista previa | Selección de sección en iframe autorizado, origen y ventana verificados, recarga agrupada, scroll y modo de tema. Falta recorrido autenticado en los tres tamaños. |
| #18 · Reordenamiento | Ayudante local en páginas, secciones, formularios, menú, pie y CRM. Prueba DOM de teclado y foco. Falta arrastre real con táctil. |
| #19 · Diálogos y preferencias | Avisos compartidos, diálogo de entradas y confirmación, popover de cuenta con alternativa y migración de preferencias. |
| #20 · Idiomas | Paridad ES/EN/PT y recuperación de acceso probada. Traducciones adicionales en controles del editor, tema y CRM. Continúa la cobertura de textos existentes fuera de esos flujos. |
| #21 · Tema público | Claro, oscuro y preferencia del dispositivo en Identidad Visual. Los tokens y el iframe comparten el mecanismo de tema. Falta contraste visual con una instalación temática real de prueba. |
| #22 · Componentes | CSS de identidad visual extraído y parciales compartidos de editor, medios y recuperación de acceso. Falta comparar visualmente cada pantalla. |
| #23 · Documentación | Changelog y guías de instalación, migración, catálogo y cPanel. |
| #24 · Licencias | Catálogo con metadatos firmados y firma de paquete independiente. Vencimiento firmado, licencias perpetuas y suspensión persistida. Pruebas de firma con llaves ficticias. |
| #25 · CRM | Contrato de rutas, capacidades y helpers documentado y verificado en unidad. |
| #26 · Constructor | Prueba de versión concurrente, recuperación, actualización y desvinculación de un bloque y caché temporal. Pendiente de MySQL y navegador autenticado. |
