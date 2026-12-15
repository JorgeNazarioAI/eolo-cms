# Eolo Web CMS para cPanel con PHP y MySQL

Eolo Web CMS es un gestor de contenidos para crear y administrar sitios en un hosting con cPanel. Desde el panel web puedes editar páginas por secciones, organizar menús y configurar la identidad visual del sitio. Está pensado para administradores de sitios, desarrolladores PHP y proveedores de hosting.

**[Descargar el instalador de Eolo Web CMS 2.6](https://github.com/JorgeNazarioAI/eolo-cms/releases/download/v2.6/eolo-cms-2.6.zip)** · [Notas de la versión](https://github.com/JorgeNazarioAI/eolo-cms/releases/tag/v2.6)

## Qué incluye

- Constructor de páginas por secciones y gestor de menús.
- Siete páginas de ejemplo con menús vinculados y fotos del Nissan 350Z en la portada y la galería.
- Asistente para elegir el idioma, crear la cuenta administradora y configurar el nombre y los colores del sitio.
- Documentación de instalación en español, inglés y portugués.

## Cómo instalar Eolo Web CMS en cPanel

Necesitas un hosting con **Apache y `mod_rewrite`**, **PHP 8.3 o superior** y una **base MySQL vacía**. El asistente comprueba las extensiones y los permisos necesarios.

1. Descarga el instalador ZIP y comprueba su [huella SHA-256](https://github.com/JorgeNazarioAI/eolo-cms/releases/download/v2.6/eolo-cms-2.6.zip.sha256).
2. Extrae el ZIP en la carpeta pública de tu sitio desde el administrador de archivos de cPanel.
3. Crea el archivo vacío `config/install.enable` y abre `/eolo-setup/` dentro de la URL pública del sitio.
4. Completa el asistente y entra al panel en `/admin`.

Guías completas: [Español](LEEME-INSTALACION.md) · [English](INSTALLATION-GUIDE.md) · [Português](GUIA-DE-INSTALACAO.md).

¿Prefieres Docker? El repositorio incluye `Dockerfile` y `docker-compose.yml`; consulta [docs/DOCKER.md](docs/DOCKER.md).

## Preguntas frecuentes

**¿Funciona en hosting compartido?** Sí, si el plan ofrece cPanel y cumple los requisitos indicados en la guía.

**¿Qué archivo debo descargar?** En la versión 2.6, elige `eolo-cms-2.6.zip`. Los archivos «Source code» que genera GitHub corresponden al repositorio de distribución.

**¿Qué verifica la firma?** El asistente verifica la integridad de los archivos antes de instalar. El PHP de esta edición se distribuye sin cifrado.

**¿Qué licencia tiene?** La descarga es pública. El uso está sujeto a la licencia comercial de Eolo Hosting, incluida como `LICENSE` en el ZIP.


---

## English — Eolo Web CMS 2.6 for cPanel

Eolo Web CMS is a PHP and MySQL content management system for creating and managing websites on cPanel hosting. Use the web dashboard to edit pages by section, manage menus, and customize your site branding. It is designed for site administrators, PHP developers, and hosting providers.

**[Download Eolo Web CMS 2.6](https://github.com/JorgeNazarioAI/eolo-cms/releases/download/v2.6/eolo-cms-2.6.zip)** · [Release notes](https://github.com/JorgeNazarioAI/eolo-cms/releases/tag/v2.6)

### What’s included

- A section-based page builder and menu manager.
- Seven sample pages with linked menus and Nissan 350Z photos on the homepage and gallery.
- A setup wizard for choosing a language, creating the administrator account, and setting the site name and colors.
- Installation guides in Spanish, English, and Portuguese.

### How to install on cPanel

You need Apache with `mod_rewrite`, PHP 8.3 or later, and an empty MySQL database. The wizard checks the required extensions and permissions.

1. Download the ZIP and verify its [SHA-256 checksum](https://github.com/JorgeNazarioAI/eolo-cms/releases/download/v2.6/eolo-cms-2.6.zip.sha256).
2. Extract it into your site’s public folder using cPanel File Manager.
3. Create an empty `config/install.enable` file and open `/eolo-setup/` at your site’s public URL.
4. Complete the wizard and open the dashboard at `/admin`.

**Installation guides:** [Español](LEEME-INSTALACION.md) · [English](INSTALLATION-GUIDE.md) · [Português](GUIA-DE-INSTALACAO.md).

Prefer Docker? The repository ships a `Dockerfile` and `docker-compose.yml`; see [docs/DOCKER.en.md](docs/DOCKER.en.md).

### Frequently asked questions

**Can I use shared hosting?** Yes, if your cPanel plan meets the requirements in the guide.

**Which file should I download?** Choose the signed installer ZIP under Assets. GitHub’s automatic “Source code” archives contain the distribution repository.

**What does the signature verify?** The wizard checks the package files before installation. This edition ships PHP without encryption.

**What license applies?** The download is public. Use is subject to Eolo Hosting’s commercial license, included as `LICENSE` in the ZIP.
