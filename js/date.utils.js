// Date helper utilities used by task filtering and subtask cascade logic

/** Add n days to a Date and return a new Date */
function addDays(date, n) {
  const d = new Date(date);
  d.setDate(d.getDate() + n);
  return d;
}

/** Number of whole days from dateA to dateB (positive when B is later) */
function daysDifference(dateA, dateB) {
  const a = new Date(dateA); a.setHours(0, 0, 0, 0);
  const b = new Date(dateB); b.setHours(0, 0, 0, 0);
  return Math.round((b - a) / 86400000);
}

/** Format a Date as YYYY-MM-DD */
function formatDateISO(date) {
  return new Date(date).toISOString().slice(0, 10);
}
