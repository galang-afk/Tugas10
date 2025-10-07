FROM php:8.2-apache

# Install PDO MySQL + GD
RUN apt-get update && apt-get install -y \
        libpng-dev \
        libjpeg-dev \
        libfreetype6-dev \
        && docker-php-ext-configure gd --with-freetype --with-jpeg \
        && docker-php-ext-install gd pdo pdo_mysql

# Copy kode PHP ke container
COPY ./src /var/www/html/

# Set permission
RUN chown -R www-data:www-data /var/www/html
