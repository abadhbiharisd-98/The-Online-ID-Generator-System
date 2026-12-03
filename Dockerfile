FROM php:8.2-apache

# Install system dependencies for GD, ZIP, and SSL certificates (for Aiven MySQL)
RUN apt-get update && apt-get install -y --no-install-recommends \
    libpng-dev \
    libjpeg62-turbo-dev \
    libfreetype6-dev \
    libzip-dev \
    zip \
    unzip \
    ca-certificates \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" mysqli pdo pdo_mysql gd zip \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

# Enable required Apache modules
RUN a2enmod rewrite headers

# Configure Apache for Render reverse proxy (prevent :10000 port leak and enable .htaccess)
RUN { \
      echo "ServerName localhost"; \
      echo "UseCanonicalName Off"; \
      echo "UseCanonicalPhysicalPort Off"; \
    } > /etc/apache2/conf-available/render-proxy.conf \
    && a2enconf render-proxy \
    && sed -i '/<Directory \/var\/www\/>/,/<\/Directory>/ s/AllowOverride None/AllowOverride All/' /etc/apache2/apache2.conf

# Copy application source into Apache web root
COPY id_generator/ /var/www/html/

# Copy startup script and normalize line endings
COPY start.sh /usr/local/bin/start.sh
RUN sed -i 's/\r$//' /usr/local/bin/start.sh \
    && chmod +x /usr/local/bin/start.sh \
    && mkdir -p /var/www/html/uploads/generated /var/www/html/uploads/templates \
    && chown -R www-data:www-data /var/www/html/uploads \
    && chmod -R 775 /var/www/html/uploads

EXPOSE 10000

CMD ["/usr/local/bin/start.sh"]
