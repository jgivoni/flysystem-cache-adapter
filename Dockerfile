# Dockerfile to build image for development and testing
ARG PHP_VERSION=8.1
FROM php:${PHP_VERSION}-cli-alpine

ADD https://github.com/mlocati/docker-php-extension-installer/releases/latest/download/install-php-extensions /usr/local/bin/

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
