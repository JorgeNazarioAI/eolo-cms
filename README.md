# Eolo Web CMS para cPanel con PHP y MySQL

Eolo Web CMS es un gestor de contenidos para crear y administrar sitios en un hosting con cPanel. Desde el panel web puedes editar páginas por secciones, organizar menús y configurar la identidad visual del sitio. Está pensado para administradores de sitios, desarrolladores PHP y proveedores de hosting.

**[Última versión · Latest release · Versão mais recente](https://github.com/JorgeNazarioAI/eolo-cms/releases/latest)**

<!-- latest-download-badges:start -->
[![Descargas del instalador](https://img.shields.io/github/downloads/JorgeNazarioAI/eolo-cms/v3.0.1/eolo-cms-3.0.1.zip?displayAssetName=false&label=Descargas%20del%20instalador)](https://github.com/JorgeNazarioAI/eolo-cms/releases/latest)
[![Descargas de la actualización](https://img.shields.io/github/downloads/JorgeNazarioAI/eolo-cms/v3.0.1/eolo-update-3.0.1.zip?displayAssetName=false&label=Descargas%20de%20la%20actualizaci%C3%B3n)](https://github.com/JorgeNazarioAI/eolo-cms/releases/latest)
[![Descargas históricas de instaladores](https://img.shields.io/badge/Descargas%20hist%C3%B3ricas%20de%20instaladores-33-blue)](https://github.com/JorgeNazarioAI/eolo-cms/releases)

| Versión | Descargas del instalador | Descargas de la actualización | Total por versión |
| --- | ---: | ---: | ---: |
| [v3.0.1](https://github.com/JorgeNazarioAI/eolo-cms/releases/tag/v3.0.1) | 0 | 0 | 0 |
| [v3.0.0](https://github.com/JorgeNazarioAI/eolo-cms/releases/tag/v3.0.0) | 4 | — | 4 |
| [v2.6](https://github.com/JorgeNazarioAI/eolo-cms/releases/tag/v2.6) | 5 | — | 5 |
| [v2.5](https://github.com/JorgeNazarioAI/eolo-cms/releases/tag/v2.5) | 4 | — | 4 |
| [v2.2](https://github.com/JorgeNazarioAI/eolo-cms/releases/tag/v2.2) | 20 | — | 20 |
| **Total histórico** | **33** | **0** | **33** |

— indica que la versión no tiene un ZIP de actualización adjunto.
<!-- latest-download-badges:end -->

## Qué incluye

- Constructor de páginas por secciones y gestor de menús.
- Siete páginas de ejemplo con menús vinculados y fotos del Nissan 350Z en la portada y la galería.
- Asistente para elegir el idioma, crear la cuenta administradora y configurar el nombre y los colores del sitio.
- Documentación de instalación en español, inglés y portugués.

## Cómo instalar Eolo Web CMS en cPanel

Necesitas un hosting con **Apache y `mod_rewrite`**, **PHP 8.3 o superior** y una **base MySQL vacía**. El asistente comprueba las extensiones y los permisos necesarios.

1. En el enlace de arriba, descarga el instalador completo y comprueba el SHA-256 adjunto en la misma Release.
2. Extrae el ZIP en la carpeta pública de tu sitio desde el administrador de archivos de cPanel.
3. Crea el archivo vacío `config/install.enable` y abre `/eolo-setup/` dentro de la URL pública del sitio.
4. Completa el asistente y entra al panel en `/admin`.

Guías completas: [Español](LEEME-INSTALACION.md) · [English](INSTALLATION-GUIDE.md) · [Português](GUIA-DE-INSTALACAO.md).

¿Prefieres Docker? El repositorio incluye `Dockerfile` y `docker-compose.yml`; consulta [docs/DOCKER.md](docs/DOCKER.md).

## Preguntas frecuentes

**¿Funciona en hosting compartido?** Sí, si el plan ofrece cPanel y cumple los requisitos indicados en la guía.

**¿Qué archivo debo descargar?** Para un sitio nuevo, elige el instalador completo. Para un CMS existente, elige el ZIP de actualización firmado y comprueba en las notas qué versión de origen admite. Los archivos «Source code» son los que genera GitHub.

**¿Qué verifica la firma?** El asistente verifica la integridad de los archivos antes de instalar. El PHP de esta edición se distribuye sin cifrado.

**¿Qué licencia tiene?** La descarga es pública. El uso está sujeto a la licencia comercial de Eolo Hosting, incluida como `LICENSE` en el ZIP.


---

## English — Eolo Web CMS for cPanel

Eolo Web CMS is a PHP and MySQL content management system for creating and managing websites on cPanel hosting. Use the web dashboard to edit pages by section, manage menus, and customize your site branding. It is designed for site administrators, PHP developers, and hosting providers.

Use the release link at the top of this page for both fresh installations and updates.

### What’s included

- A section-based page builder and menu manager.
- Seven sample pages with linked menus and Nissan 350Z photos on the homepage and gallery.
- A setup wizard for choosing a language, creating the administrator account, and setting the site name and colors.
- Installation guides in Spanish, English, and Portuguese.

### How to install on cPanel

You need Apache with `mod_rewrite`, PHP 8.3 or later, and an empty MySQL database. The wizard checks the required extensions and permissions.

1. From the release linked above, download the full installer and verify the accompanying SHA-256.
2. Extract it into your site’s public folder using cPanel File Manager.
3. Create an empty `config/install.enable` file and open `/eolo-setup/` at your site’s public URL.
4. Complete the wizard and open the dashboard at `/admin`.

**Installation guides:** [Español](LEEME-INSTALACION.md) · [English](INSTALLATION-GUIDE.md) · [Português](GUIA-DE-INSTALACAO.md).

Prefer Docker? The repository ships a `Dockerfile` and `docker-compose.yml`; see [docs/DOCKER.en.md](docs/DOCKER.en.md).

### Frequently asked questions

**Can I use shared hosting?** Yes, if your cPanel plan meets the requirements in the guide.

**Which file should I download?** For a new site, choose the full installer. For an existing CMS, choose the signed update ZIP and check the supported starting version in the release notes. GitHub generates the “Source code” archives automatically.

**What does the signature verify?** The wizard checks the package files before installation. This edition ships PHP without encryption.

**What license applies?** The download is public. Use is subject to Eolo Hosting’s commercial license, included as `LICENSE` in the ZIP.

---

## Português — Eolo Web CMS para cPanel

O Eolo Web CMS permite montar páginas por seções, organizar menus e configurar a identidade visual do site pelo painel.

Use o link no topo desta página para acessar a versão mais recente. Para um site novo, baixe o instalador completo e confira o SHA-256 na mesma publicação. Para atualizar um CMS existente, baixe o ZIP de atualização assinado e confirme nas notas qual versão de origem é compatível.

Para instalar, use Apache com `mod_rewrite`, PHP 8.3 ou posterior e um banco MySQL vazio. Extraia o instalador na pasta pública, crie o arquivo vazio `config/install.enable` e abra `/eolo-setup/` para iniciar o assistente.

Consulte o [guia de instalação em português](GUIA-DE-INSTALACAO.md). O uso está sujeito à licença comercial da Eolo Hosting, incluída como `LICENSE` no ZIP.
