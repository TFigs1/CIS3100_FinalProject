-- Additive migration. The feature is opt-in per deployment and per listing.
BEGIN;
ALTER TABLE users ADD COLUMN IF NOT EXISTS studio_preference VARCHAR(8) NOT NULL DEFAULT 'artist'
    CHECK (studio_preference IN ('artist','buyer'));
CREATE UNIQUE INDEX IF NOT EXISTS assets_showcase_owner_key ON assets (id, owner_id);

CREATE TABLE IF NOT EXISTS showcase_listings (
    id UUID PRIMARY KEY,
    asset_id UUID NOT NULL,
    owner_id BIGINT NOT NULL REFERENCES users(userid),
    title VARCHAR(100) NOT NULL CHECK (btrim(title) <> ''),
    creator_label VARCHAR(60) NOT NULL CHECK (btrim(creator_label) <> ''),
    description VARCHAR(500) NOT NULL CHECK (btrim(description) <> ''),
    is_public BOOLEAN NOT NULL DEFAULT FALSE,
    accepts_inquiries BOOLEAN NOT NULL DEFAULT FALSE,
    published_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    UNIQUE (asset_id, owner_id),
    FOREIGN KEY (asset_id, owner_id) REFERENCES assets(id, owner_id)
);
CREATE INDEX IF NOT EXISTS showcase_public_recent ON showcase_listings (published_at DESC, id) WHERE is_public;

CREATE TABLE IF NOT EXISTS showcase_inquiries (
    id UUID PRIMARY KEY,
    listing_id UUID NOT NULL REFERENCES showcase_listings(id),
    requester_id BIGINT NOT NULL REFERENCES users(userid),
    brief VARCHAR(1500) NOT NULL CHECK (btrim(brief) <> ''),
    state VARCHAR(16) NOT NULL DEFAULT 'pending' CHECK (state IN ('pending','accepted','declined')),
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    decided_at TIMESTAMPTZ,
    project_id BIGINT UNIQUE REFERENCES projects(id),
    UNIQUE (listing_id, requester_id),
    CHECK ((state = 'accepted') = (project_id IS NOT NULL)),
    CHECK ((state <> 'pending') = (decided_at IS NOT NULL))
);
ALTER TABLE showcase_inquiries ADD COLUMN IF NOT EXISTS creator_response VARCHAR(750);
CREATE INDEX IF NOT EXISTS showcase_inquiry_requester ON showcase_inquiries (requester_id, created_at DESC);

CREATE TABLE IF NOT EXISTS showcase_projects (
    id UUID PRIMARY KEY,
    project_id BIGINT NOT NULL,
    owner_id BIGINT NOT NULL,
    title VARCHAR(120) NOT NULL CHECK (btrim(title) <> ''),
    description VARCHAR(500) NOT NULL CHECK (btrim(description) <> ''),
    is_public BOOLEAN NOT NULL DEFAULT FALSE,
    published_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    UNIQUE (project_id, owner_id),
    FOREIGN KEY (project_id, owner_id) REFERENCES projects(id, owner_id)
);
CREATE INDEX IF NOT EXISTS showcase_projects_public_recent ON showcase_projects (published_at DESC, id) WHERE is_public;
COMMIT;
