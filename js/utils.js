// ── UTILS ─────────────────────────────────────────────────────────────────────
function esc(str) {
  return String(str || '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

let toastTimer;
function showToast(msg) {
  const el = document.getElementById('toast');
  el.textContent = msg;
  el.classList.add('show');
  clearTimeout(toastTimer);
  toastTimer = setTimeout(() => el.classList.remove('show'), 2500);
}

/** Show a toast with an action button (e.g. Undo). actionFn is called if the button is clicked. */
function showActionToast(msg, actionLabel, actionFn) {
  const el = document.getElementById('toast');
  el.innerHTML = esc(msg) + ' <button class="toast-action-btn">' + esc(actionLabel) + '</button>';
  el.querySelector('.toast-action-btn').addEventListener('click', () => {
    el.classList.remove('show');
    actionFn();
  });
  el.classList.add('show');
  clearTimeout(toastTimer);
  toastTimer = setTimeout(() => el.classList.remove('show'), 5000);
}

// ── COPY TASK TO CLIPBOARD ───────────────────────────────────────────────────────────────────
async function copyTaskToClipboard(taskId) {
  const r = await fetch(API + 'tasks.php?id=' + taskId);
  const t = await r.json();

  const priLabel = t.priority === 'high' ? 'High' : t.priority === 'med' ? 'Medium' : 'Low';
  const statusLabel = t.status === 'done' ? 'Done' : t.status === 'inprog' ? 'In Progress' : 'Not Started';

  let text = `Task: ${t.name}\n`;
  text += `Category: ${t.category}\n`;
  text += `Priority: ${priLabel}\n`;
  text += `Status: ${statusLabel}\n`;
  if (t.due_date) text += `Due: ${t.due_date}\n`;
  if (t.scope)    text += `Scope: ${t.scope}\n`;

  if (t.subtasks && t.subtasks.length) {
    text += `\nSub-tasks:\n`;
    t.subtasks.forEach((s, i) => {
      const done = Number(s.is_done) === 1 ? '✅' : '⬜';
      text += `  ${done} ${i + 1}. ${s.label}\n`;
    });
  }

  await navigator.clipboard.writeText(text);
  showToast('📋 Copied to clipboard!');
}

// Auto-refresh when the month rolls over (midnight detection)
function scheduleMidnightRefresh() {
  const now  = new Date();
  const next = new Date(now.getFullYear(), now.getMonth(), now.getDate() + 1, 0, 0, 5);
  // +5 seconds past midnight so the server date is definitely in the new month
  const msUntilMidnight = next - now;
  setTimeout(() => {
    // Full reload: clears allTasks, re-fetches everything, re-renders with new month filter
    loadTasks();
    showToast('🗓️ New month — refreshed!');
    scheduleMidnightRefresh(); // reschedule for the next midnight
  }, msUntilMidnight);
}

function toggleAvatarMenu() {
  const menu = document.getElementById('avatar-menu');
  const isOpen = menu.style.display === 'block';
  menu.style.display = isOpen ? 'none' : 'block';
}

function closeAvatarMenu() {
  document.getElementById('avatar-menu').style.display = 'none';
}

// Close when clicking outside
document.addEventListener('click', e => {
  const av = document.getElementById('nav-av');
  const menu = document.getElementById('avatar-menu');
  if (menu && av && !av.contains(e.target) && !menu.contains(e.target)) {
    menu.style.display = 'none';
  }
});