# Build the fit-tool Go binary (decodes Garmin .FIT files to JSON).
FROM --platform=$BUILDPLATFORM golang:1.27-alpine AS fit-tool
WORKDIR /build
COPY docker/fit-tool/go.mod docker/fit-tool/go.sum ./
RUN go mod download
COPY docker/fit-tool/ ./
ARG TARGETARCH
RUN CGO_ENABLED=0 GOOS=linux GOARCH=${TARGETARCH} go build -ldflags="-s -w" -o /out/fit-tool .

FROM dunglas/frankenphp:1-php8.6-alpine

WORKDIR /var/www

# Run in production by default for all self-hosted instances.
ENV APP_ENV=prod
ENV APP_DEBUG=0

# hadolint ignore=DL3018
RUN apk add --no-cache \
  bash \
  tzdata \
  zstd

RUN set -eux; \
	install-php-extensions \
        bcmath \
        ctype \
        curl \
        dom \
        exif \
        fileinfo \
        gd \
        intl \
        mbstring \
        opcache \
        pdo \
        pdo_sqlite \
        phar \
        session \
        simplexml \
        tokenizer \
        xml \
        xmlreader \
        xmlwriter \
        pcntl;

# hadolint ignore=DL3018
RUN set -eux; \
	apk add --no-cache --virtual .zstd-build-deps $PHPIZE_DEPS zstd-dev; \
	curl -fsSL -o pie.phar https://github.com/php/pie/releases/download/1.5.5/pie.phar; \
	php -d memory_limit=1024M pie.phar install kjdev/zstd; \
	rm pie.phar; \
	apk del .zstd-build-deps

# Install Shoutrrr.
ARG TARGETARCH
ENV TARGETARCH=${TARGETARCH}
ARG SHOUTRRR_VERSION="0.28.0"

RUN if [ "${TARGETARCH}" = "arm64" ]; then \
      curl -fL -o shoutrrr.tar.gz "https://github.com/nicholas-fedor/shoutrrr/releases/download/v$SHOUTRRR_VERSION/shoutrrr_linux_arm64v8_${SHOUTRRR_VERSION}.tar.gz"; \
    elif [ "${TARGETARCH}" = "amd64" ]; then \
      curl -fL -o shoutrrr.tar.gz "https://github.com/nicholas-fedor/shoutrrr/releases/download/v$SHOUTRRR_VERSION/shoutrrr_linux_amd64_${SHOUTRRR_VERSION}.tar.gz"; \
    fi \
    && tar -xzf shoutrrr.tar.gz shoutrrr \
    && chmod +x shoutrrr \
    && mv shoutrrr /usr/bin/shoutrrr && rm shoutrrr.tar.gz

# Install fit-tool (Garmin .FIT decoder).
COPY --from=fit-tool /out/fit-tool /usr/bin/fit-tool

# https://getcomposer.org/doc/03-cli.md#composer-allow-superuser
ENV COMPOSER_ALLOW_SUPERUSER=1

RUN touch /var/www/.env && mkdir -p /var/www/var/cache/dev /var/www/var/log

# Ordered from least to most frequently changed. New top-level runtime directories must be added here.
COPY resources/ ./resources/
COPY vendor/ ./vendor/
COPY composer.json composer.lock LICENSE ./
COPY docker/app/config/php.ini ${PHP_INI_DIR}/php.ini
COPY docker/app/config/Caddyfile /etc/frankenphp/Caddyfile
COPY docker/app/config/snippets/ /etc/frankenphp/snippets/
COPY --chmod=755 docker/app/docker-entrypoint.sh /usr/local/bin/docker-entrypoint.sh
COPY bin/ ./bin/
COPY config/ ./config/
COPY migrations/ ./migrations/
COPY public/ ./public/
COPY translations/ ./translations/
COPY templates/ ./templates/
COPY src/ ./src/

ENTRYPOINT ["docker-entrypoint.sh"]
CMD [ "frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile" ]
