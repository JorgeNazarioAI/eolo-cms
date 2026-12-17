# Catálogo firmado de Apps

Este catálogo implementa una ruta local de ensayo para paquetes previamente
revisados. No descarga paquetes desde Internet ni sustituye la revisión del
código. Una App contiene PHP que corre dentro del proceso del CMS y hereda sus
permisos. La firma verifica procedencia e integridad según las claves
configuradas, no la seguridad del comportamiento.

## Confianza y archivos

- Configure `CMS_APP_CATALOG_PUBLIC_KEY` con la clave pública Ed25519 del
  catálogo. Es independiente de la clave pública de actualización del CMS.
- Guarde el sobre firmado en `storage/app-catalog/catalog.json` y cada ZIP en
  `storage/app-catalog/packages/<sha256>.zip`. Ambos directorios deben quedar
  fuera del acceso público en producción.
- El sobre contiene `payload`, codificado en Base64, y `signature`, también
  Base64. La firma Ed25519 cubre los bytes exactos del payload JSON.
- El payload declara `schema: 1`, `catalog_version` entero y `releases`. Cada
  release incluye `slug`, `version`, `name`, `publisher`, `publisher_key`,
  `sha256`, `package_signature`, `status`, `requires` y `entry`.
- La clave pública `publisher_key` firma el texto
  `eolo-app-package-v1\n<sha256-hex>`. El `sha256` cubre los bytes exactos del
  ZIP. El contenido interno incluye `app.json` y `eolo-app-package.json`, que
  enumera cada archivo con su SHA-256. El verificador exige que catálogo,
  manifiestos y paquete concuerden.

Los estados admitidos son `approved`, `revoked` y `withdrawn`. Solo una versión
aprobada se ofrece para instalación. Al detectar una revocación firmada, el CMS
desactiva la versión instalada en la siguiente carga del `AppManager`, conserva
el código y los datos, invalida caché y deja constancia en el log. Si el catálogo
no está disponible, Apps ya instaladas siguen su estado actual y se registra
una advertencia. Una versión revocada no puede volver a activarse.

## Límites del paquete

El verificador admite hasta 32 MiB comprimidos, 64 MiB extraídos, 16 MiB por
archivo y 1.000 archivos. Rechaza rutas absolutas o con recorrido, rutas
duplicadas, enlaces, archivos especiales, ratios de compresión superiores a
200:1 y requisitos de CMS, PHP, extensiones o Apps incompatibles. Extrae a
`storage/app-staging` después de verificar la firma y los hashes. No carga ni
ejecuta el código para comprobar compatibilidad.

## Construcción, firma y publicación al catálogo local

Ejemplo de construcción hacia un directorio fuera de la carpeta de la App:

```sh
php bin/app-package.php build apps/hello-world /private/tmp/hello-world.zip
```

La herramienta imprime el hash y requisitos. La firma debe hacerse en una
estación de revisión que tenga la clave privada del editor:

```sh
EOLO_APP_SIGNING_SECRET_KEY='<base64 en entorno protegido>' \
  php bin/app-package.php sign /private/tmp/hello-world.zip
```

El comando imprime `sha256`, `package_signature` y `publisher_key`. No incluya
claves privadas en el checkout, en el ZIP, en el CMS, en argumentos guardados
por el shell ni en registros. Para firmar el payload se usa, en otra estación
protegida, `EOLO_APP_CATALOG_SECRET_KEY`:

```sh
EOLO_APP_CATALOG_SECRET_KEY='<base64 en entorno protegido>' \
  php bin/app-package.php catalog-sign /private/tmp/catalog-payload.json \
  /private/tmp/catalog.json
```

Una persona revisora independiente debe comprobar el código, manifiestos,
migraciones y permisos antes de incorporar la versión como `approved` al
payload. La aprobación y la firma del catálogo deben quedar bajo control de la
organización. Copie el ZIP usando su SHA-256 como nombre y el sobre firmado a
los directorios de ensayo anteriores. La interfaz valida de nuevo el catálogo,
la firma, los requisitos y los bytes antes de ofrecer instalar o actualizar.
Este documento no configura llaves ni publica paquetes.

## Instalación, migraciones y recuperación

Las operaciones requieren sesión `SUPER_ADMIN`, método POST y CSRF. Solo se
puede instalar sobre slugs curados o sobre una instalación registrada. Para
actualizar, desactive primero la App. La operación guarda una copia del código
anterior. Si existen migraciones PHP, el administrador debe confirmar una copia
de base de datos antes de ejecutar el cambio. Las migraciones son código PHP y
pueden tener efectos no reversibles. Una copia DB restaura la base completa,
por lo que una restauración requiere otra confirmación explícita.

La actualización deja la App inactiva hasta que un administrador la revise y
active. Si falla una migración, el código previo se recupera automáticamente,
pero la base no se restaura automáticamente. La interfaz comunica el nombre de
la copia para que se decida la recuperación. En Historial se puede recuperar
código anterior. Si el punto incluye una copia DB, la recuperación reemplaza
la base completa. El sistema conserva también una copia del código que se está
reemplazando.

Desinstalar conserva tablas y preferencias por defecto. Solo se ejecuta el
callback de limpieza y se borra historial de migraciones tras marcar la opción
de eliminación de datos. Hacer una copia independiente sigue siendo
responsabilidad del administrador.

## Estado de validación

El ensayo local no certifica cPanel ni distribución comercial. Antes de usar el
flujo en hosting, valide allí protección de almacenamiento, permisos, respaldo,
restauración, claves, límites de PHP/ZIP y migraciones sobre una base descartable.
La prueba de cPanel permanece pendiente.
