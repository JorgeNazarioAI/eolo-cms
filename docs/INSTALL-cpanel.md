# Manual de instalación de Eolo Web CMS 2.6.0-RC1 en cPanel

> El ZIP incluye las guías para el cliente en [español](../LEEME-INSTALACION.md),
> [inglés](../INSTALLATION-GUIDE.md) y [portugués](../GUIA-DE-INSTALACAO.md).
> Este documento es la referencia interna con más detalle técnico.

Este documento describe los pasos para instalar la plataforma en un hosting con panel de control cPanel.

Selecciona PHP 8.3 o superior para el sitio y sus tareas CLI.

## 1. Preparación de Base de Datos
1. Entra a tu cPanel.
2. Ve a **Bases de Datos MySQL®**.
3. Crea una base de datos nueva y vacía (por ejemplo, `usuario_eolo_cms`).
4. Crea un nuevo usuario de base de datos (Ej: `usuario_eolo_admin`) con una contraseña segura.
5. Añade el usuario a la base de datos con **TODOS LOS PRIVILEGIOS**.
6. Anota los datos: Nombre DB, Usuario DB, Password, Host (generalmente `localhost`).

## 2. Subida de Archivos
1. Obtén el ZIP de Eolo Web CMS 2.6.0-RC1 generado en la carpeta `dist/` del entorno de compilación.
2. Dentro de cPanel, ve al **Administrador de Archivos**.
3. Navega a la carpeta `public_html` (o la carpeta de tu subdominio).
4. Sube el archivo ZIP.
5. Extrae el contenido. La estructura final debe verse así:
   - `public_html/`
     - `.htaccess`
     - `index.php`
     - `app/`
     - `config/`
     - `eolo-setup/`
     - `storage/`
     - `uploads/`
     - ... (otros)

   El `.htaccess` incluido no tiene una ruta fija (`RewriteBase`): funciona
   igual si el CMS queda en la raíz del dominio o en una subcarpeta, sin tocar
   nada.

## 3. Permisos de Archivos
Asegúrate de que las siguientes carpetas tengan exactamente permisos **755**
antes de abrir el instalador. En algunos hostings cPanel, si alguna de estas
carpetas tiene permisos distintos, `/eolo-setup/` puede devolver un Error 500 o
no mostrar el asistente:
- `config/` (para leer `install.enable` y guardar el archivo de configuración generado)
- `eolo-setup/` (para ejecutar el asistente)

Además, estas carpetas deben ser escribibles por el usuario del hosting
(normalmente `755` o `775`):
- `storage/` (para logs y backups)
- `uploads/` (para medios)

No uses `777`. Después de finalizar la instalación, puedes dejar
`config/config.php` en `600` si el hosting lo permite.

## 4. Ejecución del Instalador Web
1. Crea manualmente el archivo vacío `config/install.enable` (File Manager →
   subir/crear archivo, sin contenido). Sin este archivo, `/eolo-setup/`
   devuelve **404** — es intencional, para que un bot que escanee rutas
   conocidas no lo encuentre.
2. Abre `https://tu-dominio.com/eolo-setup/` en el navegador.
3. Completa el asistente de siete pasos.
   1. Elige el idioma.
   2. Verifica los requisitos del servidor.
   3. Ingresa las credenciales de la base de datos vacía.
   4. Configura la URL pública, el idioma, el nombre del sitio y los colores.
   5. Crea la cuenta de administrador principal.
   6. Revisa el resumen, acepta la política de uso e instala. El asistente crea
      las tablas, los datos iniciales y `config/config.php` con `CMS_VERSION`
      en `2.6.0-RC1`, `PHP_CLI_PATH` y las rutas de FFmpeg. El asistente lee
      la versión de `app/VERSION`, que también usa el empaquetador.
   7. Abre el sitio o el panel de administración.

## 5. Post-Instalación (Seguridad)
1. **Desactivación automática**. Al terminar el paso 6, el asistente crea
   `eolo-setup/install.lock` y borra `config/install.enable` en el mismo
   paso. No hay ninguna acción manual pendiente: `/eolo-setup/` responde
   **404** desde ese momento, indistinguible de una ruta que nunca existió.
2. **Revisar .htaccess**: el sistema ya incluye reglas para bloquear el acceso
   directo a `/app`, `/config`, `/storage` y, mientras exista, a todo
   `/eolo-setup` excepto `index.php` (así `installer.sql` y `checks.php` no
   quedan descargables por URL directa).
3. **Verificar**: Entra a `/admin` con tus nuevas credenciales.

## 6. Resolución de Problemas (FAQ)
- **Error 500 al iniciar**: asegúrate de que `mod_rewrite` esté activo en Apache. El `.htaccess` ya no depende de una `RewriteBase` fija, así que este problema debería ser raro salvo un docroot con symlinks/alias inusual (en ese caso, fija `RewriteBase` manualmente en `.htaccess`).
- **Error 500 al subir un vídeo o al abrir "Actualización de Sistema"**: revisa que `config/config.php` tenga definidas `PHP_CLI_PATH` y `CMS_VERSION` — el wizard las genera solas; solo falta si el archivo se editó a mano o viene de una instalación con una versión antigua del instalador.
- **Imágenes no se ven**: Verifica que `URL_ROOT` en el paso 3 sea correcto (debe incluir `https://` si usas SSL).
- **El instalador no aparece o devuelve Error 500**: comprueba que `config/` y
  `eolo-setup/` tengan permisos `755` y que pertenezcan al usuario de cPanel.
- **No puede escribir config.php**: revisa que `config/` sea escribible por el
  usuario del hosting; normalmente `755` es suficiente. No uses `777`.

## Clave privada en subdirectorios

Antes de instalar en un subdirectorio, verifica que el usuario PHP pueda escribir en una ruta privada fuera de la raíz pública. Si el servidor utiliza una raíz con nombre personalizado y el primer acceso falla indicando que el directorio de cifrado es público, configura `EOLO_ENCRYPTION_KEY_DIR` con una ruta absoluta cuyo directorio padre exista y sea privado. Usa el mismo valor para las peticiones web y las tareas CLI. Conserva el directorio con permisos 700 y la clave con 600 cuando el sistema de archivos lo permita. En una instalación existente, conserva la clave que cifra los datos y verifica que el nuevo destino use esa misma clave antes de cambiar la configuración.

En MAMP con MySQL en un puerto no estándar, el asistente usa `localhost` con el socket de MySQL configurado en PHP. La conexión TCP del asistente usa el puerto predeterminado y el archivo generado registra 3306. Comprueba el socket o la configuración de conexión resultante antes del primer acceso.
