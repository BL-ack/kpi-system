#!/bin/bash
set -e

PORT="${PORT:-8080}"

# Update Apache to listen on the correct port (Cloud Run sets $PORT)
sed -i "s/Listen 80$/Listen ${PORT}/" /etc/apache2/ports.conf
sed -i "s/Listen 443$//" /etc/apache2/ports.conf 2>/dev/null || true

export APACHE_ARGUMENTS="-DFOREGROUND"

exec apache2-foreground
