FROM php:8.5-apache

RUN apt-get update && apt-get install -y --no-install-recommends libfreetype6-dev libicu-dev libjpeg62-turbo-dev libonig-dev libpng-dev libpq-dev libtidy-dev libzip-dev unzip
RUN docker-php-ext-configure gd --with-freetype --with-jpeg
RUN docker-php-ext-install -j4 bcmath ftp gd intl mbstring mysqli pdo_mysql pgsql tidy zip
RUN pecl install xdebug && docker-php-ext-enable xdebug
RUN a2enmod rewrite

RUN printf '%s\n' 'xdebug.start_with_request=yes' 'xdebug.client_host=host.docker.internal' 'xdebug.client_port=9003' > /usr/local/etc/php/conf.d/xdebug-development.ini

WORKDIR /var/www/html

EXPOSE 80

CMD ["apache2-foreground"]
