#!/bin/sh
set -eu

PORT="${PORT:-8080}"

# Apache'nin Out Plane / PaaS dinamik $PORT üzerinde 0.0.0.0 dinlemesini sağla
printf 'Listen 0.0.0.0:%s\n' "$PORT" > /etc/apache2/ports.conf

cat <<EOF > /etc/apache2/sites-available/000-default.conf
<VirtualHost *:${PORT}>
    ServerName localhost
    DocumentRoot /var/www/html

    <Directory /var/www/html>
        Options +FollowSymLinks -Indexes
        AllowOverride All
        Require all granted
    </Directory>

    ErrorLog \${APACHE_LOG_DIR}/error.log
    CustomLog \${APACHE_LOG_DIR}/access.log combined
</VirtualHost>
EOF

# Out Plane Persistent Volume (/data) bağlıysa veritabanı ve görselleri kalıcı diske bağla
if [ -d /data ]; then
    mkdir -p /data/storage /data/uploads

    if [ ! -f /data/storage/.htaccess ] && [ -f /var/www/html/storage/.htaccess ]; then
        cp /var/www/html/storage/.htaccess /data/storage/.htaccess
    fi
    if [ ! -f /data/uploads/.htaccess ] && [ -f /var/www/html/uploads/.htaccess ]; then
        cp /var/www/html/uploads/.htaccess /data/uploads/.htaccess
    fi

    if [ ! -L /var/www/html/storage ]; then
        rm -rf /var/www/html/storage
        ln -s /data/storage /var/www/html/storage
    fi
    if [ ! -L /var/www/html/uploads ]; then
        rm -rf /var/www/html/uploads
        ln -s /data/uploads /var/www/html/uploads
    fi

    chown -R www-data:www-data /data/storage /data/uploads
else
    mkdir -p /var/www/html/storage /var/www/html/uploads
    chown -R www-data:www-data /var/www/html/storage /var/www/html/uploads
fi

exec apache2-foreground
