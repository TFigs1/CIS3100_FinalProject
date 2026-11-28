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

## Stage B2 - after reviewing credits and grading duration

1. Verify the budget/reserve and actual remaining credit. A small single-zone PostgreSQL 16 Enterprise shared-core instance (initially `db-f1-micro`, 10 GiB storage, no HA) is the proposed demo configuration; confirm current regional pricing and quota before creation. The dedicated migration job initializes pgvector, both HNSW indexes, schema/migrations and restricted `studio_app` and `studio_worker` roles. Its separate service account and secret injection are required; the migration image itself has no passwords.
2. Configure secrets (DB password and existing SMTP values) with Secret Manager and grant access only to the relevant service accounts. Do not include credentials in command history or image builds.
3. Build/push versioned app and worker images to the Artifact Registry, then deploy the **private** worker with its service account and Cloud SQL socket, `ENV_MODE=gcp`, `AI_PROVIDER=vertex`, `GCS_BUCKET`, project/model settings, appropriate timeout and bounded instances.
4. Grant the push identity and app identity `roles/run.invoker` on the worker service. Create an authenticated Pub/Sub push subscription to the private worker's `/pubsub` endpoint with the worker URL as its token audience. Ensure the Pub/Sub service agent can mint the push identity's token as required. Configure ack deadline/retry and confirm no public invoker binding on the worker.
5. After the subscription exists, create the GCS notification with `gcloud.cmd storage buckets notifications create "gs://$Bucket" --topic="projects/$Project/topics/$Topic" --event-types=OBJECT_FINALIZE --object-prefix=uploads/ --payload-format=json`. The command configures the storage publisher as applicable; verify the explicit IAM binding and prefix. Do not rerun if the notification already exists.
6. Deploy the public UI with its **separate** runtime service account, Cloud SQL attachment, secret-injected database/SMTP configuration, `ENV_MODE=gcp`, `AI_PROVIDER=vertex`, `GCS_BUCKET`, `GOOGLE_CLOUD_PROJECT`, `PUBSUB_TOPIC`, and the worker service `WORKER_URL`. Public UI still requires application login/2FA/RBAC for private assets.
7. Test upload, event, retrieval, owner isolation, duplicate delivery, bounded retries, previews, email and search end-to-end. Record screenshots and logs for the grading rubric, then implement the main-branch build/delivery pipeline.

Do not use the previous Compute Engine VM as the substitute for the required Cloud Run deployment. Do not create the Cloud SQL instance until the actual cost and grading period have been reviewed.
