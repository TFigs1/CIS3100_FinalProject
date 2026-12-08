-- Execute as the trusted migration identity against the dedicated StudioVault database.
-- Password values come from the job's Secret Manager-backed environment, not command-line arguments.
\set ON_ERROR_STOP on
\getenv app_password APP_DB_PASSWORD
\getenv worker_password WORKER_DB_PASSWORD
BEGIN;
SELECT 'CREATE ROLE studio_app LOGIN' WHERE NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname='studio_app') \gexec
SELECT 'CREATE ROLE studio_worker LOGIN' WHERE NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname='studio_worker') \gexec
ALTER ROLE studio_app PASSWORD :'app_password';
ALTER ROLE studio_worker PASSWORD :'worker_password';

-- Reject unexpected pre-existing elevated roles rather than silently using them.
DO $$
BEGIN
    IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname IN ('studio_app','studio_worker') AND (rolsuper OR rolcreaterole OR rolcreatedb OR rolreplication OR rolbypassrls)) THEN
        RAISE EXCEPTION 'Unexpected elevated runtime database role';
    END IF;
    IF EXISTS (SELECT 1 FROM pg_auth_members m JOIN pg_roles r ON r.oid=m.member WHERE r.rolname IN ('studio_app','studio_worker')) THEN
        RAISE EXCEPTION 'Unexpected runtime role membership';
    END IF;
END $$;

REVOKE CREATE ON SCHEMA public FROM PUBLIC;
GRANT CONNECT ON DATABASE studiovault TO studio_app,studio_worker;
GRANT USAGE ON SCHEMA public TO studio_app,studio_worker;
REVOKE ALL ON ALL TABLES IN SCHEMA public FROM studio_app,studio_worker;
GRANT SELECT,INSERT,UPDATE ON users,projects,assets TO studio_app;
GRANT SELECT,INSERT,UPDATE,DELETE ON studio_sessions,studio_rate_limits TO studio_app;
GRANT USAGE,SELECT ON SEQUENCE users_userid_seq,projects_id_seq TO studio_app;
GRANT SELECT,UPDATE ON assets TO studio_worker;
-- Showcase tables are created by migration 004 before role grants run.
GRANT SELECT,INSERT,UPDATE ON showcase_listings,showcase_inquiries,showcase_projects TO studio_app;
COMMIT;

SELECT grantee,table_name,privilege_type FROM information_schema.role_table_grants
WHERE grantee IN ('studio_app','studio_worker') ORDER BY grantee,table_name,privilege_type;
