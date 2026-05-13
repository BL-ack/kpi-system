# Bug Report: Subtask Assignee Logic Not Working Correctly in Firestore

## Context

When creating a task, I can select **multiple assignees** and define **subtasks** with specific assignee assignments per subtask. For example:

| Subtask | Assigned To |
|--------|-------------|
| Subtask 1 | A only |
| Subtask 2 | B only |
| Subtask 3 | A and B |

---

## Expected Behavior

Each subtask should only appear under the assignee(s) it was **explicitly assigned to**. The `completion` map in Firestore should reflect per-subtask ownership — meaning only the relevant assignee's key should exist in a given subtask's `completion` map.

**Example — Subtask 1 (assigned to A only):**
```
completion:
  A: false   ✅ Correct
```

**Example — Subtask 3 (assigned to A and B):**
```
completion:
  A: false   ✅ Correct
  B: false   ✅ Correct
```

---

## Actual Behavior

Firestore is **not differentiating subtask ownership per assignee**. Instead, every assignee is being added to every subtask's `completion` map, regardless of who was actually assigned to that subtask.

**Example — Subtask 1 (assigned to A only), current Firestore output:**
```
completion:
  A: false   ✅
  B: false   ❌ B should NOT be here
```

**Current Firestore document structure (one of the subtask collections):**
```
completion (map)
  A: false (boolean)
  B: false (boolean)
depends_on (array)
  0: 6 (int64)
due_date: May 17, 2026 at 6:00:00 AM UTC+8 (timestamp)
is_done: false (boolean)
label: "Configure test parameters" (string)
milestone: false (boolean)
private_owner: null (null)
sort_order: 2 (int64)
start_date: May 16, 2026 at 6:00:00 AM UTC+8 (timestamp)
task_id: "106" (string)
updated_at: May 13, 2026 at 9:17:56 AM UTC+8 (timestamp)
```

---

## Root Cause Suspicion

The subtask creation logic likely **iterates over all assignees of the parent task** and applies them uniformly to all subtasks, instead of using the **per-subtask assignee selection** made in the UI.

---

## What Needs to Be Fixed

When saving subtasks to Firestore, the `completion` map (and potentially `private_owner`) should only include the assignee(s) that were **specifically selected for that individual subtask** — not all assignees of the parent task.

### Fix Summary

| Field | Current Behavior | Expected Behavior |
|-------|-----------------|-------------------|
| `completion` | All parent task assignees added to every subtask | Only subtask-specific assignees included |
| `private_owner` | `null` for all | Should reflect individual assignee if subtask is privately owned |

---

## Steps to Reproduce

1. Create a task with **multiple assignees** (e.g., A and B).
2. Add subtasks and assign them **individually** (e.g., Subtask 1 → A only, Subtask 2 → B only).
3. Save the task.
4. Check Firestore — every subtask's `completion` map will incorrectly contain **all assignees**.

---

## Priority

> 🔴 **High** — This causes incorrect task tracking and completion visibility for all assignees.
