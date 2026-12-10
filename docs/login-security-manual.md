# Eolo Login Security — manual operativo

## Instalación en una instalación existente

1. Confirmar que la copia de seguridad y la clave de `Crypto` están disponibles.
2. Ejecutar desde la raíz del CMS, con el PHP de MAMP:

   `php database/migrate_login_security.php`

   La migración es idempotente y solo actúa por CLI. No ejecuta `migrate_2fa`, `migrate_encryption` ni `migrate_drop_2fa`; las columnas históricas, si existen, no se reutilizan.
3. La App opcional **Eolo Login Security** no forma parte de la instalación actual. El login, los límites, las sesiones y la auditoría viven en el núcleo y no dependen de un plugin.
4. Configurar SMTP si se desea recuperación por correo. La pantalla de recuperación siempre responde igual para evitar enumeración y nunca inicia sesión automáticamente.

MFA/TOTP está desactivado. La política mantiene 10 intentos por IP/15 minutos y 8 por identidad/15 minutos, usa 30 minutos de inactividad y 12 horas de vida absoluta. Los rangos mínimos no pueden reducirse desde el panel.

## Estado MFA

El flujo de login no inicia inscripción ni challenge MFA. Las tablas históricas permanecen por compatibilidad y no se eliminan automáticamente.

## Validación y operación

Ejecutar las suites usando la base dedicada `eolo_web_test`; no apuntar migraciones de prueba a la base operativa. No registrar contraseñas, códigos, tokens, cookies, URI de provisioning ni secretos en incidencias o fixtures.
