# Actualización de Eolo CMS 2.0.0 → 2.0.1 en cPanel

Esta guía corresponde al paquete incremental `eolo-cms-update-2.0.1.zip`.
El paquete completo `eolo-cms.zip` es únicamente para una instalación nueva.

## Recomendación para el sitio del cliente

Usa la actualización desde **Backend → Actualización del sistema**. El
actualizador del CMS valida el ZIP, toma un snapshot, activa mantenimiento,
aplica los archivos de forma compatible con cPanel y revierte el proceso si
falla. No sobrescribas manualmente `public_html` mientras el sitio está activo.

## 1. Comprobaciones previas

1. Confirma que el sitio funciona en HTTPS y que puedes entrar con una cuenta
   `SUPER_ADMIN`.
2. En cPanel verifica PHP **8.2 o superior**, `pdo_mysql`, `mbstring`, `openssl`,
   `zip` y `sodium`.
3. Haz dos respaldos independientes:
   - **cPanel → Backup**: copia de archivos del sitio y exportación de MySQL.
   - Si el hosting lo permite, descarga también `uploads/`.
4. Comprueba que la base de datos y el usuario del sitio están disponibles.
   No cambies `config/config.php`: contiene la conexión y la URL del cliente.

## 2. Preparar la actualización

1. Descarga el ZIP oficial `eolo-cms-update-2.0.1.zip` con el SHA-256 y la firma Ed25519 publicados
   junto con la versión.
2. No vuelvas a comprimirlo, no lo extraigas y no lo subas por File Manager a
   `public_html`: el formulario de actualización necesita recibir el ZIP.
3. Si el sitio todavía muestra una app antigua **Eolo Login Security**, entra
   en **Backend → Apps** y pulsa **Desinstalar**. La desinstalación de la app no
   elimina las protecciones del núcleo del login.

## 3. Ejecutar desde el backend

1. Entra en **Backend → Sistema → Actualización del sistema**.
2. Si el formulario indica que la carga está deshabilitada, habilita
   temporalmente en `config/config.php`:

   ```php
   define('CMS_ALLOW_UPDATE_UPLOAD', true);
   define('CMS_UPDATE_PUBLIC_KEY', 'CLAVE_PUBLICA_OFICIAL_BASE64');
   ```

   Obtén la clave pública del canal de confianza del mantenedor y verifícala
   antes de configurarla. Consérvala para las siguientes actualizaciones.

   Hazlo solo durante la actualización y vuelve a dejarlo en `false` o
   elimínalo al terminar.
3. Selecciona `eolo-cms-update-2.0.1.zip`.
4. Pega el SHA-256 oficial completo, sin espacios.
5. Pega la firma Ed25519 oficial en Base64. El panel verifica integridad y autenticidad por separado antes de aplicar el ZIP.
6. Ejecuta la actualización una sola vez y espera el resultado. No cierres la
   ventana mientras el sitio esté en mantenimiento.

El paquete actualiza el núcleo del login sin MFA/TOTP, sesiones, auditoría,
layout administrativo, estilos del panel y archivos públicos incluidos en la
versión. `config/config.php`, `uploads/` y las personalizaciones protegidas no
se sobrescriben.

### Preparación por el mantenedor

Firma el ZIP definitivo con `php bin/update-sign.php sign paquete.zip @clave-privada`
en el entorno de publicación. Publica el SHA-256 y la firma junto al archivo.
Verifica el ZIP distribuido con `php bin/update-sign.php verify paquete.zip FIRMA CLAVE_PUBLICA`.
Mantén la clave privada fuera del servidor CMS. Los ZIP anteriores también requieren
firma en esta versión del actualizador.

## 4. Verificación posterior

1. Abre **Backend → Acerca de** y confirma la versión `2.0.1`.
2. Cierra sesión y vuelve a iniciar sesión con la contraseña exacta.
3. Abre el menú lateral y confirma que Logout no tiene un recuadro blanco.
4. Revisa la página pública, imágenes, formularios y URLs principales.
5. Revisa **Auditoría** y el log del hosting por errores de PHP o MySQL.
6. Deshabilita la carga de actualizaciones en `config/config.php`.
7. Borra cualquier ZIP temporal que hayas subido a File Manager. El ZIP de
   actualización guardado por el CMS en `storage/backups/` puede conservarse
   como evidencia o respaldo según la política del cliente.

## 5. Si falla

- Si el SHA-256 no coincide, no fuerces el proceso: descarga nuevamente el ZIP.
- Si aparece un error durante la aplicación, conserva el mensaje y el nombre
  del snapshot. El actualizador intenta restaurarlo automáticamente.
- Si el sitio queda en mantenimiento, no borres archivos. Revisa permisos de
  `storage/`, el log de PHP y el snapshot antes de actuar.
- Si no tienes acceso al backend, usa el respaldo completo y solicita al
  proveedor una ventana de mantenimiento. La sustitución manual de carpetas
  no debe ser el primer recurso.

## Instalación desde cero

Solo usa `eolo-cms.zip` si el sitio está realmente vacío o si decidiste crear
una instalación nueva. Crea una base de datos nueva, sube y extrae el paquete
en la raíz pública (`public_html` o el docroot del dominio), crea
`config/install.enable` y ejecuta `/eolo-setup/`. No borres la base anterior
hasta confirmar que no contiene información que deba conservarse.
