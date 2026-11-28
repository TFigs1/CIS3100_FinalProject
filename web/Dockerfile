FROM php:8.3-fpm-bookworm AS extensions
RUN apt-get update && apt-get install -y --no-install-recommends libpq-dev \
    && docker-php-ext-install pdo_pgsql

FROM php:8.3-fpm-bookworm AS runtime
RUN apt-get update && apt-get install -y --no-install-recommends nginx libpq5 \
    && rm -rf /var/lib/apt/lists/* \
    && groupadd -g 10001 studio && useradd -u 10001 -g studio -M studio \
    && mkdir -p /app/storage/uploads /app/storage/previews /app/public /tmp/nginx-client /tmp/nginx-fastcgi /tmp/nginx-proxy /tmp/nginx-uwsgi /tmp/nginx-scgi \
    && chown -R studio:studio /app /tmp/nginx-client /tmp/nginx-fastcgi /tmp/nginx-proxy /tmp/nginx-uwsgi /tmp/nginx-scgi
COPY --from=extensions /usr/local/lib/php/extensions/ /usr/local/lib/php/extensions/
COPY --from=extensions /usr/local/etc/php/conf.d/docker-php-ext-pdo_pgsql.ini /usr/local/etc/php/conf.d/
COPY nginx.conf /etc/nginx/studio.conf
COPY pool.conf /usr/local/etc/php-fpm.d/zzz-studio.conf
COPY php.ini /usr/local/etc/php/conf.d/studio.ini
COPY --chown=studio:studio . /app/public/
RUN sed -i 's/\r$//' /app/public/start.sh && chmod +x /app/public/start.sh
USER 10001:10001
EXPOSE 8080
ENTRYPOINT ["/bin/bash", "/app/public/start.sh"]
