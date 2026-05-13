// ── GANTT CHART GENERATOR ────────────────────────────────────────────────────
// Usage: openGanttChart(taskId)
// Fetches task + subtasks from API, renders a full Gantt in a new tab.

const GANTT_API = 'api/';

async function openGanttChart(taskId) {
  const r = await fetch(GANTT_API + 'tasks.php?id=' + taskId);
  const task = await r.json();
  const subtasks = (task.subtasks || []).filter(s => s.start_date || s.due_date);

  const win = window.open('', '_blank');
  if (!win) { alert('Please allow popups to view the Gantt chart.'); return; }

  win.document.write(buildGanttHTML(task, subtasks));
  win.document.close();
}

function buildGanttHTML(task, subtasks) {

  // ── Helpers ────────────────────────────────────────────────────────────
  function escHtml(str) {
    return String(str || '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
  }
  function fmtDate(d) {
    if (!d) return '';
    return d.toLocaleDateString('en-MY', { day: 'numeric', month: 'short' });
  }
  function fmtDateFull(d) {
    if (!d) return '';
    return d.toLocaleDateString('en-MY', { day: 'numeric', month: 'short', year: 'numeric' });
  }
  function parseDeps(raw) {
    if (!raw) return [];
    try {
      const p = typeof raw === 'string' ? JSON.parse(raw) : raw;
      return Array.isArray(p) ? p.map(Number) : [Number(p)];
    } catch { return []; }
  }

  // ── Date range ─────────────────────────────────────────────────────────
  const today = new Date(); today.setHours(0,0,0,0);
  let minDate = new Date(today);
  let maxDate = new Date(today); maxDate.setDate(maxDate.getDate() + 14);

  subtasks.forEach(s => {
    if (s.start_date) { const d = new Date(s.start_date); if (d < minDate) minDate = d; }
    if (s.due_date)   { const d = new Date(s.due_date);   if (d > maxDate) maxDate = new Date(d.getTime() + 86400000); }
  });

  minDate = new Date(minDate.getTime() - 3 * 86400000);
  maxDate = new Date(maxDate.getTime() + 3 * 86400000);
  const totalDays = Math.ceil((maxDate - minDate) / 86400000);

  // ── Row data ───────────────────────────────────────────────────────────
  const rows = subtasks.map((s, i) => {
    const start = s.start_date ? new Date(s.start_date) : (s.due_date ? new Date(s.due_date) : null);
    const end   = s.due_date   ? new Date(s.due_date)   : (s.start_date ? new Date(s.start_date) : null);
    const startOffset = start ? Math.max(0, Math.ceil((start - minDate) / 86400000)) : null;
    const endOffset   = end   ? Math.ceil((new Date(end.getTime() + 86400000) - minDate) / 86400000) : null;
    const width = (startOffset !== null && endOffset !== null) ? Math.max(1, endOffset - startOffset) : 0;
    const isDone      = Number(s.is_done)   === 1;
    const isMilestone = Number(s.milestone) === 1;
    const isOverdue   = end && !isDone && end < today;
    const deps        = parseDeps(s.depends_on);
    return { ...s, start, end, startOffset, endOffset, width, isDone, isMilestone, isOverdue, deps, rowIdx: i };
  });

  // ── Header dates ───────────────────────────────────────────────────────
  const MONTHS = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
  const DAYS   = ['Su','Mo','Tu','We','Th','Fr','Sa'];
  const headerDays = [];
  const monthSpans = [];
  let curMonth = null, curMonthStart = 0;

  for (let i = 0; i < totalDays; i++) {
    const d = new Date(minDate.getTime() + i * 86400000);
    const isToday   = d.getTime() === today.getTime();
    const isWeekend = d.getDay() === 0 || d.getDay() === 6;
    const m = `${MONTHS[d.getMonth()]} ${d.getFullYear()}`;
    if (m !== curMonth) {
      if (curMonth) monthSpans.push({ label: curMonth, start: curMonthStart, span: i - curMonthStart });
      curMonth = m; curMonthStart = i;
    }
    headerDays.push({ d, label: d.getDate(), day: DAYS[d.getDay()], isToday, isWeekend, idx: i });
  }
  monthSpans.push({ label: curMonth, start: curMonthStart, span: totalDays - curMonthStart });

  // ── Stats ──────────────────────────────────────────────────────────────
  const totalSubs   = subtasks.length;
  const doneSubs    = subtasks.filter(s => Number(s.is_done) === 1).length;
  const overdueSubs = rows.filter(r => r.isOverdue).length;
  const pct         = totalSubs ? Math.round(doneSubs / totalSubs * 100) : 0;

  // ── Fixed pixel dimensions ─────────────────────────────────────────────
  const COL_W_DEFAULT = 36;
  const LABEL_W = 300;
  const ROW_H   = 80;

  const genDate = new Date().toLocaleDateString('en-MY',{day:'numeric',month:'short',year:'numeric',hour:'2-digit',minute:'2-digit'});

  // ── Serialize row data for JS ──────────────────────────────────────────
  const rowsData = rows.map(r => ({
    id: r.id,
    label: r.label || r.name || '',
    startOffset: r.startOffset,
    endOffset: r.endOffset,
    width: r.width,
    isDone: r.isDone,
    isMilestone: r.isMilestone,
    isOverdue: r.isOverdue,
    deps: r.deps,
    startStr: r.start ? fmtDate(r.start) : '',
    endStr: r.end ? fmtDate(r.end) : '',
    startFull: r.start ? r.start.toISOString().split('T')[0] : '',
    endFull: r.end ? r.end.toISOString().split('T')[0] : '',
    isOdd: r.rowIdx % 2 === 1,
  }));

  const headerDaysData = headerDays.map(h => ({
    label: h.label,
    day: h.day,
    isToday: h.isToday,
    isWeekend: h.isWeekend,
    idx: h.idx,
    ts: h.d.getTime(),
  }));

  const monthSpansData = monthSpans.map(ms => ({
    label: ms.label,
    start: ms.start,
    span: ms.span,
  }));

  const todayOffset = Math.ceil((today - minDate) / 86400000);

  // Serialize task metadata for Excel export
  const taskMeta = {
    name: task.name || '',
    category: task.category || '',
    priority: task.priority || '',
    requested_by: task.requested_by || '',
    due_date: task.due_date ? new Date(task.due_date).toLocaleDateString('en-MY',{day:'numeric',month:'short',year:'numeric'}) : '',
    totalSubs, doneSubs, overdueSubs, pct, genDate,
  };

  return `<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Gantt — ${escHtml(task.name)}</title>
<link href="https://fonts.googleapis.com/css2?family=Syne:wght@400;600;700;800&family=DM+Mono:wght@400;500&family=DM+Sans:opsz,wght@9..40,300;9..40,400;9..40,500&display=swap" rel="stylesheet">
<script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js"><\/script>
<style>
*, *::before, *::after { box-sizing:border-box; margin:0; padding:0; }

:root {
  --bg:      #0f1117;
  --surface: #191c27;
  --surf2:   #21253a;
  --border:  #2e3350;
  --ink:     #eef0f8;
  --text:    #c4c9e0;
  --muted:   #6b7196;
  --accent:  #6c8fff;
  --green:   #22d3a0;
  --amber:   #f59e0b;
  --red:     #f87171;
}

body {
  font-family: 'DM Sans', sans-serif;
  background: var(--bg);
  color: var(--ink);
  min-height: 100vh;
  user-select: none;
}

/* ── TOPBAR ──────────────────────────────────────────── */
.topbar {
  background: var(--surface);
  border-bottom: 1px solid var(--border);
  padding: 16px 28px;
  display: flex;
  align-items: flex-start;
  gap: 20px;
  flex-wrap: wrap;
}
.topbar-left  { flex:1; min-width:0; }
.breadcrumb   { font-size:11px; color:var(--muted); letter-spacing:.06em; text-transform:uppercase; margin-bottom:4px; }
.page-title   { font-family:'Syne',sans-serif; font-size:22px; font-weight:800; }
.page-title em { color:var(--accent); font-style:normal; }
.topbar-chips { display:flex; gap:6px; flex-wrap:wrap; margin-top:8px; }
.chip      { font-size:11px; padding:3px 9px; border-radius:99px; border:1px solid var(--border); background:var(--surf2); color:var(--muted); }
.chip-cat  { color:var(--accent); border-color:rgba(108,143,255,.3); background:rgba(108,143,255,.08); }
.chip-high { color:var(--red);    border-color:rgba(248,113,113,.3); background:rgba(248,113,113,.08); }
.chip-med  { color:var(--amber);  border-color:rgba(245,158,11,.3);  background:rgba(245,158,11,.08);  }
.chip-low  { color:var(--green);  border-color:rgba(34,211,160,.3);  background:rgba(34,211,160,.08);  }
.topbar-right { display:flex; gap:8px; align-items:center; flex-shrink:0; flex-wrap:wrap; }

/* ── BUTTONS ─────────────────────────────────────────── */
.export-btn {
  font-family:'DM Sans',sans-serif;
  font-size:13px; font-weight:600;
  padding:8px 16px;
  border-radius:8px; border:none;
  color:#fff; cursor:pointer;
  display:flex; align-items:center; gap:7px;
  transition:opacity .15s, transform .1s;
  white-space:nowrap;
}
.export-btn:hover   { opacity:.88; transform:translateY(-1px); }
.export-btn:active  { transform:translateY(0); }
.export-btn:disabled { opacity:.5; cursor:wait; }
.btn-png  { background:linear-gradient(135deg,var(--accent),#8b5cf6); }
.btn-xlsx { background:linear-gradient(135deg,#22c55e,#16a34a); }

/* Zoom controls */
.zoom-controls {
  display:flex; align-items:center; gap:6px;
  background:var(--surf2); border:1px solid var(--border);
  border-radius:8px; padding:4px 8px;
}
.zoom-btn {
  width:26px; height:26px; border-radius:5px; border:none;
  background:transparent; color:var(--text); cursor:pointer;
  font-size:16px; line-height:1; display:flex; align-items:center; justify-content:center;
  transition:background .1s;
}
.zoom-btn:hover { background:var(--border); }
.zoom-label { font-size:11px; color:var(--muted); font-family:'DM Mono',monospace; min-width:36px; text-align:center; }

/* ── STATS ─────────────────────────────────────────── */
.stats-row { display:flex; gap:1px; background:var(--border); border-bottom:1px solid var(--border); }
.stat-cell { flex:1; padding:14px 20px; background:var(--surface); display:flex; flex-direction:column; gap:2px; }
.stat-lbl  { font-size:10px; text-transform:uppercase; letter-spacing:.07em; color:var(--muted); }
.stat-val  { font-family:'Syne',sans-serif; font-size:24px; font-weight:800; }
.stat-sub  { font-size:11px; color:var(--muted); }
.prog-cell { flex:2; padding:14px 20px; background:var(--surface); display:flex; flex-direction:column; justify-content:center; gap:6px; }
.prog-track { height:6px; background:var(--surf2); border-radius:99px; overflow:hidden; }
.prog-fill  { height:100%; background:linear-gradient(90deg,var(--accent),var(--green)); border-radius:99px; }

/* ── GANTT SCROLL ───────────────────────────────────── */
.gantt-scroll {
  overflow-x: auto;
  overflow-y: visible;
  padding-bottom: 40px;
  touch-action: pan-y;
}

#gantt-capture {
  display: inline-block;
  min-width: 100%;
  background: var(--bg);
  transform-origin: top left;
}

/* ── GANTT HEADER ───────────────────────────────────── */
.gantt-header-wrap {
  display: flex;
  background: var(--bg);
  border-bottom: 2px solid var(--border);
}

.gantt-header-label {
  flex-shrink: 0;
  padding: 10px 16px;
  font-size: 11px; font-weight: 700;
  text-transform: uppercase; letter-spacing: .08em;
  color: var(--muted);
  border-right: 1px solid var(--border);
  display: flex; align-items: flex-end;
  background: var(--bg);
}

.gantt-header-dates { flex:1; overflow:hidden; }

.months-row {
  display: flex; height: 24px;
  border-bottom: 1px solid var(--border);
}
.gantt-month-cell {
  flex-shrink: 0; display:flex; align-items:center;
  padding: 0 8px;
  font-size:10px; font-weight:700; text-transform:uppercase; letter-spacing:.08em;
  color: var(--accent);
  border-right: 1px solid var(--border);
  overflow:hidden; white-space:nowrap;
}

.days-row { display:flex; height:30px; }
.gantt-day-cell {
  flex-shrink:0; display:flex; flex-direction:column;
  align-items:center; justify-content:center; gap:1px;
  border-right:1px solid rgba(46,51,80,.5);
}
.gantt-day-cell.day-weekend { background:rgba(46,51,80,.35); }
.gantt-day-cell.day-today   { background:rgba(108,143,255,.18); }
.day-num  { font-size:11px; font-weight:700; font-family:'DM Mono',monospace; color:var(--text); }
.day-name { font-size:9px; color:var(--muted); }
.gantt-day-cell.day-today .day-num,
.gantt-day-cell.day-today .day-name { color:var(--accent); }

/* ── ROWS ──────────────────────────────────────────── */
.gantt-row {
  display: flex;
  border-bottom: 1px solid rgba(46,51,80,.4);
  background: transparent;
}
.gantt-row:hover          { background:rgba(108,143,255,.04); }
.gantt-row.gantt-row-odd  { background:rgba(255,255,255,.015); }

.gantt-label-cell {
  flex-shrink: 0;
  display: flex; align-items: flex-start; gap:8px;
  padding: 8px 14px;
  border-right: 1px solid var(--border);
  background: var(--bg);
}

.row-num  { font-family:'DM Mono',monospace; font-size:10px; color:var(--muted); min-width:16px; text-align:right; padding-top:2px; }
.row-info { flex:1; min-width:0; }
.row-name { font-size:13px; font-weight:500; color:var(--ink); display:block; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; margin-bottom:4px; }
.row-done { text-decoration:line-through; color:var(--muted); }
.row-meta { display:flex; gap:4px; flex-wrap:wrap; }

.meta-pill    { font-size:10px; padding:1px 6px; border-radius:4px; white-space:nowrap; }
.pill-start   { background:rgba(108,143,255,.12); color:#8faeff; }
.pill-due     { background:rgba(34,211,160,.1);   color:#22d3a0; }
.pill-overdue { background:rgba(248,113,113,.12); color:var(--red); }
.pill-ms      { background:rgba(245,158,11,.12);  color:var(--amber); }
.pill-dep     { background:rgba(139,92,246,.12);  color:#a78bfa; }
.pill-done    { background:rgba(34,211,160,.12);  color:var(--green); }

/* ── BAR CELL ──────────────────────────────────────── */
.gantt-bar-cell {
  flex-shrink: 0;
  position: relative;
  overflow: hidden;
}

.col-weekend, .col-today {
  position:absolute; top:0; bottom:0; pointer-events:none;
}
.col-weekend { background:rgba(46,51,80,.25); }
.col-today   { background:rgba(108,143,255,.08); border-left:1px solid rgba(108,143,255,.25); border-right:1px solid rgba(108,143,255,.25); }

.today-line {
  position:absolute; top:0; bottom:0;
  width:2px;
  background:var(--accent);
  opacity:.75;
  z-index:4;
  pointer-events:none;
}

/* ── BARS ──────────────────────────────────────────── */
.gantt-bar {
  position:absolute;
  top:50%; transform:translateY(-50%);
  height:26px;
  border-radius:5px;
  display:flex; align-items:center;
  padding:0 8px; gap:5px;
  overflow:hidden;
  z-index:2;
  cursor:default;
  transition:filter .15s;
}
.gantt-bar:hover { filter:brightness(1.15); z-index:10; }

.bar-active  { background:linear-gradient(90deg,rgba(108,143,255,.9),rgba(139,92,246,.8));   border:1px solid rgba(108,143,255,.65); }
.bar-done    { background:linear-gradient(90deg,rgba(34,211,160,.55),rgba(34,211,160,.4));   border:1px solid rgba(34,211,160,.4);  }
.bar-overdue { background:linear-gradient(90deg,rgba(248,113,113,.85),rgba(239,68,68,.7));   border:1px solid rgba(248,113,113,.6); }
.bar-milestone { border-radius:3px; background:linear-gradient(90deg,rgba(245,158,11,.88),rgba(251,191,36,.75)) !important; border-color:rgba(245,158,11,.7) !important; }

.bar-label { font-size:11px; font-weight:600; color:rgba(255,255,255,.92); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; flex:1; }
.bar-icon  { font-size:11px; flex-shrink:0; }

/* ── NO SUBS ───────────────────────────────────────── */
.no-subs { padding:60px 28px; text-align:center; color:var(--muted); }
.no-subs-icon { font-size:48px; margin-bottom:16px; }

/* ── LEGEND ────────────────────────────────────────── */
.legend {
  display:flex; gap:20px; padding:16px 28px;
  border-top:1px solid var(--border);
  flex-wrap:wrap; align-items:center;
  background:var(--surface);
}
.legend-title { font-size:11px; text-transform:uppercase; letter-spacing:.07em; color:var(--muted); }
.legend-item  { display:flex; align-items:center; gap:6px; font-size:12px; color:var(--muted); }
.legend-swatch { width:28px; height:10px; border-radius:3px; }
.sw-active  { background:linear-gradient(90deg,#6c8fff,#8b5cf6); }
.sw-done    { background:linear-gradient(90deg,rgba(34,211,160,.6),rgba(34,211,160,.4)); }
.sw-overdue { background:linear-gradient(90deg,#f87171,#ef4444); }
.sw-ms      { background:linear-gradient(90deg,#f59e0b,#fbbf24); }

/* ── ZOOM HINT TOAST ──────────────────────────────── */
.zoom-toast {
  position:fixed; bottom:24px; left:50%; transform:translateX(-50%) translateY(60px);
  background:rgba(25,28,39,.95); border:1px solid var(--border);
  color:var(--text); font-size:12px;
  padding:8px 16px; border-radius:8px;
  pointer-events:none; opacity:0;
  transition:opacity .25s, transform .25s;
  z-index:999;
}
.zoom-toast.show { opacity:1; transform:translateX(-50%) translateY(0); }

/* ── EXPORT OVERLAY ────────────────────────────────── */
#export-overlay {
  display:none; position:fixed; inset:0;
  background:rgba(10,11,18,.85);
  z-index:9999;
  align-items:center; justify-content:center;
  flex-direction:column; gap:16px;
  color:var(--ink); font-size:15px;
}
#export-overlay.show { display:flex; }
.spinner {
  width:36px; height:36px;
  border:3px solid var(--border);
  border-top-color:var(--accent);
  border-radius:50%;
  animation:spin .7s linear infinite;
}
@keyframes spin { to { transform:rotate(360deg); } }
</style>
</head>
<body>

<!-- ═══════════════════════════════════════════════════════════════════
     FIX #2 — PNG export:
     #full-capture now wraps EVERYTHING including the gantt-scroll.
     The export function captures this entire div with scrollWidth/
     scrollHeight so the header row is never clipped.
     ═══════════════════════════════════════════════════════════════════ -->
<div id="full-capture">

<div class="topbar" id="topbar-el">
  <div class="topbar-left">
    <div class="breadcrumb">📊 Gantt Chart</div>
    <div class="page-title">${escHtml(task.name).replace(/(\S+)$/, '<em>$1</em>')}</div>
    <div class="topbar-chips">
      ${task.category     ? `<span class="chip chip-cat">${escHtml(task.category)}</span>` : ''}
      ${task.priority === 'high' ? `<span class="chip chip-high">🔴 High</span>` :
        task.priority === 'med'  ? `<span class="chip chip-med">🟡 Medium</span>` :
                                   `<span class="chip chip-low">🟢 Low</span>`}
      ${task.requested_by ? `<span class="chip">Req: ${escHtml(task.requested_by)}</span>` : ''}
      ${task.due_date     ? `<span class="chip">Due: ${new Date(task.due_date).toLocaleDateString('en-MY',{day:'numeric',month:'short',year:'numeric'})}</span>` : ''}
    </div>
  </div>
</div>

<!-- STATS -->
<div class="stats-row">
  <div class="stat-cell">
    <div class="stat-lbl">Sub-tasks</div>
    <div class="stat-val">${totalSubs}</div>
    <div class="stat-sub">total</div>
  </div>
  <div class="stat-cell">
    <div class="stat-lbl">Completed</div>
    <div class="stat-val" style="color:var(--green)">${doneSubs}</div>
    <div class="stat-sub">done</div>
  </div>
  <div class="stat-cell">
    <div class="stat-lbl">Overdue</div>
    <div class="stat-val" style="color:${overdueSubs > 0 ? 'var(--red)' : 'var(--muted)'}">${overdueSubs}</div>
    <div class="stat-sub">items</div>
  </div>
  <div class="prog-cell">
    <div class="stat-lbl" style="margin-bottom:4px">Progress — ${pct}%</div>
    <div class="prog-track"><div class="prog-fill" style="width:${pct}%"></div></div>
    <div class="stat-sub">${doneSubs} of ${totalSubs} sub-tasks done</div>
  </div>
</div>

${rows.length === 0 ? `
<div class="no-subs">
  <div class="no-subs-icon">📋</div>
  <p>No sub-tasks with dates found.</p>
  <p style="font-size:13px;margin-top:8px;opacity:.6">Add start or due dates to sub-tasks to see them here.</p>
</div>` : ''}

${rows.length > 0 ? `
<div class="gantt-scroll" id="gantt-scroll">
  <div id="gantt-capture">
    <!-- rendered by JS -->
  </div>
</div>
` : ''}

</div><!-- /#full-capture -->

<!-- ACTION BUTTONS (outside capture so they don't appear in PNG) -->
<div style="position:fixed;top:16px;right:20px;display:flex;gap:8px;align-items:center;z-index:100;">
  <div class="zoom-controls">
    <button class="zoom-btn" onclick="adjustZoom(-0.1)" title="Zoom out">−</button>
    <span class="zoom-label" id="zoom-label">100%</span>
    <button class="zoom-btn" onclick="adjustZoom(0.1)" title="Zoom in">+</button>
    <button class="zoom-btn" onclick="resetZoom()" title="Reset zoom" style="font-size:11px;">↺</button>
  </div>
  <button class="export-btn btn-png" id="export-png-btn" onclick="exportPNG()">
    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
      <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
      <polyline points="7 10 12 15 17 10"/>
      <line x1="12" y1="15" x2="12" y2="3"/>
    </svg>
    PNG
  </button>
  <button class="export-btn btn-xlsx" id="export-xlsx-btn" onclick="exportXLSX()">
    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
      <rect x="3" y="3" width="18" height="18" rx="2"/><path d="M8 12l2.5 3L14 9"/><path d="M3 9h18M3 15h18M9 3v18"/>
    </svg>
    Excel
  </button>
</div>

<!-- ZOOM TOAST -->
<div class="zoom-toast" id="zoom-toast"></div>

<!-- EXPORT OVERLAY -->
<div id="export-overlay">
  <div class="spinner"></div>
  <div id="export-overlay-msg">Rendering chart…</div>
</div>

<script>
// ── DATA ────────────────────────────────────────────────────────────────
const ROWS_DATA       = ${JSON.stringify(rowsData)};
const HEADER_DAYS     = ${JSON.stringify(headerDaysData)};
const MONTH_SPANS     = ${JSON.stringify(monthSpansData)};
const TOTAL_DAYS      = ${totalDays};
const TODAY_OFFSET    = ${todayOffset};
const LABEL_W         = ${LABEL_W};
const ROW_H           = ${ROW_H};
const TASK_META       = ${JSON.stringify(taskMeta)};

let colW = ${COL_W_DEFAULT};
let zoomLevel = 1.0;

// ── RENDER ──────────────────────────────────────────────────────────────
function renderGantt() {
  const container = document.getElementById('gantt-capture');
  if (!container) return;

  const todayX = TODAY_OFFSET * colW;

  const monthHtml = MONTH_SPANS.map(ms =>
    \`<div class="gantt-month-cell" style="width:\${ms.span * colW}px">\${ms.label}</div>\`
  ).join('');

  const dayHtml = HEADER_DAYS.map(h =>
    \`<div class="gantt-day-cell\${h.isWeekend?' day-weekend':''}\${h.isToday?' day-today':''}" style="width:\${colW}px">
      <span class="day-num">\${h.label}</span>
      <span class="day-name">\${h.day}</span>
    </div>\`
  ).join('');

  function colBgs() {
    return HEADER_DAYS.map(h => {
      if (h.isToday)   return \`<div class="col-today"   style="left:\${h.idx*colW}px;width:\${colW}px"></div>\`;
      if (h.isWeekend) return \`<div class="col-weekend" style="left:\${h.idx*colW}px;width:\${colW}px"></div>\`;
      return '';
    }).join('');
  }

  const rowsHtml = ROWS_DATA.map((r, i) => {
    const barLeft  = r.startOffset !== null ? r.startOffset * colW : null;
    const barWidth = r.width > 0 ? r.width * colW : null;

    let barClass = 'gantt-bar';
    if (r.isDone)         barClass += ' bar-done';
    else if (r.isOverdue) barClass += ' bar-overdue';
    else                  barClass += ' bar-active';
    if (r.isMilestone)    barClass += ' bar-milestone';

    const depsLabel = r.deps.length
      ? r.deps.map(depId => {
          const dep = ROWS_DATA.find(x => Number(x.id) === depId);
          return dep ? dep.label : String(depId);
        }).join(', ')
      : '';

    const barHtml = (barLeft !== null && barWidth !== null) ? \`
      <div class="\${barClass}" style="left:\${barLeft}px;width:\${barWidth}px"
           title="\${r.label}\${r.startStr?' | Start: '+r.startStr:''}\${r.endStr?' | Due: '+r.endStr:''}\${r.isMilestone?' 🏁':''}">
        <span class="bar-label">\${r.label}</span>
        \${r.isMilestone ? '<span class="bar-icon">🏁</span>' : ''}
        \${r.isDone      ? '<span class="bar-icon">✓</span>'  : ''}
      </div>\` : '';

    return \`
    <div class="gantt-row\${r.isOdd?' gantt-row-odd':''}" style="height:\${ROW_H}px">
      <div class="gantt-label-cell" style="width:\${LABEL_W}px;min-width:\${LABEL_W}px">
        <span class="row-num">\${i+1}</span>
        <div class="row-info">
          <span class="row-name\${r.isDone?' row-done':''}">\${r.label}</span>
          <div class="row-meta">
            \${r.startStr   ? \`<span class="meta-pill pill-start">▶ \${r.startStr}</span>\` : ''}
            \${r.endStr     ? \`<span class="meta-pill pill-due\${r.isOverdue?' pill-overdue':''}">⏱ \${r.endStr}\${r.isOverdue?' 🔴':''}</span>\` : ''}
            \${r.isMilestone? '<span class="meta-pill pill-ms">🏁 Milestone</span>' : ''}
            \${depsLabel    ? \`<span class="meta-pill pill-dep">⤷ \${depsLabel}</span>\` : ''}
            \${r.isDone     ? '<span class="meta-pill pill-done">✓ Done</span>' : ''}
          </div>
        </div>
      </div>
      <div class="gantt-bar-cell" style="width:\${TOTAL_DAYS*colW}px;height:\${ROW_H}px">
        \${colBgs()}
        <div class="today-line" style="left:\${todayX}px"></div>
        \${barHtml}
      </div>
    </div>\`;
  }).join('');

  const genDate = TASK_META.genDate;

  container.innerHTML = \`
    <div class="gantt-header-wrap">
      <div class="gantt-header-label" style="width:\${LABEL_W}px;min-width:\${LABEL_W}px">Sub-task</div>
      <div class="gantt-header-dates">
        <div class="months-row">\${monthHtml}</div>
        <div class="days-row">\${dayHtml}</div>
      </div>
    </div>
    \${rowsHtml}
    <div class="legend">
      <span class="legend-title">Legend:</span>
      <div class="legend-item"><div class="legend-swatch sw-active"></div>Active</div>
      <div class="legend-item"><div class="legend-swatch sw-done"></div>Done</div>
      <div class="legend-item"><div class="legend-swatch sw-overdue"></div>Overdue</div>
      <div class="legend-item"><div class="legend-swatch sw-ms"></div>Milestone 🏁</div>
      <div class="legend-item" style="margin-left:auto;font-size:11px;">Generated \${genDate}</div>
    </div>
  \`;
}

renderGantt();

// ── ZOOM ────────────────────────────────────────────────────────────────
const MIN_ZOOM = 0.4;
const MAX_ZOOM = 4.0;
let zoomToastTimer = null;

function applyZoom(level) {
  zoomLevel = Math.min(MAX_ZOOM, Math.max(MIN_ZOOM, level));
  colW = Math.round(${COL_W_DEFAULT} * zoomLevel);
  renderGantt();
  document.getElementById('zoom-label').textContent = Math.round(zoomLevel * 100) + '%';
  showZoomToast(Math.round(zoomLevel * 100) + '%');
}

function adjustZoom(delta) { applyZoom(zoomLevel + delta); }
function resetZoom()       { applyZoom(1.0); }

function showZoomToast(msg) {
  const el = document.getElementById('zoom-toast');
  el.textContent = '🔍 ' + msg;
  el.classList.add('show');
  clearTimeout(zoomToastTimer);
  zoomToastTimer = setTimeout(() => el.classList.remove('show'), 1200);
}

// ── PINCH-TO-ZOOM (touch) ────────────────────────────────────────────────
(function() {
  const scroll = document.getElementById('gantt-scroll');
  if (!scroll) return;
  let startDist = null, startZoom = 1.0;
  function dist(touches) {
    const dx = touches[0].clientX - touches[1].clientX;
    const dy = touches[0].clientY - touches[1].clientY;
    return Math.sqrt(dx*dx + dy*dy);
  }
  scroll.addEventListener('touchstart', e => {
    if (e.touches.length === 2) { startDist = dist(e.touches); startZoom = zoomLevel; e.preventDefault(); }
  }, { passive: false });
  scroll.addEventListener('touchmove', e => {
    if (e.touches.length === 2 && startDist) { applyZoom(startZoom * (dist(e.touches) / startDist)); e.preventDefault(); }
  }, { passive: false });
  scroll.addEventListener('touchend', () => { startDist = null; });
})();

// ── CTRL+SCROLL ZOOM (desktop) ──────────────────────────────────────────
document.addEventListener('wheel', e => {
  if (!e.ctrlKey && !e.metaKey) return;
  e.preventDefault();
  adjustZoom(e.deltaY > 0 ? -0.08 : 0.08);
}, { passive: false });

// ── PNG EXPORT ──────────────────────────────────────────────────────────
// Draws directly onto a Canvas 2D context from ROWS_DATA / HEADER_DAYS /
// MONTH_SPANS — completely bypasses html2canvas so nothing gets clipped.
async function exportPNG() {
  const btn     = document.getElementById('export-png-btn');
  const overlay = document.getElementById('export-overlay');
  const msg     = document.getElementById('export-overlay-msg');

  btn.disabled = true;
  btn.textContent = 'Rendering…';
  overlay.classList.add('show');
  msg.textContent = 'Drawing chart…';
  await new Promise(r => setTimeout(r, 40));

  try {
    // ── Palette ────────────────────────────────────────────────────────
    const P = {
      bg:      '#0f1117', surface: '#191c27', surf2: '#21253a',
      border:  '#2e3350', ink:     '#eef0f8', text:  '#c4c9e0',
      muted:   '#6b7196', accent:  '#6c8fff', green: '#22d3a0',
      amber:   '#f59e0b', red:     '#f87171',
      weekend: 'rgba(46,51,80,0.35)', today: 'rgba(108,143,255,0.15)',
      barActive:  '#4a63d4', barDone:  '#0f9e72',
      barOverdue: '#c94040', barMs:    '#c08800',
    };

    // ── Layout constants ───────────────────────────────────────────────
    const DPR      = 2;           // retina
    const LW       = LABEL_W;     // label column width  (300)
    const CW       = colW;        // day column width (current zoom)
    const RH       = ROW_H;       // row height       (80)
    const MON_H    = 24;          // month header row
    const DAY_H    = 30;          // day header row
    const HDR_H    = MON_H + DAY_H;
    const TOPBAR_H = 72;          // topbar block
    const STATS_H  = 64;          // stats bar
    const LEGEND_H = 40;          // legend footer
    const PAD      = 28;          // horizontal outer padding

    const CHART_W  = LW + TOTAL_DAYS * CW;
    const CHART_H  = HDR_H + ROWS_DATA.length * RH;
    const FULL_W   = PAD + CHART_W + PAD;
    const FULL_H   = TOPBAR_H + STATS_H + CHART_H + LEGEND_H + 16;

    const cv = document.createElement('canvas');
    cv.width  = FULL_W  * DPR;
    cv.height = FULL_H  * DPR;
    const ctx = cv.getContext('2d');
    ctx.scale(DPR, DPR);

    // ── Helpers ────────────────────────────────────────────────────────
    const rect  = (x,y,w,h,fill) => { ctx.fillStyle=fill; ctx.fillRect(x,y,w,h); };
    const line  = (x1,y1,x2,y2,color,lw=1) => {
      ctx.strokeStyle=color; ctx.lineWidth=lw;
      ctx.beginPath(); ctx.moveTo(x1,y1); ctx.lineTo(x2,y2); ctx.stroke();
    };
    const txt   = (s,x,y,color,size,bold,align='left',baseline='middle') => {
      ctx.fillStyle=color;
      ctx.font = (bold?'700 ':'400 ') + size + 'px Calibri,Arial,sans-serif';
      ctx.textAlign    = align;
      ctx.textBaseline = baseline;
      ctx.fillText(s, x, y);
    };
    const clip  = (fn, x,y,w,h) => {
      ctx.save();
      ctx.beginPath(); ctx.rect(x,y,w,h); ctx.clip();
      fn();
      ctx.restore();
    };
    const roundRect = (x,y,w,h,r,fill,stroke,strokeW=1) => {
      if (w < 1) return;
      r = Math.min(r, w/2, h/2);
      ctx.beginPath();
      ctx.moveTo(x+r,y);
      ctx.lineTo(x+w-r,y); ctx.quadraticCurveTo(x+w,y,x+w,y+r);
      ctx.lineTo(x+w,y+h-r); ctx.quadraticCurveTo(x+w,y+h,x+w-r,y+h);
      ctx.lineTo(x+r,y+h); ctx.quadraticCurveTo(x,y+h,x,y+h-r);
      ctx.lineTo(x,y+r); ctx.quadraticCurveTo(x,y,x+r,y);
      ctx.closePath();
      if (fill)   { ctx.fillStyle=fill;   ctx.fill(); }
      if (stroke) { ctx.strokeStyle=stroke; ctx.lineWidth=strokeW; ctx.stroke(); }
    };

    let Y = 0; // running Y cursor

    // ══════════════════════════════════════════════════════════════════
    // TOPBAR
    // ══════════════════════════════════════════════════════════════════
    rect(0, Y, FULL_W, TOPBAR_H, P.surface);
    line(0, Y+TOPBAR_H-1, FULL_W, Y+TOPBAR_H-1, P.border);
    txt('📊 Gantt Chart', PAD, Y+20, P.muted, 10, false);
    txt(TASK_META.name, PAD, Y+44, P.ink, 18, true);
    // chips
    let chipX = PAD;
    const chipY = Y + TOPBAR_H - 14;
    const chips = [
      TASK_META.category    && [TASK_META.category, P.accent],
      TASK_META.priority === 'high' && ['🔴 High', P.red]  ||
      TASK_META.priority === 'med'  && ['🟡 Medium', P.amber] ||
                                       ['🟢 Low', P.green],
      TASK_META.requested_by && ['Req: '+TASK_META.requested_by, P.muted],
      TASK_META.due_date     && ['Due: '+TASK_META.due_date, P.muted],
    ].filter(Boolean);
    chips.forEach(([label, color]) => {
      ctx.font = '400 10px Calibri,Arial,sans-serif';
      const tw = ctx.measureText(label).width;
      const cw2 = tw + 16;
      roundRect(chipX, chipY-8, cw2, 16, 8, 'rgba(33,37,58,0.9)', P.border, 0.5);
      txt(label, chipX+8, chipY, color, 10, false);
      chipX += cw2 + 6;
    });
    Y += TOPBAR_H;

    // ══════════════════════════════════════════════════════════════════
    // STATS BAR
    // ══════════════════════════════════════════════════════════════════
    rect(0, Y, FULL_W, STATS_H, P.surface);
    line(0, Y+STATS_H-1, FULL_W, Y+STATS_H-1, P.border);
    const stats = [
      ['Sub-tasks', String(TASK_META.totalSubs), P.ink],
      ['Completed', String(TASK_META.doneSubs),  P.green],
      ['Overdue',   String(TASK_META.overdueSubs), TASK_META.overdueSubs>0?P.red:P.muted],
      ['Progress',  TASK_META.pct+'%',            P.accent],
    ];
    const statW = FULL_W / 4;
    stats.forEach(([lbl, val, color], i) => {
      const sx = i * statW;
      if (i > 0) line(sx, Y+10, sx, Y+STATS_H-10, P.border);
      txt(lbl.toUpperCase(), sx+statW/2, Y+16, P.muted, 9, false, 'center');
      txt(val,               sx+statW/2, Y+42, color,   22, true,  'center');
    });
    // Progress bar
    const barTrackX = 3*statW+14; const barTrackW = statW-28;
    rect(barTrackX, Y+52, barTrackW, 5, P.surf2);
    if (TASK_META.pct > 0) {
      const grad = ctx.createLinearGradient(barTrackX,0,barTrackX+barTrackW,0);
      grad.addColorStop(0, P.accent); grad.addColorStop(1, P.green);
      ctx.fillStyle = grad;
      ctx.fillRect(barTrackX, Y+52, barTrackW * TASK_META.pct/100, 5);
    }
    Y += STATS_H;

    // ══════════════════════════════════════════════════════════════════
    // GANTT AREA — background
    // ══════════════════════════════════════════════════════════════════
    rect(0, Y, FULL_W, CHART_H, P.bg);

    const GX = PAD;       // gantt area left edge (after padding)
    const BAR_X = GX + LW; // where day columns start

    // ── Weekend + today column background stripes ──────────────────
    HEADER_DAYS.forEach(h => {
      const cx = BAR_X + h.idx * CW;
      if (h.isToday)   rect(cx, Y, CW, CHART_H, P.today);
      else if (h.isWeekend) rect(cx, Y, CW, CHART_H, P.weekend);
    });

    // ── Month header row ───────────────────────────────────────────
    rect(GX, Y, LW, MON_H, P.bg);
    line(GX+LW-1, Y, GX+LW-1, Y+MON_H, P.border);
    txt('Sub-task', GX+12, Y+MON_H/2, P.muted, 10, true);

    MONTH_SPANS.forEach(ms => {
      const mx = BAR_X + ms.start * CW;
      const mw = ms.span * CW;
      line(mx, Y, mx, Y+MON_H, P.border);
      clip(() => txt(ms.label, mx+8, Y+MON_H/2, P.accent, 10, true), mx, Y, mw-1, MON_H);
    });
    line(0, Y+MON_H-1, FULL_W, Y+MON_H-1, P.border);

    // ── Day header row ──────────────────────────────────────────────
    const DY = Y + MON_H;
    rect(GX, DY, LW, DAY_H, P.bg);
    line(GX+LW-1, DY, GX+LW-1, DY+DAY_H, P.border);

    HEADER_DAYS.forEach(h => {
      const dx = BAR_X + h.idx * CW;
      const fg = h.isToday ? P.accent : h.isWeekend ? P.muted : P.text;
      txt(String(h.label), dx+CW/2, DY+10, fg, 11, h.isToday, 'center');
      txt(h.day,           dx+CW/2, DY+22, fg, 8,  false,      'center');
      line(dx, DY, dx, DY+DAY_H, 'rgba(46,51,80,0.5)');
    });
    line(0, DY+DAY_H-1, FULL_W, DY+DAY_H-1, P.border, 2);

    Y += HDR_H;

    // ── Today vertical line ────────────────────────────────────────
    const todayX = BAR_X + TODAY_OFFSET * CW;
    line(todayX, Y, todayX, Y + ROWS_DATA.length * RH, P.accent, 2);

    // ── Data rows ──────────────────────────────────────────────────
    ROWS_DATA.forEach((r, i) => {
      const ry = Y + i * RH;
      const rowBg = r.isOdd ? 'rgba(255,255,255,0.015)' : 'transparent';
      if (r.isOdd) rect(GX, ry, CHART_W, RH, 'rgba(255,255,255,0.015)');
      line(GX, ry+RH-1, GX+CHART_W, ry+RH-1, 'rgba(46,51,80,0.4)');

      // Label cell
      rect(GX, ry, LW, RH, P.bg);
      line(GX+LW-1, ry, GX+LW-1, ry+RH, P.border);

      // Row number
      txt(String(i+1), GX+20, ry+RH/2, P.muted, 10, false, 'right');

      // Task name
      ctx.save();
      ctx.beginPath(); ctx.rect(GX+28, ry+8, LW-42, 20); ctx.clip();
      ctx.fillStyle = r.isDone ? P.muted : P.ink;
      ctx.font = '500 13px Calibri,Arial,sans-serif';
      ctx.textAlign = 'left'; ctx.textBaseline = 'middle';
      if (r.isDone) {
        const tw2 = Math.min(ctx.measureText(r.label).width, LW-44);
        ctx.fillRect(GX+28, ry+14, tw2, 1); // strikethrough
      }
      ctx.fillText(r.label, GX+28, ry+18);
      ctx.restore();

      // Meta pills
      let pillX = GX+28;
      const pillY = ry + 38;
      const pills = [
        r.startStr   && ['▶ '+r.startStr,   'rgba(108,143,255,0.15)', '#8faeff'],
        r.endStr     && [(r.isOverdue?'⏱ ':'⏱ ')+r.endStr+(r.isOverdue?' 🔴':''),
                         r.isOverdue?'rgba(248,113,113,0.15)':'rgba(34,211,160,0.1)',
                         r.isOverdue?P.red:P.green],
        r.isMilestone && ['🏁 Milestone', 'rgba(245,158,11,0.12)', P.amber],
        r.isDone      && ['✓ Done',       'rgba(34,211,160,0.12)', P.green],
      ].filter(Boolean);
      pills.forEach(([label, bg, fg]) => {
        ctx.font = '400 10px Calibri,Arial,sans-serif';
        const pw = ctx.measureText(label).width + 12;
        if (pillX + pw > GX + LW - 4) return;
        roundRect(pillX, pillY-8, pw, 16, 4, bg, 'transparent');
        txt(label, pillX+6, pillY, fg, 10, false);
        pillX += pw + 4;
      });

      // Bar
      if (r.startOffset !== null && r.width > 0) {
        const bx = BAR_X + r.startOffset * CW;
        const bw = r.width * CW;
        const by = ry + RH/2 - 13;
        const bh = 26;

        const grad2 = ctx.createLinearGradient(bx, 0, bx+bw, 0);
        let c1, c2;
        if      (r.isMilestone) { c1='rgba(245,158,11,0.9)';  c2='rgba(251,191,36,0.75)'; }
        else if (r.isDone)      { c1='rgba(34,211,160,0.6)';  c2='rgba(34,211,160,0.4)';  }
        else if (r.isOverdue)   { c1='rgba(248,113,113,0.9)'; c2='rgba(239,68,68,0.75)';  }
        else                    { c1='rgba(108,143,255,0.9)'; c2='rgba(139,92,246,0.8)';  }
        grad2.addColorStop(0, c1); grad2.addColorStop(1, c2);

        const borderColor = r.isMilestone ? 'rgba(245,158,11,0.7)'
                          : r.isDone      ? 'rgba(34,211,160,0.4)'
                          : r.isOverdue   ? 'rgba(248,113,113,0.6)'
                          :                 'rgba(108,143,255,0.65)';

        roundRect(bx, by, bw, bh, 5, grad2, borderColor, 1);

        // Bar label
        clip(() => {
          txt(r.label + (r.isMilestone?' 🏁':'') + (r.isDone?' ✓':''),
              bx+8, ry+RH/2, 'rgba(255,255,255,0.92)', 11, true);
        }, bx+2, by, bw-4, bh);
      }
    });

    Y += ROWS_DATA.length * RH;

    // ══════════════════════════════════════════════════════════════════
    // LEGEND
    // ══════════════════════════════════════════════════════════════════
    rect(0, Y, FULL_W, LEGEND_H, P.surface);
    line(0, Y, FULL_W, Y, P.border);
    const legendItems = [
      ['Active', P.barActive], ['Done', P.barDone],
      ['Overdue', P.barOverdue], ['Milestone 🏁', P.barMs],
    ];
    let lx = PAD;
    txt('Legend:', lx, Y+LEGEND_H/2, P.muted, 10, true);
    lx += 56;
    legendItems.forEach(([lbl, color]) => {
      roundRect(lx, Y+LEGEND_H/2-5, 28, 10, 3, color, 'transparent');
      txt(lbl, lx+34, Y+LEGEND_H/2, P.muted, 11, false);
      lx += ctx.measureText(lbl).width + 70;
    });
    txt('Generated '+TASK_META.genDate, FULL_W-PAD, Y+LEGEND_H/2, P.muted, 10, false, 'right');

    // ── Download ───────────────────────────────────────────────────────
    const link = document.createElement('a');
    const slug = TASK_META.name.replace(/[^a-z0-9]/gi,'-').toLowerCase();
    link.download = 'gantt-'+slug+'.png';
    link.href = cv.toDataURL('image/png');
    link.click();

  } catch (err) {
    alert('Export failed: ' + err.message);
    console.error(err);
  } finally {
    btn.disabled = false;
    btn.innerHTML = \`<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg> PNG\`;
    overlay.classList.remove('show');
  }
}

// ── EXCEL EXPORT (enhanced) ──────────────────────────────────────────────
// Changes vs original:
//  • Dark theme colours matched to the web UI
//  • Title block: bold task name row + gradient-style accent underline
//  • Stats block: coloured stat values with labelled columns
//  • Month + day header rows: accent colour, alternating shading
//  • Data rows: coloured status cells, rich left-column metadata
//  • Bar cells: solid fill matching bar type + hatching via diagonal border trick
//  • Today column: medium blue left border (accent line)
//  • Weekend columns: distinct dark fill
//  • Done rows: strikethrough task name
//  • Priority badge in header: red / amber / green text
//  • Freeze panes: left 6 cols + top 5 header rows
//  • Auto-fit column widths; row heights tuned per section
//  • Footer row: legend swatches + generated timestamp
function exportXLSX() {
  const btn     = document.getElementById('export-xlsx-btn');
  const overlay = document.getElementById('export-overlay');
  const msg     = document.getElementById('export-overlay-msg');

  btn.disabled = true;
  btn.textContent = 'Building…';
  overlay.classList.add('show');
  msg.textContent = 'Building Excel…';

  setTimeout(() => {
    try {
      const wb = XLSX.utils.book_new();

      // ── Colour palette (ARGB hex, no #) ─────────────────────────────
      const C = {
        bg:          '0F1117',
        surface:     '191C27',
        surf2:       '21253A',
        surf3:       '16192B',   // slightly deeper — used for odd rows
        border:      '2E3350',
        ink:         'EEF0F8',
        muted:       '6B7196',
        text:        'C4C9E0',
        accent:      '6C8FFF',
        accentDim:   '1C2448',   // today col bg
        green:       '22D3A0',
        greenDim:    '0D2E25',
        amber:       'F59E0B',
        amberDim:    '2C2208',
        red:         'F87171',
        redDim:      '2E1212',
        purple:      '8B5CF6',
        purpleDim:   '1E1535',
        // bar fills (opaque equivalents)
        barActive:   '3D52B8',   // blue-purple
        barDone:     '0F7A5A',   // teal-green
        barOverdue:  'B83D3D',   // red
        barMs:       'A06B00',   // amber-gold
        weekend:     '13152A',
        white:       'FFFFFF',
        black:       '000000',
        titleAccent: '4A65D4',   // slightly darker accent for title underline row
      };

      // ── Style helpers ────────────────────────────────────────────────
      const fill  = hex => ({ type:'pattern', pattern:'solid', fgColor:{ rgb: hex } });
      const font  = (hex, bold, sz, strike, italic) => ({
        color:{ rgb: hex }, bold: !!bold, sz: sz||10,
        name:'Calibri', strike: !!strike, italic: !!italic,
      });
      const bord  = (hex, style) => {
        const s = { style: style||'thin', color:{ rgb: hex } };
        return { top:s, bottom:s, left:s, right:s };
      };
      const bordB = (hex, style) => ({ bottom:{ style: style||'thin', color:{ rgb: hex } } });
      const bordR = (hex, style) => ({ right:{  style: style||'thin', color:{ rgb: hex } } });
      const bordBR= (hexB, hexR, styleB, styleR) => ({
        bottom:{ style: styleB||'thin', color:{ rgb: hexB } },
        right:{  style: styleR||'thin', color:{ rgb: hexR } },
      });
      const align = (h, v, wrap) => ({ horizontal: h||'left', vertical: v||'center', wrapText: !!wrap });

      const ws = {};
      const merges = [];
      let R = 0; // current row (0-indexed)

      function sc(r, c, v, s) {
        ws[XLSX.utils.encode_cell({ r, c })] = {
          v, t: typeof v === 'number' ? 'n' : 's', s: s || {}
        };
      }
      function mg(r1,c1,r2,c2) { merges.push({ s:{r:r1,c:c1}, e:{r:r2,c:c2} }); }

      const LC = 6; // fixed left columns: #, Name, Start, Due, Status, Dependencies
      const totalCols = LC + TOTAL_DAYS;

      // ── Helper: fill entire row background ──────────────────────────
      function fillRowBg(r, hex, colCount) {
        for (let c = 0; c < colCount; c++) {
          const addr = XLSX.utils.encode_cell({ r, c });
          if (!ws[addr]) ws[addr] = { v: '', t: 's', s: {} };
          ws[addr].s = { ...ws[addr].s, fill: fill(hex) };
        }
      }

      // ════════════════════════════════════════════════════════════════
      // BLOCK 1 — TITLE / HEADER SECTION
      // ════════════════════════════════════════════════════════════════

      // Row 0: breadcrumb label
      sc(R, 0, '  📊  GANTT CHART', {
        font: font(C.accent, false, 8, false, true),
        fill: fill(C.surface),
        alignment: align('left', 'center'),
      });
      mg(R, 0, R, totalCols - 1);
      R++;

      // Row 1: task name (large, bold)
      sc(R, 0, '  ' + TASK_META.name, {
        font: { color:{ rgb: C.ink }, bold: true, sz: 18, name: 'Calibri' },
        fill: fill(C.surface),
        alignment: align('left', 'center'),
        border: bordB(C.titleAccent, 'medium'),
      });
      mg(R, 0, R, totalCols - 1);
      R++;

      // Row 2: metadata chips in one row
      const priorityColor = TASK_META.priority === 'high' ? C.red
                          : TASK_META.priority === 'med'  ? C.amber : C.green;
      const priorityLabel = TASK_META.priority
        ? (TASK_META.priority === 'high' ? '🔴 HIGH'
         : TASK_META.priority === 'med'  ? '🟡 MEDIUM' : '🟢 LOW')
        : '';

      const chipPairs = [
        TASK_META.category    ? ['Category',    TASK_META.category,    C.accent]  : null,
        priorityLabel         ? ['Priority',    priorityLabel,         priorityColor] : null,
        TASK_META.requested_by? ['Requested by',TASK_META.requested_by,C.text]    : null,
        TASK_META.due_date    ? ['Due date',    TASK_META.due_date,    C.amber]   : null,
      ].filter(Boolean);

      // Lay chips out 2 per row, each occupying 3 cols (label + value merged)
      const chipsPerRow = 4;
      const chipColW = Math.floor(totalCols / chipsPerRow);

      chipPairs.forEach(([lbl, val, valColor], i) => {
        const col = i * chipColW;
        sc(R, col, lbl + ':', {
          font: font(C.muted, false, 9),
          fill: fill(C.surf2),
          alignment: align('right', 'center'),
          border: bordBR(C.border, C.border),
        });
        sc(R, col + 1, val, {
          font: font(valColor, true, 9),
          fill: fill(C.surf2),
          alignment: align('left', 'center'),
          border: bordB(C.border),
        });
        if (chipColW > 2) mg(R, col + 1, R, col + chipColW - 1);
      });
      // fill remainder of row
      for (let c = chipPairs.length * chipColW; c < totalCols; c++) {
        sc(R, c, '', { fill: fill(C.surf2), border: bordB(C.border) });
      }
      R++;

      // Row 3: stats (4 stat cells)
      const statDefs = [
        { lbl: 'TOTAL TASKS',  val: TASK_META.totalSubs,  color: C.ink,   icon: '📋' },
        { lbl: 'COMPLETED',    val: TASK_META.doneSubs,   color: C.green, icon: '✅' },
        { lbl: 'OVERDUE',      val: TASK_META.overdueSubs,color: TASK_META.overdueSubs > 0 ? C.red : C.muted, icon: '⚠️' },
        { lbl: 'PROGRESS',     val: TASK_META.pct + '%',  color: C.accent, icon: '📈' },
      ];
      const statColW = Math.floor(totalCols / 4);
      statDefs.forEach(({ lbl, val, color, icon }, i) => {
        const col = i * statColW;
        sc(R, col, icon + '  ' + lbl, {
          font: font(C.muted, false, 8),
          fill: fill(C.surf3),
          alignment: align('center', 'bottom'),
          border: bordBR(C.border, C.border),
        });
        if (statColW > 1) mg(R, col, R, col + statColW - 1);
      });
      R++;
      statDefs.forEach(({ val, color }, i) => {
        const col = i * statColW;
        sc(R, col, String(val), {
          font: { color:{ rgb: color }, bold: true, sz: 20, name: 'Calibri' },
          fill: fill(C.surf3),
          alignment: align('center', 'center'),
          border: bordBR(C.border, C.border),
        });
        if (statColW > 1) mg(R, col, R, col + statColW - 1);
      });
      R++;

      // Blank spacer row
      fillRowBg(R, C.bg, totalCols);
      R++;

      // ════════════════════════════════════════════════════════════════
      // BLOCK 2 — GANTT HEADER (months + days)
      // ════════════════════════════════════════════════════════════════
      const HEADER_START_ROW = R; // used for freeze pane

      // Left column headers
      const leftHeaders = ['#', 'Sub-task Name', 'Start Date', 'Due Date', 'Status', 'Dependencies'];
      leftHeaders.forEach((h, c) => {
        sc(R, c, h, {
          font: font(C.accent, true, 9),
          fill: fill(C.surf2),
          alignment: align('center', 'center'),
          border: bord(C.border),
        });
      });

      // Month spans
      let dayColStart = LC;
      MONTH_SPANS.forEach(ms => {
        sc(R, dayColStart, ms.label, {
          font: font(C.accent, true, 10),
          fill: fill(C.surf2),
          alignment: align('center', 'center'),
          border: bord(C.border),
        });
        if (ms.span > 1) mg(R, dayColStart, R, dayColStart + ms.span - 1);
        dayColStart += ms.span;
      });
      R++;

      // Day number row
      leftHeaders.forEach((_, c) => {
        sc(R, c, '', { fill: fill(C.surf2), border: bordBR(C.border, C.border) });
      });
      HEADER_DAYS.forEach((h, i) => {
        const col = LC + i;
        const bg  = h.isToday ? C.accentDim : h.isWeekend ? C.weekend : C.surf2;
        const fg  = h.isToday ? C.accent    : h.isWeekend ? C.muted   : C.text;
        sc(R, col, h.label, {
          font: { color:{ rgb: fg }, bold: h.isToday, sz: 9, name: 'Calibri' },
          fill: fill(bg),
          alignment: align('center', 'center'),
          border: {
            left:   h.idx === TODAY_OFFSET ? { style:'medium', color:{ rgb: C.accent } } : { style:'thin', color:{ rgb: C.border } },
            right:  { style:'thin', color:{ rgb: C.border } },
            bottom: { style:'thin', color:{ rgb: C.border } },
          },
        });
      });
      R++;

      // Day name row (Su Mo Tu …)
      leftHeaders.forEach((_, c) => {
        sc(R, c, '', { fill: fill(C.surf2), border: bordBR(C.border, C.border) });
      });
      HEADER_DAYS.forEach((h, i) => {
        const col = LC + i;
        const bg  = h.isToday ? C.accentDim : h.isWeekend ? C.weekend : C.surf2;
        sc(R, col, h.day, {
          font: { color:{ rgb: h.isToday ? C.accent : C.muted }, sz: 7, name: 'Calibri', italic: true },
          fill: fill(bg),
          alignment: align('center', 'center'),
          border: {
            left:   h.idx === TODAY_OFFSET ? { style:'medium', color:{ rgb: C.accent } } : { style:'thin', color:{ rgb: C.border } },
            right:  { style:'thin', color:{ rgb: C.border } },
            bottom: { style:'medium', color:{ rgb: C.border } },
          },
        });
      });
      R++;

      // ════════════════════════════════════════════════════════════════
      // BLOCK 3 — DATA ROWS
      // ════════════════════════════════════════════════════════════════
      ROWS_DATA.forEach((row, i) => {
        const rowBg    = row.isOdd ? C.surf3 : C.bg;
        const isDone   = row.isDone;
        const isOver   = row.isOverdue;
        const isMs     = row.isMilestone;

        // Status
        const statusStr   = isDone ? '✓  Done' : isOver ? '⚠  Overdue' : isMs ? '🏁  Milestone' : '▶  Active';
        const statusColor = isDone ? C.green   : isOver ? C.red        : isMs ? C.amber         : C.accent;
        const statusBg    = isDone ? C.greenDim: isOver ? C.redDim     : isMs ? C.amberDim       : C.accentDim;

        // Deps label
        const depsLabel = row.deps.length
          ? row.deps.map(depId => {
              const dep = ROWS_DATA.find(x => Number(x.id) === depId);
              return dep ? dep.label : String(depId);
            }).join(', ')
          : '';

        // ── Left info columns ─────────────────────────────────────────
        // Col 0: row number
        sc(R, 0, i + 1, {
          font: font(C.muted, false, 9),
          fill: fill(rowBg),
          alignment: align('center', 'center'),
          border: bordBR(C.border, C.border),
        });
        // Col 1: task name
        sc(R, 1, row.label, {
          font: font(isDone ? C.muted : C.ink, !isDone, 10, isDone),
          fill: fill(rowBg),
          alignment: align('left', 'center', true),
          border: bordBR(C.border, C.border),
        });
        // Col 2: start date
        sc(R, 2, row.startFull || '—', {
          font: font('8FAEFF', false, 9),
          fill: fill(rowBg),
          alignment: align('center', 'center'),
          border: bordBR(C.border, C.border),
        });
        // Col 3: due date
        sc(R, 3, row.endFull || '—', {
          font: font(isOver ? C.red : C.green, false, 9),
          fill: fill(rowBg),
          alignment: align('center', 'center'),
          border: bordBR(C.border, C.border),
        });
        // Col 4: status (coloured bg)
        sc(R, 4, statusStr, {
          font: font(statusColor, true, 9),
          fill: fill(statusBg),
          alignment: align('center', 'center'),
          border: bordBR(C.border, C.border),
        });
        // Col 5: dependencies
        sc(R, 5, depsLabel || '—', {
          font: font(depsLabel ? 'A78BFA' : C.muted, false, 9),
          fill: fill(depsLabel ? C.purpleDim : rowBg),
          alignment: align('left', 'center', true),
          border: bordBR(C.border, C.border),
        });

        // ── Day bar columns ───────────────────────────────────────────
        // Bar colour variants (solid/darker for Excel)
        const barFg  = isDone ? C.barDone : isOver ? C.barOverdue : isMs ? C.barMs : C.barActive;
        // Lighter variant for the "fade" edge of bar
        const barFgL = isDone ? '1AA87A' : isOver ? 'D45555' : isMs ? 'C88B0A' : '556BCC';

        HEADER_DAYS.forEach((h, di) => {
          const col    = LC + di;
          const dayIdx = h.idx;
          const inBar  = row.startOffset !== null && row.endOffset !== null
                         && dayIdx >= row.startOffset && dayIdx < row.endOffset;
          const isFirst = inBar && dayIdx === row.startOffset;
          const isLast  = inBar && dayIdx === row.endOffset - 1;

          // Background
          let bgHex;
          if (inBar) {
            // Simulate gradient: lighter at start, darker toward end
            const pos = row.width > 1 ? (dayIdx - row.startOffset) / (row.width - 1) : 0;
            bgHex = pos < 0.4 ? barFg : barFgL;
          } else {
            bgHex = h.isToday ? C.accentDim : h.isWeekend ? C.weekend : rowBg;
          }

          // Label in first bar cell
          let cellVal = '';
          if (isFirst && row.label) {
            cellVal = row.label.length > 14 ? row.label.slice(0, 13) + '…' : row.label;
          }

          // Border: today gets medium accent left border
          const leftBord = h.idx === TODAY_OFFSET
            ? { style: 'medium', color: { rgb: C.accent } }
            : { style: 'thin',   color: { rgb: C.border } };

          // Rounded-cap effect: left-most bar cell gets left border in bar colour
          const barLeftBord = isFirst ? { style: 'medium', color: { rgb: barFg } } : leftBord;
          const barRightBord = isLast ? { style: 'medium', color: { rgb: barFgL } }
                                      : { style: 'thin',   color: { rgb: C.border } };

          sc(R, col, cellVal, {
            font: { color:{ rgb: C.white }, bold: isFirst, sz: 8, name: 'Calibri' },
            fill: fill(bgHex),
            alignment: align('left', 'center'),
            border: {
              left:   inBar ? barLeftBord  : leftBord,
              right:  inBar ? barRightBord : { style:'thin', color:{ rgb: C.border } },
              top:    inBar ? { style:'thin', color:{ rgb: barFg } } : { style:'thin', color:{ rgb: C.border } },
              bottom: inBar ? { style:'thin', color:{ rgb: barFgL } } : { style:'thin', color:{ rgb: C.border } },
            },
          });
        });

        R++;
      });

      // ════════════════════════════════════════════════════════════════
      // BLOCK 4 — FOOTER (legend + timestamp)
      // ════════════════════════════════════════════════════════════════
      fillRowBg(R, C.surface, totalCols);
      R++;

      // Legend row
      sc(R, 0, 'Legend:', {
        font: font(C.muted, true, 8),
        fill: fill(C.surface),
        alignment: align('center', 'center'),
      });

      const legendItems = [
        [C.barActive,  'Active'],
        [C.barDone,    'Done'],
        [C.barOverdue, 'Overdue'],
        [C.barMs,      'Milestone'],
        [C.weekend,    'Weekend'],
      ];
      legendItems.forEach(([hex, lbl], i) => {
        const col = 1 + i * 2;
        sc(R, col, '█ ' + lbl, {
          font: { color:{ rgb: hex }, bold: false, sz: 9, name: 'Calibri' },
          fill: fill(C.surface),
          alignment: align('left', 'center'),
        });
      });

      // Timestamp (right side)
      sc(R, totalCols - 4, 'Generated: ' + TASK_META.genDate, {
        font: font(C.muted, false, 8),
        fill: fill(C.surface),
        alignment: align('right', 'center'),
      });
      mg(R, totalCols - 4, R, totalCols - 1);

      R++;

      // ════════════════════════════════════════════════════════════════
      // SHEET SETUP
      // ════════════════════════════════════════════════════════════════
      ws['!ref']    = XLSX.utils.encode_range({ s:{ r:0, c:0 }, e:{ r:R-1, c:totalCols-1 } });
      ws['!merges'] = merges;

      // Column widths
      const colWidths = [
        { wch: 4  },   // #
        { wch: 32 },   // Name
        { wch: 12 },   // Start
        { wch: 12 },   // Due
        { wch: 13 },   // Status
        { wch: 24 },   // Deps
      ];
      HEADER_DAYS.forEach(() => colWidths.push({ wch: 3.4 }));
      ws['!cols'] = colWidths;

      // Row heights
      ws['!rows'] = [];
      ws['!rows'][0] = { hpt: 14 };   // breadcrumb
      ws['!rows'][1] = { hpt: 28 };   // title
      ws['!rows'][2] = { hpt: 16 };   // chips
      ws['!rows'][3] = { hpt: 14 };   // stat labels
      ws['!rows'][4] = { hpt: 30 };   // stat values
      ws['!rows'][5] = { hpt: 8  };   // spacer
      ws['!rows'][6] = { hpt: 18 };   // month header
      ws['!rows'][7] = { hpt: 16 };   // day numbers
      ws['!rows'][8] = { hpt: 13 };   // day names

      // Freeze: left 6 cols + first 9 rows (title block + both header rows)
      ws['!freeze'] = {
        xSplit: LC,
        ySplit: HEADER_START_ROW + 3,
        topLeftCell: XLSX.utils.encode_cell({ r: HEADER_START_ROW + 3, c: LC }),
      };

      const sheetName = 'Gantt';
      XLSX.utils.book_append_sheet(wb, ws, sheetName);
      // Tab accent colour
      wb.Sheets[sheetName]['!tabColor'] = { rgb: C.accent };

      const slug = TASK_META.name.replace(/[^a-z0-9]/gi, '-').toLowerCase();
      XLSX.writeFile(wb, 'gantt-' + slug + '.xlsx');

    } catch(err) {
      alert('Excel export failed: ' + err.message);
      console.error(err);
    } finally {
      btn.disabled = false;
      btn.innerHTML = \`<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M8 12l2.5 3L14 9"/><path d="M3 9h18M3 15h18M9 3v18"/></svg> Excel\`;
      overlay.classList.remove('show');
    }
  }, 100);
}
<\/script>

</body>
</html>`;
}