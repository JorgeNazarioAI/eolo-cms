# Eolo Web CMS 3.0.1 para cPanel

<img src="docs/brand/eolo-icon.png" alt="Logotipo de Eolo Web CMS" width="56" height="56">

Eolo Web CMS es un gestor de contenidos PHP y MySQL para crear sitios web en hosting cPanel. Incluye un constructor de páginas por secciones, gestión de menús, blog e identidad visual.

**[Descargar instalador 3.0.1](https://github.com/JorgeNazarioAI/eolo-cms/releases/download/v3.0.1/eolo-cms-3.0.1.zip)** · [SHA-256](https://github.com/JorgeNazarioAI/eolo-cms/releases/download/v3.0.1/eolo-cms-3.0.1.zip.sha256) · [Notas de versión](https://github.com/JorgeNazarioAI/eolo-cms/releases/tag/v3.0.1)

[Actualización incremental 3.0.1](https://github.com/JorgeNazarioAI/eolo-cms/releases/download/v3.0.1/eolo-update-3.0.1.zip) · [SHA-256](https://github.com/JorgeNazarioAI/eolo-cms/releases/download/v3.0.1/eolo-update-3.0.1.zip.sha256) · [Ed25519](https://github.com/JorgeNazarioAI/eolo-cms/releases/download/v3.0.1/eolo-update-3.0.1.zip.sig)

## Requisitos

- Apache con `mod_rewrite` y PHP 8.3 o superior.
- MySQL con una base de datos nueva y un usuario con permisos sobre ella.
- Extensiones PHP `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `sodium` y `zip`. GD es recomendable.

## Instalación en cPanel

1. Descarga el ZIP y verifica su SHA-256.
2. Crea una base de datos vacía y asigna un usuario desde cPanel.
3. Extrae el ZIP en la carpeta pública del dominio o subdirectorio.
4. Crea el archivo vacío `config/install.enable`.
5. Abre `https://tu-dominio.com/eolo-setup/` y completa el asistente. Elige idioma, crea tu administrador y configura la identidad visual.
6. Accede al panel en `/admin` dentro de la URL del sitio.

## Contenido y documentación

La distribución incluye el diseño de ejemplo Nissan 350Z. El asistente crea la cuenta administradora con los datos elegidos durante la instalación.

- [Guía en español](docs/instalacion-3.0/LEEME-INSTALACION.md)
- [English guide](docs/instalacion-3.0/INSTALLATION-GUIDE.md)
- [Guia em português](docs/instalacion-3.0/GUIA-DE-INSTALACAO.md)

Los dos paquetes de la publicación 3.0.1 incluyen Twig 3.32.1. Usa el instalador para un sitio nuevo y consulta la [guía de actualización](https://github.com/JorgeNazarioAI/eolo-cms/releases/download/v3.0.1/ACTUALIZAR-EN-CPANEL.md) para una instalación existente. Los archivos «Source code» corresponden a la etiqueta de GitHub.

La descarga es pública. Consulta `LICENSE` para las condiciones de uso.

---

## English — Eolo Web CMS 3.0.1 for cPanel

Eolo Web CMS is a PHP and MySQL content management system for cPanel hosting. It includes a section-based page builder, menus, a blog and site branding.

**[Download the 3.0 installer](https://github.com/JorgeNazarioAI/eolo-cms/releases/download/v3.0.1/eolo-cms-3.0.1.zip)** · [SHA-256](https://github.com/JorgeNazarioAI/eolo-cms/releases/download/v3.0.1/eolo-cms-3.0.1.zip.sha256)

[3.0.1 incremental update](https://github.com/JorgeNazarioAI/eolo-cms/releases/download/v3.0.1/eolo-update-3.0.1.zip) · [SHA-256](https://github.com/JorgeNazarioAI/eolo-cms/releases/download/v3.0.1/eolo-update-3.0.1.zip.sha256) · [Ed25519](https://github.com/JorgeNazarioAI/eolo-cms/releases/download/v3.0.1/eolo-update-3.0.1.zip.sig)

Use Apache with mod_rewrite, PHP 8.3 or later, the required PHP extensions and an empty MySQL database. Extract the ZIP into your site's public directory, create an empty `config/install.enable` file and open `/eolo-setup/` under your site URL. Follow the wizard to create your administrator and configure branding. Open `/admin` when finished.

[Full English guide](docs/instalacion-3.0/INSTALLATION-GUIDE.md). Usage terms are in `LICENSE`.

---

## Português — Eolo Web CMS 3.0.1 para cPanel

CMS em PHP e MySQL para criar sites em hospedagem cPanel. Inclui construtor de páginas por seções, menus, blog e identidade visual.

**[Baixar o instalador 3.0.1](https://github.com/JorgeNazarioAI/eolo-cms/releases/download/v3.0.1/eolo-cms-3.0.1.zip)** · [SHA-256](https://github.com/JorgeNazarioAI/eolo-cms/releases/download/v3.0.1/eolo-cms-3.0.1.zip.sha256)

[Atualização incremental 3.0.1](https://github.com/JorgeNazarioAI/eolo-cms/releases/download/v3.0.1/eolo-update-3.0.1.zip) · [SHA-256](https://github.com/JorgeNazarioAI/eolo-cms/releases/download/v3.0.1/eolo-update-3.0.1.zip.sha256) · [Ed25519](https://github.com/JorgeNazarioAI/eolo-cms/releases/download/v3.0.1/eolo-update-3.0.1.zip.sig)

Use Apache com mod_rewrite, PHP 8.3 ou superior, as extensões necessárias e um banco MySQL vazio. Extraia o ZIP na pasta pública do site, crie `config/install.enable` vazio e abra `/eolo-setup/` na URL do site. Crie o administrador e configure a identidade visual no assistente. Depois acesse `/admin`.

[Guia completo em português](docs/instalacion-3.0/GUIA-DE-INSTALACAO.md). Consulte `LICENSE` para as condições de uso.
