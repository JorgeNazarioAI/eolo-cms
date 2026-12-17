# SDK de secciones de Apps (API 1.x)

Esta guía describe el contrato para Apps PHP locales que aportan un bloque estructurado al constructor. Está en vista previa para `2.8.0-RC1`; el ciclo probado es local. No convierte Apps en procesos aislados ni habilita la carga de ZIP de terceros.

## Versiones y compatibilidad

- `app.json.version`: versión semántica de la App.
- `app.json.requires.cms`: intervalo de versiones del CMS.
- `app.json.section_api`: versión del contrato que usa la App; las implementaciones presentes aceptan `1.x`. Si falta, se conserva el comportamiento anterior y no se habilita `registerSection()`.
- `schema_version`: entero guardado por instancia en `settings_json._app_schema_version`.
- CMS: `app/VERSION`.

La identidad se forma como `app_<slug>_<name>`. Slug y nombre se validan; los tipos nativos y alias ocupan el espacio de nombres del núcleo. Un descriptor idéntico registrado de nuevo en el mismo arranque es idempotente. Colisiones y errores de descriptor se rechazan, se muestran en Apps y se registran sin serializar el contenido de la página.

Cuando la versión guardada no coincide con la versión declarada, el bloque no admite edición ni publicación que lo reescriba. La primera versión del SDK no transforma automáticamente esquemas: la App debe declarar una estrategia de migración revisada y aumentar `schema_version` en una fase posterior.

## Estructura mínima

```text
apps/mi-app/
  app.json
  src/MiApp.php
  views/sections/editor.twig
  views/sections/public.twig
  assets/section.css
```

```json
{
  "slug": "mi-app",
  "name": "Mi App",
  "version": "1.0.0",
  "requires": { "cms": ">=2.7.0-RC4" },
  "section_api": "1.0",
  "entry": "App\\Apps\\MiApp\\MiApp",
  "capabilities": ["builder.sections"]
}
```

```php
final class MiApp extends \App\Core\Apps\AbstractApp
{
    public function register(\App\Core\Apps\AppContext $ctx): void
    {
        $ctx->registerSection([
            'name' => 'notice',
            'schema_version' => 1,
            'label' => ['es' => 'Aviso', 'en' => 'Notice', 'pt' => 'Aviso'],
            'description' => ['es' => 'Texto informativo.', 'en' => 'Information.', 'pt' => 'Informação.'],
            'category' => 'contenido', 'icon' => 'info',
            'editor_view' => 'sections/editor.twig',
            'public_view' => 'sections/public.twig',
            'resources' => ['style' => ['section.css'], 'script' => ['public.js'], 'editor_script' => ['editor.js']],
            'fields' => ['text' => [
                'type' => 'textarea', 'label' => ['es' => 'Texto', 'en' => 'Text', 'pt' => 'Texto'],
                'required' => true, 'max_length' => 500, 'default' => '',
            ]],
        ]);
    }
}
```

`registerSection()` recibe un descriptor de datos, no callbacks ni rutas desde el contenido persistido. Las vistas deben existir bajo `views/`; los CSS/JS declarados, bajo `assets/`. `style` y `script` son recursos públicos cargados por página con el bloque; `editor_script` se carga una vez por URL al abrir el formulario. El script debe escuchar en document el evento eolo:section-mounted y buscar sus controles dentro de event.target en cada apertura de un formulario nuevo. El filtro del editor descarta etiquetas script en el HTML. Tipos de campo actuales: `text`, `textarea`, `time`, `boolean` y `repeater` con campos anidados a un nivel. El núcleo recorta HTML de texto, limita longitudes/cantidades, valida horas y rechaza campos no declarados. Twig autoescapa por defecto; no marcar contenido como `raw`.

La App debe llamar a `$ctx->registerViews()` (lo hace `registerSection()`) para registrar `@app_<slug>`. La vista pública recibe `section` con `content`, `settings`, `type` e identidad común. La vista de editor forma parte del formulario del núcleo y debe usar nombres `content[campo]`, incluyendo los índices del repetidor. Los recursos declarados se agregan una sola vez por página que contenga la sección.

## Ejemplo funcional: Horario de atención

`apps/eolo-schedule` declara días ordenables con día, hora de apertura, hora de cierre y estado cerrado, además de una nota opcional. La App demuestra inserción, formulario propio, normalización del servidor y vista pública. Su contenido de ejemplo debe ser ficticio; la App no añade migraciones ni escribe en tablas propias.

Para crear un segundo bloque, duplica el descriptor bajo otro `name`, define campos y vistas propias, y agrega pruebas para límites, contenido antiguo, publicación y estado de App inactiva. Para actualizar el esquema, aumenta `schema_version`, conserva el backup anterior y añade una conversión explícita y reversible antes de aceptar escrituras del nuevo formato.

## Ciclo de disponibilidad y conservación

- App activa y válida: el tipo aparece una vez en el selector; editor, preview y página publicada resuelven las vistas de la App.
- Descriptor inválido o colisión: ese registro falla y queda visible en el panel; no sustituye el tipo que ya estaba registrado.
- App desactivada o ausente: su definición deja de ofrecerse; las instancias se conservan en la revisión con datos y orden originales. El editor no las permite editar; el render público las omite mediante la lista de plantillas permitidas. Copiado e importación aceptan solo el patrón inerte `app_<slug>_<name>` para guardar el JSON sin interpretarlo.
- Reactivación: el bootstrap vuelve a registrar la definición y el contenido previamente persistido vuelve a estar disponible. Se invalida caché al cambiar el estado de la App.
- Versión de esquema incompatible: la instancia se conserva y el guardado se bloquea para proteger datos.
- Desinstalar código/registro no equivale a borrar sus datos guardados. El borrado debe ser una acción separada, informada y confirmada.

Las Apps comparten proceso PHP, PDO, memoria y permisos del CMS. Un `Throwable` durante el registro puede desactivar la App, pero este mecanismo no es sandbox ni protege frente a consumo de recursos, salida lateral o código deliberadamente malicioso. Solo deben instalarse Apps revisadas.

## Compatibilidad conocida

| Integración | Estado frente a API 1.x |
|---|---|
| Tipos nativos y alias históricos | Sin cambios; permanecen bajo control del CMS. |
| `hello-world` y `registerRichContentSection()` | Adaptador anterior compatible; no requiere declarar `section_api`. |
| `eolo-schedule` | App piloto con campos propios usando API 1.x. |
| `eolo-catalog` | Sigue usando el tipo estático `product_catalog` y `CatalogSource` del núcleo; no se migra en esta entrega. |
| Otras Apps | No requieren cambios si no registran secciones. |

## Diagnóstico y reversión

Los problemas recuperables del descriptor se muestran en `Admin > Apps` y en el log con App, nombre y motivo validado, sin volcar datos de la página. Ante incompatibilidad, reactiva una versión de App que entienda el esquema guardado o restaura código y base en una copia de ensayo. No elimines el tipo ni la columna `content_json`; el núcleo conserva el registro opaco. La reversión de una versión nueva del SDK debe probarse con páginas ficticias y una copia de DB antes de aplicarla a cualquier instalación.

## Límites de esta entrega

Esta API permite vistas declarativas y campos tipados acotados; no ejecuta un sanitizador PHP arbitrario proporcionado por la App, no ofrece aislamiento por proceso, gestión de paquetes ni firma. Instalación de paquetes, confianza, catálogo y firmas se reservan al Prompt 14. Unificación de consentimiento y medición se reserva al Prompt 13.
