# Paquete protegido para cPanel

El modo protegido requiere una licencia comercial activa de ionCube Encoder en el equipo de compilación. El hosting necesita ionCube Loader para la versión de PHP seleccionada. El asistente comprueba el Loader y la firma del paquete antes de instalar. El cliente puede configurar el idioma, la cuenta, la identidad visual y editar el contenido desde el CMS.

## Compilar

Usa una copia de trabajo que tenga PHP 8.3 o superior, Composer y la extensión Sodium. Guarda la clave privada Ed25519 fuera del árbol del proyecto y con acceso limitado al equipo de publicación. Para una línea de publicación existente, reutiliza su clave de firma. Se puede generar un par inicial con `php bin/integrity-sign.php keygen`.

```sh
export EOLO_INTEGRITY_SECRET_KEY_FILE=/ruta/privada/integridad-ed25519.key
export EOLO_IONCUBE_ENCODER_PATH=/ruta/ioncube/ioncube_encoder83
export EOLO_IONCUBE_ENCODER_ARGS='{SRC} -o {OUT}'
php scripts/package.php --protected
```

El ejemplo usa el Encoder para sintaxis de PHP 8.3. Ajusta los argumentos al binario con licencia y prueba la salida con el PHP y el Loader que usará el hosting. El empaquetador sustituye `{SRC}` y `{OUT}` con directorios temporales privados. El modo protegido aborta si falta el Encoder o la clave de firma, si falla el Encoder o si falta un archivo PHP cifrado.

Se generan `dist/eolo-cms-2.5-protegido.zip` y `dist/eolo-cms-protegido.zip`. El Encoder procesa `index.php` y el PHP de `app/` y `apps/`. El asistente permanece legible para mostrar los requisitos del servidor. El manifiesto firmado cubre los archivos distribuidos y permite comprobar la integridad de plantillas, recursos, dependencias y datos de ejemplo. El asistente incorpora la clave pública y deja deshabilitada la subida manual de actualizaciones en las instalaciones firmadas.

## Verificar y distribuir

Prueba una instalación desde el ZIP en PHP 8.3 y, si se ofrece, PHP 8.4 con su Loader en la SAPI web. Comprueba el acceso al panel y las páginas de ejemplo. Publica el SHA-256 del ZIP por el canal oficial de distribución. La huella externa permite validar el archivo antes de extraerlo, incluso si alguien reemplaza el asistente y su clave pública.

El cifrado dificulta leer y alterar el PHP propietario. El propietario de una cuenta cPanel conserva permiso para reemplazar archivos y el mecanismo de comprobación dentro de esa cuenta.
