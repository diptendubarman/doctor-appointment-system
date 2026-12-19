# AppointTo application image: PHP-FPM 8.3 (nginx serves public/ and passes .php requests here).
FROM php:8.3-fpm

# PHP extension needed to talk to MySQL/MariaDB
RUN docker-php-ext-install mysqli

# Only the app runs in Indian Standard Time; the database keeps its own timezone.
ENV TZ=Asia/Kolkata
COPY deploy/php/appointto.ini /usr/local/etc/php/conf.d/appointto.ini

# Don't tell clients which PHP-FPM version is running, and log PHP errors to the container log.
RUN { \
    echo '[www]'; \
    echo 'catch_workers_output = yes'; \
    echo 'decorate_workers_output = no'; \
    echo 'php_admin_flag[log_errors] = on'; \
    } > /usr/local/etc/php-fpm.d/zz-appointto.conf

WORKDIR /var/www/html
COPY . /var/www/html/

# Apply the current database migration and seed required initial data, then start PHP-FPM.
# If a migration fails the container stops; see: docker compose logs app
CMD ["sh", "-c", "php bin/migrate.php up && php bin/seed.php init && exec php-fpm"]
