# Task/Project Management System — Architecture Review Prompt

> **How to use:** Fill in the `[PASTE YOUR FILE PATHS / DIRECTORY TREE HERE]` placeholder at the bottom of Part 2 with your actual file structure, then run the full prompt.

---

## PART 1 — NoSQL Data Modeling: Eliminating Per-User Task Duplication

### Current Problem (MySQL approach)

In the existing relational schema, when two users share a task, the system
duplicates the task row (and all its subtask rows) — one copy per user.
This causes:

- Data redundancy and sync issues (edits don't propagate automatically)
- Subtasks duplicated per user even when they're logically shared
- Status/progress tracked by ownership, not participation

### Goal

Redesign using NoSQL (MongoDB/Firestore document model) so that:

- A task exists as **ONE document**, shared by multiple users — no duplication
- Shared subtasks live once on the task, visible to all assignees
- Per-user subtasks and per-user progress are stored without duplicating
  the whole task or subtask record

### Your Job

1. Propose a NoSQL schema that replaces the duplicated MySQL pattern with
   a single-document-per-task model that supports:
   - Multiple assignees on one task
   - Shared subtasks (one record, all assignees see it)
   - User-specific subtasks (scoped to one assignee, invisible to others)
   - Per-user completion/progress tracking on both shared and private subtasks

2. Show a concrete example document with realistic fields and values,
   clearly distinguishing shared vs. per-user data within the same document.

3. Explain how this replaces the old "duplicate row per user" pattern and
   what is gained (single source of truth, no sync issues) and what care
   is needed (concurrent writes, partial completion on shared subtasks).

4. Address these specific edge cases:
   - Shared subtask completed by User A but not User B — how is this stored?
   - A user is removed from a task — what happens to their private subtasks?
   - How do queries look when fetching "all tasks for User X" efficiently?

### Output Format for Part 1

- Use JSON code blocks for all schema/document examples
- Label each field with an inline comment explaining its purpose
- Show at least one full example document (task with 2 assignees, 2 shared
  subtasks, 1 private subtask each)
- Provide a short comparison table: MySQL approach vs. NoSQL approach

---

## PART 2 — File Structure Cleanup & Reorganization

### Context

You will be given a list of file paths from a Task/Project Management System
codebase. The structure may have grown organically and could contain redundant,
misplaced, or obsolete files.

### Your Job

1. **Analyze necessity** — flag any files that appear to be:
   - Duplicates or near-duplicates
   - Obsolete (e.g. old config, unused routes, leftover scaffolding)
   - Misplaced (wrong folder for its concern)

2. **Propose a clean, reorganized folder structure** following these principles:
   - Group by **feature/domain** (not by file type)
   - Separate concerns clearly: API routes, business logic, data models,
     UI components, config, tests
   - Use consistent naming conventions:
     - `kebab-case` for folders
     - `PascalCase` for components
     - `camelCase` for utilities and services

3. **Output a before/after comparison:**
   - `BEFORE` — original structure as-is
   - `AFTER` — your proposed clean structure
   - For each moved or removed file, briefly explain why

4. **Flag uncertainties** — list any files you are unsure about and ask a
   clarifying question before deciding their fate. Do not silently drop files.

### Output Format for Part 2

- Use plaintext tree blocks for both BEFORE and AFTER structures (├──, └──)
- Use a markdown table for the file-by-file decision log:

  | File | Action | Reason |
  |------|--------|--------|
  | `old-config.js` | ❌ Remove | Replaced by `config/index.js` |
  | `routes/task.js` | 📦 Move | Belongs under `features/task/` |
  | `utils/helper.js` | ⚠️ Clarify | Unclear if still used |

- Actions must use one of: ✅ Keep, 📦 Move, ❌ Remove, ⚠️ Clarify

---

## General Instructions

- Use clear markdown headers to separate Part 1 and Part 2
- Be opinionated but always explain your reasoning
- If anything is ambiguous, **state your assumption** before proceeding
- Do not skip edge cases — they reveal design weaknesses worth addressing

---

