# Eolo Leads CRM

Eolo Leads registra prospectos por captura de formularios, CSV o entrada manual. La App muestra vistas Kanban, tabla y métricas, y permite guardar notas, campos personalizados y valores en la moneda elegida.

## Capacidades

| Capacidad | Implementación |
| --- | --- |
| Administración | Kanban, tablero, tabla, campos, configuración, importación y exportación en las 16 rutas de la App. |
| Eventos | Escucha `form.submitted` y toma los valores validados para reconocer nombre, correo y teléfono. La captura omite envíos marcados como spam. |
| Persistencia | Las migraciones de la App crean los registros de prospectos, notas y campos personalizados. |

Las acciones administrativas aplican `CLIENT_ADMIN` y la jerarquía del núcleo. Las mutaciones declaran POST y pasan el control CSRF de `BaseAdminController`. El tablero reordena prospectos con el controlador de listas compartido y restaura la posición anterior si falla el guardado.

En Kanban, enfoca el control de reordenamiento del prospecto. **Alt + Flecha arriba o abajo** cambia su posición dentro de la columna. **Alt + Flecha izquierda o derecha** lo mueve a otra columna. El panel anuncia la posición resultante. Las pruebas de helpers usan un envío ficticio y formatean importes en soles.
