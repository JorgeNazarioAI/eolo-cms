# Copias y recuperación de Eolo Web CMS

## Copias y verificación

En **Sistema → Copias de seguridad**, un superadministrador puede generar una copia de la base de datos, de los archivos o de ambos. La lista muestra la fecha, el contenido y los resultados de verificación y restauración. Conserva una copia adicional en otro almacenamiento. El ZIP puede contener datos privados y archivos de configuración. Protege su acceso y transmisión.

**Verificar** extrae el ZIP a un directorio temporal privado, comprueba la estructura y el manifiesto y calcula SHA-256. El resultado se guarda junto a la copia en `.verify.json` y el resultado de una restauración se guarda en `.restore.json`. La verificación estructural y una restauración son operaciones distintas. Contrasta SHA-256 con la huella guardada en un lugar de confianza cuando necesites verificar que el archivo es el mismo que se archivó.

## Ensayo en un entorno aislado

1. Prepara una segunda instalación con PHP 8.3 o superior, una carpeta separada y una base de datos vacía dedicada. Conserva una copia de la configuración de ese entorno y desactiva la entrega de correo y demás integraciones externas durante el ensayo.
2. Copia el ZIP a `storage/backups/` en el entorno aislado. Usa **Verificar**. Para el ensayo, elige una copia con base de datos y archivos.
3. Ejecuta **Restaurar**. La operación sustituye las tablas de la base de datos configurada y superpone los archivos contenidos en la copia. El CMS genera un punto `rollback_AUTO_` antes de aplicar una copia ordinaria. La configuración incluida en la copia puede reemplazar la del entorno. Antes de abrir el sitio restaurado, revisa que apunte a la base de datos aislada y que las integraciones sigan desactivadas.
4. Comprueba el acceso al panel, una página publicada, un borrador, una imagen y una respuesta de formulario conocida. Revisa la fecha de restauración en el panel. Si falla, conserva los resultados y el registro para diagnosticarlo antes de volver a intentar.

Durante esta actualización se verificó el ZIP y se restauraron una base MySQL y un archivo de prueba en destinos temporales separados. Se comprobó el registro restaurado, el archivo y el resultado persistente de la restauración.

En el hosting, verifica primero por HTTP que `storage/backups/` y los archivos de configuración devuelven 403 o 404. Aplica reglas equivalentes en el servidor si Apache no utiliza `.htaccess`.

## Actualización y correo

Ejecuta por CLI con el PHP del hosting las migraciones idempotentes `database/migrate_security_phase3.php`, `database/migrate_editor_reliability.php` y `database/migrate_form_delivery_retries.php`. La de correo requiere que exista `custom_form_submissions`. Si una instalación antigua carece del esquema de formularios, ejecuta antes `database/migrate_custom_forms.php`.

Programa `database/cron_form_delivery.php` cada cinco minutos con el planificador de cPanel. Se admiten cinco intentos por respuesta y se registra cada destinatario confirmado. El estado de la respuesta se conserva por separado.

Si un envío permanece **En curso**, consulta los registros del proveedor antes de volver a enviarlo. La interrupción pudo ocurrir después de que el servidor SMTP aceptara el mensaje. Ese estado requiere revisión manual para evitar una entrega duplicada.

## Auditoría

La auditoría aplica la retención configurada por un superadministrador. Quien tiene control directo sobre MySQL puede modificar esa tabla. Para conservar registros inmutables, exporta periódicamente a almacenamiento externo con retención de solo escritura y conserva allí la huella y la fecha de exportación.
