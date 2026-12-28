# Imagem de DESENVOLVIMENTO do portal (envio-nfs). Staging e produção rodam
# na HostGator, sem Docker; esta imagem não é publicada nem usada em deploy.
#
# PHP 8.4-FPM com as extensões do README, Composer 2 e os mesmos limites de
# upload do public/.user.ini. O usuário do container tem o UID/GID do host
# (build args UID/GID), para que vendor/, storage/ etc. não fiquem com dono root.
FROM php:8.4-fpm

ARG UID=1000
ARG GID=1000

# ctype, fileinfo, mbstring, openssl, tokenizer e xml já vêm na imagem oficial.
# Faltam bcmath, intl, pdo_mysql e zip. git/unzip são usados pelo Composer.
RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip libicu-dev libzip-dev \
    && docker-php-ext-install -j"$(nproc)" bcmath intl pdo_mysql zip \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

RUN cp "$PHP_INI_DIR/php.ini-development" "$PHP_INI_DIR/php.ini"
COPY php.ini "$PHP_INI_DIR/conf.d/zz-envio-nfs.ini"
COPY fpm-pool.conf /usr/local/etc/php-fpm.d/zz-envio-nfs.conf

# Usuário "app" com o UID/GID do host. Se o GID ou o UID já existirem na
# imagem (ex.: GID 20 no macOS), reaproveita o que existe. O USER numérico
# vale nos dois casos.
RUN if ! getent group "${GID}" >/dev/null; then groupadd --gid "${GID}" app; fi \
    && if ! getent passwd "${UID}" >/dev/null; then \
         useradd --uid "${UID}" --gid "${GID}" --create-home --shell /bin/bash app; \
       fi

# Cache do Composer num lugar gravável por qualquer UID.
ENV COMPOSER_HOME=/tmp/composer

WORKDIR /var/www/html
USER ${UID}:${GID}

EXPOSE 9000
CMD ["php-fpm"]
