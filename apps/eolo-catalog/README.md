**Catálogo de productos para Eolo Web CMS**

El requisito mínimo declarado es Eolo Web 2.5.

La app interna se entrega en esta carpeta y se instala desde Apps → Gestionar Apps → Catálogo de productos → Instalar → Activar. La instalación y la activación requieren SUPER_ADMIN. El catálogo y sus productos usan EDITOR o superior. Los ajustes generales requieren CLIENT_ADMIN o superior.

El cambio incluye la integración del núcleo presente en este checkout. El registro product_catalog, sus presentadores, validación, formulario y plantilla pública permiten añadir Catálogo de productos desde el editor de páginas. La app usa las migraciones del sistema y conserva sus tablas al desactivarse.

Las rutas administrativas parten de /admin/apps/eolo-catalog.

| Ruta | Uso |
| --- | --- |
| /admin/apps/eolo-catalog | Lista, búsqueda, categorías y ajustes |
| /admin/apps/eolo-catalog/new | Crear un producto |
| /admin/apps/eolo-catalog/edit/{uuid} | Editar y revisar el alcance de publicación |
| /admin/apps/eolo-catalog/preview/{uuid} | Vista previa privada del borrador |
| /admin/apps/eolo-catalog/search | Búsqueda autenticada para el constructor |

Guardar, publicar, duplicar, archivar, crear categorías y cambiar ajustes usan POST con CSRF en sus rutas correspondientes. Las escrituras de producto comprueban la versión para detectar una edición concurrente.

Las rutas públicas iniciales son /catalogo y /catalogo/{uuid}. Al instalar, la app comprueba las rutas y páginas existentes. Si /catalogo está ocupada, asigna un prefijo libre y lo guarda. La URL de la ficha usa una referencia UUID permanente y conserva su destino al editar el título.

Los valores iniciales son los siguientes.

| Ajuste | Valor |
| --- | --- |
| Imágenes por producto | 8, configurable de 1 a 30 |
| Estado de una ficha nueva | Borrador |
| Precio | Consultar precio |
| Moneda | PEN |
| Disponibilidad | Disponible |
| Variantes | Desactivadas |
| Fuente del bloque | Selección manual |
| Tarjetas máximas del bloque | 12, ajustable de 1 a 48 |
| Columnas móvil, tableta, escritorio | 1, 2, 3 |
| Imagen | Cuadrada 1:1 y completa |
| Separación | Media, 24 px |
| Densidad | Normal |
| Precio y descripción breve del bloque | Visibles |
| Acción de tarjeta | Ver producto |
| Enlace a todo el catálogo | Desactivado |
| Orden de categoría y destacados | Más recientes |

Las variantes permiten hasta 100 combinaciones explícitas por producto. El importe admite hasta diez cifras enteras y dos decimales, se conserva como cadena decimal normalizada y distingue cero de vacío. Las monedas disponibles son PEN, USD, EUR, MXN, COP, CLP, ARS, BRL, GBP y CAD. El editor conserva importes al ocultarlos. La proyección pública elimina el importe y la moneda cuando corresponde ocultarlos, incluidas las variantes. El interruptor del bloque elimina los importes de ese bloque.

La primera imagen es la portada. Las referencias de las variantes se eligen entre las imágenes del producto. Reordenar o quitar imágenes modifica las referencias de la ficha. La biblioteca conserva los archivos. Su índice de uso incluye el borrador y la versión pública del catálogo.

Cada producto mantiene un borrador y una instantánea pública. Guardar el borrador permite continuar la edición y abrir una vista previa autenticada con no-store y noindex. Publicar desde el editor guarda los valores actuales, exige confirmación y los aplica a las fichas y páginas vinculadas. La caché pública se limpia al publicar. Archivar retira la versión pública y conserva el borrador para editar o volver a publicar. Las selecciones y el diseño de las secciones siguen el flujo de borrador, bloques globales y publicación de páginas.

Los bloques conservan UUID de productos y categorías al exportar e importar plantillas. Si una referencia no existe en el destino, el editor muestra que está ausente y permite elegir otra. La sección pública omite los productos ausentes. Al desactivar la app, el bloque se omite y el editor informa de la fuente inactiva.

La vista previa aislada usada para las comprobaciones está en http://127.0.0.1:18764/muestra-catalogo-dos. Contiene una ficha simple con precio cero y otra con dos tamaños, dos colores y tres combinaciones. Las imágenes de demostración proceden de los medios de automóvil disponibles en el proyecto. Esta instancia usa eolo_web_test_catalog_1205 y almacenamiento temporal independiente.

Se verificaron las rutas HTTP de borrador, publicación, consulta privada, duplicación, categorías, precios, reordenación y retirada de imágenes, archivo, CSRF y rechazo del rol VIEWER. Se comprobó la actualización del mismo producto en dos páginas, el aislamiento de cambios de diseño hasta publicar la página y la desactivación y reactivación.

Las pruebas automatizadas del catálogo, el constructor y las plantillas relacionadas pasaron con 125 pruebas y 437 aserciones. En Chrome headless se revisaron 320, 390, 768, 1024 y 1440 px, variantes, miniaturas por teclado, biblioteca de medios, controles de fuente y orden y ausencia de recursos del catálogo en páginas que no lo usan.

Para repetir las pruebas PHP, usa una base local de pruebas preparada y ejecuta el comando siguiente desde la raíz del proyecto.

```sh
DB_NAME=eolo_web_test_catalog_1205 vendor/bin/phpunit --filter 'ProductCatalogTest|CatalogSectionTest|PageBuilderFlowTest|SectionSchemaEditTest|SectionPresenterTest|TemplateRenderTest|TemplateValidatorTest' --do-not-cache-result
```

La presentación base del catálogo se administra en Identidad visual → Catálogo. Permite ajustar columnas, proporción y ajuste de imágenes, separación, densidad y esquinas. Los colores, los botones y las tipografías se toman de la identidad global. La opción Usar el diseño de Identidad visual del editor de secciones permite heredar la base y recibir sus cambios posteriores. Cada bloque también puede usar ajustes propios.

El panel del catálogo tiene vistas de Productos, Categorías y Ajustes. Las categorías se pueden crear desde su vista o desde una ficha, y renombrar conservando su referencia. Al seleccionar un nombre que ya existe, el formulario utiliza la categoría disponible. En móvil, los filtros adicionales del catálogo se despliegan con teclado o toque.
