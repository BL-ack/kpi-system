FROM php:8.3-apache

# Install required PHP extensions
# libonig-dev  → mbstring
# libcurl4-openssl-dev → curl
# openssl and json are already compiled into the base image
RUN apt-get update && apt-get install -y \
        libonig-dev \
        libcurl4-openssl-dev \
        unzip \
    && docker-php-ext-install mbstring curl \
    && pecl install grpc \
    && docker-php-ext-enable grpc \
    && apt-get clean && rm -rf /var/lib/apt/lists/*

# Install Composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Enable Apache mod_rewrite
RUN a2enmod rewrite

# Copy Apache virtual host config (handles $PORT for Cloud Run)
COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf

# Copy entrypoint script that sets Apache port from $PORT env var
COPY docker/entrypoint.sh /entrypoint.sh
RUN chmod +x /entrypoint.sh

# Set working directory
WORKDIR /var/www/html

# Copy composer files first for better layer caching
COPY composer.json composer.lock ./

# Install PHP dependencies (no dev, no interaction)
RUN composer install --no-dev --no-interaction --optimize-autoloader --ignore-platform-req=ext-grpc

# Copy application files
COPY api/       ./api/
COPY css/       ./css/
COPY js/        ./js/
COPY assets/    ./assets/
COPY index.html analytics.html manifest.json ./

# Expose port (Cloud Run will override with $PORT env var)
EXPOSE 8080

ENTRYPOINT ["/entrypoint.sh"]
