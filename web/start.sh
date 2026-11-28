#!/bin/bash
set -euo pipefail
php-fpm -F &
php_pid=$!
nginx -e stderr -c /etc/nginx/studio.conf -g 'daemon off;' &
nginx_pid=$!
trap 'kill "$php_pid" "$nginx_pid" 2>/dev/null || true' EXIT TERM INT
wait -n "$php_pid" "$nginx_pid"
