# Eolo Web CMS para cPanel con PHP y MySQL

Eolo Web CMS es un gestor de contenidos para crear y administrar sitios en un hosting con cPanel. Desde el panel web puedes editar páginas por secciones, organizar menús y configurar la identidad visual del sitio. Está pensado para administradores de sitios, desarrolladores PHP y proveedores de hosting.

**[Descargar el instalador de Eolo Web CMS 2.2](https://github.com/jorgesoro/eolo-cms/releases/download/v2.2/eolo-cms-2.2-cpanel-firmado-trilingue.zip)** · [Notas de la versión](https://github.com/jorgesoro/eolo-cms/releases/tag/v2.2)

## Qué incluye

- Constructor de páginas por secciones y gestor de menús.
- Siete páginas de ejemplo con contenido y menús vinculados.
- Asistente para elegir el idioma, crear la cuenta administradora y configurar el nombre y los colores del sitio.
- Documentación de instalación en español, inglés y portugués.

## Cómo instalar Eolo Web CMS en cPanel

Necesitas un hosting con **Apache y `mod_rewrite`**, **PHP 8.3 o superior** y una **base MySQL vacía**. El asistente comprueba las extensiones y los permisos necesarios.

1. Descarga el instalador ZIP y comprueba su [huella SHA-256](https://github.com/jorgesoro/eolo-cms/releases/download/v2.2/eolo-cms-2.2-cpanel-firmado-trilingue.zip.sha256).
2. Extrae el ZIP en la carpeta pública de tu sitio desde el administrador de archivos de cPanel.
3. Crea el archivo vacío `config/install.enable` y abre `/eolo-setup/` dentro de la URL pública del sitio.
4. Completa el asistente y entra al panel en `/admin`.

Guías completas: [Español](LEEME-INSTALACION.md) · [English](INSTALLATION-GUIDE.md) · [Português](GUIA-DE-INSTALACAO.md).

## Preguntas frecuentes

**¿Funciona en hosting compartido?** Sí, si el plan ofrece cPanel y cumple los requisitos indicados en la guía.

**¿Qué archivo debo descargar?** En la versión 2.2, elige `eolo-cms-2.2-cpanel-firmado-trilingue.zip`. Los archivos «Source code» que genera GitHub corresponden al repositorio de distribución.

**¿Qué verifica la firma?** El asistente verifica la integridad de los archivos antes de instalar. El PHP de esta edición se distribuye sin cifrado.

**¿Qué licencia tiene?** La descarga es pública. El uso está sujeto a la licencia comercial de Eolo Hosting, incluida como `LICENSE` en el ZIP.
