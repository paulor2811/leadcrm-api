# Imagem apenas para desenvolvimento local.
FROM php:8.2-cli

RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Não anuncia a versão do PHP nas respostas
RUN echo 'expose_php=Off' > /usr/local/etc/php/conf.d/security.ini

WORKDIR /app
