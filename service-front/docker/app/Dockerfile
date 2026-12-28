#
# Base image containing correct PHP, extensions and configuration
#
FROM docker.io/composer/composer:2.11-bin@sha256:d3e0428ae2845c9a97ffc106720a3eacd8316729f976b760b29c226a84fce6af AS composer

FROM docker.io/mlocati/php-extension-installer:2.13@sha256:584fcc217b94a10187367552f6571cd8680ee4bf22bd752f1087a7d55e35e7de AS php-extension-installer

FROM docker.io/php:8.4-fpm-alpine@sha256:d17ceb771c11fd5d5afa8c5a520224a0dc21fa9ed86800e5d7d0b5dd53305a8f AS php-base

ENV OPG_PHP_POOL_CHILDREN_MAX="25"

# OpenTelemetry defaults. Tracing is instrumented (see Telemetry\Tracer) but not exported unless
# OTEL_TRACES_EXPORTER is overridden at runtime, e.g. "otlp" when the collector sidecar is deployed.
ENV OTEL_PHP_AUTOLOAD_ENABLED=true \
    OTEL_SERVICE_NAME=front.use-an-lpa \
    OTEL_TRACES_EXPORTER=none \
    OTEL_METRICS_EXPORTER=none \
    OTEL_LOGS_EXPORTER=none \
    OTEL_PROPAGATORS=tracecontext,xray

COPY --from=php-extension-installer /usr/bin/install-php-extensions /usr/bin/

RUN set -xe \
  && apk add --update --no-cache icu=78.1-r0 gettext=1.0-r0 fcgi=2.4.6-r0 \
  && install-php-extensions apcu redis-6.3.0 intl gettext opcache opentelemetry \
  && rm /usr/bin/install-php-extensions

COPY service-front/docker/app/app-php.ini /usr/local/etc/php/conf.d/
COPY service-front/docker/app/fpm-pool.ini /usr/local/etc/php-fpm.d/zz-logging.conf
COPY service-front/docker/app/health-check.sh /usr/local/bin/health-check.sh

WORKDIR /app

#
# Download production dependencies
#
FROM php-base AS dependency

COPY --from=composer /composer /usr/bin/
COPY service-front/app/composer.json service-front/app/composer.lock /app/

RUN --mount=type=secret,id=composer-auth COMPOSER_AUTH=$(cat /run/secrets/composer-auth) \
    composer install --prefer-dist --no-interaction --no-scripts --optimize-autoloader --no-dev && \
    composer check-platform-reqs

#
# Create production image using base and app files
#
FROM php-base AS app

COPY service-front/app /app
COPY --from=dependency /app/vendor /app/vendor

# weblates does not currently put out compatible *.mo files.
RUN msgfmt -o languages/cy/LC_MESSAGES/messages.mo languages/cy/LC_MESSAGES/messages.po && \
    msgfmt -o languages/en_GB/LC_MESSAGES/messages.mo languages/en_GB/LC_MESSAGES/messages.po

#
# Install development dependencies and tools into production image
#
FROM app AS development
COPY --from=php-extension-installer /usr/bin/install-php-extensions /usr/bin/
COPY --from=composer /composer /usr/bin/

COPY service-front/docker/app/app-php-development.ini /usr/local/etc/php/conf.d/app-php.ini

RUN set -xe \
  && install-php-extensions xdebug-stable

RUN --mount=type=secret,id=composer-auth COMPOSER_AUTH=$(cat /run/secrets/composer-auth) \
    composer install --prefer-dist --no-interaction --no-scripts --optimize-autoloader --ignore-platform-reqs && \
    composer check-platform-reqs

CMD ["php-fpm"]

#
# For safety reasons have the production image be the output
#
FROM app AS production
COPY scripts/docker_hardening/harden.sh /harden.sh
RUN /harden.sh && rm /harden.sh
USER www-data

CMD ["php-fpm"]
