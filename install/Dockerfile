# The Hightower register, one shop on one server. Build from the top folder: docker build -f install/Dockerfile .
ARG BASE=ubuntu:24.04

FROM ${BASE} AS build
ENV DEBIAN_FRONTEND=noninteractive COMPOSER_ALLOW_SUPERUSER=1
RUN apt-get update && apt-get install -y --no-install-recommends ca-certificates composer git php8.3-cli php8.3-curl php8.3-gd php8.3-intl php8.3-mbstring php8.3-pgsql php8.3-xml php8.3-zip php-redis rsync unzip
# Newer than Ubuntu's, which the stylesheet compiler needs
COPY --from=node:22-slim /usr/local /usr/local
WORKDIR /opt/smoke
COPY composer.json composer.lock package.json package-lock.json make.sh ./
COPY sass sass
COPY lib lib
COPY webroot webroot
RUN ./make.sh && composer install --no-dev --no-progress --quiet --classmap-authoritative && rm -rf node_modules webroot/index.html

FROM ${BASE}
ENV DEBIAN_FRONTEND=noninteractive
RUN apt-get update && apt-get upgrade -y && apt-get install -y --no-install-recommends apache2 ca-certificates curl libapache2-mod-php8.3 php8.3-cli php8.3-curl php8.3-gd php8.3-intl php8.3-mbstring php8.3-pgsql php8.3-xml php8.3-zip php-redis \
	&& rm -rf /var/lib/apt/lists/* && a2enmod -q rewrite remoteip headers && a2dissite -q 000-default
WORKDIR /opt/smoke
COPY boot.php composer.json ./
COPY bin bin
COPY etc etc
COPY lib lib
COPY view view
COPY --from=build /opt/smoke/vendor vendor
COPY --from=build /opt/smoke/webroot webroot
COPY install/apache.conf /etc/apache2/sites-enabled/smoke.conf
COPY install/php.ini /etc/php/8.3/apache2/conf.d/99-smoke.ini
COPY install/bin/start.sh /usr/local/bin/start
RUN cp etc/config-standalone.php etc/config.php && mkdir -p var && chown www-data var
HEALTHCHECK --interval=30s --timeout=5s --start-period=40s CMD curl -fsS -o /dev/null http://127.0.0.1/auth/open
CMD ["start"]
