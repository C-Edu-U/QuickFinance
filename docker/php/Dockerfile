ARG PHP_VERSION=8.3
FROM php:${PHP_VERSION}-apache

# Keep extensions close to what InfinityFree offers. /health lists what the
# host actually loads, so this list can be trimmed or extended to match.
RUN docker-php-ext-install pdo_mysql mysqli \
 && a2enmod rewrite headers

# The repo is mounted at /var/www; only htdocs/ is public, like on the host.
ENV APACHE_DOCUMENT_ROOT=/var/www/htdocs
RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf

COPY apache.conf /etc/apache2/conf-enabled/quickfinance.conf
COPY php.ini /usr/local/etc/php/conf.d/zz-quickfinance.ini

# On start: migrations + preset admin, then Apache (see entrypoint.sh).
COPY entrypoint.sh /usr/local/bin/qf-entrypoint
RUN sed -i 's/\r$//' /usr/local/bin/qf-entrypoint && chmod +x /usr/local/bin/qf-entrypoint
ENTRYPOINT ["qf-entrypoint"]
CMD ["apache2-foreground"]
