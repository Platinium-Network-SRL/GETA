FROM php:8.5-fpm
RUN apt-get update \
 && apt-get install -y --no-install-recommends libzip-dev libicu-dev poppler-utils tesseract-ocr tesseract-ocr-ron tesseract-ocr-eng \
 && docker-php-ext-install -j"$(nproc)" pdo_mysql zip intl \
 && rm -rf /var/lib/apt/lists/*
COPY docker/fpm.conf /usr/local/etc/php-fpm.d/registratura.conf
WORKDIR /opt/registratura
# volumul de stocare preia proprietarul de aici la prima pornire
RUN mkdir -p storage/files storage/sessions storage/logs && chown -R www-data:www-data storage && chmod 750 storage && chmod 700 storage/sessions
