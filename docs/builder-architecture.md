# Arquitectura del constructor de Eolo Web

## Flujo y responsabilidades

En 2.6, el catálogo PHP ya definía los tipos y alias, pero el editor derivaba por su cuenta la ruta de su formulario y SEO copiaba la lista de plantillas públicas. Esa copia omitía el acordeón. Los presentadores tenían adaptadores compatibles para datos históricos y los revisores almacenaban borradores sin modificar la publicación.

```mermaid
flowchart LR
    Editor[Editor administrativo] --> Auth[Rutas con rol y CSRF]
    Auth --> Edit[SectionEditService]
    Edit --> Schema[SectionSchema]
    Edit --> Revision[PageRevisionService]
    Revision --> SQL[(MySQL)]
    SQL --> Presenter[SectionPresenter]
    Presenter --> Twig[Plantillas Twig del registro]
    Twig --> Preview[Vista previa]
    Twig --> Public[Versión publicada]
    Twig --> SEO[Análisis SEO]
    Schema --> Form[Formularios permitidos]
    Schema --> Resources[Recursos por página]
    Resources --> Twig
    Revision --> Cache[Invalidación al publicar]
```

`SectionSchema::definitions()` devuelve el catálogo indexado por tipo. Cada definición expone etiqueta, categoría, descripción, icono, ambas plantillas, alias, dependencia de App cuando procede y recursos declarados. Las rutas Twig se generan exclusivamente a partir del catálogo del núcleo. Cabecera y pie siguen siendo elementos del layout, con formularios propios y sin plantilla pública de sección.

`SectionSchema::displayContent()` aplica alias al leer sin modificar el registro almacenado. Publicación y vista previa usan el presentador y el mismo Twig. La vista previa puede partir de un borrador y añadir controles para seleccionar secciones. SEO analiza fragmentos sin el layout ni JavaScript del editor. Al publicar, el servicio de revisiones materializa la composición plana e invalida la caché.

## Contrato versión 1 de las secciones

Hero conserva `h1`, `subtitle`, las variantes de fondo y el CTA. Dos columnas conserva `left_title`, `left_body`, enlaces y medios. Los campos representan conceptos distintos y sus nombres se mantienen. Los 16 tipos declaran v1. El descriptor centraliza los requisitos declarativos, las correspondencias de medios históricos y los rangos aplicables en píxeles. Los validadores especializados existentes se conservan. El presentador administrativo expone `schema_version` para que un futuro editor pueda interpretar la definición.

La versión corresponde al **contrato de código**. La persistencia sigue usando `type`, `content_json`, `settings_json`, `sort_order`, `is_enabled` y la referencia reutilizable. No se escriben versiones artificiales en las filas históricas ni se añade una migración. Los valores ausentes conservan la herencia o el valor de presentación existente. Cero, falso, cadena vacía y ausencia se interpretan según cada campo. Por ejemplo, `show_title=false` sigue ocultando el encabezado y cero se admite para `mobile_min_height_px`.

Las claves históricas de medios permanecen legibles. En una edición de un piloto se conservan los campos de contenido no remitidos. Cambiar un medio sincroniza las claves de medio antiguas que ya existían. El comportamiento de los ajustes de casillas de Dos columnas sigue siendo el del formulario. Los ajustes visuales de Hero conservan sus validadores y su flujo de guardado existente.

### Marca y reutilización

El render conserva la resolución de marca existente. Una opción local se usa como valor propio o como respaldo de una referencia guardada. Para campos vinculados de Dos columnas o del catálogo, la entrada válida de la biblioteca aporta el color vigente. Cuando no hay valor local o vinculado se aplican las variables globales y los valores de reserva del tipo. Personas conserva su comportamiento local. No hay una regla de precedencia nueva para todos los tipos.

Una copia local tiene su propio ID y JSON. Un bloque vinculado guarda `reusable_id` y el usuario elige si el cambio será local o compartido. Las revisiones mantienen orden, contenido y referencias. La publicación de cambios compartidos mantiene la invalidación existente en las páginas afectadas.

### Recursos

Galería declara su CSS, JavaScript y visor en el registro. La página toma la unión por grupo y ruta. Dos galerías generan dos grupos de imágenes y una sola carga del CSS, el script y el diálogo. Una galería vacía no requiere estos recursos. El visor utiliza el grupo DOM del disparador y devuelve el foco al cerrarse. El análisis SEO puede renderizar el contenido sin el visor ni sus dependencias. Las demás secciones conservan sus recursos actuales.

### Extensión futura

El catálogo declara `eolo-catalog` como dependencia de Catálogo de productos. Se mantiene `CatalogSource` para resolver su contenido. Durante el arranque, una App activa con capacidad `builder.sections` puede llamar a `AppContext::registerRichContentSection()`. El núcleo asigna un identificador con ámbito de App, rechaza colisiones y usa el formulario, la plantilla y el saneamiento de Contenido HTML. Al desactivar la App se retiran sus definiciones y se invalida la caché. Se conserva el contenido almacenado y se puede recuperar al reactivar. El registro no recibe rutas de plantilla, código o recursos desde manifiestos.

`validateProposal()` admite un subconjunto de texto plano v1 de los tipos con campos declarados y las medidas aprobadas de Hero. Rechaza versiones, propiedades y ajustes ajenos a ese subconjunto. Devuelve contenido, ajustes y errores; el guardado lo realiza el servicio de borradores bajo las reglas del editor. No se conecta a proveedores externos. Las propuestas con imágenes, referencias globales o acciones complejas quedan fuera de este adaptador.

Para adoptar contenedores será necesario definir identidad estable de nodo, orden, límites de profundidad, validación de ciclos, revisión y duplicación de subárboles. La tabla actual y el render plano no requieren cambios preventivos.
