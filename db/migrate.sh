#!/bin/sh
set -eu
: "${PGHOST:?Cloud SQL socket is required}"
: "${PGDATABASE:?Database is required}"
: "${PGUSER:?Migration database user is required}"
: "${PGPASSWORD:?Migration password must be injected as a secret}"
: "${APP_DB_PASSWORD:?Application password must be injected as a secret}"
: "${WORKER_DB_PASSWORD:?Worker password must be injected as a secret}"
psql -v ON_ERROR_STOP=1 -f /migration/schema.sql
for migration in /migration/migrations/*.sql; do
    psql -v ON_ERROR_STOP=1 -f "$migration"
done
psql -v ON_ERROR_STOP=1 -f /migration/cloud_roles.sql
psql -v ON_ERROR_STOP=1 -c "SELECT extname,extversion FROM pg_extension WHERE extname='vector';"
psql -v ON_ERROR_STOP=1 -c "SELECT indexname FROM pg_indexes WHERE tablename='assets' AND indexname LIKE '%hnsw' ORDER BY indexname;"
echo 'StudioVault schema and database roles ready.'
