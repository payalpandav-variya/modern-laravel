# Development Dockerfile for Laravel
# Based on production but includes dev dependencies for testing/seeding

# Stage 1: Build environment with dev dependencies
FROM php:8.4-fpm AS builder

# Install system dependencies and PHP extensions
RUN apt-get update && apt-get install -y --no-install-recommends \
  curl \
  unzip \
  libpq-dev \
  libonig-dev \
  libssl-dev \
  libxml2-dev \
  libcurl4-openssl-dev \
  libicu-dev \
  libzip-dev \
  && docker-php-ext-install -j$(nproc) \
  pdo_mysql \
  pdo_pgsql \
  pgsql \
  opcache \
  intl \
  zip \
  bcmath \
  soap \
  && pecl install redis \
  && docker-php-ext-enable redis \
  && apt-get autoremove -y && apt-get clean && rm -rf /var/lib/apt/lists/* /tmp/* /var/tmp/*

WORKDIR /var/www

# Copy application code
COPY . /var/www

# Install Composer with ALL dependencies (including dev)
RUN curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer \
  && composer install --optimize-autoloader --no-interaction --no-progress --prefer-dist

# Stage 2: Development runtime environment
FROM php:8.4-fpm

# Install runtime libraries
RUN apt-get update && apt-get install -y --no-install-recommends \
  libpq-dev \
  libicu-dev \
  libzip-dev \
  libfcgi-bin \
  procps \
  && apt-get autoremove -y && apt-get clean && rm -rf /var/lib/apt/lists/* /tmp/* /var/tmp/*

# Install php-fpm healthcheck
RUN curl -o /usr/local/bin/php-fpm-healthcheck \
  https://raw.githubusercontent.com/renatomefi/php-fpm-healthcheck/master/php-fpm-healthcheck \
  && chmod +x /usr/local/bin/php-fpm-healthcheck

# Copy entrypoint from production
COPY ./docker/production/app/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

# Copy storage structure
COPY ./storage /var/www/storage-init

# Copy PHP extensions from builder
COPY --from=builder /usr/local/lib/php/extensions/ /usr/local/lib/php/extensions/
COPY --from=builder /usr/local/etc/php/conf.d/ /usr/local/etc/php/conf.d/
COPY --from=builder /usr/local/bin/docker-php-ext-* /usr/local/bin/

# Use development PHP configuration
RUN mv "$PHP_INI_DIR/php.ini-development" "$PHP_INI_DIR/php.ini"

# Enable PHP-FPM status page
RUN sed -i '/\[www\]/a pm.status_path = /status' /usr/local/etc/php-fpm.d/zz-docker.conf

# Copy application with ALL dependencies (including dev)
COPY --from=builder /var/www /var/www

WORKDIR /var/www

# Set permissions
RUN chown -R www-data:www-data /var/www

USER www-data

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]

CMD ["php-fpm"]
