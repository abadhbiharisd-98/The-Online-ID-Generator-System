#!/usr/bin/env bash
set -e

PORT="${PORT:-10000}"

# Configure Apache to listen on Render's dynamic $PORT
sed -i "s/^Listen .*/Listen ${PORT}/" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:[0-9]*>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

# Ensure AllowOverride All and reverse-proxy canonical settings
sed -i '/<Directory \/var\/www\/>/,/<\/Directory>/ s/AllowOverride None/AllowOverride All/' /etc/apache2/apache2.conf

if ! grep -q "UseCanonicalName Off" /etc/apache2/apache2.conf; then
  {
    echo ""
    echo "# Render reverse proxy port-stripping configuration"
    echo "ServerName localhost"
    echo "UseCanonicalName Off"
    echo "UseCanonicalPhysicalPort Off"
  } >> /etc/apache2/apache2.conf
fi

# Ensure upload directories exist and are writable
mkdir -p /var/www/html/uploads/generated /var/www/html/uploads/templates
chown -R www-data:www-data /var/www/html/uploads
chmod -R 775 /var/www/html/uploads

exec apache2-foreground
