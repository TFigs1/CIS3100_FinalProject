-- Safe to apply to an existing local or cloud PostgreSQL database.
BEGIN;
ALTER TABLE assets ADD COLUMN IF NOT EXISTS object_generation TEXT;
CREATE TABLE IF NOT EXISTS studio_sessions (
    session_key CHAR(64) PRIMARY KEY,
    session_data TEXT NOT NULL,
    expires_at TIMESTAMPTZ NOT NULL
);
CREATE INDEX IF NOT EXISTS studio_sessions_expiry ON studio_sessions(expires_at);

CREATE TABLE IF NOT EXISTS studio_rate_limits (
    scope_key CHAR(64) PRIMARY KEY,
    hits INTEGER NOT NULL CHECK (hits >= 1),
    expires_at TIMESTAMPTZ NOT NULL
);
CREATE INDEX IF NOT EXISTS studio_rate_limits_expiry ON studio_rate_limits(expires_at);
COMMIT;
