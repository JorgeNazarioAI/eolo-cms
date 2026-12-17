# Actualización de Eolo Web CMS 2.5 a 2.6.0-RC1 en cPanel

El ZIP incremental se aplica desde **Backend → Sistema → Actualización del sistema**. El ZIP completo incluye el instalador para una base vacía. Los paquetes se generan con dos claves separadas, una para firmar la distribución y otra para autenticar el ZIP incremental. Para una versión 2.5 cuyo catálogo solo acepte números, la vía de evaluación del candidato es la carga manual del ZIP firmado.

## Preparación

1. Comprueba PHP 8.3 o 8.4 y las extensiones del instalador, incluido `pdo_mysql`, `mbstring`, `fileinfo`, `zip`, `sodium` y `openssl`.
2. Crea un respaldo de cPanel con los archivos y MySQL. Comprueba también cómo recuperar la clave de cifrado privada y las copias de medios de esta instalación.
3. Obtén el ZIP incremental de la publicación junto a su SHA-256 y firma Ed25519. Comprueba la huella de la clave pública de actualizaciones a través del mantenedor.
4. Usa una cuenta `SUPER_ADMIN` en HTTPS y comprueba que la carpeta de almacenamiento temporal y el directorio del CMS tienen espacio suficiente para el respaldo y el ZIP.

## Aplicar el paquete incremental

1. Habilita la carga durante la ventana de mantenimiento en `config/config.php`. Mantén las constantes de la instalación y su clave pública de integridad.

   ```php
   define('CMS_ALLOW_UPDATE_UPLOAD', true);
   define('CMS_UPDATE_PUBLIC_KEY', 'BASE64_DE_LA_CLAVE_PUBLICA_VERIFICADA');
   ```

2. Selecciona el ZIP incremental original. Copia el digest SHA-256 hexadecimal y la firma Ed25519 Base64 en sus campos respectivos.
3. Revisa el resultado del panel. El proceso valida el digest y la firma antes de extraer y aplicar, guarda un punto de restauración, migra el esquema y registra la versión instalada.
4. En **Acerca de**, comprueba la versión. En **Seguridad** revisa el manifiesto firmado del núcleo y el resultado de la actualización. Si el panel ofrece archivos `.new-system` o `.htaccess.dist`, revisa el diff de las personalizaciones que requieren integración.

Si el actualizador presenta `.htaccess.dist`, incorpora en ensayo las reglas de directorios privados, Apps y medios antes de trasladarlas al sitio. Comprueba que una ruta administrativa legítima, una URL amigable y los recursos estáticos sigan respondiendo. Verifica también que un archivo testigo privado devuelva 403.
5. Comprueba el acceso, el sitio público, una redirección, un formulario y un artículo en el panel. Al terminar, ajusta `CMS_ALLOW_UPDATE_UPLOAD` a `false`.
6. Si gestionas Composer directamente en el alojamiento, revisa la pareja de archivos `app/Release/composer.json` y `app/Release/composer.lock` que dejó el incremental antes del próximo `composer install`. Úsalos como referencia para actualizar los archivos de Composer de la raíz. El ZIP ya lleva las dependencias de ejecución de la publicación.

## Esquema y recuperación

El instalador aplica `eolo-setup/installer.sql` seguido de `eolo-setup/builder-schema.sql`. La actualización aplica el segundo como `update.sql` y registra su SHA-256 en `schema_migrations` una vez que MySQL confirma todas las sentencias.

Las operaciones DDL de MySQL pueden confirmar cambios de inmediato. El bloqueo de la base evita dos migraciones simultáneas. Las incorporaciones de 2.6.0-RC1 comprueban si la columna del blog ya existe, conservan el valor SMTP cifrado y crean la tabla de borradores con `IF NOT EXISTS`. Tras un error, revisa el resultado de la restauración y comprueba el estado del esquema antes de reintentar. Si falla la restauración automática, usa el respaldo de cPanel.

## Tareas programadas

- Ejecuta `php app/Commands/composer-audit.php` al desplegar y a diario desde el PHP CLI del hosting con Composer disponible. El panel muestra el resultado guardado. Comprueba que el proceso PHP web pueda leer `storage/cache/composer-audit.json`.
- Ejecuta `php app/Commands/audit-retention.php` a diario si se configuró un período de retención. Con cero días se conserva el registro.
- Tras activar HTTPS detrás de un proxy que sobrescribe el protocolo reenviado, registra la IP del par inmediato en `CMS_TRUSTED_HTTPS_PROXIES`. `CMS_HSTS_MAX_AGE` acepta segundos entre 0 y 63072000 y usa 300 por defecto. Comprueba el encabezado final en el navegador o en el proxy.
- Para cuentas de administrador en CLI usa `php bin/create-admin-user.php --email=persona@example.test` desde una terminal interactiva. Se introduce allí la contraseña definitiva. En una instalación antigua, si identificas una cuenta de demostración, confirma primero que el propietario conserva una cuenta activa y rota o desactiva la cuenta de demostración.

## Preparar la publicación

Genera el ZIP completo con `php scripts/package.php` en una copia de compilación. Establece `EOLO_INTEGRITY_SECRET_KEY_FILE` con la clave de firma en un directorio privado. El empaquetador valida la firma y los hashes del ZIP terminado.

Con `EOLO_UPDATE_SECRET_KEY_FILE` apuntando a la otra clave, genera el incremental desde el completo firmado.

```sh
php scripts/package-update.php \
  --source=dist/eolo-cms-2.6.0-RC1.zip \
  --output=dist/eolo-cms-update-2.6.0-RC1.zip \
  --minimum=2.5
```

Para una publicación autorizada, reúne el ZIP con sus archivos `.sha256` y `.sig` después de validar la instalación nueva, la actualización de una 2.5 de prueba y la restauración. Custodia las claves privadas en el entorno de firma.
