# Medición y consentimiento

La pantalla **Admin → Apps → Medición** configura GA4 y Meta Pixel. Eolo Consent decide cuándo puede cargarse cada proveedor. No se solicitan claves privadas. GA4 pertenece a analítica y Meta Pixel a marketing.

## Migración reversible desde SEO

SEO conserva `ga4_id` y `pixel_id` como valores históricos. El origen `SEO heredado` sigue activo hasta que un SUPER_ADMIN elija `Medición en Apps`. Al guardar este último, los IDs copiados se guardan en los ajustes JSON de Eolo Consent. Los campos SEO originales no se borran. Volver a elegir el origen heredado revierte la selección. Las escrituras llevan versión optimista para evitar sobrescribir una edición concurrente. Cambiar ajustes purga las cachés de página activas.

Si un fragmento manual contiene el mismo ID que una etiqueta estructurada, el CMS no añade una segunda etiqueta incorporada. El panel avisa de identificadores presentes en los fragmentos. Si detecta otro ID del mismo proveedor, bloquea la activación central hasta retirar el fragmento o resolver el origen. GTM puede administrar etiquetas no visibles para el CMS. Al detectar un contenedor, el administrador confirma que asignó cada etiqueta y evento a un único responsable.

## Consentimiento

En la primera visita se cargan cero integraciones. Aceptar o guardar preferencias inicia solo las categorías elegidas. Rechazar conserva ambas desactivadas. El botón persistente **Configurar cookies** permite revisar o retirar la elección. La retirada actualiza `localStorage`, emite `gtag('consent','update', …)` y `fbq('consent','revoke')` cuando los proveedores están presentes. En una aceptación posterior envía el estado concedido.

La retirada no puede retirar solicitudes ya enviadas, borrar cookies de terceros desde otro dominio ni gobernar etiquetas ejecutadas internamente por GTM. Los fragmentos manuales no admiten revocación genérica. El aviso del panel comunica estas limitaciones.

El renderizador solo inserta los fragmentos tras el consentimiento. La política CSP continúa restringiendo los dominios de GA4 y Meta. Los hooks omiten rutas de administración y vistas previas.

## Simulación

`tests/Support/browser/consent-simulator.mjs` usa fragmentos locales ficticios y captura eventos en memoria. No llama a GA4, Meta ni GTM. Ejecuta con Chrome mediante `EOLO_CHROME_BIN` y PHPUnit. La prueba cubre elección vacía, rechazo, analítica sola, marketing solo, retirada, persistencia y no duplicación en una página.

La simulación demuestra decisiones del código y del navegador. La inspección de contenedores GTM externos, herramientas de terceros y despliegue compartido queda fuera de su alcance.
