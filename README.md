# KPI System

A task and KPI tracking system for internal team use. Supports multi-assignee tasks, subtasks with per-user completion, Gantt charts, comments, and an analytics dashboard.

## Tech Stack

| Layer | Technology |
|-------|-----------|
| Frontend | Vanilla HTML / CSS / JavaScript |
| Backend | PHP 8 |
| Database | Google Cloud Firestore |
| Hosting | Google Cloud Run (Docker) |
| Local dev | XAMPP or Docker Compose |

## Local Development

### Option A — XAMPP

1. Clone the repo into `htdocs/kpi_system`
2. Place your `serviceAccountKey.json` in the project root
3. Install PHP dependencies:
   ```bash
   composer install
   ```
4. Start Apache via XAMPP and open `http://localhost/kpi_system`

### Option B — Docker Compose

1. Place `serviceAccountKey.json` in the project root
2. Start the container:
   ```bash
   docker-compose up
   ```
3. Open `http://localhost:8080`

Live-reload is enabled — changes to `api/`, `css/`, `js/`, `index.html`, and `analytics.html` are reflected immediately without rebuilding.

## Environment Variables

Copy `.env.example` to `.env` and fill in the values:

```
FIREBASE_CREDENTIALS=/secrets/serviceAccountKey.json
FIREBASE_PROJECT_ID=your-project-id
```

`serviceAccountKey.json` is **never committed**. For local dev, place it in the project root. For production, it is stored in GCP Secret Manager and mounted at runtime.

## Deploy to Cloud Run

Requires `gcloud` CLI and Docker:

```bash
./deploy.sh
```

This builds the image with Cloud Build, pushes it to GCR, and deploys to Cloud Run in `asia-southeast1`.

## Project Structure

```
├── index.html          # Main task board
├── analytics.html      # Analytics dashboard
├── api/
│   ├── config.php      # Firestore client + auth helpers
│   ├── tasks.php       # Tasks CRUD
│   ├── subtasks.php    # Subtasks CRUD
│   ├── users.php       # User management
│   ├── comments.php    # Task comments
│   ├── analytics.php   # Analytics data
│   ├── auth.php        # Login / logout
│   └── trash.php       # Soft-delete / restore
├── css/                # Stylesheets
├── js/                 # Frontend scripts (gantt, export, theme, utils)
├── docker/             # Apache config and entrypoint
├── Dockerfile
├── docker-compose.yml
├── deploy.sh           # Cloud Run deploy script
├── firestore.rules     # Firestore security rules
└── firestore.indexes.json
```

## Firestore Data Model

```
tasks/{taskId}
  ├── assignees[]         # All assigned owner codes
  ├── owner               # Primary owner
  ├── status              # todo | inprog | done
  ├── sub_total / sub_done
  ├── user_progress       # Per-user subtask progress map
  └── subtasks/{subId}    # Subcollection
        ├── completion    # Map of ownerCode → bool
        ├── assigned_to   # Subset of task assignees for this subtask
        ├── private_owner # Set if subtask is private to one user
        └── is_done       # True when all completion values are true
```
