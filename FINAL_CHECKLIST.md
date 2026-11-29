# StudioVault — final verification and evidence checklist

This is a student-demo checklist, not a claim of an awarded grade. The application and cloud infrastructure have been deployed and tested by the project owner. Refer to `README.md`, `PROJECT_PLAN.md`, and `GCP_SETUP.md` for implementation and operational instructions.

| Assignment area | Points | Evidence to retain for submission |
|---|---:|---|
| Containerization | 25 | Dockerfiles and Compose configuration; successful image builds; non-root runtime IDs; local stack running with persistent database and media volumes. |
| Asynchronous cloud architecture | 25 | Both Cloud Run service revisions; private worker IAM; Cloud Storage finalize notification and authenticated Pub/Sub subscription; upload status transitions and worker logs. |
| Vertex AI and Cloud SQL | 20 | JPEG, PDF and audio asset details showing actual AI summaries/tags/transcript where applicable; pgvector extension and two HNSW indexes; query and result screenshots. |
| IAM, security and CI/CD | 15 | Separate runtime and build service identities; secret-level IAM without showing secret values; email verification/2FA and RBAC; successful main-branch Cloud Build showing all build, test, push, deploy and health steps. |
| Functional application and resilience | 15 | Unsupported-file error, independent batch uploads, live asset status, search previews; passed mocked worker tests for duplicates, retries, simulated rate limits and failed state. |
| Advanced vector search | Included as applicable | 768-dimensional semantic text, 1408-dimensional cross-modal text/image and image-reference queries; show relevant matches and the database index evidence. |
| Commercialization extra credit | 20 | One meaningful artist/studio commission with client, due date, status, linked assets and search/retrieval workflow. |

## Confirmed runtime results

- Local stack: registration/login, Mailpit, TOTP, projects, batch uploads, thumbnail previews, live status and Vertex AI integration were tested. The cloud deployment is independent of the local environment.
- Hosted stack: real SMTP, registration, TOTP, login/logout, administrator bootstrap, role request/approval/revocation, and owner-only assets (including for administrators) were verified by the project owner.
- Hosted JPEG, PDF and MP3 processing, previews, text/image retrieval, cross-modal ranking and rejection of unsupported files were verified. M4A expansion remains deferred; other listed MIME types are supported in source but not all have been individually tested against live AI.
- Cloud Build automatically triggered on main pushes, built and tested both images, pushed versioned images, updated both services and passed the public `/health` smoke test. Synthetic failure/duplicate/rate-limit tests passed in the subsequent build; no real API rate-limit event or outage was deliberately induced.
- Cloud Run manual scale-to-zero and Cloud SQL stop/start were exercised successfully; the public service resumed and `/health` returned `ok`. Confirm an existing project and assets are still visible before collecting final screenshots.

## Final screenshot set

1. StudioVault sign-in and hosted dashboard, with the new icon visible.
2. Standard/pending/admin RBAC states and authorization result, without exposing private account details or secrets.
3. A commission project linked to JPEG, PDF and audio assets; library showing Ready states, summaries and previews.
4. Smart Search examples: semantic text, text-to-image/text and image-reference search; capture appropriate results.
5. Unsupported asset message and Cloud Build's passed resilience test output.
6. Cloud SQL migration evidence showing pgvector version and both named HNSW indexes; both Cloud Run services, Pub/Sub push and filtered Cloud Storage notification.
7. Successful Cloud Build execution triggered by a main-branch push; versioned images/revisions and health smoke test.

## Submission and hosting

- Insert the actual public URL and GitHub repository URL in the final submission rather than committing personal deployment identifiers here.
- Provide an architecture diagram showing public app, private worker, Cloud Storage notification, Pub/Sub, Cloud SQL, Vertex AI and SMTP.
- Record student credit balance and billing alerts privately. Minimum Cloud Run instances stay at zero; Cloud SQL compute is stopped only when intentionally pausing and when no processing is outstanding. Storage and other retained resources can still be billed.
- Resume the database first and both Cloud Run services second before the grading window. Verify login, a saved project, previews, search and `/health`; leave services online during grading. No scheduled shutdown during grading.
- Keep secrets, credentials, TOTP QR codes, verification codes, database passwords and personally identifying test data out of screenshots and the repository.

Remaining optional polish: verify new SVG branding in the deployed browser, a final narrow viewport/accessibility check, and possible future M4A support. Do not expand scope at the expense of a stable grading deployment.
