# Gunakan image PHP dengan Apache
FROM php:8.2-apache

# Install dependencies untuk PostgreSQL
RUN apt-get update && apt-get install -y libpq-dev \
    && docker-php-ext-install pdo pdo_pgsql pgsql \
    && rm -rf /var/lib/apt/lists/*

# Aktifkan mod_rewrite Apache
RUN a2enmod rewrite

# Konfigurasi batas upload PHP agar mendukung multi-foto produk (hingga 8 foto, maks 12 MB/file)
RUN { \
        echo "file_uploads = On"; \
        echo "upload_max_filesize = 12M"; \
        echo "max_file_uploads = 20"; \
        echo "post_max_size = 32M"; \
        echo "memory_limit = 256M"; \
    } > /usr/local/etc/php/conf.d/uploads.ini

# Defense-in-depth: blokir eksekusi skrip PHP di dalam folder uploads
RUN { \
        echo "<Directory /var/www/html/uploads>"; \
        echo "    <FilesMatch \"\\.ph(p[0-9]?|t|tml)$\">"; \
        echo "        Require all denied"; \
        echo "    </FilesMatch>"; \
        echo "</Directory>"; \
    } > /etc/apache2/conf-enabled/uploads-security.conf

# Copy seluruh source code ke dalam folder root Apache
COPY . /var/www/html/

# Pastikan folder uploads tersedia & dapat ditulis
RUN mkdir -p /var/www/html/uploads \
    && chown -R www-data:www-data /var/www/html \
    && chmod -R 775 /var/www/html/uploads

# Pada bind-mount produksi (.:/var/www/html), pastikan uploads selalu writable oleh www-data saat container start
CMD ["sh", "-c", "mkdir -p /var/www/html/uploads && chmod -R a+rwX /var/www/html/uploads && exec apache2-foreground"]
