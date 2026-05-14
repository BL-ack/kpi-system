# 🤝 Project Handoff
> Generated: 2026-05-14
> Session goal: Fix subtask completion persistence to Firestore + multi-owner Gantt display

---

## 🗂 Project Snapshot
**Name:** KPI Task Management System
**Purpose:** Internal task/KPI tracker with Gantt charts, multi-owner subtasks, and Firestore backend
**Stack:** Vanilla JS SPA · PHP 8 · Firestore (custom REST client, no SDK) · XAMPP
**Dev command:** XAMPP Apache — open `http://localhost/kpi_system/`
**Test command:** Manual browser testing

### Folder Structure
```
kpi_system/
├── index.html          # Entire frontend SPA (~2300 lines, monolith)
├── js/
│   ├── gantt.js        # Gantt chart generator (opens new tab, all JS inlined)
│   ├── constants.js
│   ├── date.utils.js
│   └── task.utils.js
├── css/
│   ├── index.css
│   └── modal.css
├── api/
│   ├── config.php          # Firestore client init, helpers (fs_to_array, fs_date, etc.)
│   ├── firestore_rest.php  # Custom Firestore REST client (no gRPC/SDK, pure curl)
│   ├── tasks.php           # CRUD for tasks
│   ├── subtasks.php        # CRUD for subtasks + completion toggle
│   ├── users.php           # User/owner list
│   └── ai_parse.php
├── serviceAccountKey.json  # Firebase service account (gitignored)
└── CLAUDE.md
```

---

## ✅ This Session: Completed

- **Gantt multi-owner display (Bug 2 from gantt_chart_bug_fixes_3.md)**
  - `openGanttChart()`: `s.assignedTo` now an array of all completion map owners (was first only)
  - Added `.row-avatar-group` CSS (flex, -5px overlap, border separator)
  - `avatarHtml()` rewritten to render overlapping avatar group from owner array
  - Tooltip shows all owner names joined by `, `
  - PNG export draws up to 3 overlapping avatar circles with dynamic `nameX` offset
  - Bar color uses first owner's member color

- **Subtask completion persistence (Bug 1, multiple iterations)**
  - `index.html` `toggleSub`: added `task_id` to bulk auto-tick body (was missing → silent 400)
  - Fixed HTML attribute quoting: `${s.id}` → `'${s.id}'` in `onchange` and `deleteSubTask`
  - Added `data-subtask-id` attribute to every subtask checkbox
  - Added proper `res.ok` error checking + rollback on failure in `toggleSub`
  - Extracted `assignee` from `rowKey` and passed to API (`rowKey = '109_A'` → `assignee = 'A'`)
  - `api/subtasks.php`: accepts `assignee` param, validates it, uses it as the completion key
  - `api/firestore_rest.php` `update()`: fixed dotted-path field writes via `setNestedPath`
  - `api/firestore_rest.php`: removed `rawurlencode` on field path names (dot must NOT be `%2E`)
  - `api/firestore_rest.php`: added error checking — throws `RuntimeException` if Firestore returns `{"error": ...}`
  - `api/subtasks.php`: replaced dotted-path write `completion.$ownerCode` with whole-map write (read→merge→write entire `completion` field) — avoids REST PATCH nested-field ambiguity entirely
  - Linter/user improved `subtasks.php` with proper `private_owner` precedence in `$subAssignees` logic

- **Gantt frozen panel, tooltip, drag handle, bar titles, dependency labels, PNG export** — completed prior session (summarized in context)

---

## 📁 Active Files

| File | Status | Notes |
|------|--------|-------|
| `js/gantt.js` | ✏️ Modified | Multi-owner avatars, tooltip, PNG export, bar color — complete |
| `index.html` | ✏️ Modified | `toggleSub` fixed (quoting, error handling, assignee extraction, bulk auto-tick) |
| `api/subtasks.php` | ✏️ Modified | Whole-map completion write, `assignee` param, `private_owner` logic |
| `api/firestore_rest.php` | ✏️ Modified | `setNestedPath`, no `rawurlencode` on paths, error checking on PATCH/commit |

---

## ⚠️ Gotchas & Lessons Learned

- **Firestore REST PATCH + dotted paths**: Body `fields` must use nested structure (`completion: { mapValue: { fields: { A: ... } } }`). A literal dotted key (`"completion.A": ...`) creates a top-level field with a dot in its name — write succeeds (HTTP 200) but the WRONG field gets written. Firestore returns no error, making this a silent bug.
- **Silent Firestore failures**: `DocumentRef::update()` previously discarded the response — a 400 from Firestore returned HTTP 200 to the browser. Now throws `RuntimeException` on `{"error": ...}`.
- **`toggleSub` HTML quoting**: `${s.id}` unquoted in `onchange`/`onclick` — Firestore auto-IDs like `894e16081a98ea04b178` contain `e`, which JS parses as scientific notation. Always quote string IDs in inline event handlers.
- **Bulk auto-tick missing `task_id`**: Auto-ticking all subtasks when marking a task "done" was missing `task_id` in the request body → 400 from API → silent fail.
- **`_recalc_sub_counts` is a full recalculation** — reads every subtask and sums from scratch. Correct and reliable; no incremental math needed.
- **`assignedTo` changed from object to array** in Gantt — all usages updated to `[0]` (bar color, PNG) and `.map()` (tooltip, avatar group).

---

## 🚀 How to Resume

```bash
# XAMPP must be running (Apache + PHP 8.1+)
http://localhost/kpi_system/
```

**Suggested first prompt for new session:**
> Read HANDOFF.md and continue from there. 

---
*Start a new session and say: `c:\xampp\htdocs\kpi_system\HANDOFF.md`*
