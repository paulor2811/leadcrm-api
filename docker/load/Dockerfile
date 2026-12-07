# Servidor parecido com o de produção, só para os testes de carga.
FROM php:8.2-apache

RUN docker-php-ext-install opcache \
    && a2enmod rewrite \
    && sed -ri 's!/var/www/html!/app/public!g; s!AllowOverride None!AllowOverride All!g' /etc/apache2/sites-available/000-default.conf /etc/apache2/apache2.conf \
    && printf '<Directory /app/public>\n    AllowOverride All\n    Require all granted\n</Directory>\n' >> /etc/apache2/apache2.conf \
    && echo 'expose_php=Off' > /usr/local/etc/php/conf.d/security.ini \
    && echo 'ServerTokens Prod' >> /etc/apache2/apache2.conf
