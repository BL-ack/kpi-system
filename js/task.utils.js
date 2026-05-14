// Task business logic utilities (visibility filtering, subtask cascade)

/**
 * Returns true if the task should appear in the given view month.
 *
 * Visibility rules (in priority order):
 *   1. Completed task  → visible from start month up to completion month (uses
 *      completed_at if available, otherwise falls back to due_date).
 *   2. Incomplete with due date, not yet overdue → visible from start to due month.
 *   3. Incomplete with due date, overdue → rolls over to current month.
 *   4. Incomplete with no due date → rolls over to current month indefinitely.
 *
 * @param {object} task      - Task object with created_at, due_date, status, completed_at
 * @param {number} viewYear  - 4-digit year of the month being viewed
 * @param {number} viewMonth - 0-indexed month (0 = January) being viewed
 */
function isTaskVisibleInMonth(task, viewYear, viewMonth) {
  const view = new Date(viewYear, viewMonth, 1);
  const today = new Date();
  const currentMonthBound = new Date(today.getFullYear(), today.getMonth(), 1);

  const startRaw = task.start_date || task.created_at;
  if (!startRaw) return false;
  const start = new Date(startRaw);
  if (isNaN(start)) return false;
  const startBound = new Date(start.getFullYear(), start.getMonth(), 1);

  if (view < startBound) return false;

  if (task.status === 'done') {
    const completionRaw = task.completed_at || task.due_date || startRaw;
    const completionDate = new Date(completionRaw);
    const completedBound = new Date(completionDate.getFullYear(), completionDate.getMonth(), 1);
    return view <= completedBound;
  }

  if (task.due_date) {
    const due = new Date(task.due_date);
    const dueBound = new Date(due.getFullYear(), due.getMonth(), 1);
    if (view <= dueBound) return true;
    return view <= currentMonthBound;
  }

  return view <= currentMonthBound;
}

/**
 * Shifts all subsequent scheduled subtasks by the same delta applied to
 * subtasks[changedIndex]. Only subtasks that already have dates are affected.
 * Returns a new array (does not mutate the input).
 *
 * @param {Array}  subtasks      - Full pendingSubtasks array
 * @param {number} changedIndex  - Index of the subtask whose due date was changed
 * @param {string} oldDue        - Previous due date (YYYY-MM-DD)
 * @param {string} newDue        - New due date (YYYY-MM-DD)
 */
function cascadeSubtaskDates(subtasks, changedIndex, oldDue, newDue) {
  if (!oldDue || !newDue || oldDue === newDue) return subtasks;
  const delta = daysDifference(oldDue, newDue);
  if (delta === 0) return subtasks;

  return subtasks.map((s, i) => {
    if (i <= changedIndex) return s;
    if (!s.due_date && !s.start_date) return s;
    return Object.assign({}, s, {
      start_date: s.start_date ? formatDateISO(addDays(new Date(s.start_date), delta)) : s.start_date,
      due_date:   s.due_date   ? formatDateISO(addDays(new Date(s.due_date),   delta)) : s.due_date,
    });
  });
}
