# Inventario de secciones del constructor

Las plantillas y rutas de formulario se derivan del registro. Los campos enumerados son los nombres estáticos del formulario Twig; excluyen nombres generados por repetidores y macros compartidas. Los 16 tipos exponen el contrato v1. Se mantienen los límites y valores por omisión de los formularios, SectionSchema y SectionPresenter.

| Tipo | Nombre | Categoría | Icono | Descripción | Contrato |
|---|---|---|---|---|---|
| `hero` | Hero | clave | `image` | Portada de impacto con título, texto y fondo destacado. | v1 |
| `two_column` | Dos Columnas | estructura | `columns` | Texto e imagen enfrentados (cultura, empresa, valores). | v1 |
| `cards_grid` | Grilla de Tarjetas | galerias | `grid` | Bloques con icono, título y texto para destacar pilares. | v1 |
| `people_two_column` | Personas / Equipo | clave | `users` | Presenta al equipo o capital humano en dos columnas. | v1 |
| `cinematic_hero` | Portada Animada | clave | `sparkles` | Portada premium con tipografía personalizable, textos con animación de entrada secuencial y botón CTA a medida. | v1 |
| `hero_animated` | Hero Animado | clave | `sparkles` | Portada animada con fondo de imagen, tipografía personalizada, textos con animación y botón CTA editable. | v1 |
| `news_grid` | Entradas del Blog | galerias | `newspaper` | Muestra de forma automática las últimas entradas publicadas en el Blog. | v1 |
| `logo_carousel` | Carrusel de Logos | galerias | `gallery-horizontal` | Marquesina infinita de logos de marcas o clientes. | v1 |
| `image_gallery` | Galería de Imágenes | galerias | `images` | Grilla de fotos con lightbox a pantalla completa. | v1 |
| `product_catalog` | Catálogo de productos | galerias | `store` | Productos reutilizables de la app Catálogo de productos. | v1 |
| `product_gallery` | Galería de Productos | galerias | `shopping-bag` | Catálogo visual de productos con imagen, precio, moneda y características (sin carrito). | v1 |
| `rich_content` | Contenido HTML | contenido | `code` | Bloque libre de HTML para casos avanzados. | v1 |
| `banner_cta` | Banner / Llamado a la Acción | clave | `megaphone` | Franja de cierre con titular y botones de acción. | v1 |
| `contact_form` | Formulario de Contacto | contenido | `mail` | Formulario de contacto que envía por email. | v1 |
| `custom_form` | Formulario Personalizado | contenido | `list-checks` | Inserta un formulario creado en el constructor de forms. | v1 |
| `accordion` | Acordeón / FAQ | contenido | `list-collapse` | Preguntas y respuestas desplegables, con imagen lateral opcional. | v1 |

Alias conservados. `features_grid` y `testimonials` → `cards_grid`; `gallery` → `image_gallery`; `faq` → `accordion`; `rich_text` → `rich_content`. Cabecera y pie pertenecen al layout.

## `hero`

Formulario `app/Views/admin/pages/sections/hero_form.twig`. Vista pública y previa `app/Views/sections/hero.twig`.

content · `background_media_id`, `background_video_id`, `background_vimeo_url`, `background_youtube_url`, `cta_text`, `cta_url`, `h1`, `subtitle`, `subtitle_format`.
settings · `alignment`, `background_type`, `block_alignment`, `blur_px`, `body_color`, `content_max_width_px`, `min_height`, `min_height_px`, `mobile_min_height_px`, `overlay_opacity`, `padding_bottom_px`, `padding_top_px`, `title_color`, `valign`, `valign_offset`, `vertical_offset_px`.

## `two_column`

Formulario `app/Views/admin/pages/sections/two_column_form.twig`. Vista pública y previa `app/Views/sections/two_column.twig`.

content · `left_body`, `left_body_format`, `left_link_text`, `left_link_url`, `left_title`, `right_media_id`, `video_url`.
settings · `alignment`, `body_size`, `button_style`, `cover_height`, `min_height`, `reverse`, `show_title`, `text_overlay`, `valign`.

## `cards_grid`

Formulario `app/Views/admin/pages/sections/cards_grid_form.twig`. Vista pública y previa `app/Views/sections/cards_grid.twig`.

content · `cards`, `cta_text`, `cta_url`, `subtitle`, `title`.
settings · `alignment`, `button_style`.

## `people_two_column`

Formulario `app/Views/admin/pages/sections/people_two_column_form.twig`. Vista pública y previa `app/Views/sections/people_two_column.twig`.

content · `bullets_left_raw`, `bullets_right_raw`, `left_media_id`, `right_body`, `right_body_format`, `right_h2`, `right_lead`, `right_lead_format`, `right_small_title`, `video_url`.
settings · `body_color`, `min_height`, `reverse`, `title_color`.

## `cinematic_hero`

Formulario `app/Views/admin/pages/sections/cinematic_hero_form.twig`. Vista pública y previa `app/Views/sections/cinematic_hero.twig`.

content · `background_media_id`, `cta_text`, `cta_url`, `h1`, `overlays`, `subtitle`, `subtitle_format`.
settings · `anim_delay`, `anim_duration`, `anim_stagger`, `animation_style`, `blur_px`, `content_anchor`, `cta_radius`, `cta_size`, `cta_style`, `font_family`, `h1_color`, `h1_size`, `overlay_opacity`, `text_align`, `text_color`, `text_size`.

## `hero_animated`

Formulario `app/Views/admin/pages/sections/hero_animated_form.twig`. Vista pública y previa `app/Views/sections/hero_animated.twig`.


## `news_grid`

Formulario `app/Views/admin/pages/sections/news_grid_form.twig`. Vista pública y previa `app/Views/sections/news_grid.twig`.

content · `title`.
settings · `limit`, `source`.

## `logo_carousel`

Formulario `app/Views/admin/pages/sections/logo_carousel_form.twig`. Vista pública y previa `app/Views/sections/logo_carousel.twig`.

content · `subtitle`, `title`.
settings · `speed`.

## `image_gallery`

Formulario `app/Views/admin/pages/sections/image_gallery_form.twig`. Vista pública y previa `app/Views/sections/image_gallery.twig`.

content · `subtitle`, `title`.
settings · `columns`, `gap`.

Recursos del registro. CSS, script y visor compartido por página.

## `product_catalog`

Formulario `app/Views/admin/pages/sections/product_catalog_form.twig`. Vista pública y previa `app/Views/sections/product_catalog.twig`.

content · `category_ref`, `description`, `product_refs`, `source`, `title`.
settings · `button_color`, `inherit_catalog_design`, `limit`, `order`.

Dependencia del registro. Eolo Catalog.

## `product_gallery`

Formulario `app/Views/admin/pages/sections/product_gallery_form.twig`. Vista pública y previa `app/Views/sections/product_gallery.twig`.

content · `subtitle`, `title`.
settings · `columns`, `gap`.

## `rich_content`

Formulario `app/Views/admin/pages/sections/rich_content_form.twig`. Vista pública y previa `app/Views/sections/rich_content.twig`.

content · `html`, `html_format`.
settings · `custom_class`.

## `banner_cta`

Formulario `app/Views/admin/pages/sections/banner_cta_form.twig`. Vista pública y previa `app/Views/sections/banner_cta.twig`.

content · `background_media_id`, `body`, `body_format`, `eyebrow`, `h2`.
settings · `alignment`, `body_color`, `title_color`.

## `contact_form`

Formulario `app/Views/admin/pages/sections/contact_form_form.twig`. Vista pública y previa `app/Views/sections/contact_form.twig`.

content · `address`, `email_public`, `email_recipient`, `email_subject`, `phone`, `subtitle`, `subtitle_format`, `success_message`, `title`.
settings · `dark_mode`, `show_map`, `swap_columns`.

## `custom_form`

Formulario `app/Views/admin/pages/sections/custom_form_form.twig`. Vista pública y previa `app/Views/sections/custom_form.twig`.

content · `heading`, `heading_color`, `heading_size`, `selected_form_id`, `subtitle`, `subtitle_color`, `subtitle_size`.

## `accordion`

Formulario `app/Views/admin/pages/sections/accordion_form.twig`. Vista pública y previa `app/Views/sections/accordion.twig`.

content · `items`, `right_media_id`, `subtitle`, `title`.
settings · `accordion_bg`, `accordion_border_color`, `accordion_color`, `alignment`, `image_position`, `image_width`, `strict`, `title_color`.

