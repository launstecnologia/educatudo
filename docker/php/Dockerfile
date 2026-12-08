FROM php:8.4-fpm

# Extensões que o código usa e que faltavam no container (antes só existiam no PHP do host):
#   intl     → Normalizer/Collator (acentos em boletins, notas e ordem da ata da turma)
#   exif     → leitor de gabarito endireita fotos tiradas de lado
#   calendar → cal_days_in_month no financeiro (parcelas)
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        $PHPIZE_DEPS \
        chromium \
        ffmpeg \
        poppler-utils \
        fonts-dejavu-core \
        fonts-liberation \
        libfreetype6-dev libjpeg62-turbo-dev libpng-dev libzip-dev libicu-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j$(nproc) \
        pdo_mysql mysqli bcmath gd zip opcache intl exif calendar \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apt-get purge -y --auto-remove $PHPIZE_DEPS \
    && rm -rf /var/lib/apt/lists/* /tmp/pear

COPY docker/php/php.ini /usr/local/etc/php/conf.d/99-educatudo.ini
COPY docker/php/www.conf /usr/local/etc/php-fpm.d/zz-educatudo.conf

WORKDIR /var/www/html
