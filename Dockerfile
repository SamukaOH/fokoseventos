FROM php:8.2-apache

# Extensões necessárias: pdo_mysql (banco) e mbstring (acentos/símbolos)
RUN apt-get update \
 && apt-get install -y --no-install-recommends libonig-dev \
 && docker-php-ext-install pdo_mysql mbstring \
 && apt-get clean && rm -rf /var/lib/apt/lists/*

# Apache: rewrite + headers (e silencia o aviso de ServerName)
RUN a2enmod rewrite headers \
 && printf "ServerName localhost\n" > /etc/apache2/conf-available/servername.conf \
 && a2enconf servername

# Código da aplicação
COPY . /var/www/html/
RUN chown -R www-data:www-data /var/www/html

# Entrypoint: faz o Apache ouvir na porta que o Railway injeta ($PORT)
COPY docker-entrypoint.sh /usr/local/bin/docker-entrypoint.sh
RUN chmod +x /usr/local/bin/docker-entrypoint.sh

ENTRYPOINT ["docker-entrypoint.sh"]
CMD ["apache2-foreground"]
