
FROM php:8.2-apache

# Install PHP extensions required by RS Car Rental
RUN apt-get update && apt-get install -y \
    libcurl4-openssl-dev \
    && docker-php-ext-install pdo_mysql mysqli curl \
    && a2enmod rewrite headers \
    && rm -rf /var/lib/apt/lists/*

# PHP upload and execution settings
RUN printf '%s\n' \
    'upload_max_filesize=8M' \
    'post_max_size=30M' \
    'max_execution_time=120' \
    'max_input_time=120' \
    'memory_limit=256M' \
    'display_errors=Off' \
    'log_errors=On' \
    > /usr/local/etc/php/conf.d/railway.ini

# Apache configuration
ENV PORT=8080
ENV APACHE_DOCUMENT_ROOT=/var/www/html

WORKDIR /var/www/html

COPY . /var/www/html/

# Allow .htaccess rules and configure permissions
RUN sed -i 's/AllowOverride None/AllowOverride All/g' \
    /etc/apache2/apache2.conf \
    && mkdir -p storage/uploads/profiles \
       storage/uploads/ids \
       storage/uploads/licenses \
       storage/uploads/proofs \
       images/cars \
    && chown -R www-data:www-data storage images/cars \
    && chmod -R 755 storage images/cars \
    && chmod +x start-apache.sh

EXPOSE 8080

CMD ["./start-apache.sh"]
