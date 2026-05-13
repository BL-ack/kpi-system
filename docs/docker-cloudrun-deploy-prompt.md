# Docker + Cloud Run Deployment Prompt
> Copy and paste this entire prompt into Claude Code from your project root directory.

---

```
You are a senior DevOps and PHP developer. Help me containerize my existing PHP + HTML project 
and deploy it to Google Cloud Run, connected to my existing Firebase/Firestore project.

## MY PROJECT CONTEXT
- Project root: /mnt/c/xampp/htdocs/kpi_system  (or read files to understand structure)
- Backend: PHP APIs (read all .php files to understand the structure)
- Frontend: HTML files that fetch from PHP APIs
- Database: Firebase Firestore (project ID: kpi-system-prod)
- GCP Region: asia-southeast1 (Singapore)
- Users: 2-3 internal users only
- Goal: cheapest possible hosting, free tier on Cloud Run

## PHASE 1 — ANALYZE PROJECT
1. Read all files in the project directory to understand:
   - Folder structure (where are PHP files, HTML files, assets)
   - How HTML files call the PHP APIs (fetch URLs, relative/absolute paths)
   - Any existing config files (.env, config.php, db connection files)
   - PHP version being used (check XAMPP or any config)
   - Any dependencies (Composer, vendor folder, etc)
2. Output a summary of what you found before writing any files
3. Flag any hardcoded localhost URLs or MySQL connections that need to change for Firestore

## PHASE 2 — DOCKER SETUP
Create a Dockerfile that:
1. Uses the correct PHP version found in Phase 1 (default php:8.2-apache if not found)
2. Installs required PHP extensions:
   - curl, json, mbstring, openssl (minimum)
   - Any others needed based on the project code
3. Sets Apache document root to serve both HTML and PHP from the same container
4. Copies all project files into the container
5. Handles URL rewriting so:
   - HTML files accessible at root (e.g. /index.html, /dashboard.html)
   - PHP APIs accessible at /api/* or their current path
6. Sets PORT environment variable (Cloud Run requires listening on $PORT, default 8080)
7. Includes proper Apache config for Cloud Run:
   - Listen on $PORT not hardcoded 80
   - Enable mod_rewrite
   - AllowOverride All

Also create:
- .dockerignore (exclude node_modules, .git, vendor if Composer not needed, etc)
- docker-compose.yml for LOCAL TESTING:
  - PHP container
  - Volume mount for live code changes during dev
  - Port 8080:8080
  - Environment variables for Firebase credentials

## PHASE 3 — FIREBASE ADMIN SDK FOR PHP
Since the backend is PHP and needs to talk to Firestore:
1. Check if kreait/firebase-php is already installed (check composer.json)
2. If not, add Composer setup:
   - Create or update composer.json
   - Add kreait/firebase-php package
   - Update Dockerfile to run composer install
3. Create a Firebase config helper file (e.g. config/firebase.php):
   - Initialize Firebase Admin SDK
   - Connect to Firestore using service account credentials
   - Load credentials from environment variable (FIREBASE_CREDENTIALS env var)
   - Return Firestore instance ready to use
4. Show example of how to convert an existing MySQL query to Firestore in PHP:
   - Before: mysqli SELECT example
   - After: Firestore collection query equivalent

## PHASE 4 — ENVIRONMENT & SECRETS
1. Create a .env.example file listing all required environment variables:
   - FIREBASE_PROJECT_ID=kpi-system-prod
   - FIREBASE_CREDENTIALS=/secrets/firebase-key.json (path to service account)
   - APP_ENV=production
   - Any others found in the project
2. Create a .env file for local development (add to .gitignore)
3. Show how to store Firebase service account key safely:
   - For local: mount as volume in docker-compose
   - For Cloud Run: use Google Secret Manager (free tier: 6 active secrets free)
   - Never hardcode credentials in the image
4. Generate the command to store the secret:
   ```
   gcloud secrets create firebase-service-account \
     --data-file=serviceAccountKey.json \
     --project=kpi-system-prod
   ```

## PHASE 5 — CLOUD RUN DEPLOYMENT
Write a deployment script (deploy.sh) that:
1. Checks prerequisites:
   - gcloud CLI is installed and authenticated
   - Docker is running
   - Project is set to kpi-system-prod
2. Builds the Docker image:
   ```
   gcloud builds submit --tag gcr.io/kpi-system-prod/kpi-system:latest
   ```
3. Deploys to Cloud Run:
   ```
   gcloud run deploy kpi-system \
     --image gcr.io/kpi-system-prod/kpi-system:latest \
     --platform managed \
     --region asia-southeast1 \
     --allow-unauthenticated \
     --memory 256Mi \
     --cpu 1 \
     --min-instances 0 \
     --max-instances 2 \
     --set-secrets=/secrets/firebase-key.json=firebase-service-account:latest \
     --set-env-vars FIREBASE_PROJECT_ID=kpi-system-prod,APP_ENV=production
   ```
4. After deploy, output the service URL
5. Run a health check (curl the URL and verify 200 response)

Also provide:
- Manual step-by-step commands (for first-time deploy)
- Update commands (for redeployment after code changes):
  ```
  # Quick redeploy after code change
  gcloud builds submit --tag gcr.io/kpi-system-prod/kpi-system:latest && \
  gcloud run deploy kpi-system --image gcr.io/kpi-system-prod/kpi-system:latest \
    --region asia-southeast1 --platform managed
  ```

## PHASE 6 — LOCAL TESTING BEFORE DEPLOY
Provide commands to:
1. Build and run Docker locally:
   ```
   docker build -t kpi-system .
   docker run -p 8080:8080 --env-file .env kpi-system
   ```
2. Test with docker-compose:
   ```
   docker-compose up --build
   ```
3. Verify the app works at http://localhost:8080
4. Common issues checklist:
   - PHP errors showing? Check docker logs
   - Firebase connection failing? Check credentials path
   - HTML fetching wrong API URL? Check fetch() base URLs

## PHASE 7 — COST PROTECTION
1. Set up budget alert at $5/month:
   ```
   gcloud billing budgets create \
     --billing-account=BILLING_ACCOUNT_ID \
     --display-name="KPI System Budget" \
     --budget-amount=5USD \
     --threshold-rule=percent=0.5 \
     --threshold-rule=percent=1.0
   ```
2. Explain Cloud Run free tier limits:
   - 2 million requests/month free
   - 360,000 GB-seconds compute free
   - 180,000 vCPU-seconds free
   - With --min-instances=0, container sleeps when no traffic (cold start ~2-3 seconds)
3. Recommend setting max-instances=2 to prevent runaway scaling

## CONSTRAINTS
- All new config files go in project root unless they belong in a subfolder
- Never hardcode credentials, API keys, or project IDs in PHP files
- Use environment variables for all config
- Keep Docker image small — use alpine variants where possible
- Add comments in Dockerfile explaining each step
- All commands must work from WSL (Windows Subsystem for Linux) since project is in /mnt/c/

## OUTPUT ORDER
1. Phase 1 first — analyze and summarize, then ask me to confirm before continuing
2. Complete each phase fully before the next
3. At the end of each phase, list what files were created/modified
4. Before Phase 5 (deploy), explicitly ask me to confirm I'm ready to deploy

Start with Phase 1: read my project files and tell me what you see.
```

---

## How to Use

1. Open Claude Code from your project root:
   ```bash
   cd /mnt/c/xampp/htdocs/kpi_system
   claude
   ```

2. Copy everything inside the code block above and paste it into Claude Code

3. Claude will read your actual PHP files first before generating anything

---

## When to Run Each Phase

| Phase | When |
|-------|------|
| Phase 1 — Analyze | Now (anytime) |
| Phase 2 — Docker Setup | Now, so you can test locally |
| Phase 3 — Firebase PHP SDK | When starting Firestore migration |
| Phase 4 — Secrets & Env | Before first deploy |
| Phase 5 — Cloud Run Deploy | When code is ready for production |
| Phase 6 — Local Testing | During development |
| Phase 7 — Cost Protection | Before going live |

---

## Firebase Init Summary

| Feature | Status | Action |
|---------|--------|--------|
| ✅ Firestore | Done | Keep — already set up |
| ❌ App Hosting | Skip | Not needed, Cloud Run replaces it |
| ❌ Hosting | Skip | Cloud Run serves HTML + PHP together |
| ✅ Authentication | Manual | Go to Firebase Console → Authentication → Get Started |

---

## Architecture Overview

```
https://kpi-system-xxxxx.run.app   ← free .run.app URL (no domain needed)
        │
        ├── /index.html            ← your HTML files
        ├── /dashboard.html
        ├── /api/kpi.php           ← your PHP APIs
        └── Firestore SDK          ← talks to Firebase DB (same GCP project)
```

---

## Estimated Monthly Cost (2-3 users)

| Service | Free Tier | Your Usage | Cost |
|---------|-----------|------------|------|
| Cloud Run | 2M requests/month | ~1,000–5,000 | $0 |
| Firestore reads | 50,000/day | ~500–2,000/day | $0 |
| Firestore writes | 20,000/day | ~100–500/day | $0 |
| Firebase Auth | 50,000 MAU | 3 users | $0 |
| Secret Manager | 6 secrets free | 1–2 secrets | $0 |
| **Total** | | | **$0/month** |
