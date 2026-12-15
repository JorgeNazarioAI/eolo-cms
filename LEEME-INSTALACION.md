# Guía de instalación de Eolo CMS 2.6

[Español](LEEME-INSTALACION.md) · [English](INSTALLATION-GUIDE.md) · [Português](GUIA-DE-INSTALACAO.md)

Instalación en hosting compartido (cPanel / Apache / Linux). ~10 minutos.

---

## 1. Requisitos del hosting

- PHP **8.3 o superior** (con extensiones indicadas abajo)
- Base de datos **MySQL / MariaDB**
- Extensiones PHP obligatorias: `pdo_mysql`, `mbstring`, `openssl`, `json`, `fileinfo`, `sodium` y `zip`
- Extensión `gd` recomendada para procesar imágenes
- `mod_rewrite` de Apache activo (viene por defecto en casi todos los cPanel)

> El instalador comprueba PHP, sus extensiones y los permisos en el paso 2.
> Los paquetes protegidos también requieren ionCube Loader para el PHP del sitio.

---

## 2. Crear la base de datos (en cPanel)

1. Entra a **cPanel → MySQL Databases**.
2. Crea una base de datos nueva (ej. `miusuario_eolocms`).
3. Crea un usuario MySQL y una contraseña.
4. **Añade el usuario a la base de datos** con **ALL PRIVILEGES**.
5. Apunta estos 4 datos, los pedirá el instalador:
   - Host (casi siempre `localhost`)
   - Nombre de la base de datos
   - Usuario
   - Contraseña

---

## 3. Subir los archivos

1. En **cPanel → File Manager**, entra a la carpeta pública:
   - Dominio principal → `public_html`
   - Subdominio o carpeta → la carpeta que corresponda
2. Sube el ZIP de **Eolo CMS 2.6**. El paquete es para una instalación nueva en una base de datos vacía.
3. Selecciónalo y pulsa **Extract** (Extraer).
4. Borra el `.zip` después de extraer.

> **Importante:** el contenido debe quedar en la raíz de la carpeta pública, de modo
> que `index.php` y la carpeta `eolo-setup/` queden directamente dentro de `public_html`
> (no dentro de una subcarpeta `eolo-cms/`). No necesitas tocar el `.htaccess`: no
> tiene una ruta fija, así que funciona igual en la raíz o en una subcarpeta.

---

## 4. Activar y ejecutar el instalador

Por seguridad, el asistente **no responde hasta que lo actives manualmente**
(así un bot que escanee rutas conocidas no lo encuentra ni por accidente):

1. En **cPanel → File Manager**, verifica que las carpetas `config/` y
   `eolo-setup/` tengan permisos **755**. Esta comprobación es necesaria para
   que el servidor pueda leer y ejecutar correctamente el asistente. No uses
   `777`.
2. Entra a la carpeta `config/` y crea un
   archivo vacío llamado exactamente `install.enable` (sin contenido).
3. Abre `https://tu-dominio.com/eolo-setup/` en el navegador.
4. Si todavía aparece un 404, comprueba que `config/install.enable` existe
   y que la carpeta donde extrajiste el ZIP coincide con la URL.
5. Sigue los 7 pasos:
   1. **Idioma** — elige Español, English o Português.
   2. **Requisitos** — verde = OK. Si algo obligatorio falta, corrígelo en cPanel.
      (Botón "Probar sesiones" por si el hosting tiene sesiones restringidas.)
   3. **Base de datos** — los 4 datos del punto 2.
   4. **Ajustes** — URL, idioma, nombre del sitio y tres colores de marca.
      La vista previa muestra los cambios y el CMS genera el resto de la paleta.
   5. **Administrador** — tu nombre, correo y contraseña de super-admin.
   6. **Confirmar** — revisa el resumen y acepta la política de uso para instalar.
   7. **¡Listo!** — enlaces a la web y al panel `/admin`.

El panel incluye siete páginas de ejemplo con secciones y menús ya vinculados. La portada y la galería muestran fotos del Nissan 350Z que puedes cambiar desde el constructor.

---

## 5. Después de instalar (seguridad)

Al terminar, el instalador se desactiva **automáticamente**: crea
`eolo-setup/install.lock` y borra `config/install.enable` en el mismo paso.
Desde ese momento, `/eolo-setup/` responde 404 siempre — no necesitas borrar
ninguna carpeta a mano, ni por FTP ni por File Manager.

Apache bloquea el acceso directo a los archivos auxiliares del asistente, incluidos
`eolo-setup/installer.sql`, `eolo-setup/builder-schema.sql` y `eolo-setup/checks.php`.

Tu panel de administración queda en: `https://tu-dominio.com/admin`

---

## 6. Instalación con Docker (alternativa)

Si prefieres Docker en lugar de cPanel:

1. Copia `.env.example` a `.env` y ajusta contraseñas y puerto.
2. Prepara las carpetas persistentes:
   ```bash
   mkdir -p keys uploads/thumbs storage/{cache,logs,backups,templates}
   sudo chown -R 33:33 config uploads storage keys
   ```
3. Levanta los contenedores:
   ```bash
   docker compose up -d --build
   ```
4. Crea `config/install.enable` (`touch config/install.enable`) y abre `http://localhost:8080/eolo-setup/`; en el asistente usa el host `db` con los datos del `.env`. El archivo se borra solo al terminar.
5. Comprueba que `config/config.php` tiene el `URLROOT` correcto.

Guía completa (healthchecks, ffmpeg opcional para vídeo, HTTPS con proxy y backups): [`docs/DOCKER.md`](docs/DOCKER.md).

---

## Solución de problemas

| Problema | Causa / Solución |
|---|---|
| "Error de conexión" en el paso 3 | Datos de MySQL incorrectos, o el usuario no tiene privilegios sobre la base de datos. |
| La base de datos contiene tablas | Selecciona una base de datos nueva y vacía. Si un intento anterior llegó a crear tablas, revisa el registro de errores de PHP y reintenta con otra base vacía. |
| "Demasiados intentos de conexión" | Protección del paso 3 (máx. 5 intentos cada 5 minutos por IP). Espera unos minutos y vuelve a intentar. |
| Prueba de sesión "FALLIDA" | El hosting no puede escribir sesiones. Pide a tu proveedor que revise `session.save_path`. |
| Página en blanco tras instalar | Activa `APP_DEBUG` a `true` en `config/config.php` para ver el error, y vuelve a `false` al terminar. |
| Estilos/URLs rotas | Revisa que la **URL de la aplicación** (paso 4) coincida con la URL pública del CMS, incluida la subcarpeta si corresponde. |
| `/eolo-setup/` da 404 | Comprueba `config/install.enable`. Si el sitio ya está configurado o existe `eolo-setup/install.lock`, el instalador está cerrado. |
| Falla la firma del instalador | Comprueba la huella SHA-256 publicada para el ZIP y vuelve a extraer el paquete original. |
| Faltan extensiones (gd/zip) | Actívalas en cPanel → "Select PHP Version" → Extensions. |
| Error 500 al subir un vídeo | Revisa que `PHP_CLI_PATH` en `config/config.php` apunte al binario de PHP de tu hosting. Consulta `which php` por SSH o pide la ruta a soporte. |

---

## Notas técnicas

- El paquete **incluye la carpeta `vendor/`** (solo dependencias de producción,
  sin herramientas de test), así que no necesitas ejecutar `composer install`
  en el hosting.
- El instalador genera `config/config.php` con tus credenciales; ese archivo
  **no** viene en el ZIP (por seguridad).
- Las carpetas `config/` y `eolo-setup/` deben tener permisos **755** para que
  el instalador se muestre correctamente en cPanel. Las carpetas `storage/` y
  `uploads/` deben ser escribibles por el usuario del hosting (normalmente
  `755` o `775`). El archivo `config/config.php` puede endurecerse después a
  `600` si el hosting lo permite.
