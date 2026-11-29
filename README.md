# StudioVault — CIS3100 final project

This is an in-progress implementation of the multimodal Smart Asset Management Platform. See [PROJECT_PLAN.md](PROJECT_PLAN.md) for the assignment mapping, cloud architecture and milestones. The original lab app remains in the parent directory.

## Local development

Start Docker Desktop with the Linux engine. From PowerShell in this directory:

```powershell
# If no .env exists yet, copy the example and set a unique database password.
if (-not (Test-Path .env)) { Copy-Item .env.example .env; notepad .env }
docker compose config --quiet
docker compose up --build -d
docker compose ps
```

Open http://localhost:8081. Register with a test email address. Local email goes only to the Mailpit inbox at http://localhost:8025 by default; enter the verification code, log in, and enroll a TOTP authenticator (e.g. Google Authenticator). The first administrator can be promoted by the trusted operator after verification and enrollment:

```powershell
docker compose exec app-processor php /app/public/initialize.php --admin=your-test-account@example.com
```

The local application is bound to loopback only. PostgreSQL is not exposed to the host. Mailpit is a local test service, not production SMTP. Only use sample data for this development stack. Rebuilding images does not erase the named volumes.

### Rebuild after source changes

The Dockerfiles copy source files into their images rather than bind-mounting the application code. PHP, CSS, and browser JavaScript changes require rebuilding and recreating `app-processor`; worker changes require rebuilding and recreating `ai-worker`. Use `docker compose up -d --build` when both have changed. Docker reuses unchanged layers and does not reset volumes. Use `docker compose up -d --build app-processor` for a web-only change. A plain `docker compose restart` restarts the existing image and does not incorporate edited source. Updated stylesheets use a versioned URL to avoid stale browser CSS. Sign out before reviewing the sign-in, registration and verification pages. Mailpit remains the default during local UI iterations.

### Switch from Mailpit to real email

Copy only your known-working SMTP settings from your previous lab into this project's private `.env`. Keep this file out of Git and do not paste credentials into chat:

```dotenv
SMTP_HOST=smtp.gmail.com
SMTP_PORT=587
SMTP_USER=your-sender-address
SMTP_PASSWORD=your-existing-app-password
```

If your previous settings use port 465, keep that port; PHPMailer selects implicit TLS for 465 and STARTTLS for the other real SMTP ports. Use your existing provider-approved app password, not your normal Google password. Apply the change with `docker compose up -d --force-recreate app-processor`. The local Mailpit container may remain running but will no longer receive app email. Test registration/resend and password recovery using your own test account.

### Batch uploads and storage limits

The library and individual project pages accept up to 10 files in a single selection. The browser uploads them sequentially as individual HTTP requests (maximum 20 MB per file), and the server independently validates and queues each file. An unsuccessful file does not discard the successful uploads. The default per-account limits are 100 assets and 500 MiB of stored files (`MAX_ASSETS_PER_USER`, `MAX_STORAGE_BYTES`); configurable in `.env`. The selection limit is a browser-side usability limit, not a security boundary. Server-side size and account storage/count limits apply to each request.

#### Accepted media formats (current implementation)

The server inspects actual file content using PHP Fileinfo; changing a file extension does not make its content acceptable. All uploads are limited to 20 MiB per file. No formats were added in the image-reference fix.

| Asset | Expected extensions | Allowed detected MIME type(s) | Verification |
|---|---|---|---|
| Image | `.jpg`, `.jpeg` | `image/jpeg` | AI processing confirmed |
| Image | `.png` | `image/png` | Source-supported; real AI test pending |
| Image | `.webp` | `image/webp` | Source-supported; real AI test pending |
| PDF | `.pdf` | `application/pdf` | AI summary and page preview confirmed |
| Audio | `.mp3` | `audio/mpeg` | AI summary and semantic retrieval confirmed |
| Audio | `.wav` | `audio/wav`, `audio/x-wav` | Source-supported; real AI test pending |
| Audio | `.ogg` | `audio/ogg` | Upload allowlist; end-to-end AI compatibility not yet verified |
| Audio | `.m4a` / audio-only MP4 | `audio/mp4` only | Conditional MIME acceptance; user's M4A test failed. `audio/x-m4a`, `video/mp4` and other detected types are not accepted. |

Other formats (e.g. HEIC, Nikon NEF/RAW, TIFF, GIF, DOCX, FLAC, AAC and video) are not on the current detected-MIME allowlist. Reference-image search accepts the same three image types and up to 20 MiB; the internal worker accepts the base64-expanded request and downsizes the image before sending it to the multimodal model. A reference image is a temporary query, not a new library asset.

### Asset previews

The worker generates a small JPEG thumbnail (maximum dimension 384 pixels) from JPEG, PNG and WebP images, or the first page of PDFs. It records PDF page counts. Audio displays an audio placeholder until AI-derived summaries/transcripts are available. Previews are stored in a separate named volume, `shared-previews`: the worker can write; the app can read. The authenticated preview endpoint checks ownership before returning a thumbnail. Previews are generated without external APIs, and previously completed assets are backfilled automatically when the queue is idle. Unsupported, encrypted, or damaged files may show a placeholder; original file verification and storage are unaffected. In Cloud Storage, thumbnails should use a distinct private prefix/bucket and be excluded from upload-finalize processing notifications.

### Gallery and navigation

The home page is a visual gallery with four recent project cards (up to three existing cover previews per project), twelve recent asset tiles, and direct links to the detailed library, asset and project pages. Pending/failed assets remain visibly labeled and update with the existing status polling. All gallery queries and preview routes remain owner-scoped. The desktop sidebar collapses to an accessible icon rail and remembers its state in the browser; on narrow screens it collapses into a vertical menu below the brand header. JavaScript-disabled navigation remains available. The workspace no longer displays its local/cloud mode badge; local metadata-only mode still shows its useful AI availability notice. New audio processing reads optional duration from file metadata using Mutagen, without additional AI calls; existing audio or unrecognized duration shows file size until processing supplies duration. No schema migration or reprocessing is required.

### Live processing feedback

Workspace lists and asset details check the authenticated, owner-scoped status endpoint every five seconds only while visible assets are queued or processing. Batch uploads automatically refresh the list and track each accepted file separately. State changes refresh the affected display fragments without reloading the page or clearing edit forms. Hidden tabs pause polling, and completed/failed jobs stop polling. These requests only read PostgreSQL; they do not requeue jobs or call Vertex AI. A manual refresh remains a fallback. Asset tables have a dedicated horizontally scrollable region and wrap complete summaries instead of clipping them.

### Smart Search relevance and thumbnails

The search candidate query retrieves up to 20 owner-scoped vector neighbors, not 20 definite matches. One-word semantic text searches prioritize direct, stemmed keyword matches in filenames and AI summaries/tags/transcripts; other vector neighbors remain collapsed as broader suggestions. Descriptive and cross-modal searches apply initial model-specific similarity cutoffs and near-best score margins, with weaker candidates available separately. Similarity is not a probability or a guaranteed classification. Existing generated thumbnails and PDF page counts are reused in search results. No extra Vertex AI calls are made by the relevance filter or by expanding broader candidates. Run `docker compose exec -T app-processor php /app/public/includes/search_relevance_test.php` to check the sample ranking regression without spending AI credits.

For 1408-dimensional text-to-image/text queries, the search retrieves separate pools of up to 20 actual image embeddings and 20 text-derived PDF/audio embeddings. Their cosine scores are not assumed to be calibrated against one another. Visual candidates are ranked against other images; PDF/audio assets enter Best matches only when their filename, summary, tags or transcript directly match the query (using PostgreSQL full-text matching). Other candidates remain available in the collapsed broader list. Use the 768-dimensional semantic text mode for paraphrased document/audio discovery. This is an application-side ranking change; existing vectors and media do not need to be regenerated. Image-reference and semantic-text ranking remain unchanged.

The web container retains `/healthz` for local Compose checks and also serves `/health` for external Cloud Run verification. Both are lightweight process checks, not full database/AI health tests.

### Optional local Vertex AI mode (consumes GCP credits)

The default Compose configuration uses only local metadata verification. To enable real analysis, first create/select a billing-enabled student Google Cloud project, enable the Vertex AI API, and sign in using Google Cloud CLI Application Default Credentials (ADC). Do not create or share a long-lived service account key. Authenticate through the official Google sign-in flow. Configure the following non-secret settings in `.env`, with the local ADC file path (usually `%APPDATA%\gcloud\application_default_credentials.json` on Windows; use the actual path with forward slashes). Keep the ADC file outside this repository and do not upload it anywhere.

For the selected Google Cloud project, the PowerShell helper `Start-VertexLocal.ps1` is the preferred activation route. In your normal PowerShell terminal, install the Google Cloud CLI if needed and run:

```powershell
gcloud.cmd auth login
gcloud.cmd config set project YOUR_GCP_PROJECT_ID
gcloud.cmd services enable aiplatform.googleapis.com --project=YOUR_GCP_PROJECT_ID
gcloud.cmd auth application-default login
gcloud.cmd auth application-default set-quota-project YOUR_GCP_PROJECT_ID
cd PATH_TO_STUDIOVAULT
.\Start-VertexLocal.ps1
```

The helper checks the specified project number, billing status, API state and credential file existence. It sets the required non-secret variables in the current PowerShell session and validates the Compose overlay before starting it. It will not activate Vertex mode while any assets are queued or processing. It does not provision any hosting resources and does not read or print the credentials. Configure project-scoped billing alerts first; the development target is a limited amount and review the remaining student credit balance. Upload only one small sample at a time and check the result before proceeding. Do not automatically analyze the existing library.

After activation, inspect the worker logs with `docker compose -f compose.yaml -f compose.vertex.yaml logs --tail 100 ai-worker` from the same PowerShell session. Existing local assets can be analyzed with the explicit Analyze with Vertex AI button. Start with a small JPEG, a one-page PDF and a short WAV/MP3. Confirm descriptions, tags, transcripts, embeddings and Smart Search. Return to metadata-only mode with the base Compose file if any model or authentication error arises.

```dotenv
GOOGLE_CLOUD_PROJECT=your-project-id
GOOGLE_CLOUD_LOCATION=global
MULTIMODAL_REGION=us-central1
GEMINI_MODEL=gemini-3.5-flash
TEXT_EMBEDDING_MODEL=gemini-embedding-001
VERTEX_ADC_FILE=C:/Users/YOUR_USER/AppData/Roaming/gcloud/application_default_credentials.json
```

Verify model availability, regional support, billing, and API permissions before enabling this overlay. Activate it only when ready to spend credits:

```powershell
docker compose -f compose.yaml -f compose.vertex.yaml up --build -d
```

Test one small JPEG, PDF and WAV/MP3 using non-sensitive media. Check the AI worker logs and asset details for real summaries, tags, transcript and embedding results. Previously verified local assets can be queued for AI analysis from their details page, so you do not need to re-upload those files. Smart Search supports a 768-dimensional semantic text query and 1408-dimensional cross-modal text/image queries. Avoid repeatedly clicking search or reprocessing large batches during testing. To return to metadata-only mode, run `docker compose -f compose.yaml up -d --force-recreate app-processor ai-worker`.

The overlay's internal embedding endpoint is not exposed to the host. Cloud Run integration will require separately authenticated service-to-service requests and a private worker; the local embedding server is not the production Pub/Sub implementation.

## Cloud-native implementation

The hosted app and private worker are deployed, and the user has verified real SMTP/2FA, uploads, previews, Vertex AI processing, search and administrator bootstrap. See [GCP_SETUP.md](GCP_SETUP.md) for the reproducible provision/deploy/pause instructions and Stage C for the main-branch Cloud Build pipeline. `cloudbuild.yaml` builds and tests both runtime images before publishing revision-tagged images and updating the existing services; the cloud trigger and its first successful build still require verification. Database migrations remain a separate controlled job. Local setup below remains independent of the hosted database.

The local stack continues to use `ENV_MODE=local`; it does not require Cloud Storage, Pub/Sub, Cloud SQL or Cloud Run. In `ENV_MODE=gcp`, the PHP app obtains short-lived access and ID tokens from the attached Cloud Run service identity. It stores originals with immutable object keys `uploads/<asset-id>` and uses authorized reads for downloads and previews. The public web app still checks the signed-in asset owner before serving any file. The private bucket must not allow public access.

The cloud app commits the asset record before uploading the GCS object. A bucket `OBJECT_FINALIZE` notification filtered to `uploads/` activates the private worker through authenticated Pub/Sub push at `/pubsub`. The worker validates the event's bucket, object key and generation, locks and claims the matching record, downloads that exact generation into temporary space, invokes Vertex AI, writes its optional thumbnail under `previews/`, then persists the structured results and embeddings in PostgreSQL. Terminal duplicates and unrelated notification types are acknowledged without processing; an actively leased job is retried later; failed processing is bounded to three attempts. This is idempotent state handling, not a guarantee of exactly-once external model calls after a crash during processing.

The same private worker exposes `/embed` for authenticated application search queries. The app-side Cloud Run identity token must have the worker service URL as its audience. Do not grant unauthenticated access to the worker. Pub/Sub push requires its own invoker identity; worker and app runtime identities need only their respective storage, database, Vertex and invocation permissions. Use Cloud SQL with the same PostgreSQL schema, including the `object_generation` column, and apply schema migrations before launching services. Do not point the cloud worker at the local database or existing local uploads without a migration.

| Setting | App | Worker |
|---|---|---|
| `ENV_MODE=gcp` | Required | Required |
| `AI_PROVIDER=vertex` | Required | Required |
| `DB_HOST` | Cloud SQL Unix socket dir | Cloud SQL Unix socket dir |
| `DB_NAME`, `DB_USER`, `DB_PASSWORD` | Secret-injected credentials | Secret-injected credentials |
| `GCS_BUCKET` | Private bucket | Same private bucket |
| `WORKER_URL` | Private Cloud Run `https://…run.app` service URL | Not needed |
| `GOOGLE_CLOUD_PROJECT` | Required for recovery publishing | Required for Vertex AI |
| `PUBSUB_TOPIC` | Required for recovery publishing (topic name, not full path) | Not needed |
| Model/region settings | Not needed | Required for Vertex AI |

Offline regression tests: `python -m unittest -v test_cloud_events test_search_server test_worker` from `worker/` checks the notification parser, duplicate/lease/attempt decisions, reference limits, shared embedding dispatch and local processing. `docker compose exec -T app-processor php /app/public/includes/cloud_helper_test.php` checks the PHP object names and response handling without external calls. Rebuild the existing local stack and rerun the known working image/PDF/audio flows before enabling cloud mode. Real GCS/Pub/Sub integration, Cloud Run IAM, production SMTP and CI/CD still require work; no public deployment has been made.

### Cloud recovery

Cloud-mode asset details offer an owner-scoped retry for failed assets and a cloud-upload check for queued assets after two minutes. Recovery verifies the immutable GCS object's size and generation before atomically requeuing the DB record and republishing its notification to the configured Pub/Sub topic. Missing objects are not sent to Vertex; the original must be uploaded again. The app identity needs only topic-level publisher rights in addition to its storage and worker-invocation permissions. A fresh claim token fences writes from stale worker attempts, including across manual retry resets. Uncertain publication is recoverable if the notification was actually delivered; successful assets are not eligible for recovery. Apply `db/migrations/003_cloud_retry.sql` before enabling the hosted cloud worker; existing local databases are not affected by this optional cloud path. Live cloud recovery tests remain pending.

### Shared sessions and persistent throttling

Cloud mode automatically enables PostgreSQL-backed PHP sessions and request throttling. Sessions store a hashed session ID and an encoded server-side payload (not encryption), use an advisory lock to serialize writes from different replicas, expire after 30 minutes of inactivity, and retain the existing strict-mode ID rotation and auth-version checks. Cloud cookies are `Secure`, `HttpOnly` and `SameSite=Lax`, even when HTTPS terminates before Nginx. HSTS is emitted in GCP mode. Rate-limit counters use atomic database upserts and survive container recreation, with account/email scopes and conservative peer limits. The app does not trust arbitrary forwarded-IP headers; Cloud Run may share a proxy peer, so peer caps may affect multiple anonymous users. Keep the database private. Use small Cloud Run max-concurrency/instance settings to avoid exhausting Cloud SQL connections; the app opens a separate DB connection for the session store.

To test these features without creating cloud resources, apply the **additive** migration to the running local database (it creates the new tables, and adds the object-generation column if missing):

```powershell
Get-Content -Raw .\db\migrations\002_cloud_auth.sql | docker compose -f compose.yaml -f compose.vertex.yaml exec -T database sh -c 'exec psql -v ON_ERROR_STOP=1 -U "$POSTGRES_USER" -d "$POSTGRES_DB"'
$env:SESSION_BACKEND = 'database'
$env:RATE_LIMIT_BACKEND = 'database'
docker compose -f compose.yaml -f compose.vertex.yaml up -d --build app-processor
docker compose -f compose.yaml -f compose.vertex.yaml exec -T app-processor php /app/public/includes/cloud_auth_test.php
```

Sign in again after changing session backend. Recreate the app with `docker compose -f compose.yaml -f compose.vertex.yaml up -d --force-recreate app-processor`, then verify the same authenticated browser session remains active. Check logout, password recovery, TOTP login and admin permissions. The PHP test uses only random test session/rate keys and removes them; does not call Vertex or send email. To revert the local test flags, set `SESSION_BACKEND=file`, `RATE_LIMIT_BACKEND=session` and recreate the app; no data reset is needed. For fresh databases the main schema already contains these tables.

## Manual acceptance checks

1. Confirm registration, email verification, password sign-in followed by TOTP, and logout. Try a normal user accessing Administration and confirm access is denied.
2. Create a commission project with a due date, select a small JPEG, PDF and WAV/MP3 in one batch, and refresh the library to observe `queued`, `processing`, and `ready` states. Check the worker logs (`docker compose logs ai-worker`). The default local result is a checksum and metadata, not an AI result. Open the asset details and try changing its project. Edit the commission status and verify all linked assets appear.
3. Try an unsupported file; it should not become an asset. Try a file larger than 20 MB; it should be rejected. Download an owned asset.
4. Register a second test user and verify that the first user's projects, assets and download URLs are unavailable to the second. Request admin access; approve the request using the trusted administrator account, and verify revocation.
5. Restart services without deleting volumes. Verify the account and assets remain. Don't use `docker compose down -v` unless you intentionally want to delete this new stack's data.
6. Check that every workspace page has the same green navigation and both admin and ordinary users see their permitted links. Verify profile editing, password recovery, and the single-file fallback if JavaScript is disabled.
7. Run the no-cloud worker unit tests and PHP syntax checks:

```powershell
docker compose exec -T ai-worker python -m unittest -v test_worker test_previews
docker compose exec -T app-processor sh -c 'find /app/public -name "*.php" -exec php -l {} \;'
```

## Implementation status

- Local pipeline confirmed by the user: site startup, account workflow, async asset upload reaching Ready, project creation, batch image upload, previews, updated navigation and auth UI, live processing and inline analysis feedback, and updated search results. Profile/project editing and private owner-scoped endpoints are implemented; formal two-account and failure regression remains pending.
- Real Vertex AI in the local stack is enabled and user-confirmed for JPEG and PDF analysis, MP3 audio summary, and semantic text search across file types. Image-reference search had a 5 MiB cap inconsistent with 20 MiB uploads; the app and worker limits are now aligned in source, pending runtime verification. Cross-modal image query results and full transcript display still need acceptance tests. Default local metadata mode does not make any AI calls.
- Pending runtime evidence: real SMTP delivery; PDF/audio and image query; MIME, size, quota, retry/rate-limit and access-control behavior; capture vector dimensions, HNSW and non-root container evidence. A passing Compose configuration check alone does not certify the stack.
- Pending cloud: database-backed sessions and persistent throttling, hardened production configuration, GCS, Pub/Sub, Cloud SQL, Cloud Run with private worker and IAM, CI/CD and actual deployment. Do not expose this development scaffold publicly yet.
