# Bug Report: Subtask List Expansion Targets Wrong Owner in Shared Tasks

## Context

A **shared task** is a task that is co-owned by multiple assignees (e.g., A and B). In the task list UI, each owner sees the same task displayed under their name. Clicking on a task should expand/show the subtask list **for that specific owner's task row**.

---

## Expected Behavior

When a shared task is displayed in the task list for **both Owner A and Owner B**, expanding the subtask list should work **independently** per owner's task row.

- Clicking on **Owner B's task row** → expands subtasks under **Owner B's row**
- Clicking on **Owner A's task row** → expands subtasks under **Owner A's row**

---

## Actual Behavior

When expanding the subtask list on a shared task, the expansion is **tied to a single owner** (e.g., Owner A), regardless of which owner's task row was clicked.

- Clicking on **Owner B's task row** → subtasks expand under **Owner A's row** instead ❌
- Owner B's row remains collapsed ❌

---

## Steps to Reproduce

1. Create a **shared task** with at least two assignees — **A** and **B**.
2. Add one or more subtasks to the shared task.
3. In the task list, locate **Owner B's** task row.
4. Click on Owner B's task to expand the subtask list.
5. Observe that the subtasks expand under **Owner A's row**, not Owner B's.

---

## Root Cause Suspicion

The subtask expansion state (e.g., `isExpanded` or a similar toggle) is likely keyed by **`task_id` alone**, without accounting for the **owner/assignee context**.

Since A and B share the same `task_id`, both task rows reference the same expansion state — whichever owner appears first (e.g., Owner A) will always be the one that visually expands.

```
// Likely current logic (problematic)
expandedTaskId === task.task_id  ✅ unique per task, ❌ not unique per owner row

// Expected logic
expandedTaskId === `${task.task_id}_${owner}`  ✅ unique per task + owner
```

---

## What Needs to Be Fixed

The expansion state key should be a **composite of `task_id` + `owner/assignee identifier`** so that each owner's task row maintains its own independent expanded/collapsed state.

### Fix Summary

| Area | Current Behavior | Expected Behavior |
|------|-----------------|-------------------|
| Expansion state key | Keyed by `task_id` only | Keyed by `task_id` + `owner` |
| Shared task row (Owner A) | Expands correctly | Expands correctly ✅ |
| Shared task row (Owner B) | Incorrectly expands Owner A's row | Expands its own row independently ✅ |

---

## Impact

> 🔴 **High** — Shared tasks are a core feature. This bug makes it impossible for non-primary owners to view or interact with their subtask list correctly, causing confusion and broken task tracking.
