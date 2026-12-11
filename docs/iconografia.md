# Módulo de Iconografía

Sistema de iconos del CMS: banco visual, selector reutilizable (`IconPicker`) y
render unificado. Es **agnóstico de librería** — convive Font Awesome (nuevo) con
Lucide (el que el CMS ya usaba) sin romper datos existentes.

---

## 1. Cómo funciona

Un icono se guarda como **una sola cadena**. Tres formas válidas:

| Valor guardado      | Librería        | Notas                                  |
|---------------------|-----------------|----------------------------------------|
| `box`               | Lucide          | Nombre suelto = Lucide (retrocompatible)|
| `lucide:box`        | Lucide          | Forma explícita                        |
| `fa:solid:house`    | Font Awesome    | estilo ∈ `solid` · `regular` · `brands`|

Al ser una cadena simple **no hubo cambios de esquema**: encaja en la columna
`nav_menus.icon` y en las claves `icon` de los JSON de secciones tal cual. Todos
los iconos ya guardados (nombres Lucide sueltos) siguen funcionando igual.

Toda la lógica vive en [`app/Core/IconService.php`](../app/Core/IconService.php):

- `parse($v)` — descompone el valor en `library/style/name` o `null`.
- `render($v, $attrs)` — genera el `<i>` (único sitio que produce markup).
- `sanitize($v)` — forma canónica segura de guardar; `''` si es inválido.
- `isValid($v)` — validación.
- `catalog()` — el manifiesto de iconos decodificado.

---

## 2. El banco de iconos — `/admin/icons`

Entrada en el menú lateral: **Identidad → Iconografía**. Permite:

- Buscar por nombre o palabra clave.
- Cambiar entre **Font Awesome** y **Lucide**.
- Filtrar por categoría (Font Awesome).
- Hacer clic en un icono para **copiar su valor** (`fa:solid:house`) al portapapeles.

Es una herramienta de consulta: copias el valor y lo pegas donde lo necesites.

---

## 3. Usar el `IconPicker` en un formulario

El `IconPicker` es un componente Twig reutilizable. Para añadir un selector de
icono a cualquier formulario del panel:

```twig
{% include 'admin/components/icon-picker.twig' with {
    name:  'mi_campo_icono',     {# atributo name del input (obligatorio) #}
    value: registro.icon,        {# valor actual (opcional)               #}
    id:    'miCampoIcono'        {# id del input oculto (opcional)        #}
} only %}
```

Genera un `<input type="hidden">` con el valor del icono y un botón que abre el
modal selector. Funciona aunque haya **varios** en la misma página.

- El modal selector es **compartido** — ya está incluido una vez en el layout
  admin ([`icon-picker-modal.twig`](../app/Views/admin/components/icon-picker-modal.twig)).
- El `id` sólo hace falta si código JS externo necesita rellenar el campo (p. ej.
  un modal poblado por JS). En ese caso, tras asignar `input.value` dispara un
  evento `change` para que la previsualización se repinte:

  ```js
  el.value = 'fa:solid:house';
  el.dispatchEvent(new Event('change', { bubbles: true }));
  ```

En el backend, **sanea el valor antes de guardarlo**:

```php
$icon = \App\Core\IconService::sanitize($_POST['mi_campo_icono'] ?? '');
```

### Ejemplos ya integrados

- **Items de menú** — [`app/Views/admin/menu/index.twig`](../app/Views/admin/menu/index.twig)
- **Tarjetas del page builder** — [`app/Views/admin/pages/sections/cards_grid_form.twig`](../app/Views/admin/pages/sections/cards_grid_form.twig)

---

## 4. Renderizar un icono

### En Twig

```twig
{{ icon(item.icon) }}
{{ icon(card.icon, {style: 'font-size:16px;', class: 'mi-clase'}) }}
```

La función `icon()` está registrada globalmente. Devuelve `''` si el valor está
vacío o es inválido — nunca rompe el layout.

### En PHP (vistas `.view.php`)

```php
echo \App\Core\IconService::render($menuItem->icon, ['style' => 'font-size:16px;']);
```

Font Awesome se pinta al instante vía CSS. Lucide emite un `<i data-lucide>` que
`lucide.createIcons()` convierte en SVG (ya se llama en los layouts).

---

## 5. Font Awesome auto-hospedado

Font Awesome Free 6.7.2 está **auto-hospedado** (sin CDN en runtime) en
[`css/vendor/fontawesome/`](../css/vendor/fontawesome/) — CSS + webfonts `woff2`.
Se carga en el layout admin y en el público. `font-src 'self'` de la CSP ya lo
permite.

Para actualizar la versión: descarga `css/all.min.css` y los `webfonts/*.woff2`
de la nueva versión y reemplázalos en esa carpeta.

### Regenerar el catálogo

El catálogo searchable es [`app/Core/icon-catalog.json`](../app/Core/icon-catalog.json)
(~3.770 iconos: Font Awesome Free + Lucide). **No** se usa en cada request — sólo
lo descarga el navegador desde `/admin/icons/catalog`, una vez, cacheado.

Se regenera con:

```bash
php tools/build-icon-catalog.php
```

El script descarga la metadata oficial de Font Awesome y Lucide y reescribe el
JSON. Ejecútalo sólo al subir de versión.

---

## 6. Permisos

No hay sistema de permisos granular en el CMS, sólo jerarquía de roles. El
permiso conceptual **`manage_iconography`** se mapea al rol **EDITOR** (nivel 2)
— el mismo nivel que usa el page builder donde se consume el picker. Lo aplica
`IconController` en su constructor (`requireRole('EDITOR')`).

---

## 7. Seguridad

- `IconService::parse()` valida el **formato** con una regex estricta
  (`[a-z0-9-]`), así que ninguna clase arbitraria llega al HTML.
- `render()` escapa todos los valores de atributos y descarta atributos fuera de
  una allowlist (no se puede inyectar `onclick`, etc.).
- `sanitize()` debe llamarse **siempre** antes de guardar lo que envía el
  formulario.
- El catálogo se sirve por un controlador con sesión (EDITOR+), no como archivo
  estático expuesto.

---

## 8. Mapa de archivos

**Nuevos**
- `app/Core/IconService.php` — resolutor agnóstico de iconos.
- `app/Core/icon-catalog.json` — catálogo generado.
- `app/Controllers/Admin/IconController.php` — banco + endpoint del catálogo.
- `app/Views/admin/icons/index.twig` — página del banco.
- `app/Views/admin/components/icon-picker.twig` — campo reutilizable.
- `app/Views/admin/components/icon-picker-modal.twig` — modal compartido.
- `js/icon-picker.js` — lógica del banco + picker.
- `css/icons.css` — estilos.
- `css/vendor/fontawesome/` — Font Awesome auto-hospedado.
- `tools/build-icon-catalog.php` — generador del catálogo.

**Modificados**
- `index.php` — rutas `admin/icons` y `admin/icons/catalog`.
- `app/Core/Controller.php` — entrada de menú lateral.
- `app/Core/TwigService.php` — función Twig `icon()`.
- `app/Views/admin/layout/base.twig` — carga FA/assets + incluye el modal.
- `app/Views/layout/base.twig`, `app/Views/layout/header.view.php` — FA en frontend + render del menú.
- `app/Views/admin/menu/index.twig`, `app/Views/admin/pages/sections/cards_grid_form.twig` — IconPicker integrado.
- `app/Views/sections/cards_grid.twig` — render de iconos de tarjeta.

---

## 9. Mejoras futuras

El sistema queda preparado para:

- **Favoritos / recientes** — guardar en `users.ui_prefs` (JSON por usuario).
- **SVG personalizados** — `SectionPresenter` ya soporta SVG inline en tarjetas;
  extender el picker para subir SVG propios.
- **Más librerías** (Heroicons, Material) — añadir un proveedor en
  `IconService::parse()/render()` y una pestaña en el picker; el formato
  `libreria:nombre` ya lo contempla.
- **Categorías para Lucide** — hoy sólo Font Awesome trae categorías.
- **Asociar iconos a colores corporativos** — heredan `currentColor`, así que ya
  responden al color del contenedor; falta exponerlo en el picker.
- **Font Awesome Pro** — si se adquiere licencia, añadir los estilos `light` /
  `thin` / `duotone` a `IconService::FA_STYLES` y a los webfonts.
