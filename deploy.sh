#!/bin/bash
set -e

PROJECT_ID="kpi-system-prod-d42e9"
REGION="asia-southeast1"
SERVICE="kpi-system"
IMAGE="gcr.io/${PROJECT_ID}/${SERVICE}:latest"
SECRET_NAME="firebase-service-account"

echo "=== KPI System — Cloud Run Deploy ==="
echo "Project : $PROJECT_ID"
echo "Region  : $REGION"
echo "Image   : $IMAGE"
echo ""

# ── Prerequisites ─────────────────────────────────────────────────────────────

if ! command -v gcloud &>/dev/null; then
  echo "ERROR: gcloud CLI not found. Install from https://cloud.google.com/sdk/docs/install"
  exit 1
fi

if ! command -v docker &>/dev/null; then
  echo "ERROR: Docker not running or not installed."
  exit 1
fi

gcloud config set project "$PROJECT_ID"
echo "✓ gcloud project set to $PROJECT_ID"

# ── Store Firebase secret ─────────────────────────────────────────────────────

if ! gcloud secrets describe "$SECRET_NAME" --project="$PROJECT_ID" &>/dev/null; then
  echo "Creating Secret Manager secret: $SECRET_NAME"
  gcloud secrets create "$SECRET_NAME" \
    --data-file=serviceAccountKey.json \
    --project="$PROJECT_ID"
  echo "✓ Secret created"
else
  echo "✓ Secret $SECRET_NAME already exists"
fi

# Grant the Cloud Run service account access to the secret (idempotent)
PROJECT_NUMBER=$(gcloud projects describe "$PROJECT_ID" --format="value(projectNumber)")
CR_SA="${PROJECT_NUMBER}-compute@developer.gserviceaccount.com"
gcloud secrets add-iam-policy-binding "$SECRET_NAME" \
  --project="$PROJECT_ID" \
  --member="serviceAccount:${CR_SA}" \
  --role="roles/secretmanager.secretAccessor" \
  --quiet &>/dev/null
echo "✓ Secret access granted to Cloud Run service account"

# ── Build & push image ────────────────────────────────────────────────────────

echo ""
echo "Building image with Cloud Build..."
gcloud builds submit --tag "$IMAGE" --project="$PROJECT_ID"
echo "✓ Image pushed: $IMAGE"

# ── Deploy to Cloud Run ───────────────────────────────────────────────────────

echo ""
echo "Deploying to Cloud Run..."
gcloud run deploy "$SERVICE" \
  --image "$IMAGE" \
  --platform managed \
  --region "$REGION" \
  --allow-unauthenticated \
  --memory 256Mi \
  --cpu 1 \
  --min-instances 0 \
  --max-instances 2 \
  --set-secrets="/secrets/serviceAccountKey.json=${SECRET_NAME}:latest" \
  --set-env-vars "FIREBASE_CREDENTIALS=/secrets/serviceAccountKey.json,FIREBASE_PROJECT_ID=${PROJECT_ID},APP_ENV=production" \
  --project="$PROJECT_ID"

# ── Health check ──────────────────────────────────────────────────────────────

echo ""
SERVICE_URL=$(gcloud run services describe "$SERVICE" \
  --platform managed --region "$REGION" \
  --format "value(status.url)" --project="$PROJECT_ID")

echo "Service URL: $SERVICE_URL"
echo ""
echo "Running health check..."
HTTP_STATUS=$(curl -s -o /dev/null -w "%{http_code}" "$SERVICE_URL")
if [ "$HTTP_STATUS" = "200" ]; then
  echo "✓ Health check passed (HTTP $HTTP_STATUS)"
else
  echo "⚠ Health check returned HTTP $HTTP_STATUS — check logs:"
  echo "  gcloud run services logs read $SERVICE --region $REGION"
fi

echo ""
echo "=== Deploy complete ==="
echo "App: $SERVICE_URL"
