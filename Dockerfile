# Dockerfile to build image for development and testing
ARG PHP_VERSION=8.2
FROM php:${PHP_VERSION}-cli-alpine

ADD --checksum=sha256:2f9a863fcf606b8180893334724f6bd5cb1581fbbe168d433432334d250b3161 \
    https://github.com/mlocati/docker-php-extension-installer/releases/download/2.13.4/install-php-extensions /usr/local/bin/

RUN chmod +x /usr/local/bin/install-php-extensions && sync

RUN apk add --no-cache bash 

ARG PHP_VERSION

RUN install-php-extensions \
    mbstring \
    opcache \
    @composer-2

# PHP 8.6 needs Xdebug 3.6, which PECL does not offer yet. Build it from the Git tag.
RUN if [ "${PHP_VERSION}" = "8.6" ]; then \
        install-php-extensions xdebug/xdebug@3.6.0alpha1; \
    else \
        install-php-extensions xdebug; \
    fi

WORKDIR /app
