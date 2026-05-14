FROM php:8.3-apache

# curl: required by firestore_rest.php (curl_init/curl_exec)
# mbstring: string safety for UTF-8 label/name fields
# openssl and json are compiled into the base image
RUN apt-get update && apt-get install -y \
        libonig-dev \
        libcurl4-openssl-dev \
    && docker-php-ext-install mbstring curl \
    && apt-get clean && rm -rf /var/lib/apt/lists/*

# Enable Apache mod_rewrite
RUN a2enmod rewrite

# Copy Apache virtual host config (handles $PORT for Cloud Run)
COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf

# Copy entrypoint script that sets Apache port from $PORT env var
COPY docker/entrypoint.sh /entrypoint.sh
RUN chmod +x /entrypoint.sh

WORKDIR /var/www/html

# Copy application files
COPY api/       ./api/
COPY css/       ./css/
COPY js/        ./js/
COPY assets/    ./assets/
COPY index.html analytics.html manifest.json ./

# Expose port (Cloud Run will override with $PORT env var)
EXPOSE 8080

ENTRYPOINT ["/entrypoint.sh"]
