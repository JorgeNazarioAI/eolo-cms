# Eolo CMS 2.6 installation guide

[Español](LEEME-INSTALACION.md) · [English](INSTALLATION-GUIDE.md) · [Português](GUIA-DE-INSTALACAO.md)

Install Eolo CMS on shared hosting with cPanel, Apache, and Linux. Allow about 10 minutes.

## 1. Hosting requirements

- PHP **8.3 or later**
- A **MySQL or MariaDB** database
- Required PHP extensions include `pdo_mysql`, `mbstring`, `openssl`, `json`, `fileinfo`, `sodium`, and `zip`.
- The `gd` extension is recommended for image processing.
- Apache's `mod_rewrite` module must be enabled.

The installer checks PHP, its extensions, and file permissions in step 2. Encoded packages also require ionCube Loader for the PHP version used by the site.

## 2. Create a database in cPanel

1. Open **cPanel → MySQL Databases**.
2. Create a new, empty database, for example `myuser_eolocms`.
3. Create a MySQL user and password.
4. Add the user to the database and grant **ALL PRIVILEGES** for that database.
5. Keep the database host (usually `localhost`), database name, username, and password handy for the installer.

## 3. Upload the files

1. In **cPanel → File Manager**, open `public_html` for the main domain or the folder assigned to your subdomain or site.
2. Upload the **Eolo CMS 2.6** ZIP. This package is for a fresh installation in an empty database.
3. Select the archive and click **Extract**. Confirm that `index.php` and `eolo-setup/` are directly inside your site's folder. The included `.htaccess` supports installation in the site root or a subfolder.
4. Remove the uploaded ZIP from the public folder after extraction.

## 4. Enable and run the installer

1. In **File Manager**, make sure `config/` and `eolo-setup/` have permissions set to **755**.
2. Create an empty file called `install.enable` in `config/`.
3. Open `https://your-domain.com/eolo-setup/`. If the site is in a subfolder, include it in the URL.
4. If you see a 404, confirm that `config/install.enable` exists and the URL points to the folder where you extracted the package.
5. Complete the seven steps.

   1. **Language** — choose Español, English, or Português.
   2. **Requirements** — fix any required checks that fail. The installer can also test whether PHP sessions work on your hosting.
   3. **Database** — enter the connection details from section 2.
   4. **Settings** — set the site URL, language, site name, and three brand colors. The preview updates as you make changes, and the CMS generates the rest of the palette.
   5. **Administrator** — enter the name, email address, and password for your super administrator.
   6. **Confirm** — review your settings and accept the terms of use to install.
   7. **Finish** — open the public site or the `/admin` panel.

The panel includes seven sample pages with content sections and linked menu items. The home page and gallery show Nissan 350Z photos you can replace in the page builder.

## 5. After installation

The installer creates `eolo-setup/install.lock` and removes `config/install.enable` when installation finishes. After that, `/eolo-setup/` returns 404 and can stay in place.

Apache blocks direct access to installer support files, including `eolo-setup/installer.sql`, `eolo-setup/builder-schema.sql`, and `eolo-setup/checks.php`.

Open your administration panel at `https://your-domain.com/admin`, including the site subfolder if applicable.

## 6. Installing with Docker (alternative)

If you prefer Docker over cPanel:

1. Copy `.env.example` to `.env` and set your passwords and port.
2. Prepare the persistent folders:
   ```bash
   mkdir -p keys uploads/thumbs storage/{cache,logs,backups,templates}
   sudo chown -R 33:33 config uploads storage keys
   ```
3. Start the containers:
   ```bash
   docker compose up -d --build
   ```
4. Create `config/install.enable` (`touch config/install.enable`) and open `http://localhost:8080/eolo-setup/`; use host `db` with the `.env` credentials. The file is removed automatically at the end.
5. Make sure `config/config.php` has the right `URLROOT`.

Full guide (healthchecks, optional ffmpeg for video, HTTPS via proxy and backups): [`docs/DOCKER.en.md`](docs/DOCKER.en.md).

## Troubleshooting

| Issue | What to check |
|---|---|
| Connection error in step 3 | Verify the MySQL settings and confirm the user has privileges on the selected database. |
| The database already contains tables | Use a new, empty database. If a previous attempt created tables, check the PHP error log before retrying with an empty database. |
| Too many connection attempts | The installer allows up to five attempts per IP address in five minutes. Wait a few minutes and try again. |
| Session test fails | Ask your hosting provider to check whether PHP can write to `session.save_path`. |
| Blank page after installation | Temporarily set `APP_DEBUG` to `true` in `config/config.php` to diagnose the error. Set it back to `false` when finished. |
| Styles or URLs are broken | Check that the site URL from step 4 matches the public URL, including any subfolder. |
| `/eolo-setup/` returns 404 | Check for `config/install.enable`. If the site is already configured or `eolo-setup/install.lock` exists, the installer is closed. |
| Installer signature check fails | Check the published SHA-256 checksum for the ZIP and extract the original package again. |
| PHP extensions are missing | Use **Select PHP Version → Extensions** in cPanel or contact your hosting provider. |
| HTTP 500 when uploading a video | Verify that `PHP_CLI_PATH` in `config/config.php` points to your hosting provider's PHP binary. Run `which php` over SSH or ask hosting support for the path. |

## Technical notes

- The package includes the production dependencies in `vendor/`. You can install it directly on the host without running Composer.
- The installer creates `config/config.php` with your database credentials.
- Keep `config/` and `eolo-setup/` at **755**. The hosting account needs write access to `storage/` and `uploads/`, typically with **755** or **775** permissions. After installation, you can set `config/config.php` to **600** if your host supports it.
