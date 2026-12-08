# StudioVault Google Cloud provisioning

This staged setup keeps the local application working and delays continuously billed database resources until deployment. Do not run commands against a different project, delete prior lab resources, or place credential values in Git. Review the student credit balance and alerts first. The following commands use `gcloud.cmd` in the authenticated PowerShell terminal. The deployment region is `us-east1` (South Carolina), closer to the project's East Coast audience. Keep Cloud Run, Cloud SQL, Storage and Artifact Registry in that region. Gemini remains on `global` and the existing working multimodal embedding endpoint remains `us-central1` until an alternative endpoint has been explicitly verified; model endpoints are independent of resource placement.

## Stage A — base resources and IAM

Run each block once and stop on unexpected errors. Existing resources with the same name should be inspected, not blindly recreated. These commands do not create a VM, Cloud SQL instance, or Cloud Run service. Storage, messaging and artifact operations can still incur usage charges.

```powershell
$Project = $env:GOOGLE_CLOUD_PROJECT
if (-not $Project) { $Project = Read-Host 'Google Cloud project ID' }
$ProjectNumber = (gcloud.cmd projects describe $Project --format='value(projectNumber)' | Out-String).Trim()
if ($LASTEXITCODE -ne 0 -or $ProjectNumber -notmatch '^\d+$') { throw 'Project check failed' }
$Region = 'us-east1'
$Bucket = "$Project-studiovault-$ProjectNumber"
$Topic = 'studiovault-uploads'
$Registry = 'studiovault'
$AppSA = "studiovault-app@$Project.iam.gserviceaccount.com"
$WorkerSA = "studiovault-worker@$Project.iam.gserviceaccount.com"
$PushSA = "studiovault-push@$Project.iam.gserviceaccount.com"
gcloud.cmd billing projects describe $Project --format='value(billingEnabled)'
```

Confirm the selected project/number and billing state before continuing.

```powershell
gcloud.cmd services enable run.googleapis.com sqladmin.googleapis.com storage.googleapis.com pubsub.googleapis.com artifactregistry.googleapis.com secretmanager.googleapis.com cloudbuild.googleapis.com iam.googleapis.com aiplatform.googleapis.com --project=$Project

gcloud.cmd iam service-accounts create studiovault-app --display-name='StudioVault web app' --project=$Project
gcloud.cmd iam service-accounts create studiovault-worker --display-name='StudioVault AI worker' --project=$Project
gcloud.cmd iam service-accounts create studiovault-push --display-name='StudioVault Pub/Sub invocation' --project=$Project

gcloud.cmd storage buckets create "gs://$Bucket" --project=$Project --location=$Region --uniform-bucket-level-access --public-access-prevention
gcloud.cmd pubsub topics create $Topic --project=$Project
gcloud.cmd artifacts repositories create $Registry --repository-format=docker --location=$Region --project=$Project --description='StudioVault container images'
```

Grant scoped permissions. The runtime app and worker get object creation and reading only at the dedicated private bucket (no delete/admin role); only the worker receives Vertex AI access. The app gets publisher permission on the dedicated topic for explicit recovery requests. Both services need Cloud SQL connector permission. The push identity receives the worker's Cloud Run Invoker role only after the private worker is deployed.

```powershell
gcloud.cmd storage buckets add-iam-policy-binding "gs://$Bucket" --member="serviceAccount:$AppSA" --role=roles/storage.objectCreator
gcloud.cmd storage buckets add-iam-policy-binding "gs://$Bucket" --member="serviceAccount:$AppSA" --role=roles/storage.objectViewer
gcloud.cmd storage buckets add-iam-policy-binding "gs://$Bucket" --member="serviceAccount:$WorkerSA" --role=roles/storage.objectViewer
gcloud.cmd storage buckets add-iam-policy-binding "gs://$Bucket" --member="serviceAccount:$WorkerSA" --role=roles/storage.objectCreator
gcloud.cmd pubsub topics add-iam-policy-binding $Topic --member="serviceAccount:$AppSA" --role=roles/pubsub.publisher --project=$Project
gcloud.cmd projects add-iam-policy-binding $Project --member="serviceAccount:$AppSA" --role=roles/cloudsql.client --condition=None
gcloud.cmd projects add-iam-policy-binding $Project --member="serviceAccount:$WorkerSA" --role=roles/cloudsql.client --condition=None
gcloud.cmd projects add-iam-policy-binding $Project --member="serviceAccount:$WorkerSA" --role=roles/aiplatform.user --condition=None
```

Verify base resources:

```powershell
gcloud.cmd storage buckets describe "gs://$Bucket"
gcloud.cmd pubsub topics describe $Topic --project=$Project
gcloud.cmd artifacts repositories describe $Registry --location=$Region --project=$Project
gcloud.cmd iam service-accounts list --project=$Project
```

## Stage B1 — build and publish versioned container images (no Cloud SQL yet)

Once Stage A has succeeded, build from the final-project repository root using the same authenticated PowerShell terminal. The source includes three images: the web app, private worker, and one-off database migration job. The migration image does not contain a database or credentials. Image storage may incur Artifact Registry charges; building locally avoids a paid hosted build during this initial setup.

```powershell
$ImageBase = "$Region-docker.pkg.dev/$Project/$Registry"
$Tag = (git rev-parse --short HEAD | Out-String).Trim()
if ($LASTEXITCODE -ne 0 -or -not $Tag) { throw 'Git revision unavailable' }
gcloud.cmd auth configure-docker "$Region-docker.pkg.dev"

docker build --platform linux/amd64 -t "${ImageBase}/app:${Tag}" .\web
if ($LASTEXITCODE -ne 0) { throw 'App build failed' }
docker push "${ImageBase}/app:${Tag}"
if ($LASTEXITCODE -ne 0) { throw 'App push failed' }

docker build --platform linux/amd64 -t "${ImageBase}/worker:${Tag}" .\worker
if ($LASTEXITCODE -ne 0) { throw 'Worker build failed' }
docker push "${ImageBase}/worker:${Tag}"
if ($LASTEXITCODE -ne 0) { throw 'Worker push failed' }

docker build --platform linux/amd64 -t "${ImageBase}/migrator:${Tag}" .\db
if ($LASTEXITCODE -ne 0) { throw 'Migration image build failed' }
docker push "${ImageBase}/migrator:${Tag}"
if ($LASTEXITCODE -ne 0) { throw 'Migration image push failed' }

gcloud.cmd artifacts docker images list $ImageBase --include-tags --project=$Project
```

Save the image tag for later deployment. Stop here while confirming the current credit balance and grading-period duration. The repository should now contain three images under the same revision tag. Do not add or upload `.env`, Google credentials, test data, or media files to any image.

## Stage B2 — create the small Cloud SQL instance

The user confirmed that a roughly one-week grading window and the available student credits allow a small database. Check that all three Stage B1 images are present before starting the recurring database compute cost. Use the Enterprise edition explicitly (PostgreSQL 16 otherwise defaults to Enterprise Plus). The initial configuration is a single-zone `db-f1-micro` instance with 10 GB SSD, no high availability, and a capped storage size. It is suitable for a small course demo, not a production availability target. Monitor memory, connections and storage; upgrade only if necessary.

```powershell
$SqlInstance = 'studiovault-db'
$DbName = 'studiovault'
gcloud.cmd artifacts docker images list $ImageBase --include-tags --project=$Project
gcloud.cmd sql instances list --project=$Project
```

If the instance does not already exist and the app/worker/migrator images are present, create it:

```powershell
gcloud.cmd sql instances create $SqlInstance --project=$Project --region=$Region --database-version=POSTGRES_16 --edition=ENTERPRISE --tier=db-f1-micro --availability-type=ZONAL --storage-type=SSD --storage-size=10 --no-storage-auto-increase --assign-ip --deletion-protection
if ($LASTEXITCODE -ne 0) { throw 'Cloud SQL creation failed; inspect the existing instance before retrying.' }
gcloud.cmd sql databases create $DbName --instance=$SqlInstance --project=$Project
if ($LASTEXITCODE -ne 0) { throw 'Database creation failed; inspect the instance before retrying.' }
$ConnectionName = (gcloud.cmd sql instances describe $SqlInstance --project=$Project --format='value(connectionName)' | Out-String).Trim()
if ($LASTEXITCODE -ne 0 -or -not $ConnectionName) { throw 'Cloud SQL connection name unavailable' }
gcloud.cmd sql instances describe $SqlInstance --project=$Project --format='yaml(name,region,state,databaseVersion,settings.edition,settings.tier,settings.dataDiskSizeGb,settings.availabilityType,settings.ipConfiguration.authorizedNetworks,settings.activationPolicy,connectionName)'
```

The public IP is for the authenticated Cloud SQL connector; do not add public authorized networks. The app and worker will connect through Cloud Run's `/cloudsql/<connectionName>` socket and scoped service identities. The database starts empty, intentionally preserving the local environment rather than copying private accounts/assets. Use the existing `postgres` administrator only for the migration job, not either runtime service. Set its password via `gcloud.cmd sql users set-password postgres --instance=$SqlInstance --project=$Project --prompt-for-password` and keep it in a password manager; do not share it in chat or Git. The next stage injects it securely through Secret Manager for the one-off migration.

## Stage B3 — configure and deploy remaining services

1. Verify the budget/reserve and actual remaining credit. A small single-zone PostgreSQL 16 Enterprise shared-core instance (initially `db-f1-micro`, 10 GiB storage, no HA) is the proposed demo configuration; confirm current regional pricing and quota before creation. The dedicated migration job initializes pgvector, both HNSW indexes, schema/migrations and restricted `studio_app` and `studio_worker` roles. Its separate service account and secret injection are required; the migration image itself has no passwords.
2. Configure secrets (DB password and existing SMTP values) with Secret Manager and grant access only to the relevant service accounts. Do not include credentials in command history or image builds.
3. Build/push versioned app and worker images to the Artifact Registry, then deploy the **private** worker with its service account and Cloud SQL socket, `ENV_MODE=gcp`, `AI_PROVIDER=vertex`, `GCS_BUCKET`, project/model settings, appropriate timeout and bounded instances.
4. Grant the push identity and app identity `roles/run.invoker` on the worker service. Create an authenticated Pub/Sub push subscription to the private worker's `/pubsub` endpoint with the worker URL as its token audience. Ensure the Pub/Sub service agent can mint the push identity's token as required. Configure ack deadline/retry and confirm no public invoker binding on the worker.
5. After the subscription exists, create the GCS notification with `gcloud.cmd storage buckets notifications create "gs://$Bucket" --topic="projects/$Project/topics/$Topic" --event-types=OBJECT_FINALIZE --object-prefix=uploads/ --payload-format=json`. The command configures the storage publisher as applicable; verify the explicit IAM binding and prefix. Do not rerun if the notification already exists.
6. Deploy the public UI with its **separate** runtime service account, Cloud SQL attachment, secret-injected database/SMTP configuration, `ENV_MODE=gcp`, `AI_PROVIDER=vertex`, `GCS_BUCKET`, `GOOGLE_CLOUD_PROJECT`, `PUBSUB_TOPIC`, and the worker service `WORKER_URL`. Public UI still requires application login/2FA/RBAC for private assets.
7. Test upload, event, retrieval, owner isolation, duplicate delivery, bounded retries, previews, email and search end-to-end. Record screenshots and logs for the grading rubric, then implement the main-branch build/delivery pipeline.

Do not use the previous Compute Engine VM as the substitute for the required Cloud Run deployment. Do not create the Cloud SQL instance until the actual cost and grading period have been reviewed.

## Stage C — main-branch CI/CD

After both Cloud Run services have been deployed and the public `/health` endpoint returns `ok`, set up the checked-in `cloudbuild.yaml`. It builds app and worker images with the triggering commit's short SHA, runs offline PHP/Python tests, publishes both images, updates the existing private worker and public app, then checks the app's health endpoint. A failing build or offline test stops publication/deployment. The pipeline does not run database migrations, create cloud resources, change IAM or inject secrets; schedule future schema changes separately through the trusted migration job before releasing dependent code. A deployment/health failure after publication may leave one service updated; inspect revisions and roll back the affected service if necessary.

Create a dedicated build identity with only the required access (run once in the authenticated PowerShell terminal):

```powershell
$BuildSA = "studiovault-build@$Project.iam.gserviceaccount.com"
gcloud.cmd iam service-accounts create studiovault-build --display-name='StudioVault CI/CD build and release' --project=$Project
gcloud.cmd artifacts repositories add-iam-policy-binding $Registry --location=$Region --project=$Project --member="serviceAccount:$BuildSA" --role=roles/artifactregistry.writer
gcloud.cmd projects add-iam-policy-binding $Project --member="serviceAccount:$BuildSA" --role=roles/logging.logWriter --condition=None
gcloud.cmd run services add-iam-policy-binding studiovault-app --region=$Region --project=$Project --member="serviceAccount:$BuildSA" --role=roles/run.developer
gcloud.cmd run services add-iam-policy-binding studiovault-worker --region=$Region --project=$Project --member="serviceAccount:$BuildSA" --role=roles/run.developer
gcloud.cmd iam service-accounts add-iam-policy-binding $AppSA --member="serviceAccount:$BuildSA" --role=roles/iam.serviceAccountUser --project=$Project
gcloud.cmd iam service-accounts add-iam-policy-binding $WorkerSA --member="serviceAccount:$BuildSA" --role=roles/iam.serviceAccountUser --project=$Project
```

No owner/editor role, project-wide Cloud Run administrator role, Secret Manager accessor role or database password is required for the build identity. Deployment authority is sensitive because it can replace application code; restrict write access to the main branch to trusted maintainers. The build uses Cloud Logging to comply with the user-managed service account's logging requirements.

Push the committed pipeline configuration to GitHub. In the Cloud Build console, connect the specific GitHub repository using the GitHub Cloud Build app (first-generation GitHub source, global trigger). Grant access to this repository only. Create a push-to-branch trigger called `studiovault-main`, with branch `^main$`, Cloud Build configuration file `/cloudbuild.yaml`, and service account `studiovault-build`. For a connected first-generation repository, the equivalent CLI is:

```powershell
$RepoOwner = Read-Host 'GitHub repository owner'
$RepoName = Read-Host 'GitHub repository name'
gcloud.cmd builds triggers create github --name=studiovault-main --region=global --project=$Project --repo-owner=$RepoOwner --repo-name=$RepoName --branch-pattern='^main$' --build-config=cloudbuild.yaml --service-account="projects/$Project/serviceAccounts/$BuildSA" --included-files='web/**,worker/**,cloudbuild.yaml'
```

The included-file filter saves credits by ignoring documentation-only commits; pushes/merges to main that change the app, worker or pipeline trigger builds. The Cloud Run services and Artifact Registry remain in `us-east1`; global denotes the first-generation trigger location, not the hosting location. Run the trigger manually once against `main` to prove the pipeline, then verify Cloud Build history, the new image tags/revisions and public health. Review build duration and billing. Avoid concurrent releases; wait for a build to finish before pushing another app/worker revision. A successful `/health` smoke test is not an end-to-end AI, SMTP or database test.

```powershell
gcloud.cmd builds triggers run studiovault-main --branch=main --region=global --project=$Project
gcloud.cmd builds list --region=global --project=$Project --limit=5
gcloud.cmd run services describe studiovault-app --region=$Region --project=$Project --format='yaml(status.latestReadyRevisionName,status.traffic)'
gcloud.cmd run services describe studiovault-worker --region=$Region --project=$Project --format='yaml(status.latestReadyRevisionName,status.traffic)'
```

Before intentionally pausing the deployment, disable this trigger in the Cloud Build console (or avoid main-branch releases while paused); re-enable it after resuming. Do not trigger builds or change runtime scaling during the grading period unless correcting a verified issue.

### Release and enable Public Showcase

A push to `main` builds and deploys the Showcase code with the existing Cloud Run configuration. Showcase defaults to disabled. Keep `STUDIO_SHOWCASE` unset or at `0` until the application revision and migration are ready.

1. Verify the main-branch build succeeded and the new revision is serving traffic.
2. Build and push the migrator image from that same commit using the database image commands above. Update the existing `studiovault-migrate` job to that image, then execute it and verify success. The job applies `004_public_showcase.sql` and grants the web application access to the Showcase tables. Cloud Build leaves this job and the database alone.
3. Set `STUDIO_SHOWCASE=1` on the public app service. From a signed-out browser, verify the home page opens Showcase. Then check sign-in, publish and unpublish with a test image, project visibility, and a commission inquiry between two test accounts.

```powershell
$MigratorImage = "${ImageBase}/migrator:${Tag}"
gcloud.cmd run jobs update studiovault-migrate --image=$MigratorImage --region=$Region --project=$Project
if ($LASTEXITCODE -ne 0) { throw 'Migration job update failed.' }
gcloud.cmd run jobs execute studiovault-migrate --region=$Region --project=$Project --wait
if ($LASTEXITCODE -ne 0) { throw 'Showcase migration failed.' }
gcloud.cmd run services update studiovault-app --update-env-vars=STUDIO_SHOWCASE=1 --region=$Region --project=$Project
```

To disable Showcase after activation, set `STUDIO_SHOWCASE=0` using the same service update command. The migration, listings, and inquiries remain in the database for a later re-enable.

## Pause between development and grading

Once deployed, keep Cloud Run in request-based billing, with minimum instances zero and bounded maximum instances. When the site is intentionally offline for a longer period, use manual scaling zero to disable the public app, wait for all accepted uploads and active worker requests to finish, then disable the worker and stop Cloud SQL. Do not pause with queued or processing jobs; Pub/Sub deliveries have a finite retention period and can otherwise repeatedly retry or expire. If you have outstanding jobs, finish or reconcile them first. Do not add traffic tags that would leave revisions active.

```powershell
# Only run once these services exist, and after confirming the queue is drained.
gcloud.cmd run services update studiovault-app --scaling=0 --region=$Region --project=$Project
# Confirm all already accepted work is complete before disabling the worker.
gcloud.cmd run services update studiovault-worker --scaling=0 --region=$Region --project=$Project
gcloud.cmd sql instances patch $SqlInstance --activation-policy=NEVER --project=$Project
```

On resuming, start the SQL instance first, wait until it is ready, then restore automatic scaling on the private worker and public app:

```powershell
gcloud.cmd sql instances patch $SqlInstance --activation-policy=ALWAYS --project=$Project
gcloud.cmd sql instances describe $SqlInstance --project=$Project --format='value(state)'
gcloud.cmd run services update studiovault-worker --scaling=auto --region=$Region --project=$Project
gcloud.cmd run services update studiovault-app --scaling=auto --region=$Region --project=$Project
```

The service URLs, database contents, bucket objects, image tags, IAM and secret settings are retained. SQL compute charges stop while the database is stopped, but storage, allocated IP addresses, retained images, objects and secrets may still incur charges. Resume and test the public URL, login, upload, worker and search before submission, then leave the application online for the grading window. No pause or deletion should be scheduled during that period.
