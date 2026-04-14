# Sprint Task Tracker — GoDaddy Deployment Guide

## Files in this package
```
/
├── index.html          ← Frontend (the full app UI)
├── database.sql        ← Run this ONCE in phpMyAdmin to create all tables + data
├── api/
│   ├── config.php      ← ⚠️ EDIT THIS FIRST — your DB credentials
│   ├── auth.php        ← Login / logout / session
│   ├── tasks.php       ← Create, read, update, delete tasks
│   ├── subtasks.php    ← Toggle sub-task completion
│   └── comments.php    ← Add / delete comments
└── DEPLOY.md           ← This file
```

---

## Step 1 — Create a MySQL database in GoDaddy

1. Log in to your GoDaddy account
2. Go to **cPanel** → **MySQL Databases**
3. Create a new database (e.g. `mysite_tasks`)
4. Create a new database user with a strong password
5. Add the user to the database with **All Privileges**
6. Note down: database name, username, password

---

## Step 2 — Edit config.php

Open `api/config.php` and replace the placeholder values:

```php
define('DB_HOST', 'localhost');
define('DB_NAME', 'mysite_tasks');     // your database name
define('DB_USER', 'mysite_admin');     // your database username
define('DB_PASS', 'YourSecurePass');   // your database password
define('APP_SECRET', 'any-random-32-char-string-here');
```

---

## Step 3 — Import the database

1. In cPanel, open **phpMyAdmin**
2. Select your new database on the left
3. Click the **Import** tab
4. Choose `database.sql` and click **Go**
5. You should see "18 tasks, subtasks, and 3 users imported"

---

## Step 4 — Upload files to GoDaddy

1. In cPanel, open **File Manager**
2. Navigate to `public_html` (or your subdirectory)
3. Upload ALL files maintaining the folder structure:
   - `index.html` → root
   - `api/` folder with all 5 PHP files → inside root

Your file structure on the server should look like:
```
public_html/
├── index.html
└── api/
    ├── config.php
    ├── auth.php
    ├── tasks.php
    ├── subtasks.php
    └── comments.php
```

---

## Step 5 — Change default passwords

The database seeds 3 users, all with password: **`password`**

**Change these immediately** via phpMyAdmin:

1. Open phpMyAdmin → your database → `users` table
2. For each user, generate a new bcrypt hash at: https://bcrypt-generator.com
3. Paste the hash into the `password` column

Or update via SQL:
```sql
UPDATE users SET password = '$2y$10$YOUR_NEW_HASH_HERE' WHERE email = 'admin@yourcompany.com';
```

Default login emails:
- `admin@yourcompany.com` — Admin (can add/edit/delete tasks)
- `personA@yourcompany.com` — Person A (can update status of own tasks)
- `personB@yourcompany.com` — Person B (can update status of own tasks)

---

## Step 6 — Test it

Visit your domain (e.g. `https://yoursite.com`) and log in with admin credentials.

---

## Permissions Summary

| Action | Admin | Person A | Person B |
|--------|-------|----------|----------|
| View all tasks | ✅ | ✅ | ✅ |
| Update own task status | ✅ | ✅ | ✅ |
| Edit any task (name, priority etc) | ✅ | ❌ | ❌ |
| Add new tasks | ✅ | ❌ | ❌ |
| Delete tasks | ✅ | ❌ | ❌ |
| Tick sub-tasks (own) | ✅ | ✅ | ✅ |
| Add comments | ✅ | ✅ | ✅ |

---

## Troubleshooting

**Blank page / 500 error** → Check `api/config.php` DB credentials  
**"Database connection failed"** → Verify DB host (try `127.0.0.1` instead of `localhost`)  
**Login doesn't work** → Make sure you imported `database.sql` correctly  
**API calls fail** → Ensure the `api/` folder is uploaded inside the same directory as `index.html`  
