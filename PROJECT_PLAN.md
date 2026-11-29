# CIS3100 final project plan

## Product: StudioVault (working title)

An AI-assisted media library and commission workspace for independent artists, photographers, and small creative studios. Upload photos of artwork, PDF specifications/invoices, and audio studio notes. AI produces searchable tags, summaries, transcripts, and embeddings. Organize assets into commission projects and track client, due date, and status. The additional project/commission offering is the proposed commercialization feature for the 20-point extra-credit opportunity; no payment processing or real client data is needed for the demonstration.

## Preserve the labs

This directory is a separate implementation inside the existing Git repository. The original PHP, Nginx, MySQL, account data, and `.env` remain unchanged. Reuse registration, email verification, password recovery, TOTP enrollment/validation, session invalidation, and RBAC approval/revocation. Migrate their schema and SQL to PostgreSQL; use new demo accounts, not a copy of private lab accounts. Never include the original database or credentials in build contexts.

## Rubric checklist

| Rubric | Points | Implementation and evidence |
|---|---:|---|
| Containerization | 25 | Multi-stage image builds, non-root runtime, Compose with persistent PostgreSQL and upload volume; demonstrate builds, health checks, user IDs. |
| Cloud architecture and eventing | 25 | App accepts upload without waiting for AI; GCS object-finalize notifications to Pub/Sub authenticated push; private Cloud Run worker, app on separate Cloud Run service; demonstrate state changes and duplicate event protection. |
| AI integration | 20 | Vertex AI Gemini via Google Gen AI SDK; validate JSON output by file type; write metadata/state to Cloud SQL PostgreSQL; show examples for image, PDF, audio. |
| DevOps and security | 15 | Separate service identities, least privilege, Secret Manager, Artifact Registry, main-branch CI/CD; demonstrate deployment and existing 2FA/RBAC. |
| Functional app | 15 | Upload validation, size limits, queued/processing/ready/failed status, retry/backoff; dashboard and search; demonstrate unsupported file rejection and retry. |
| Advanced search | Required to target full assignment | pgvector 768-dimensional text and 1408-dimensional multimodal embeddings; HNSW cosine indexes; text-to-text and shared-space image/text retrieval. |
| Extra credit | 20 | Commission workspace, project-linked assets, due dates and status; demo a studio project from upload to find and organize. |

## Architecture

Local: browser -> app-processor (Nginx/PHP-FPM) -> PostgreSQL with pgvector; app writes uploads to a shared named volume and queues jobs in PostgreSQL; Python ai-worker claims jobs asynchronously. A clearly labeled local metadata fallback demonstrates pipeline behavior without cloud credentials, not AI functionality.

Cloud: browser -> public app-processor (login required for assets) -> Cloud SQL and private GCS bucket; finalized objects -> Pub/Sub -> authenticated HTTPS push to private ai-worker Cloud Run service -> Vertex AI -> Cloud SQL. All uploads must be linked to a pre-created owner-scoped asset record. Worker verifies event identity/object and uses database state/leases and object generation to handle redelivery. Serve files only after owner/role checks; do not make bucket public. Both services use `ENV_MODE` to select local or GCP storage and processing.

## Work sequence

1. Local foundation: new Compose stack on port 8081; PostgreSQL schema, copied account UI/flows adapted to PostgreSQL, private media upload and queued worker, project list; validate account and pipeline behavior.
2. Cloud-ready security: persistent database-backed sessions and rate limits, secure-cookie behavior behind HTTPS, owner-scoped media access and role checks, secret injection, worker retries and structured logs. Test two distinct accounts and admin restrictions.
3. Native AI: real Vertex AI Gemini image tags/PDF summaries/audio transcripts, schema validation, 768-d text embeddings and 1408-d multimodal embeddings; add semantic and cross-modal search. Test with non-sensitive sample files. Pin supported model IDs after checking regional availability.
4. Cloud bootstrap: confirm student credit balance, billing project and permissions; budget alerts (not a spending cap), smallest suitable Cloud SQL PostgreSQL, one region, private bucket, Pub/Sub, separate app/worker identities, Artifact Registry. Configure SMTP for real verification. Provision paid resources only when local tests and cost estimate are ready.
5. Deploy: run schema migration as a one-off trusted job; deploy private worker, grant only Pub/Sub push service identity invocation, then deploy app; configure finalize notifications and authenticated push; verify end-to-end. Set scale-to-zero and maximum instances; Cloud SQL does not automatically scale to zero. Configure Cloud Build or GitHub Actions on main after deployment verification.
6. Submission: architecture diagram, README, test results, screenshots of RBAC, 2FA, successful uploads, unsupported input, worker results, semantic search, GCP resources, CI/CD, and extra-credit commission workflow. Record service URL and clean-up instructions.

## Agreed local-to-cloud transition

Local application, accounts, project workflow, asynchronous processing, previews, and updated UI are confirmed working by the user. Next, validate Vertex AI from the local Compose stack while keeping Mailpit active. Check the existing GCP project's resources and billing first to avoid unnecessary VM charges; verify the selected project and set budget alerts. Use three small non-sensitive sample assets (image, PDF, audio), then validate the 768- and 1408-dimensional embeddings and text/image retrieval. Do not automatically reanalyze the entire existing library. After the AI workflow is verified, complete the cloud-mode storage/event implementation and production account/session security, switch to real SMTP, and test it. Provision Cloud SQL and the remaining billable deployment infrastructure near the grading period, then deploy and run the public demo regression. The working student-credit target is a limited amount during development, preserving most of the reported available student credits balance for hosting. Alerts are monitoring, not a guaranteed spending cap. No resource changes are made by this planning update.

## Acceptance criteria

- Existing lab services and files have not been changed by the final-project work.
- New registration, email verification, TOTP, login/logout, password reset and admin request/approval still work; ordinary users see only their own media/projects.
- Images, PDFs and audio upload successfully; upload returns promptly; queued jobs eventually reach ready or failed; unsupported input is rejected.
- Cloud events don't cause duplicated processing outputs; reasonable retry limits, safe messages, no secrets in source or logs.
- Cloud services are independently deployed from images, SQL persists across container restarts, and only the app is public.
- Demonstrate real Gemini results and semantic/cross-modal retrieval before claiming AI credit; local placeholder results alone do not satisfy the rubric.
- At least one studio commission links multiple assets and has meaningful workflow fields.

## Progress audit — November 28, 2026

Status reflects the current source and the user's reported runtime observations, not a professor-assigned grade. The application runs locally against real Vertex AI. The Cloud Run/Cloud SQL/GCS/Pub/Sub deployment has not yet been built or provisioned.

| Rubric item | Points | Status |
|---|---:|---|
| Multi-stage Docker builds | 10 | Implemented; user rebuilt local images. Capture build evidence. |
| Secure non-root execution | 5 | Both custom app/worker images specify UID/GID 10001; capture runtime evidence. |
| Docker Compose orchestration | 10 | Locally confirmed. Persistent PostgreSQL, uploads, previews, Mailpit, and opt-in Vertex overlay. |
| Nonblocking design | 10 | Confirmed locally: uploads queue independently, worker processes asynchronously, live UI feedback. Cloud eventing remains to be verified. |
| Managed Cloud Run | 10 | Pending both app and private worker deployment. |
| Asynchronous Pub/Sub | 5 | Pending GCS finalize notifications, authenticated push and idempotent handling. |
| Vertex AI SDK | 10 | Real image summaries/tags and semantic text search confirmed by user; PDF/audio and image/cross-modal queries still need acceptance tests. |
| JSON schema/state management in Cloud SQL | 10 | JSON schema validation, local PostgreSQL persistence and status/retry implementation exist; Cloud SQL deployment and failure tests pending. |
| Secrets and IAM | 10 | Local environment configuration, ADC without key files in source, RBAC/TOTP and owner-scoped assets are implemented. Cloud Secret Manager, scoped runtime identities and security regression pending. |
| CI/CD on main merges | 5 | Pending Artifact Registry, Cloud Build or GitHub Actions and main-branch trigger. |
| Unsupported files/rate-limit resilience | 10 | MIME/size/account limits and bounded worker retry exist; formal validation, retry/429 and failure-recovery evidence pending. |
| Dashboard reflecting asset states | 5 | Locally confirmed; live queued/processing/ready feedback and results. |

Advanced search: pgvector columns (768 and 1408 dimensions) and HNSW cosine indexes are implemented. Semantic text search and improved direct-vs-broader ranking are user-confirmed; test image query, text-to-image and document retrieval, and record vector/index evidence. Extra credit: commission/project creation, linked assets, client, deadline and workflow status are implemented; demonstrate end-to-end commission offering, desk-to-cloud, for the 20-point opportunity.

**Latest acceptance update:** JPEG, PDF (`Water-Goblets.pdf`) and MP3 (`ShortAudioTest.mp3`) have returned Ready with genuine AI summaries. Text search across these formats has been confirmed. Reference-image queries against original camera files failed because the old reference cap was 5 MiB while the photographed assets are approximately 6 MiB. Both layers now allow 20 MiB in source and the search form selects image mode when a reference is chosen; retest against one existing image. M4A failed and remains a documented compatibility limitation, with no format expansion planned at this stage. PNG, WebP, WAV and OGG remain unverified against the live AI provider; capture full audio transcript evidence and test cross-modal text/image retrieval.

### Completed work

- Preserved the previous lab separately, migrated the final-project database to PostgreSQL/pgvector, and established the four-service local Compose configuration.
- Reused registration, email verification, password reset, TOTP, logout, RBAC, administrator request/approval/bootstrap, and owner-scoped access; added account/profile pages and unified StudioVault styling.
- Added the overview, media library, project and asset detail, commission tracking, keyword search and Smart Search navigation.
- Local asynchronous upload, independent worker, states/leases/retries, batch upload, per-file and per-account storage limits, shared media volume and thumbnail volume.
- Worker-generated image and first-page PDF previews/page counts, audio placeholder, automatic thumbnail backfill, private preview/download endpoints, search-card thumbnails.
- Vertex opt-in local mode authenticated to `YOUR_GCP_PROJECT_ID`, structured Gemini image analysis and tags, text and multimodal embedding implementation, semantic search, manual analysis of previously uploaded files, no automatic bulk reanalysis.
- Live processing/status polling with hidden-tab and terminal-state stop behavior, automatic batch/library/result updates, inline Analyze action and feedback. User confirmed live updates and corrected Analyze flow.
- Search relevance fix: direct keyword matches first, broader candidates collapsed, descriptive search similarity grouping. User confirmed expected vase results and previews.

### Remaining backlog in priority order

1. **P0 — finish small local AI and rubric acceptance tests:** real PDF summary, short WAV/MP3 transcription, textual and image cross-modal query, exact vector dimensions and index existence, one unsupported/oversized file, mixed batch partial success, bounded failure and retry (mock rate limit instead of deliberately flooding paid API), PNG/PDF preview/page count, narrow viewport and no-JS fallback. Capture screenshots and logs.
2. **P0 — cloud source implementation (started):** mode-aware private GCS upload/download/preview, Cloud Run worker HTTP routes for Pub/Sub finalize and query embeddings, generation validation, leased/idempotent claims and bounded retries, owner-scoped recovery for failed and stale queued uploads, and unique claim-token fencing implemented in source. Local modes retained; offline tests cover event decisions and query dispatch; user confirmed the previous local regression. Live GCS/Pub/Sub/Cloud SQL/Cloud Run behavior and IAM remain unverified. See GCP_SETUP.md for staged resource provisioning. No resources provisioned in this iteration.
3. **P0 — production auth/security (started):** database-backed shared sessions, persistent rate limits, secure Cloud Run cookies/HSTS, generic error logging and additive schema migration implemented. User confirmed authenticated session persisted across app-container recreation. Capture DB session/throttle test output and two-account RBAC/owner isolation evidence. Complete least-privilege roles, DB/SMTP Secret Manager configuration, and production error/usage limits before public deployment.
4. **P0 — cloud provisioning and deployment:** review billing alerts and actual credits, confirm grading-period duration, use `us-east1` for regional hosting/storage/database/registry, leave the tested Vertex model endpoints unchanged, create private GCS storage, Pub/Sub topic/subscription, Artifact Registry, smallest appropriate Cloud SQL PostgreSQL (pgvector), migration/initial admin bootstrap, app/worker service accounts, deploy public app and private worker on Cloud Run; test end to end. Leave stopped prior VM alone.
5. **P0 — actual mailer:** switch from Mailpit to known SMTP configuration when cloud deployment is ready, verify registration email, reset email and TOTP login; never publish credentials.
6. **P0 — CI/CD:** review Git status, commit final-project source without secrets or lab artifacts, configure build and delivery on main merges, verify traceable Artifact Registry images and pipeline execution.
7. **P0 — submission:** grading-rubric evidence matrix, architecture diagram, deployed URL, setup/usage/teardown instructions, tests/screenshots, extra-credit commission flow, cost monitor/delete or stop resources after grading as authorized.
8. **P1 — UI polish:** confirm full summaries scroll/wrap in half-screen layouts, validate accessible focus on analysis completion, review empty states/keyboard navigation and responsive cards. No new UI feature is required before cloud migration unless testing uncovers a blocker.

### Current blockers and constraints

Stage A was confirmed by the user: APIs enabled, three runtime/push identities created, private `us-east1` bucket with public-access prevention and uniform access, Pub/Sub topic, scoped roles, and empty `us-east1` Docker registry. Migration image and SQL for separate app/worker PostgreSQL roles are now prepared. Next push revision-tagged app/worker/migrator images; review current credit/grading duration before provisioning Cloud SQL. The reported prior VM remains untouched.

The user installed and authenticated the Google Cloud CLI via `gcloud.cmd`, enabled Vertex AI, and confirmed real image analysis and search. The student project is selected locally; review remaining credits and budget alert configuration before provisioning. The prior Compute Engine VM is stopped according to the user. Agent terminal access to Docker remains denied; the user rebuilds from normal PowerShell with the Vertex Compose overlay. Mailpit stays active until real SMTP is configured. No new hosting infrastructure has been provisioned. The final-project directory is currently untracked in the broader Git repository; review and commit only appropriate project files before CI/CD.

## Cloud acceptance update — November 28, 2026

The preceding audit is historical. Both Cloud Run services, Cloud SQL with pgvector 0.8.7 and both HNSW indexes, private Cloud Storage, authenticated Pub/Sub push, Artifact Registry, scoped IAM and database/SMTP secrets are deployed. The user confirmed registration, real email, TOTP, login/logout, administrator bootstrap, project creation, retroactive project assignment, individual and batch upload, unsupported-file messaging, JPEG/PDF/MP3 AI results, previews, live states, semantic and image search. Formal two-account RBAC/owner isolation, recovery, CI/CD and pause/resume evidence still need completion.

- **P0 — cross-modal result relevance:** fix 1408-dimensional text queries so text-derived audio/PDF scores do not suppress actual image matches. Use independent candidate pools; require direct metadata evidence for text-derived best matches; retain broader suggestions. Retest on the hosted library without re-embedding existing assets.
- **P0 — remaining cloud verification and CI/CD:** finish the two-account access-control and recovery checks, configure the main-branch build/deploy trigger, verify new revisions and preserve database/storage, demonstrate pause/resume, collect grading evidence.
- **P1 — external health endpoint:** retain `/healthz` for Compose and add `/health` for Cloud Run checks.
- **P1 — branding:** design an original StudioVault safe/vault icon containing creative studio/art imagery; use one cohesive mark to replace the `[SV]` header placeholder and provide a favicon. Defer artwork until functional work is complete.
- **P1 — optional audio format expansion and responsive UI polish.** Keep current MIME support unchanged until after functional verification.

**Follow-up:** User confirmed the deployed cross-modal ranking correction and the external `/health` response. `cloudbuild.yaml` now defines revision-tagged app/worker builds, offline PHP/Python checks, Artifact Registry pushes, in-place Cloud Run service updates, and a public health smoke test. Configure the dedicated scoped build identity and main-branch trigger using Stage C in GCP_SETUP.md; live CI/CD execution remains pending. Remaining acceptance evidence: two-account RBAC/owner isolation, failure recovery, pause/resume, and grading documentation; logo/favicon remains deferred.

**Cloud RBAC and first CI/CD execution:** User verified two-account administrator requests, approval, revocation and the corresponding standard, pending and administrator permissions. Verify owner-only asset/project visibility separately if not already included in that test. The first main-branch Cloud Build ran successfully through the app image build; the worker image build failed because its multi-source Dockerfile COPY destination lacked a trailing slash. The destination is now `./` for Docker builder compatibility. No image was pushed or deployed by the failed pipeline; retest the trigger with this commit.

**Second CI/CD execution:** Push to main automatically triggered Cloud Build. Both container builds, offline test suites, Artifact Registry pushes and Cloud Run service updates passed. The final smoke test failed solely because the Cloud SDK slim image did not provide `python3` on PATH. Resolve the actual service URL in the SDK step and perform the HTTP check in a dedicated Python image via the shared Cloud Build workspace. Retest end-to-end; live deployment previously succeeded even though overall build status was failed.

**CI/CD acceptance:** User confirmed the corrected end-to-end Cloud Build succeeded after splitting URL resolution and the Python smoke test. The pipeline is now verified on a push to main, including test gates, revision-tagged publishing, both Cloud Run deployments and public health verification. Added synthetic worker HTTP tests for rate-limit responses, terminal failures, duplicate notification acknowledgment and the bounded attempt count; no paid Vertex calls are made. These new checks still need to run in Cloud Build or a local rebuilt worker. Remaining P0: owner isolation if not already verified, pause/resume and final submission evidence. Do not intentionally break the live worker or flood the AI API to generate failure screenshots.

**Final functionality acceptance:** User confirmed the build with mocked resilience checks succeeded, cross-account asset access is isolated for both standard users and administrators, and both Cloud Run services and Cloud SQL were successfully paused and resumed. The service returned a stopped message while disabled; the database restarted and the restored public `/health` endpoint returned `ok`. The original StudioVault safe-and-art SVG mark now replaces the `SV` placeholders in both shared layouts and serves as the favicon. Verify the visual result after the next CI/CD build. Remaining: final grading evidence and submission; optional format expansion and wider responsive review remain deferred.

**Final UI refinement:** User confirmed the logo/favicon deployment and approved a visual Gallery homepage with a collapsible vertical sidebar (not a horizontal navbar). Gallery cards reuse owner-checked thumbnails and provide minimal metadata, quick upload/project actions, links to detailed views and live pending/failed feedback. The production mode badge is removed. Optional audio duration is read locally during processing; old audio falls back to size. No database migration, re-embedding or new cloud resource is needed. Verify desktop/mobile navigation, gallery project counts/cover images, pending updates, audio duration and existing workflows before collecting submission screenshots.
