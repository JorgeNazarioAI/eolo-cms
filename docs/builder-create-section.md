# Cómo añadir una sección al constructor

Ejemplo ficticio para desarrolladores. Un bloque «Aviso de servicio» podría ofrecer un encabezado y un texto breve sin recursos propios.

1. Define la semántica de sus campos, identifica cuáles son obligatorios y decide qué representa un valor ausente. Usa nombres estables y evita copiar aliases que no correspondan al contenido.
2. Añade la entrada canónica con nombre, categoría, icono y descripción en `SectionSchema::CATALOG`. Una variante histórica, si existe, debe apuntar al identificador canónico mediante `ALIASES`.
3. Añade sus reglas de escritura a `SectionSchema`; aplica los sanitizadores existentes. Para adoptar un contrato versionado, usa el patrón de Hero y Dos columnas. Mantén en el presentador la protección de lectura de registros históricos.
4. Crea `app/Views/admin/pages/sections/aviso_servicio_form.twig` con etiquetas, tipos de control y nombres `content[campo]` o `settings[campo]`. Usa los componentes de formulario y biblioteca de medios existentes.
5. Prepara los datos en los presentadores cuando el bloque los necesite. Crea `app/Views/sections/aviso_servicio.twig` con HTML semántico, variables de marca y salida escapada. No deduzcas nombres de plantilla a partir de valores del cliente.
6. Declara los recursos propios en el registro. Haz la inicialización por instancia y deja los recursos comunes fuera del cuerpo repetido de la sección. Galería muestra cómo se carga una sola vez por página.
7. Prueba formulario, validación, valores límite, vista previa y resultado publicado. Incluye el caso de varias instancias, salida en tema claro y oscuro y reversión desde una revisión.
8. Comprueba que las páginas anteriores siguen funcionando. Si agregas una adaptación histórica, prueba también que aplicarla dos veces produzca el mismo resultado.

El ejemplo describe el procedimiento. El tipo «Aviso de servicio» queda reservado para una futura etapa de nuevas secciones.
