# Deploying AppointTo

AppointTo is plain PHP (7.4+, 8.x recommended, with the `mysqli` extension) and MySQL 5.7+ / MariaDB 10.3+. It runs on:

- **Nginx + PHP-FPM**
- **Apache + PHP-FPM** (`mod_proxy_fcgi`)
- **Apache + mod_php**
- **Shared hosting** (Apache), even when you can't change the document root

The one rule that matters: **the web server's document root is the project's `public/` folder.** Everything else (`app/`, `bin/`, `.env`, the SQL files) then can't be requested from a browser.

| File | What it is |
| --- | --- |
| `nginx/appointto.conf` | Nginx server block (PHP-FPM) |
| `apache/appointto.conf` | Apache virtual host (PHP-FPM or mod_php) |
| `php-fpm/appointto.conf` | A dedicated PHP-FPM pool (optional) |
| `php/appointto.ini` | PHP settings (timezone, sessions, error display). Docker uses it too. |

## Steps (Ubuntu/Debian example)

1. **Install** PHP 8.3 with `php8.3-fpm php8.3-mysql` (or `libapache2-mod-php8.3` for mod_php), MariaDB/MySQL, and Nginx or Apache.

2. **Copy the project** to the server, for example `/var/www/appointto`, so the web root is `/var/www/appointto/public`. The web server user only needs read access:
   ```bash
   sudo chown -R root:www-data /var/www/appointto && sudo chmod -R u=rwX,g=rX,o= /var/www/appointto
   ```

3. **Create the database** and a user for the app:
   ```sql
   CREATE DATABASE appointto CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   CREATE USER 'appointto'@'localhost' IDENTIFIED BY 'a-strong-password';
   GRANT ALL PRIVILEGES ON appointto.* TO 'appointto'@'localhost';
   ```

4. **Configure the app**: copy the `env` template and set the database details.
   ```bash
   cd /var/www/appointto && cp .env.example .env && nano .env      # DB_HOST, DB_NAME, DB_USER, DB_PASSWORD
   sudo chown root:www-data .env && sudo chmod 640 .env
   ```
   Instead of `.env`, you can set the same variables as real environment variables, for example `env[DB_PASSWORD]` in the PHP-FPM pool. Real environment variables take priority over `.env`.

5. **Create the tables**. This applies `app/Database/Migrations/` and doesn't add demo accounts:
   ```bash
   php bin/migrate.php up
   ```
   Run it again after every update. Run `php bin/seed.php init` to seed specialties and the initial admin, doctor and patient accounts.

6. **PHP settings**: `sudo cp deploy/php/appointto.ini /etc/php/8.3/fpm/conf.d/99-appointto.ini`. For mod_php, copy it to `/etc/php/8.3/apache2/conf.d/` instead.

7. **Web server**: use one of the following.
   - **Nginx**: copy `deploy/php-fpm/appointto.conf` to `/etc/php/8.3/fpm/pool.d/` and reload php8.3-fpm. Copy `deploy/nginx/appointto.conf` to `/etc/nginx/sites-available/`, link it into `sites-enabled/`, set `server_name`, then run `sudo nginx -t && sudo systemctl reload nginx`.
   - **Apache + PHP-FPM**: set up the pool as above, run `sudo a2enmod proxy_fcgi setenvif expires`, copy `deploy/apache/appointto.conf` to `/etc/apache2/sites-available/`, then `sudo a2ensite appointto && sudo apachectl configtest && sudo systemctl reload apache2`.
   - **Apache + mod_php**: same as above, but delete the `<FilesMatch "\.php$">` block from the vhost.

   For Apache, also set `ServerTokens Prod` server-wide so it doesn't advertise its version.

8. **HTTPS**: `sudo certbot --nginx -d your.domain`, or `--apache`. If HTTPS ends at a load balancer or reverse proxy in front of the server instead, set `APP_TRUST_PROXY=1` in `.env`, so session cookies are still marked `Secure`.

## Shared hosting (Apache, document root can't be changed)

Upload the whole project into the web root (for example `public_html/`). The `.htaccess` in the project root sends every request into `public/` (this needs `mod_rewrite`) and blocks `.env`, the SQL files and the other server files. `app/` and `bin/` also deny access through their own `.htaccess`. Create `.env` from `.env.example`, then run `php bin/migrate.php up` and `php bin/seed.php init` over SSH.

## Updating

```bash
cd /var/www/appointto && git pull            # or upload the new files
php bin/migrate.php up                  # apply new database changes
sudo systemctl reload php8.3-fpm        # clears OPcache (or reload apache2 for mod_php)
```

## What has been tested

The same app, with all pages for admin, doctor and patient, logins and a booking/cancel round trip, was checked on:

- nginx 1.27 + PHP-FPM 8.3 (the Docker setup)
- Apache 2.4 + PHP-FPM 8.3 (`deploy/apache/appointto.conf`)
- Apache 2.4 + mod_php 8.3 (the same vhost without the PHP-FPM block)
- Apache 2.4 with the document root set to the project root (the shared-hosting `.htaccess`)

On every setup, `app/`, `bin/`, `.env`, the SQL dump and hidden files can't be downloaded, and directory listings are off.
