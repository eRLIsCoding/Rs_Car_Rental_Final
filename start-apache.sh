
#!/bin/sh
set -e

# Use Railway's assigned port
PORT="${PORT:-8080}"

# Configure Apache to listen on that port
sed -i "s/Listen 80/Listen ${PORT}/" /etc/apache2/ports.conf
sed -i "s/*:80/*:${PORT}/g" /etc/apache2/sites-available/000-default.conf

# Create upload directories (important for Railway Volumes)
mkdir -p \
    /var/www/html/storage/uploads/profiles \
    /var/www/html/storage/uploads/ids \
    /var/www/html/storage/uploads/licenses \
    /var/www/html/storage/uploads/proofs \
    /var/www/html/images/cars

# Allow PHP to save uploaded files
chown -R www-data:www-data \
    /var/www/html/storage \
    /var/www/html/images/cars

exec apache2-foreground
