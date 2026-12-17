# Diseño Técnico — Evolución del Page Builder (Eolo Web)

> Documento de implementación. Traduce el plan de auditoría a cambios concretos
> sobre el código actual, respetando la arquitectura existente (Router minimalista,
> `BaseAdminController` con CSRF global, Twig, modelos PDO).
> Fecha: 2026-06-14.

---

## Añadir un bloque

1. Declara el identificador, la etiqueta y el icono en [SectionSchema](../app/Core/SectionSchema.php). Conserva los identificadores publicados en `ALIASES` si cambia el nombre y añade el tipo a los ENUM de `sections` y `reusable_sections` por la ruta del instalador y la de actualización.
2. Crea el formulario Twig en `app/Views/admin/pages/sections/` y la plantilla pública en `app/Views/sections/`. Usa los presentadores existentes para adaptar los datos y los controles compartidos para diseño, visibilidad y medios. Reutiliza los nombres de referencia reconocidos por [SectionMedia](../app/Core/SectionMedia.php), que recorre y reasigna IDs tanto de contenido como de ajustes.
3. Centraliza las reglas de guardado en `SectionSchema::validateEdit` y `validate`. Los cambios pasan por `SectionEditService` y se publican con `PageRevisionService`. Conserva los campos históricos que sigan formando parte del formato guardado y comprueba que desmarcar un control o quitar un medio siga funcionando.

Prueba el bloque desde el catálogo hasta la publicación en una base desechable. Comprueba que una página existente conserve su salida, que el borrador se vea antes de publicar y que un ZIP exportado se pueda importar con otros IDs de medios, conservando tipo, orden, contenido y diseño.

El editor carga sus recursos con `asset()`. En `js/admin/`, `page-editor-state.js` coordina las escrituras y versiones, `page-editor-forms.js` carga e inicializa los formularios, y `page-editor-media.js` enlaza los controles con la biblioteca. `page-editor.js` conecta esas piezas con la interfaz Twig.

## ✅ Estado de implementación (actualizado 2026-06-14)

**Todas las fases están implementadas.**

| Fase | Descripción | Estado |
| :--- | :--- | :--- |
| Capa base (§2) | `wantsJson()`/`json()`/`respond()`, `renderPartial()`, helpers JS (`ajax`, toast, undo) | ✅ Hecho |
| Fase 1 (§3) | Motor AJAX: guardar/borrar/duplicar/ocultar sin recarga + undo | ✅ Hecho |
| Fase 2 (§4) | Drag & drop (SortableJS) + chevrons reload-free + renumerado | ✅ Hecho |
| Fase 6.1 (§8.1) | Validación/normalización de schema en escritura (`SectionSchema`) | ✅ Hecho |
| Fase 3 (§5) | Lazy-load de formularios (`sections/form/:id`, `_form_wrapper.twig`) | ✅ Hecho |
| Fase 4 (§6) | Wireframes SVG en el modal (`_wireframes.twig`) | ✅ Hecho |
| Fase 5 (§7) | Visibilidad responsiva + spacing (`wrapper_classes`, utilidades CSS) | ✅ Hecho |
| Fase 6.3 (§8.3) | Bloques globales reutilizables (`reusable_sections`) | ✅ Hecho |

> **Pendiente de despliegue:** correr `php database/migrate_reusable_sections.php`
> (idempotente) antes de usar los bloques globales — crea `reusable_sections` y
> `sections.reusable_id`.
>
> **Verificación:** sintaxis PHP, render de plantillas Twig y balance de JS
> comprobados. Faltan pruebas funcionales manuales en MAMP (ver notas por fase).

### Notas de implementación que se desviaron del diseño original

- **Fase 5 — flags `hide` en vez de `visibility`:** se usan flags de ocultado
  explícitos (ausente = visible) para no romper el default de secciones antiguas.
  Bug Twig corregido: `sp[edge]` no funciona sobre stdClass → `attribute(sp, edge)`.
- **Fase 5 — breakpoints del sitio:** tablet ≤992px, móvil ≤480px (no 1024/640),
  alineados con `css/style.css`.
- **Fase 5/6.1 — wrapper condicional:** la sección solo se envuelve en
  `.pb-section-wrap` cuando hay overrides (DOM idéntico si no los hay).
- **Fase 6.3 — snapshot + horneado:** cada sección global conserva su `content_json`
  como respaldo; al borrar un bloque se hornea su contenido en las secciones y se
  desvincula (sin pérdida). Caché: `clearAll()` (no purga selectiva) por coherencia
  con el resto de la app. Inserción de bloque global vía POST clásico (atributo
  HTML5 `form=`), no AJAX.
- **Fase 6.1 adelantada** antes de las fases 3–5, por la superficie AJAX.

---

## 0. Estado real verificado (punto de partida)

Antes de diseñar, esto es lo que **ya existe** y NO hay que rehacer:

| Pieza | Estado actual | Evidencia |
|---|---|---|
| CSRF global | ✅ Enforced en `BaseAdminController::__construct` para POST/PUT/PATCH/DELETE; acepta `csrf_token` (body) **o** header `X-CSRF-Token` | `BaseAdminController.php:36-41` |
| Detección AJAX | ⚠️ Existe sólo en `abortCsrf()` (`X-Requested-With` / `Accept`) — no hay helper reutilizable | `BaseAdminController.php:104-106` |
| `reorderSections` AJAX | ✅ Ya responde JSON (pero el front hace `window.location.reload()` después) | `PagesController.php:537-546`, `edit.twig:671-673` |
| Sanitización HTML | ✅ `HtmlSanitizer.php` (whitelist, iframe YouTube/Vimeo, nofollow) usado en rich_content | — |
| Presets de padding | ✅ `SectionPresenter` mapea small/medium/large | `SectionPresenter.php:72-77` |
| Modal de inserción categorizado + búsqueda | ✅ Ya existe (texto+icono Lucide, sin wireframes) | `edit.twig:317-364` |
| iframe preview | ✅ `#iframePreview`, toggle 375/100%, recarga manual | `edit.twig:474-488` |
| Forms de sección | ⚠️ Se incluyen TODOS en el render Twig (colapsados con `display:none`), no lazy | `edit.twig:424-439` |
| `update/delete/duplicate/toggle` sección | ❌ Todos `header('Location: ...')` + reload completo | `PagesController.php:478-558` |
| SortableJS en page builder | ❌ No (sólo en footer/menu admin) | — |
| Bloques globales (`is_global`/`reusable_sections`) | ❌ No existe | — |

**Implicación:** la Fase 6 del plan (HTMLPurifier + CSRF) está casi hecha; se reduce a
validación de schema + bloques globales. La sanitización ya no es trabajo nuevo.

---

## 1. Principios de diseño

1. **Retrocompatibilidad total.** Ninguna migración destructiva. Los campos nuevos
   viven en `settings_json`; sólo se añade una tabla (`reusable_sections`).
2. **Progressive enhancement.** Todo endpoint AJAX nuevo debe seguir funcionando
   como POST+redirect clásico si el JS falla (los `<form>` ya existen). El front
   intercepta `submit`; si no hay JS, el navegador hace el POST normal.
3. **Una sola fuente de verdad para AJAX.** Añadir un helper `wantsJson()` y
   `json()` en `BaseAdminController` y usarlos en todos los handlers de sección.
4. **CSRF sin fricción.** Reusar el header `X-CSRF-Token` que el controlador YA
   valida. No hay que tocar la capa de seguridad.

---

## 2. Capa base reutilizable (prerequisito de todas las fases)

### 2.1 Helpers en `BaseAdminController`

```php
/** ¿El cliente espera JSON? (XHR o Accept: application/json) */
protected function wantsJson(): bool
{
    $xrw    = $_SERVER['HTTP_X_REQUESTED_WITH'] ?? '';
    $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
    return $xrw === 'XMLHttpRequest'
        || strpos($accept, 'application/json') !== false;
}

/** Respuesta JSON terminal. */
protected function json(array $payload, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload);
    exit;
}

/**
 * Responde según el cliente: JSON si es XHR, redirect si es POST clásico.
 * Centraliza el patrón "AJAX o recarga" de todos los handlers de sección.
 */
protected function respond(array $json, string $redirectPath): void
{
    if ($this->wantsJson()) {
        $this->json($json);
    }
    header('Location: ' . URLROOT . '/' . ltrim($redirectPath, '/'));
    exit;
}
```

> `abortCsrf()` se puede refactorizar luego para usar `wantsJson()`, pero no es
> bloqueante.

### 2.2 Convención de respuesta JSON (contrato front↔back)

Todos los endpoints de sección devuelven la misma forma:

```jsonc
// Éxito
{ "status": "success", "section_id": 12, "html": "<...>", "message": "..." }
// Error de validación
{ "status": "error", "message": "...", "errors": { "h1": "Requerido" } }
```

`html` sólo está presente donde tiene sentido (form lazy, duplicado).

### 2.3 Toast + utilidades JS compartidas

Extraer el JS inline de `edit.twig` (>300 líneas) es deseable pero NO obligatorio
para la fase 1. Mínimo añadir, dentro del IIFE existente:

```js
function showToast(msg, type = 'success') {
  let host = document.getElementById('pb-toasts');
  if (!host) {
    host = document.createElement('div');
    host.id = 'pb-toasts';
    host.style.cssText = 'position:fixed;bottom:20px;right:20px;z-index:3000;display:flex;flex-direction:column;gap:10px;';
    document.body.appendChild(host);
  }
  const t = document.createElement('div');
  t.className = 'pb-toast pb-toast--' + type;
  t.textContent = msg;
  t.style.cssText = 'padding:12px 18px;border-radius:8px;color:#fff;font-size:14px;box-shadow:0 8px 20px rgba(0,0,0,.2);opacity:0;transform:translateY(10px);transition:.25s;background:' + (type === 'error' ? '#ef4444' : '#10b981');
  host.appendChild(t);
  requestAnimationFrame(() => { t.style.opacity = '1'; t.style.transform = 'none'; });
  setTimeout(() => { t.style.opacity = '0'; setTimeout(() => t.remove(), 250); }, 3200);
}

async function ajax(url, { method = 'POST', body = null } = {}) {
  const res = await fetch(url, {
    method,
    body,
    headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': CSRF }
  });
  const data = await res.json().catch(() => ({ status: 'error', message: 'Respuesta no válida' }));
  if (!res.ok || data.status !== 'success') {
    throw new Error(data.message || 'Error de servidor');
  }
  return data;
}

function reloadPreview() {
  const f = document.getElementById('iframePreview');
  if (f) f.contentWindow.location.reload();
}
```

> Nota: `ajax()` manda CSRF por header → no hay que inyectar el input en cada
> FormData. El `BaseAdminController` ya lo valida (`HTTP_X_CSRF_TOKEN`).

---

## 3. FASE 1 — Motor AJAX (guardado/borrado/duplicado/toggle sin recarga)

**Objetivo:** eliminar todo `window.location.reload()` y todo `header('Location')`
en operaciones de sección. Máximo impacto, riesgo bajo.

### 3.1 Backend — `PagesController`

Modificar los 4 handlers para responder con `respond()`. Ejemplo `updateSection`
(reescritura del bloque final, `PagesController.php:478-481`):

```php
// ... validación y limpieza de arrays igual que ahora ...

// Validación de tipo: en AJAX no podemos hacer die(); devolvemos error.
if ($section->type === 'hero' && empty($content['h1'])) {
    $this->respond(
        ['status' => 'error', 'message' => 'El título H1 es obligatorio.',
         'errors' => ['h1' => 'Requerido']],
        'admin/pages/edit/' . $section->page_id
    );
}

$this->pageModel->updateSection($id, json_encode($content), json_encode($settings));
$this->auditModel->log($this->currentUser->id, 'UPDATE_SECTION', 'sections', $id, ['content' => $content]);

$this->respond(
    ['status' => 'success', 'section_id' => (int) $id, 'message' => 'Sección guardada.'],
    'admin/pages/edit/' . $section->page_id
);
```

Mismo patrón para:
- `deleteSection` → `respond(['status'=>'success','section_id'=>$id], …)`
- `duplicateSection` → debe devolver el HTML de la nueva tarjeta (ver 3.3) o al
  menos `new_section_id`. `PageModel::duplicateSection` debe **retornar el id**
  del clon (verificar/ajustar la firma; hoy se ignora el retorno).
- `toggleSection` → `respond(['status'=>'success','enabled'=>!$section->is_enabled], …)`

> **Importante:** reemplazar el `die("H1 is required…")` (`PagesController.php:431`)
> es obligatorio: un `die()` rompe el contrato JSON.

### 3.2 Frontend — interceptar `submit` de cada form de sección

Sustituir el patrón actual (form POST nativo + `js-action` que crea forms y hace
`form.submit()`):

```js
// Guardado de sección (delegación sobre #sections-list)
document.getElementById('sections-list')?.addEventListener('submit', async (e) => {
  const form = e.target.closest('form[action*="/sections/update/"]');
  if (!form) return;
  e.preventDefault();
  const btn = form.querySelector('button[type="submit"]');
  btn.disabled = true;
  try {
    const data = await ajax(form.action, { body: new FormData(form) });
    showToast(data.message || 'Sección guardada');
    reloadPreview();
  } catch (err) {
    showToast(err.message, 'error');
  } finally {
    btn.disabled = false;
  }
});
```

Reescribir `postWithCsrf` (`edit.twig:510-520`) y los `.js-action` para usar `ajax()`:

```js
document.querySelectorAll('.js-action').forEach(btn => {
  btn.addEventListener('click', async () => {
    if (btn.dataset.confirm && !confirm(btn.dataset.confirm)) return;
    try {
      const data = await ajax(btn.dataset.actionUrl);
      handleSectionAction(btn, data);   // toggle visual / fade-out / etc.
      reloadPreview();
    } catch (err) { showToast(err.message, 'error'); }
  });
});
```

`handleSectionAction` aplica el efecto DOM según la acción:
- **toggle**: alterna opacidad de la tarjeta + icono ojo, sin recargar.
- **delete**: `fade-out` de la tarjeta + banner "Deshacer" (ver 3.4).
- **duplicate**: inserta la nueva tarjeta (HTML devuelto) tras la actual con `fade-in`.

### 3.3 Duplicado con HTML de retorno

Para insertar la tarjeta duplicada sin recargar, el backend debe renderizar el
parcial de la tarjeta. Refactor recomendado: extraer el markup de la tarjeta de
sección (`edit.twig:384-440`) a un parcial **`admin/pages/sections/_card.twig`**
que reciba `section`. Así:
- `edit.twig` hace `{% for section %}{% include '_card.twig' %}{% endfor %}`.
- `duplicateSection` renderiza ese mismo parcial y lo devuelve en `html`.

```php
// duplicateSection
$newId = $this->pageModel->duplicateSection($id);          // debe retornar id
$raw   = $this->pageModel->getSectionById($newId);
$pres  = (new \App\Core\PageBuilderPresenter())->present([$raw], $this->mediaModel->getAll());
$html  = $this->renderPartial('admin/pages/sections/_card', ['section' => $pres[0], ...]);
$this->respond(['status'=>'success','section_id'=>$newId,'html'=>$html], 'admin/pages/edit/'.$raw->page_id);
```

> Requiere un `renderPartial()` que devuelva string (Twig `->render()` en vez de
> `->display()`). Si `Controller::twig()` sólo hace echo, añadir un
> `protected function renderPartial($view, $data): string`.

### 3.4 Papelera con "Deshacer"

Reusa el soft-delete existente (`deleteSection` marca `deleted_at`) y la ruta
`sections/restore/:id` ya presente. En el front:

```js
function softDeleteCard(card, restoreUrl) {
  card.style.transition = 'opacity .3s, transform .3s';
  card.style.opacity = '0';
  card.style.transform = 'translateX(-20px)';
  setTimeout(() => { card.style.display = 'none'; }, 300);
  showUndoBanner('Sección eliminada.', async () => {
    await ajax(restoreUrl);
    card.style.display = ''; card.style.opacity = '1'; card.style.transform = 'none';
    reloadPreview();
  });
}
```

`showUndoBanner(msg, onUndo)` muestra una franja superior 6s; si expira sin clic,
la sección queda en la papelera (comportamiento actual). Sin cambios de backend.

### 3.5 Criterios de aceptación Fase 1
- [ ] Guardar/borrar/duplicar/ocultar una sección no recarga la página admin.
- [ ] El iframe se refresca solo tras cada cambio.
- [ ] Sin JS, los `<form>` siguen guardando vía POST clásico (degradación).
- [ ] El `die()` del hero queda eliminado; el error se muestra como toast.

---

## 4. FASE 2 — Drag & Drop (SortableJS)

SortableJS **ya está en el proyecto** (footer/menu). Reusar el asset.

### 4.1 Frontend

```js
import-free: <script src="{{ asset('js/Sortable.min.js') }}"></script>  // el mismo que footer

const list = document.getElementById('sections-list');
if (list && window.Sortable) {
  Sortable.create(list, {
    handle: '.sort-handle',
    animation: 180,
    ghostClass: 'sortable-placeholder',
    onEnd: async () => {
      const ids = Array.from(list.querySelectorAll('.section-id-data')).map(i => i.value);
      const fd = new FormData();
      ids.forEach(id => fd.append('order[]', id));
      try {
        await ajax(REORDER_URL, { body: fd });
        renumberCards();   // actualiza "SECCIÓN #n" sin recargar
        reloadPreview();
      } catch (err) { showToast(err.message, 'error'); }
    }
  });
}
```

### 4.2 Cambios en markup
- Añadir un `.sort-handle` (icono `grip-vertical`) en la cabecera de cada tarjeta
  (`_card.twig`). Mantener los chevrons como fallback accesible (teclado).
- CSS:

```css
.sort-handle { cursor: grab; color:#94a3b8; }
.sortable-placeholder { outline:2px dashed var(--brand-orange); background:#fff7f0; opacity:.6; }
.section-item { transition: transform .2s ease; }
```

### 4.3 Backend
`reorderSections` **ya responde JSON** y persiste. Único cambio: el front deja de
hacer `window.location.reload()` (línea 673) y usa `ajax()`. Validar en el modelo
que todos los ids pertenezcan a `$pageId` (defensa, ver Fase 6).

### 4.4 Aceptación
- [ ] Arrastrar reordena con placeholder naranja y persiste en un solo POST.
- [ ] Numeración y preview se actualizan sin recarga.
- [ ] Chevrons siguen funcionando (a11y).

---

## 5. FASE 3 — Lazy-load de formularios de edición

**Problema real:** `edit.twig:424-439` incluye TODOS los `*_form.twig` en el render
inicial (colapsados). En páginas grandes infla el DOM y ejecuta media-pickers de más.

### 5.1 Nuevo endpoint
```php
// index.php
$router->add('admin/pages/sections/form/:id', 'Admin/PagesController@sectionForm');
```
```php
public function sectionForm($id)
{
    $this->requireRole('EDITOR');
    $section = $this->pageModel->getSectionById($id);
    if (!$section) { $this->json(['status'=>'error','message'=>'No encontrada'], 404); }
    $pres = (new \App\Core\PageBuilderPresenter())->present([$section], $this->mediaModel->getAll());
    $html = $this->renderPartial('admin/pages/sections/_form_wrapper', [
        'section' => $pres[0],
        'media'   => $this->mediaModel->getAll(),
        'available_forms' => /* idem edit() */,
    ]);
    $this->json(['status'=>'success','html'=>$html]);
}
```

`_form_wrapper.twig` contiene el `<form action="…/update/…">` + `{% include type ~ '_form.twig' %}`
(lo que hoy está embebido en `edit.twig:425-438`).

### 5.2 Cambio en `edit.twig`
El `<div id="edit-{id}">` queda **vacío** en el render inicial. Al primer clic en
"Editar":

```js
document.querySelectorAll('[data-toggle-edit]').forEach(btn => {
  btn.addEventListener('click', async () => {
    const id = btn.dataset.toggleEdit;
    const box = document.getElementById('edit-' + id);
    const open = box.dataset.loaded === '1';
    if (!open && box.style.display !== 'block') {
      box.innerHTML = '<p style="padding:20px;color:#999;">Cargando…</p>';
      box.style.display = 'block';
      try {
        const data = await ajax(`${URLROOT}/admin/pages/sections/form/${id}`, { method: 'GET' });
        box.innerHTML = data.html;
        box.dataset.loaded = '1';
        if (window.lucide) lucide.createIcons();
        initSectionFormPlugins(box);   // media-pickers, bg-color, etc. acotados a `box`
      } catch (err) { box.innerHTML = '<p style="color:red;padding:20px;">'+err.message+'</p>'; }
    } else {
      box.style.display = box.style.display === 'none' ? 'block' : 'none';
    }
  });
});
```

> **Refactor clave:** hoy los plugins (media modal, color pickers, select previews)
> se inicializan con `querySelectorAll` global al cargar. Hay que encapsularlos en
> `initSectionFormPlugins(scope)` y llamarlos sobre el `box` recién inyectado.
> `GET` está exento de CSRF (`BaseAdminController:36` sólo valida métodos de escritura).

### 5.3 Aceptación
- [ ] DOM inicial reducido (sólo cabeceras de tarjeta).
- [ ] El form se trae 1 sola vez por sección y se cachea en DOM.
- [ ] Media-pickers y color-pickers funcionan dentro del form lazy.

---

## 6. FASE 4 — Biblioteca visual de bloques (wireframes)

El modal ya existe (`edit.twig:317-364`) con categorías y búsqueda. Sólo cambia la
**tarjeta**: el icono Lucide se sustituye por un wireframe SVG por tipo.

### 6.1 Implementación
- Añadir `'wire' => 'hero'` (o reutilizar `value`) al array `$sectionTypes`
  (`PagesController.php:211-226`).
- Crear `admin/pages/sections/_wireframes.twig` con un `{% macro wire(type) %}`
  que devuelva el SVG correspondiente (hero, two_column, cards_grid, …). SVG
  inline ligero, sin assets externos.
- En `sm-card` reemplazar `<span class="sm-card__icon">` por el macro:
  `{{ wires.wire(opt.value) }}` con fallback al icono Lucide si no hay wireframe.

```twig
{% import 'admin/pages/sections/_wireframes.twig' as wires %}
<span class="sm-card__wire">{{ wires.wire(opt.value) }}</span>
```

Sin cambios de backend (más allá del array ya presente) ni de JS (el filtro
`smFilter` sigue operando por `data-cat`/`data-search`).

### 6.2 Aceptación
- [ ] Cada tarjeta del modal muestra un esquema estructural reconocible.
- [ ] Búsqueda y filtro por categoría siguen funcionando.

---

## 7. FASE 5 — Controles de visibilidad responsiva y spacing

### 7.1 Modelo de datos (en `settings_json`, no-destructivo)
```jsonc
"settings": {
  "visibility": { "desktop": true, "tablet": true, "mobile": true },
  "reverse_mobile": false,
  "spacing": { "pt": "md", "pb": "lg", "mt": "none", "mb": "none" }
}
```
Valores de spacing: `none|sm|md|lg|xl` → mapeados a `var(--spacing-*)`.

### 7.2 Backend — `SectionPresenter`
Extender (`SectionPresenter.php`) para emitir clases de utilidad, **nunca** estilos
inline arbitrarios:

```php
$vis = $settings['visibility'] ?? [];
$classes = [];
if (($vis['desktop'] ?? true) === false) $classes[] = 'hide-desktop';
if (($vis['tablet']  ?? true) === false) $classes[] = 'hide-tablet';
if (($vis['mobile']  ?? true) === false) $classes[] = 'hide-mobile';
if (!empty($settings['reverse_mobile']))  $classes[] = 'reverse-mobile';

$map = ['none'=>'0','sm'=>'sm','md'=>'md','lg'=>'lg','xl'=>'xl'];
foreach (['pt','pb','mt','mb'] as $k) {
    $v = $settings['spacing'][$k] ?? null;
    if ($v && isset($map[$v])) $classes[] = "u-$k-{$map[$v]}";
}
$out['wrapper_classes'] = implode(' ', $classes);
```

CSS de frontend (clases de utilidad basadas en variables existentes):
```css
@media (max-width:1024px){ .hide-tablet{display:none!important;} }
@media (max-width:640px){  .hide-mobile{display:none!important;} .reverse-mobile{flex-direction:column-reverse;} }
@media (min-width:1025px){ .hide-desktop{display:none!important;} }
.u-pt-md{padding-top:var(--spacing-md);} /* … resto generado … */
```

### 7.3 UI
Añadir un bloque "Ajustes responsive" al partial de animaciones/ajustes que ya
incluye cada `*_form.twig`. Toggles de visibilidad + dropdowns de spacing. Se
guardan dentro de `settings[...]` (el form ya postea `settings` como array).

### 7.4 Validación (ver Fase 6)
`updateSection` debe validar que spacing ∈ enum y visibility sean bool.

### 7.5 Aceptación
- [ ] Ocultar en móvil/tablet/desktop se refleja en el frontend.
- [ ] reverse_mobile invierte columnas al apilar.
- [ ] Spacing usa clases de utilidad, sin inline styles.

---

## 8. FASE 6 — Validación de schema + Bloques globales

> HTMLPurifier y CSRF **ya están** → fuera de alcance. Esta fase = schema + reusables.

### 8.1 Validación de schema JSON (sube de prioridad por la superficie AJAX)
Crear `App\Core\SectionSchema` con reglas por tipo:

```php
class SectionSchema {
  // Devuelve [contentLimpio, settingsLimpio, errores]
  public static function validate(string $type, array $content, array $settings): array {
    $errors = [];
    // Settings comunes
    $settings['spacing'] = self::enumMap($settings['spacing'] ?? [], ['pt','pb','mt','mb'], ['none','sm','md','lg','xl']);
    $settings['visibility'] = self::bools($settings['visibility'] ?? [], ['desktop','tablet','mobile'], true);
    if (isset($settings['blur_px']))         $settings['blur_px'] = self::clampInt($settings['blur_px'], 0, 50);
    if (isset($settings['overlay_opacity'])) $settings['overlay_opacity'] = self::clampFloat($settings['overlay_opacity'], 0, 1);
    // Reglas por tipo
    if ($type === 'hero' && empty($content['h1'])) $errors['h1'] = 'Requerido';
    return [$content, $settings, $errors];
  }
}
```

Integrar al inicio de `updateSection` (antes de `json_encode`):
```php
[$content, $settings, $errors] = \App\Core\SectionSchema::validate($section->type, $content, $settings);
if ($errors) {
    $this->respond(['status'=>'error','message'=>'Datos inválidos','errors'=>$errors], 'admin/pages/edit/'.$section->page_id);
}
```
Esto **blinda** la base ante payloads alterados manualmente en las peticiones Fetch.

### 8.2 Defensa de pertenencia (reorder/update)
En `PageModel::reorderSections` filtrar a ids cuyo `page_id == $pageId`. En
`updateSection` ya se carga la sección; añadir comprobación opcional de que la
página padre sea editable por el usuario.

### 8.3 Bloques globales (`reusable_sections`)
La pieza más arriesgada → aislada y al final.

**Migración (aditiva):**
```sql
CREATE TABLE reusable_sections (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  name VARCHAR(150) NOT NULL,
  type VARCHAR(50) NOT NULL,
  content_json TEXT NOT NULL,
  settings_json TEXT NOT NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
);
-- En sections: referencia opcional, no destructiva
ALTER TABLE sections ADD COLUMN reusable_id INTEGER NULL;
```

**Modelo de propagación:** una `section` con `reusable_id != NULL` **no usa su
propio** `content_json`; en render, `SectionPresenter` resuelve desde
`reusable_sections`. Editar el bloque global escribe en `reusable_sections` → se
refleja en todas las páginas. **Invalidación de caché:** al guardar un reusable,
borrar el cache (`CacheService`) de todas las páginas que lo referencian
(`SELECT page_id … WHERE reusable_id = ?`).

**Flujo UI:**
- Botón "Guardar como global" en la tarjeta → crea `reusable_sections` + setea
  `reusable_id` en la sección actual.
- En el modal de inserción, pestaña nueva "Mis bloques" lista reusables; insertar
  crea una `section` con `reusable_id` (sin copiar JSON).
- Las secciones globales se marcan visualmente (badge) y su form de edición avisa
  "Editas un bloque usado en N páginas".

**Riesgos a gestionar (documentar en el PR):**
1. Edición concurrente del mismo reusable.
2. Borrado de un reusable referenciado → impedir o convertir a copia local.
3. Caché: asegurar invalidación masiva.

### 8.4 Aceptación
- [ ] Payloads fuera de rango (blur, opacity, spacing) se normalizan/rechazan.
- [ ] reorder ignora ids ajenos a la página.
- [ ] Un bloque global editado se propaga a todas sus páginas y purga su caché.

---

## 9. Orden de ejecución recomendado y riesgo

| Orden | Fase | Riesgo | Dependencias | Estado |
|---|---|---|---|---|
| 1 | Capa base (§2) | Bajo | — | ✅ |
| 2 | Fase 1 AJAX (§3) | Bajo | §2 | ✅ |
| 3 | Fase 2 Drag&Drop (§4) | Bajo | §2 | ✅ |
| 4 | Fase 6.1 Validación schema (§8.1) | Bajo | §2 (precede a más AJAX) | ✅ |
| 5 | Fase 3 Lazy-load (§5) | Medio | §2, _card/_form parciales | ✅ |
| 6 | Fase 4 Wireframes (§6) | Bajo | — | ✅ |
| 7 | Fase 5 Responsive/Spacing (§7) | Medio | §8.1 | ✅ |
| 8 | Fase 6.3 Bloques globales (§8.3) | Alto | aislado, al final | ✅ |

> Se adelanta la validación de schema (era Fase 6) porque cada endpoint AJAX nuevo
> amplía la superficie de ataque; debe entrar junto con el motor AJAX, no después.

---

## 10. Resumen de archivos a tocar

Archivos realmente tocados/creados (✅ = implementado):

| Archivo | Cambio | Estado |
|---|---|---|
| `app/Controllers/Admin/BaseAdminController.php` | + `wantsJson()`, `json()`, `respond()` | ✅ |
| `app/Core/Controller.php` | + `renderPartial(): string` | ✅ |
| `app/Controllers/Admin/PagesController.php` | `update/delete/duplicate/toggle/restore` → `respond()`; eliminar `die()`; + `sectionForm()`; integrar `SectionSchema`; propagación a reusable en `updateSection`; + `saveSectionAsGlobal`/`addGlobalSection`/`deleteGlobalBlock`; `edit()` pasa `reusable_blocks` | ✅ |
| `index.php` | + ruta `sections/form/:id`; rutas `save-global`/`add-global`/`global/delete` | ✅ |
| `app/Views/admin/pages/edit.twig` | include `_card.twig`; JS reescrito (ajax/toast/undo/sortable/lazy/save-global); modal con wireframes + pestaña "Mis Bloques" + `globalAddForm`; card "Visibilidad/Spacing"; CSS (sortable, badge global) | ✅ |
| `app/Views/admin/pages/sections/_card.twig` (nuevo) | markup de tarjeta + `.sort-handle` + badge global + botón save-global; `#edit-{id}` vacío (lazy) | ✅ |
| `app/Views/admin/pages/sections/_form_wrapper.twig` (nuevo) | form + include de tipo (lazy) | ✅ |
| `app/Views/admin/pages/sections/_wireframes.twig` (nuevo) | macro SVG por tipo | ✅ |
| `app/Views/admin/pages/sections/_animations_settings.twig` | + card de visibilidad responsiva + spacing | ✅ |
| `app/Views/pages/dynamic.twig` | wrapper condicional `.pb-section-wrap` con `wrapper_classes` | ✅ |
| `app/Core/SectionPresenter.php` | `wrapper_classes` (visibilidad `hide`/reverse/spacing) | ✅ |
| `app/Core/PageBuilderPresenter.php` | expone `reusable_id`/`reusable_name` | ✅ |
| `app/Core/SectionSchema.php` (nuevo) | validación/normalización por tipo + overrides responsive | ✅ |
| `app/Models/PageModel.php` | `applyReusable()` en `getSections`/`getSectionById`; `saveSectionAsReusable`/`addSectionReference`; `duplicateSection` arrastra `reusable_id` (ya retornaba id; reorder ya filtraba por page_id) | ✅ |
| `app/Models/ReusableSectionModel.php` (nuevo) | CRUD bloques globales + `delete()` con horneado | ✅ |
| `database/migrate_reusable_sections.php` (nuevo) | `reusable_sections` + `sections.reusable_id` (idempotente) | ✅ |
| `css/style.css` | utilidades spacing/visibilidad/reverse-mobile (frontend público) | ✅ |
```


## Verificación de la edición 2.6

`tests/Integration/PageBuilderFlowTest.php` crea una página y un bloque ficticios usando la base preparada por `database/setup.php --test`. Comprueba la edición con dos versiones, el rechazo de una versión anterior, la recuperación de una revisión en el borrador, la preservación del contenido publicado, el render de un bloque actualizado y su desvinculación con invalidación de caché. La caché se escribe en el directorio temporal de la suite.

En Chrome comprueba el iframe desde una página de prueba con tres tamaños. Navega con Tab hasta **Editar sección**, activa el botón y confirma que el campo correspondiente recibe el foco. Cambia el tema, desplázate y guarda el borrador. Comprueba la posición al recargar el iframe. Con VoiceOver escucha el anuncio del guardado y del nuevo orden después de mover una sección.
