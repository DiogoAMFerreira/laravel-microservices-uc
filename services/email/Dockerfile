FROM php:8.6-fpm-alpine

RUN apk add --no-cache oniguruma-dev \
    && docker-php-ext-install mbstring pcntl pdo_mysql
# rdkafka 6.0.5 uses macros removed in PHP 8.6. Drop the header once it supports 8.6.
RUN apk add --no-cache librdkafka librdkafka-dev \
    && mkdir -p /usr/src/php/ext/rdkafka \
    && curl -fsSL https://pecl.php.net/get/rdkafka-6.0.5.tgz | tar -xz -C /usr/src/php/ext/rdkafka --strip-components=1 \
    && printf '#include <stddef.h>\n#define XtOffsetOf offsetof\n#define zval_dtor(zv) zval_ptr_dtor_nogc(zv)\n#define EMPTY_SWITCH_DEFAULT_CASE() default: __builtin_unreachable(); break;\n' > /usr/src/rdkafka-php86.h \
    && CFLAGS="$PHP_CFLAGS -include /usr/src/rdkafka-php86.h" docker-php-ext-install rdkafka
RUN curl -sS https://getcomposer.org/installer | php -- \
        --install-dir=/usr/local/bin --filename=composer

WORKDIR /app
COPY . .
RUN composer install

CMD php artisan serve --host=0.0.0.0
