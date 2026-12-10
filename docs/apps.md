# Apps (plugins) — Guía para desarrolladores

El sistema de **Apps** permite extender Eolo Web sin tocar el núcleo del CMS. Una
App puede añadir páginas de administración, rutas públicas, engancharse a
eventos del core e instalar sus propias tablas.

> **v1 — apps internas curadas.** Las Apps viven en el repositorio bajo `/apps`.
> El panel solo las instala, activa, configura y desactiva. No se suben ZIP de
> terceros. La gestión está restringida a **SUPER_ADMIN** porque una App ejecuta
> PHP con todos los privilegios de la plataforma.

---

## 1. Anatomía de una App

Cada App es una carpeta autocontenida en `/apps/<slug>/`:

```
apps/
  mi-app/
    app.json                 ← manifest (obligatorio)
    src/
      MiAppApp.php            ← clase bootstrap (entry, obligatoria)
      Controllers/           ← controladores propios (opcional)
      ...                    ← cualquier clase bajo App\Apps\MiApp\
    views/                   ← plantillas Twig, namespace @app_mi_app
    migrations/              ← *.php idempotentes (se corren al instalar)
    assets/                  ← css/js/img servidos en /apps/mi-app/assets/...
```

- El **`slug`** debe ser `^[a-z0-9-]+$` y **coincidir con el nombre de la
  carpeta**. La discovery descarta la App si no coinciden.
- El código PHP se autocarga con el prefijo PSR-4
  `App\Apps\<StudlySlug>\` → `apps/<slug>/src/`. Para `mi-app` el prefijo es
  `App\Apps\MiApp\`. **No** hay que tocar `composer.json`.

---

## 2. El manifest `app.json`

```json
{
    "slug": "mi-app",
    "name": "Mi App",
    "version": "1.0.0",
    "description": "Qué hace la App, en una frase.",
    "author": "Tu nombre",
    "icon": "puzzle",
    "requires": { "cms": ">=1.0" },
    "entry": "App\\Apps\\MiApp\\MiAppApp",
    "capabilities": ["admin", "frontend", "hooks", "tables"]
}
```

| Campo          | Obligatorio | Notas |
|----------------|:-----------:|-------|
| `slug`         | ✔ | `^[a-z0-9-]+$`, igual a la carpeta. |
| `name`         | ✔ | Nombre mostrado en el panel. |
| `version`      |   | Semver. Por defecto `0.0.0`. |
| `description`  |   | Texto de la tarjeta. |
| `author`       |   | — |
| `icon`         |   | Nombre de icono [Lucide](https://lucide.dev). Por defecto `puzzle`. |
| `requires.cms` |   | Restricción de versión: `*`, `>=1.0`, `>1`, `<=2`, `<2`, o exacta. |
| `entry`        | ✔ | Clase bootstrap; debe vivir bajo `App\Apps\<StudlySlug>\`. |
| `capabilities` |   | Solo informativo/documental en v1. |

---

## 3. La clase bootstrap

El `entry` implementa `App\Core\Apps\AppInterface`. Lo normal es extender
`App\Core\Apps\AbstractApp`, que deja todos los métodos de ciclo de vida como
no-op, y sobrescribir solo lo necesario.

```php
<?php
namespace App\Apps\MiApp;

use App\Core\Apps\AbstractApp;
use App\Core\Apps\AppContext;

final class MiAppApp extends AbstractApp
{
    public function register(AppContext $ctx): void
    {
        // Se ejecuta en CADA request mientras la App está activa.
        // Aquí registras rutas, items de sidebar y listeners de hooks.
    }

    // Opcionales (de AbstractApp, todos no-op por defecto):
    public function onInstall(AppContext $ctx): void {}   // 1ª vez: corre migraciones
    public function onActivate(AppContext $ctx): void {}
    public function onDeactivate(AppContext $ctx): void {}
    public function onUninstall(AppContext $ctx): void {}
}
```

### Ciclo de vida

| Método         | Cuándo se llama |
|----------------|-----------------|
| `onInstall`    | Una sola vez, al instalar. Las migraciones de `migrations/` ya se corrieron antes. Ideal para sembrar ajustes por defecto. |
| `onActivate`   | Cada vez que un admin pone la App en *activa*. |
| `register`     | En **cada request** con la App activa. Debe ser barato y sin efectos secundarios — solo cablea cosas. |
| `onDeactivate` | Al desactivar. |
| `onUninstall`  | Al desinstalar. Limpieza opcional (las tablas **no** se borran solas). |

> **Aislamiento defensivo.** Si `register()` lanza una excepción, el
> `AppManager` desactiva la App automáticamente y lo registra en el log — el
> panel nunca se cae por una App rota.

---

## 4. `AppContext` — la API hacia el core

`register()` y los hooks de ciclo de vida reciben un `AppContext`, la **única**
puerta de la App hacia el CMS.

| Miembro | Qué hace |
|---|---|
| `$ctx->slug` / `$ctx->manifest` / `$ctx->path` | Identidad y ruta absoluta de la App. |
| `$ctx->router` | El `Router`; usa `->add('ruta', 'Clase@metodo')`. |
| `$ctx->hooks` | El `HookManager` (ver §5). |
| `$ctx->settings($default = null)` | Lee los ajustes guardados (objeto JSON) de la App. |
| `$ctx->saveSettings($valor)` | Persiste ajustes (cualquier valor serializable). |
| `$ctx->sidebarItem($item, $seccion = 'apps')` | Añade un item al sidebar admin. |
| `$ctx->registerViews()` | Registra `views/` como namespace `@app_<slug>`. |
| `$ctx->view($plantilla, $datos)` | Renderiza una vista de la App a string. |
| `$ctx->url($ruta)` | URL absoluta bajo `URLROOT`. |
| `$ctx->asset($rel)` | URL pública a `apps/<slug>/assets/<rel>`. |

### Registrar una página de administración

```php
$ctx->sidebarItem([
    'key'     => 'app.mi-app',
    'label'   => 'Mi App',
    'icon'    => 'puzzle',
    'url'     => $ctx->url('admin/apps/mi-app'),
    'tooltip' => 'Panel de Mi App',
]);
$ctx->router->add('admin/apps/mi-app', 'App\Apps\MiApp\Controllers\MiAdminController@index');
```

El controlador puede **extender `BaseAdminController`** para heredar
autenticación, CSRF y el chrome del panel:

```php
<?php
namespace App\Apps\MiApp\Controllers;

use App\Controllers\Admin\BaseAdminController;

class MiAdminController extends BaseAdminController
{
    public function index()
    {
        $this->requireRole('CLIENT_ADMIN');
        // La vista se registró con $ctx->registerViews() en register(),
        // así que el helper twig() del core la resuelve y puede
        // {% extends "admin/layout/base.twig" %}.
        $this->twig('@app_mi_app/admin', $this->adminLayoutData([
            'active_key' => 'app.mi-app',
            'title'      => 'Mi App',
        ]));
    }
}
```

### Registrar una página pública

```php
$ctx->router->add('mi-ruta', 'App\Apps\MiApp\Controllers\MiFrontController@index');
```

```php
class MiFrontController extends \App\Core\Controller
{
    public function index()
    {
        $this->twig('@app_mi_app/frontend', $this->frontendLayoutData([
            'title' => 'Mi página',
        ]));
    }
}
```

---

## 5. Hooks — engancharse al core

El núcleo emite hooks con `App\Core\Apps\HookManager`. Hay dos tipos:

- **Acciones** (`doAction`) — efectos secundarios; el retorno se ignora.
- **Filtros** (`applyFilters`) — transforman un valor; cada callback recibe el
  valor y **debe devolverlo**.

Los callbacks se ordenan por prioridad entera (menor primero, por defecto `10`).
Un callback que lance excepción se omite y se registra; nunca rompe el request.

```php
// Filtro: añadir markup al footer de todo el sitio público.
$ctx->hooks->addFilter('footer.html', fn(string $html) => $html . '<div>…</div>');

// Acción: reaccionar a un evento del dominio.
$ctx->hooks->addAction('page.saved', function ($page) { /* … */ });
```

### Hooks disponibles

| Hook | Tipo | Punto / Argumentos |
|------|------|--------------------|
| `head.meta`              | filtro | Antes de `</head>` en el frontend público. Recibe: `$html` (string). |
| `footer.html`            | filtro | Antes del footer del frontend. Recibe: `$html` (string). |
| `body.end`               | filtro | Antes de `</body>` en el frontend. Recibe: `$html` (string). |
| `admin.sidebar.sections` | filtro | Recibe el array de secciones del sidebar admin (lo usa `sidebarItem`). |
| `page.saved`             | acción | Se dispara al crear/editar una página CMS. Recibe: `$id` (int), `$action` (string `'create'|'edit'`), `$data` (array). |
| `post.saved`             | acción | Se dispara al crear/editar un artículo de blog. Recibe: `$id` (int), `$action` (string `'create'|'edit'`), `$data` (array). |
| `form.submitted`         | acción | Se dispara cuando un formulario dinámico se envía correctamente. Recibe: `$submissionId` (int), `$form` (object), `$cleanData` (array), `$isSpam` (bool). |
| `user.login`             | acción | Se dispara al autenticar a un usuario con éxito tras validar la contraseña y registrar la sesión. Recibe: `$user` (object). |
| `media.uploaded`         | acción | Se dispara tras subir un archivo de medio. Recibe: `$mediaId` (int), `$relativeUrl` (string). |

> El markup de los filtros de frontend se imprime con `|raw`. **La App es
> responsable de escapar** lo que inyecte (`htmlspecialchars`).

Sembrar más hooks en el core es trivial: `HookManager::instance()->doAction('mi.evento', $payload)` o `->applyFilters('mi.filtro', $valor)` en el punto deseado.

---

## 6. Tablas propias y migraciones

Cada archivo en `apps/<slug>/migrations/*.php` **debe devolver un closure
idempotente** que recibe el `PDO` compartido. Se ejecutan (ordenados por nombre)
al **instalar** la App.

```php
<?php
return function (\PDO $pdo): void {
    $exists = $pdo->query("SHOW TABLES LIKE 'app_mi_app_datos'")->fetch();
    if (!$exists) {
        $pdo->exec("
            CREATE TABLE app_mi_app_datos (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }
};
```

Convenciones recomendadas:

- Prefija las tablas con `app_<slug>_` para evitar colisiones.
- Hazlas **idempotentes** (`SHOW TABLES LIKE` / `IF NOT EXISTS`).
- Para leer/escribir desde la App, reutiliza el singleton del core:
  `App\Core\Database::getInstance()` (`query` / `bind` / `single` / `resultSet`).
- La **desinstalación no borra tablas** automáticamente; bórralas en
  `onUninstall()` si lo deseas.

---

## 7. Ajustes de la App

- Lectura: `$ctx->settings()` o `(new AppModel())->getSettings($slug)`.
- Escritura: `$ctx->saveSettings($valor)`.

Para una pantalla de ajustes, coloca un formulario en
`apps/<slug>/views/settings.twig`. El panel lo renderiza en
*Apps → (tu App) → Ajustes*. El form debe:

1. Hacer `POST` a `{{ save_url }}` (lo provee el controlador).
2. Incluir `{{ csrf_field() }}`.

El controlador guarda **todos los campos** del POST (menos el token CSRF) como
JSON en `apps.settings`. La variable `settings` (objeto) está disponible en la
plantilla para precargar los valores.

---

## 8. Instalar y activar

1. Coloca la carpeta en `/apps/<slug>/`.
2. Entra como **SUPER_ADMIN** → sidebar **Apps → Gestionar Apps**.
3. **Instalar** (corre migraciones + `onInstall`), luego **Activar**.
4. Configura en **Ajustes** si aplica.

Todas las acciones de estado son `POST + CSRF` y quedan en **auditoría**.

---

## 9. Referencia: la App `hello-world`

La App de ejemplo [`apps/hello-world/`](../apps/hello-world) implementa los
cuatro puntos de extensión y sirve de plantilla copia-pega:

- **Admin:** item de sidebar + página en `/admin/apps/hello-world`.
- **Frontend:** página pública en `/hola`.
- **Hook:** insignia flotante inyectada vía `footer.html`.
- **Tabla propia:** `app_hello_world_log`, creada al instalar y escrita en cada
  visita a `/hola`.

---

## 10. Mapa de archivos del núcleo

| Archivo | Rol |
|---|---|
| `app/Core/Apps/HookManager.php`  | Bus de acciones + filtros. |
| `app/Core/Apps/AppInterface.php` | Contrato de ciclo de vida. |
| `app/Core/Apps/AbstractApp.php`  | Base con hooks no-op. |
| `app/Core/Apps/AppContext.php`   | Fachada de la App hacia el core. |
| `app/Core/Apps/AppManager.php`   | Discovery, autoload, boot y ciclo de vida. |
| `app/Models/AppModel.php`        | Persistencia de la tabla `apps`. |
| `app/Controllers/Admin/AppsController.php` | UI de administración. |
| `database/migrate_apps.php`      | Crea la tabla `apps`. |
