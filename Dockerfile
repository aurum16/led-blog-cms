FROM php:8.3-apache

# GD (JPG, PNG, WebP optimizasyonu için) ve gerekli Apache modüllerini kur
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        libfreetype6-dev \
        libjpeg62-turbo-dev \
        libpng-dev \
        libwebp-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" gd \
    && a2enmod rewrite headers deflate expires \
    && echo "ServerName localhost" > /etc/apache2/conf-available/servername.conf \
    && a2enconf servername \
    && rm -rf /var/lib/apt/lists/*

# PHP yükleme ve bellek ayarları
RUN { \
        echo "upload_max_filesize = 8M"; \
        echo "post_max_size = 10M"; \
        echo "memory_limit = 128M"; \
        echo "expose_php = Off"; \
        echo "date.timezone = Europe/Istanbul"; \
    } > /usr/local/etc/php/conf.d/99-blog.ini

WORKDIR /var/www/html
COPY . /var/www/html/

# Entrypoint script'ini güvenli şekilde yerleştir ve gereksiz build dosyalarını web kökünden kaldır
RUN mv /var/www/html/docker-entrypoint.sh /usr/local/bin/docker-entrypoint.sh \
    && sed -i 's/\r$//' /usr/local/bin/docker-entrypoint.sh \
    && chmod +x /usr/local/bin/docker-entrypoint.sh \
    && rm -f /var/www/html/Dockerfile /var/www/html/.dockerignore \
    && chown -R www-data:www-data /var/www/html/storage /var/www/html/uploads

ENV PORT=8080
EXPOSE 8080

ENTRYPOINT ["/usr/local/bin/docker-entrypoint.sh"]
