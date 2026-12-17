# Guía de Seguridad Eolo Web CMS - cPanel Hardening

Este documento detalla las medidas de seguridad implementadas y recomendadas para el entorno cPanel.

## Medidas Implementadas (Automáticas)
1. **Protección de Directorios de Sistema (.htaccess)**:
   - Apache bloquea el acceso directo a código interno, configuración, archivos ocultos, respaldos y ZIP de distribución. El instalador solo expone su entrada web. Las Apps sirven recursos desde `apps/<slug>/assets/`.
   - El despliegue requiere `mod_rewrite` y permisos de Apache para interpretar las directivas distribuidas. Con `AllowOverride None`, el administrador debe aplicar reglas equivalentes en la configuración del servidor. En una instalación dividida, mantén el núcleo privado fuera del directorio público y conserva las reglas del árbol público para medios, Apps e instalador.
2. **Bloqueo de Ejecución PHP en /uploads**:
   - Conserva `uploads/.htaccess` al instalar o actualizar. La regla raíz también deniega extensiones ejecutables en nombres compuestos de medios y recursos de Apps. Verifica las restricciones considerando los manejadores de PHP y CGI que utiliza el hosting.
3. **Escudo de Índice (Options -Indexes)**:
   - Desactiva el listado de directorios en el servidor.
4. **Instalador desactivado por defecto (Activación manual)**:
   - `/eolo-setup/` no responde (404) a menos que exista `config/install.enable`,
     creado manualmente por el administrador antes de instalar. Esto evita que
     bots que escanean rutas de instaladores conocidos lo encuentren.
5. **Doble bloqueo lógico tras la instalación**:
   - El Wizard guarda las credenciales en `config/config.php`, crea
     `eolo-setup/install.lock` y borra `config/install.enable` — cualquiera de
     los dos por separado ya basta para que `/eolo-setup/` vuelva a responder
     404. No existe botón de borrado físico de la carpeta: se decidió así
     deliberadamente porque una actualización posterior podía recrear la
     carpeta sin el lock si ya no existía en disco.

## Recomendaciones Manuales para Administradores
1. **Usar SSL (HTTPS)**: Todas las conexiones al administrador deben ser seguras para proteger las contraseñas/cookies de sesión.
2. **Control de Errores**: En producción, asegúrate de que `display_errors` esté `Off` en los ajustes de PHP de cPanel. Los errores se guardarán en `/storage/logs/`.
3. **Backups Periódicos**: Usa la herramienta de Backup incorporada en el Admin o la de cPanel para respaldar tanto la BD como la carpeta `/uploads`.

## Permisos de Archivos Recomendados
| Tipo | cPanel | Descripción |
|------|--------|-------------|
| Directorios | 755 | Ejecución y lectura pública, escritura dueño. |
| Archivos | 644 | Lectura pública, escritura dueño. |
| config/config.php | 600 | Solo lectura/escritura dueño (si es posible). |
| storage/logs | 755 | Debe ser escribible por el usuario del servidor. |

## Migraciones operativas

Después de actualizar un sitio existente, selecciona PHP 8.3 o superior en el servidor web y en CLI. Ejecuta las migraciones necesarias desde la raíz del CMS:

- `database/migrate_editor_reliability.php`: versiones, autosaves e historial privado del editor.
- `database/migrate_form_delivery_retries.php`: idempotencia y reintentos acotados de formularios.
- `database/migrate_rate_limits.php`: tabla de bloqueos de InnoDB para instalaciones que aún no tienen `rate_limit_buckets`.
- `database/migrate_security_phase3.php`: prepara el registro de informes CSP en instalaciones anteriores.

Las migraciones son idempotentes. El acceso y los cambios de retención están reservados al superadministrador. Al abrir Auditoría se eliminan los eventos anteriores a la ventana configurada. Para conservar evidencia ante cambios en la base de datos, exporta los registros y sus hashes a almacenamiento externo con retención WORM u Object Lock.

El login limita cada IP y cada combinación de cuenta e IP. Si falla el almacenamiento del límite, se rechaza el inicio de sesión. En redes compartidas, varias personas pueden consumir la misma cuota de IP. Si hay un proxy inverso, configura la IP real en el servidor únicamente para proxies de confianza.

Los campos GA4 y Meta se procesan mediante Eolo Consent cuando la aplicación está activa. Para cada rastreador configura su ID en SEO o instala su fragmento en la categoría correspondiente de Consent. La CSP bloquea manejadores inline y limita los orígenes de scripts externos a las integraciones incluidas. Una integración adicional necesita revisar sus orígenes antes de ampliar la política.

### Login Security

Ejecuta `php database/migrate_login_security.php` desde la raíz usando el PHP del servidor. Esta migración es solo CLI, idempotente y no reutiliza columnas históricas de `migrate_2fa`, `migrate_encryption` o `migrate_drop_2fa`. MFA/TOTP está desactivado en el flujo actual; las protecciones de contraseña, límites, sesiones y auditoría no dependen de la App **Eolo Login Security**.

No se debe crear un bypass HTTP ni editar credenciales directamente desde phpMyAdmin. La creación/recuperación administrativa debe realizarse mediante un procedimiento CLI local auditado.

# Solución de Problemas Comunes (Troubleshooting)

### 1. Error 500 (Internal Server Error)
- **Causa más probable**: Error de sintaxis en el archivo `.htaccess`.
- **Solución**: Comenta la línea `RewriteBase` o asegúrate de que el nombre del directorio base esté correctamente escrito. También verifica los permisos (si son 777 a veces cPanel da 500 por seguridad, usa 755).

### 2. Blanco o Error de Conexión de Base de Datos
- **Causa**: Credenciales incorrectas o el host no es `localhost`.
- **Solución**: Revisa `config/config.php`. En cPanel, a veces el host es la IP del servidor o un host específico que encuentras en "MySQL Remote".

### 3. Las imágenes cargadas no se ven
- **Causa**: `URLROOT` en `config.php` no tiene la URL correcta.
- **Solución**: Abre `config/config.php` y asegúrate de que `URLROOT` sea `https://dominio.com` sin barra al final.

### 4. No puedo loguearme (Contraseña Incorrecta)
- **Causa**: El instalador falló al crear el usuario, la cuenta está inactiva o se agotó temporalmente un límite.
- **Solución**: Usa el flujo de recuperación por correo. Para una recuperación MFA de un usuario concreto, utiliza el comando CLI auditado descrito arriba; no edites credenciales o secretos manualmente en la base.

## Cookie Secure, cifrado y retención de CSP

- **HTTPS.** Con TLS directo, Apache debe indicar HTTPS a PHP. Si el TLS
  termina en un proxy, configura `CMS_TRUSTED_HTTPS_PROXIES` con las IP
  exactas de los pares inmediatos visibles en `REMOTE_ADDR`. El proxy debe
  reemplazar `X-Forwarded-Proto` por un solo valor. Mantén el acceso directo
  al backend restringido al proxy y verifica la cookie del login vía HTTPS
  en un despliegue de prueba. MAMP por HTTP sigue admitido.
- **Clave de cifrado.** Para instalaciones nuevas puedes inyectar
  `EOLO_ENCRYPTION_KEY` por el entorno. Usa exactamente la clave anterior
  si la instalación ya tiene datos cifrados. Para una clave en archivo,
  configura `EOLO_ENCRYPTION_KEY_DIR` con un directorio dedicado,
  fuera de todos los document roots y alias públicos. Su padre debe existir
  y PHP debe poder escribir allí. Usa la misma configuración en PHP web y CLI.
  En el esquema separado el directorio privado predeterminado es
  `APPROOT/storage/keys`. En una instalación todo en uno se usa un
  directorio hermano del árbol público. Si queda dentro de un document root
  personalizado o el directorio no es escribible, configura una ruta explícita.
  En el primer uso de cifrado, el CMS migra el archivo anterior conservando
  su contenido. Verifica en un entorno de prueba que se leen los valores
  cifrados y guarda un respaldo protegido de la clave por separado del ZIP del
  CMS. Si gestionas la
  migración mediante el entorno, retira el archivo anterior después de
  comprobar que coincide con la clave efectiva y que el descifrado funciona.
- **CSP.** El receptor admite reportes individuales y lotes, con un máximo
  de 64 KiB y 10 reportes procesados por solicitud. Cada reporte consume
  una unidad del límite de 50 por IP por hora. Programa diariamente
  `php database/cron_csp_purge.php` en cPanel, con rutas absolutas y la
  versión PHP del CMS, para purgar reportes de más de 30 días en lotes
  de hasta 10.000 filas por ejecución.
