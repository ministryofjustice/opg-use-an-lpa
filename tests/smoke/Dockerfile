FROM docker.io/composer/composer:2.11-bin@sha256:d3e0428ae2845c9a97ffc106720a3eacd8316729f976b760b29c226a84fce6af AS composer

FROM docker.io/mlocati/php-extension-installer:2.13@sha256:584fcc217b94a10187367552f6571cd8680ee4bf22bd752f1087a7d55e35e7de AS php-extension-installer

FROM docker.io/php:8.4-cli-alpine@sha256:c9d55046ede7de592a7af08e95bad3d634c9872042ecc4dfc6c86309dc7a3f0e

COPY --from=php-extension-installer /usr/bin/install-php-extensions /usr/bin/
COPY --from=composer /composer /usr/bin/

WORKDIR /app

RUN set -xe \
  && apk add --update --no-cache chromium autoconf \
  && ln -s /usr/bin/chromium-browser /usr/bin/google-chrome-stable \
  && install-php-extensions xdebug \
  && rm /usr/local/etc/php/conf.d/docker-php-ext-xdebug.ini \
  && apk del autoconf
