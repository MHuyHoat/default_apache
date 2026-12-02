# ============================================================
#  Hub Giáo viên Tin học — PHP 8.5 + Apache
#
#  LƯU Ý: DMOJ site + judge KHÔNG chạy trong image này.
#  Chúng là hệ thống riêng (clone vào dmoj/), chạy bằng systemd
#  hoặc service riêng. Hub chỉ đọc DB DMOJ và điều khiển qua API.
#
#  Xem docs/PROJECT.md mục "DMOJ site + Judge".
# ============================================================
FROM php:8.5-apache

ENV DEBIAN_FRONTEND=noninteractive \
    APACHE_DOCUMENT_ROOT=/var/www/html

# ---------- Gói hệ thống ----------
RUN apt-get update && apt-get install -y --no-install-recommends \
        libpq-dev libpng-dev libjpeg62-turbo-dev libfreetype6-dev \
        libzip-dev libonig-dev \
        curl git unzip zip \
        python3 \
        libreoffice-writer libreoffice-calc libreoffice-impress \
        fonts-dejavu-core fonts-noto-core \
    && rm -rf /var/lib/apt/lists/*

# ---------- Extension PHP ----------
RUN docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" pdo pdo_pgsql pgsql gd zip mbstring

RUN a2enmod rewrite headers

COPY docker/php-custom.ini /usr/local/etc/php/conf.d/99-hub.ini

WORKDIR /var/www/html

# ---------- Mã nguồn ----------
COPY --chown=www-data:www-data . /var/www/html

# Thư mục ghi
RUN mkdir -p storage data storage/lessons/view \
             storage/convert/queue storage/convert/done storage/convert/profile \
             storage/uploads storage/dmoj/problems \
    && chown -R www-data:www-data storage data

COPY docker/entrypoint.sh /usr/local/bin/hub-entrypoint
RUN chmod +x /usr/local/bin/hub-entrypoint /var/www/html/bin/convert-worker.sh

EXPOSE 80
ENTRYPOINT ["hub-entrypoint"]
CMD ["apache2-foreground"]
