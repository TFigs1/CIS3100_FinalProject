# Run from your normal PowerShell terminal after installing and authenticating gcloud.
# This does not provision Cloud Run, Cloud SQL, VMs, or Cloud Storage.
[CmdletBinding()]
param(
    [string]$Project = $env:GOOGLE_CLOUD_PROJECT,
    [string]$ExpectedProjectNumber = $env:GOOGLE_CLOUD_PROJECT_NUMBER
)
$ErrorActionPreference = 'Stop'
Set-Location -LiteralPath $PSScriptRoot

function Confirm-Exit([string]$Action) {
    if ($LASTEXITCODE -ne 0) { throw "$Action failed (exit $LASTEXITCODE)." }
}

if (-not $Project) { $Project = Read-Host 'Google Cloud project ID' }
if (-not $ExpectedProjectNumber) { $ExpectedProjectNumber = Read-Host 'Expected Google Cloud project number' }
if ($Project -notmatch '^[a-z][a-z0-9-]{4,28}[a-z0-9]$' -or $ExpectedProjectNumber -notmatch '^\d+$') { throw 'Invalid project ID or project number.' }
if (-not (Get-Command gcloud.cmd -ErrorAction SilentlyContinue)) {
    throw 'Install the Google Cloud CLI, reopen PowerShell, and authenticate before running this script.'
}

$projectNumber = (gcloud.cmd projects describe $project --format='value(projectNumber)' | Out-String).Trim()
Confirm-Exit 'Google Cloud project check'
if ($projectNumber -ne $expectedProjectNumber) { throw 'Google Cloud project number did not match the expected student project.' }

$billingEnabled = (gcloud.cmd billing projects describe $project --format='value(billingEnabled)' | Out-String).Trim()
Confirm-Exit 'Billing verification'
if ($billingEnabled -ne 'True' -and $billingEnabled -ne 'true') { throw 'Billing is not enabled on the selected project.' }

$enabled = gcloud.cmd services list --enabled --project=$project --filter='config.name=aiplatform.googleapis.com' --format='value(config.name)'
Confirm-Exit 'Vertex API check'
if ($enabled -notcontains 'aiplatform.googleapis.com') { throw "Vertex AI API is not enabled. Enable aiplatform.googleapis.com on $Project first." }

$configDir = if ($env:CLOUDSDK_CONFIG) { $env:CLOUDSDK_CONFIG } else { Join-Path $env:APPDATA 'gcloud' }
$adc = Join-Path $configDir 'application_default_credentials.json'
if (-not (Test-Path -LiteralPath $adc -PathType Leaf)) { throw "Run gcloud.cmd auth application-default login and then gcloud.cmd auth application-default set-quota-project $Project." }

# Check connectivity and ensure no large backlog of automatically billable jobs.
$query = "SELECT count(*) FROM assets WHERE status IN ('queued','processing');"
$pending = ($query | docker compose -f compose.yaml exec -T database sh -c 'exec psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -At' | Out-String).Trim()
Confirm-Exit 'Local database readiness check'
if ($pending -notmatch '^\d+$') { throw 'Unable to determine the pending queue count.' }
if ([int]$pending -gt 0) { throw "There are $pending queued/processing assets. Let metadata-only processing finish before activating Vertex AI." }

# No credential contents are read or copied. Mount only the locally generated ADC file.
$env:GOOGLE_CLOUD_PROJECT = $project
$env:GOOGLE_CLOUD_LOCATION = 'global'
$env:MULTIMODAL_REGION = 'us-central1'
$env:GEMINI_MODEL = 'gemini-3.5-flash'
$env:TEXT_EMBEDDING_MODEL = 'gemini-embedding-001'
$env:VERTEX_ADC_FILE = $adc.Replace('\','/')

docker compose -f compose.yaml -f compose.vertex.yaml config --quiet
Confirm-Exit 'Vertex Compose validation'
Write-Host 'Preflight passed. Vertex calls are billable; begin with one small test asset at a time.'
docker compose -f compose.yaml -f compose.vertex.yaml up -d --build app-processor ai-worker
Confirm-Exit 'Vertex-mode startup'
docker compose -f compose.yaml -f compose.vertex.yaml ps
Confirm-Exit 'Container status'
