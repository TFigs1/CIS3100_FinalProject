<?php
declare(strict_types=1);

function showcaseEnabled(): bool {
    return getenv('STUDIO_SHOWCASE') === '1';
}
function showcaseHome(array $member): string {
    return showcaseEnabled() && ($member['studio_preference'] ?? '') === 'buyer' ? 'showcase.php' : 'dashboard.php';
}
function showcasePreference(string $value): ?string {
    return in_array($value, ['artist','buyer'], true) ? $value : null;
}
function showcaseImageType(string $mime): bool {
    return in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true);
}
function showcaseAssetUrl(string $asset): string {
    return 'showcase_manage.php?asset='.rawurlencode($asset).'#publish';
}
function requireShowcase(): void {
    if (!showcaseEnabled()) {
        http_response_code(404);
        exit('Showcase unavailable.');
    }
}
function showcaseId($value): bool {
    return is_string($value) && preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/D', $value) === 1;
}
function newShowcaseId(): string {
    $r = random_bytes(16);
    $r[6] = chr((ord($r[6]) & 15) | 64);
    $r[8] = chr((ord($r[8]) & 63) | 128);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($r), 4));
}
function showcaseText(string $value, int $limit): ?string {
    if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value)) { return null; }
    $value = trim($value);
    if ($value === '' || strlen($value) > $limit * 4) { return null; }
    $n = preg_match_all('/./us', $value);
    return $n !== false && $n <= $limit ? $value : null;
}
function showcasePreviewEligible(string $alias): string {
    // The alias is a fixed internal SQL alias, never request input.
    if (!in_array($alias, ['a'], true)) { throw new LogicException('Unknown asset alias.'); }
    return "$alias.status='ready' AND $alias.mime_type IN ('image/jpeg','image/png','image/webp') AND $alias.metadata->'preview'->>'available'='true'";
}
function showcaseStatement(PDO $db, string $sql, array $args = []): PDOStatement {
    $s = $db->prepare($sql);
    $s->execute($args);
    return $s;
}
function showcasePublic(PDO $db, ?string $id = null, string $query = '', ?int $project = null): array {
    $sql = 'SELECT l.id,l.title,l.creator_label,l.description,CASE WHEN l.accepts_inquiries THEN 1 ELSE 0 END AS accepting
            FROM showcase_listings l JOIN assets a ON a.id=l.asset_id AND a.owner_id=l.owner_id
            JOIN users u ON u.userid=l.owner_id
            WHERE l.is_public AND u.emailverified=1 AND u.totpsecret IS NOT NULL AND '.showcasePreviewEligible('a');
    if ($id !== null) { return showcaseStatement($db, $sql.' AND l.id=?', [$id])->fetch() ?: []; }
    $args = [];
    if ($query !== '') {
        $sql .= " AND strpos(lower(concat_ws(' ',l.title,l.creator_label,l.description)),lower(?)) > 0";
        $args[] = $query;
    }
    if ($project !== null) {
        $sql .= ' AND EXISTS (SELECT 1 FROM showcase_projects sp WHERE sp.project_id=a.project_id AND sp.owner_id=a.owner_id AND sp.project_id=? AND sp.is_public)';
        $args[] = $project;
    }
    return showcaseStatement($db,$sql.' ORDER BY l.published_at DESC,l.id LIMIT 48',$args)->fetchAll();
}
function showcasePublicProjects(PDO $db, ?string $id = null, string $query = ''): array {
    $sql = 'SELECT sp.id,sp.project_id,sp.title,sp.description FROM showcase_projects sp
        JOIN users u ON u.userid=sp.owner_id
        WHERE sp.is_public AND u.emailverified=1 AND u.totpsecret IS NOT NULL';
    if ($id !== null) { return showcaseStatement($db,$sql.' AND sp.id=?',[$id])->fetch() ?: []; }
    $args = [];
    if ($query !== '') {
        $sql .= " AND strpos(lower(concat_ws(' ',sp.title,sp.description)),lower(?)) > 0";
        $args[] = $query;
    }
    return showcaseStatement($db,$sql.' ORDER BY sp.published_at DESC,sp.id LIMIT 48',$args)->fetchAll();
}
function showcaseProjectListing(PDO $db, int $owner, int $project): array {
    return showcaseStatement($db,'SELECT id,title,description,CASE WHEN is_public THEN 1 ELSE 0 END AS visible
        FROM showcase_projects WHERE project_id=? AND owner_id=?',[$project,$owner])->fetch() ?: [];
}
function showcasePublishProject(PDO $db, int $owner, int $project, string $title, string $description): bool {
    return showcaseStatement($db,'INSERT INTO showcase_projects (id,project_id,owner_id,title,description,is_public)
        SELECT CAST(? AS uuid),id,owner_id,?,?,TRUE FROM projects WHERE id=? AND owner_id=?
        ON CONFLICT (project_id,owner_id) DO UPDATE SET title=EXCLUDED.title,description=EXCLUDED.description,
          is_public=TRUE,published_at=CASE WHEN showcase_projects.is_public THEN showcase_projects.published_at ELSE NOW() END',
        [newShowcaseId(),$title,$description,$project,$owner])->rowCount() === 1;
}
function showcaseUnpublishProject(PDO $db, int $owner, int $project): bool {
    return showcaseStatement($db,'UPDATE showcase_projects SET is_public=FALSE WHERE project_id=? AND owner_id=?',
        [$project,$owner])->rowCount() === 1;
}
function showcaseMediaId(PDO $db, string $id): ?string {
    $s = showcaseStatement($db, 'SELECT l.asset_id FROM showcase_listings l
        JOIN assets a ON a.id=l.asset_id AND a.owner_id=l.owner_id
        JOIN users u ON u.userid=l.owner_id
        WHERE l.id=? AND l.is_public AND u.emailverified=1 AND u.totpsecret IS NOT NULL AND '.showcasePreviewEligible('a'), [$id]);
    $value = $s->fetchColumn();
    return is_string($value) ? $value : null;
}
function showcasePublish(PDO $db, int $owner, string $asset, string $title, string $alias, string $description, bool $accepting): ?string {
    $s = showcaseStatement($db, 'INSERT INTO showcase_listings (id,asset_id,owner_id,title,creator_label,description,is_public,accepts_inquiries)
      SELECT CAST(? AS uuid),a.id,a.owner_id,?,?,?,TRUE,CAST(? AS boolean) FROM assets a WHERE a.id=? AND a.owner_id=? AND '.showcasePreviewEligible('a').'
      ON CONFLICT (asset_id,owner_id) DO UPDATE SET title=EXCLUDED.title,creator_label=EXCLUDED.creator_label,
        description=EXCLUDED.description,is_public=TRUE,accepts_inquiries=EXCLUDED.accepts_inquiries,
        published_at=CASE WHEN showcase_listings.is_public THEN showcase_listings.published_at ELSE NOW() END RETURNING id',
        [newShowcaseId(),$title,$alias,$description,$accepting?'true':'false',$asset,$owner]);
    $value = $s->fetchColumn();
    return is_string($value) ? $value : null;
}
function showcaseUnpublish(PDO $db, int $owner, string $listing): bool {
    return showcaseStatement($db, 'UPDATE showcase_listings SET is_public=FALSE,accepts_inquiries=FALSE WHERE id=? AND owner_id=?',
        [$listing,$owner])->rowCount() === 1;
}
function showcaseRequest(PDO $db, int $requester, string $listing, string $brief): bool {
    // Lock the listing for the duration of the statement so unpublish/request ordering is deterministic.
    $sql = 'WITH target AS (
        SELECT l.id FROM showcase_listings l JOIN assets a ON a.id=l.asset_id AND a.owner_id=l.owner_id
        JOIN users u ON u.userid=l.owner_id WHERE l.id=? AND l.owner_id<>? AND l.is_public AND l.accepts_inquiries
        AND u.emailverified=1 AND u.totpsecret IS NOT NULL AND '.showcasePreviewEligible('a').' FOR UPDATE OF l
      ) INSERT INTO showcase_inquiries (id,listing_id,requester_id,brief)
      SELECT CAST(? AS uuid),id,CAST(? AS bigint),? FROM target ON CONFLICT (listing_id,requester_id) DO NOTHING';
    return showcaseStatement($db, $sql, [$listing,$requester,newShowcaseId(),$requester,$brief])->rowCount() === 1;
}
function showcaseDecide(PDO $db, int $owner, string $inquiry, bool $accept, ?string $response = null): bool {
    $db->beginTransaction();
    try {
        $s = showcaseStatement($db, "SELECT i.id,l.title FROM showcase_inquiries i JOIN showcase_listings l ON l.id=i.listing_id
            WHERE i.id=? AND l.owner_id=? AND i.state='pending' FOR UPDATE OF i", [$inquiry,$owner]);
        $row = $s->fetch();
        if (!$row) { $db->rollBack(); return false; }
        $project = $accept
            ? (int)showcaseStatement($db, 'INSERT INTO projects(owner_id,name) VALUES (?,?) RETURNING id',
                [$owner,'Commission: '.$row['title']])->fetchColumn()
            : null;
        showcaseStatement($db, 'UPDATE showcase_inquiries SET state=?,decided_at=NOW(),project_id=?,creator_response=? WHERE id=?',
            [$accept?'accepted':'declined',$project,$response,$inquiry]);
        $db->commit();
        return true;
    } catch (Throwable $e) {
        if ($db->inTransaction()) { $db->rollBack(); }
        throw $e;
    }
}
function showcaseEligibleAssets(PDO $db, int $owner, ?string $selected = null): array {
    return showcaseStatement($db, 'SELECT a.id,a.original_name FROM assets a WHERE a.owner_id=? AND '.showcasePreviewEligible('a').
        ' ORDER BY a.id IS DISTINCT FROM CAST(? AS uuid),a.created_at DESC LIMIT 100', [$owner,$selected])->fetchAll();
}
function showcaseOwnedListings(PDO $db, int $owner): array {
    return showcaseStatement($db, 'SELECT id,title,creator_label,description,asset_id,
        CASE WHEN is_public THEN 1 ELSE 0 END AS visible,CASE WHEN accepts_inquiries THEN 1 ELSE 0 END AS accepting
        FROM showcase_listings WHERE owner_id=? ORDER BY published_at DESC LIMIT 100', [$owner])->fetchAll();
}
function showcaseInbox(PDO $db, int $owner): array {
    return showcaseStatement($db, 'SELECT i.id,i.brief,i.state,i.project_id,i.creator_response,l.title
        FROM showcase_inquiries i JOIN showcase_listings l ON l.id=i.listing_id WHERE l.owner_id=?
        ORDER BY i.created_at DESC LIMIT 100', [$owner])->fetchAll();
}
function showcaseOutbox(PDO $db, int $requester): array {
    return showcaseStatement($db, 'SELECT i.brief,i.state,i.creator_response,l.title,l.creator_label
        FROM showcase_inquiries i JOIN showcase_listings l ON l.id=i.listing_id WHERE i.requester_id=?
        ORDER BY i.created_at DESC LIMIT 100', [$requester])->fetchAll();
}
