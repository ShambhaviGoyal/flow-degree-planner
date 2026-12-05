# Public demo image: React frontend + PHP backend (Apache) + MySQL 8.4 in one container.
# The database schema is built into the image; demo data is seeded on every start,
# so each restart begins from a clean demo with dates relative to today.

# ---- frontend build
FROM node:20-bookworm-slim AS frontend
WORKDIR /build
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY vite.config.js ./
COPY src/frontend src/frontend
COPY src/assets src/assets
COPY src/backend/config/academic-calendar.json src/backend/config/academic-calendar.json
RUN VITE_DEMO=1 VITE_PARTNER_SCHOOLS=0 npm run build

# ---- runtime
FROM php:8.3-apache-bookworm

RUN apt-get update \
 && apt-get install -y --no-install-recommends ca-certificates curl gnupg \
 && curl -fsSL https://repo.mysql.com/RPM-GPG-KEY-mysql-2025 | gpg --dearmor -o /usr/share/keyrings/mysql.gpg \
 && echo "deb [signed-by=/usr/share/keyrings/mysql.gpg] http://repo.mysql.com/apt/debian bookworm mysql-8.4-lts" > /etc/apt/sources.list.d/mysql.list \
 && apt-get update \
 && DEBIAN_FRONTEND=noninteractive apt-get install -y --no-install-recommends mysql-community-server mysql-community-client \
 && docker-php-ext-install pdo_mysql \
 && apt-get purge -y gnupg && apt-get autoremove -y && rm -rf /var/lib/apt/lists/*

COPY deploy/mysql-demo.cnf /etc/mysql/conf.d/flow-demo.cnf
COPY deploy/apache-flow.conf /etc/apache2/conf-available/flow.conf
RUN a2enmod rewrite headers setenvif && a2enconf flow \
 && sed -ri 's/^(\s*)MaxRequestWorkers\s+\S+/\1MaxRequestWorkers 12/' /etc/apache2/mods-available/mpm_prefork.conf \
 && echo "date.timezone=UTC" > /usr/local/etc/php/conf.d/flow.ini

WORKDIR /opt/flow
COPY src/database src/database
COPY src/backend src/backend
COPY deploy deploy

# Build the schema now so cold starts only need to seed.
RUN set -eux; \
    rm -rf /var/lib/mysql && mkdir -p /var/lib/mysql /var/run/mysqld && chown -R mysql:mysql /var/lib/mysql /var/run/mysqld; \
    mysqld --initialize-insecure --user=mysql; \
    (mysqld --user=mysql &) ; \
    for i in $(seq 1 60); do mysqladmin -uroot ping >/dev/null 2>&1 && break; sleep 1; done; \
    deploy/build_db.sh -uroot; \
    mysql -uroot -e "CREATE USER 'flow'@'127.0.0.1' IDENTIFIED BY 'flow-demo-local'; GRANT ALL ON flow.* TO 'flow'@'127.0.0.1';"; \
    mysqladmin -uroot shutdown; \
    sleep 3

RUN rm -rf /var/www/html && mkdir -p /var/www/html \
 && cp -r src/backend /var/www/html/backend \
 && rm -f /var/www/html/backend/config/*.example
COPY --from=frontend /build/src/app /var/www/html/app
COPY src/assets /var/www/html/assets
# Relative redirect from / to the app, so it works behind any proxy or port.
COPY deploy/index.html /var/www/html/index.html
RUN chown -R www-data:www-data /var/www/html

ENV PORT=10000
EXPOSE 10000
CMD ["/opt/flow/deploy/docker-entrypoint.sh"]
