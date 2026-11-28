# One-off Cloud Run Job image. It is not a long-running database service.
FROM postgres:16-alpine
WORKDIR /migration
COPY schema.sql /migration/schema.sql
COPY migrations/ /migration/migrations/
COPY cloud_roles.sql migrate.sh /migration/
USER postgres
ENTRYPOINT ["/bin/sh", "/migration/migrate.sh"]
