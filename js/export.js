// export.js — PDF export logic for Task Tracker (Landscape Version)
function bulletize(str) {
  // Replaces "&" with a centered bullet point
  return String(str || '').replace(/\s*&\s*/g, ' \u2022 ');
}

async function exportToPDF() {
  if (typeof window.jspdf === 'undefined') {
    showToast('PDF library not loaded yet, try again in a moment');
    return;
  }

  const { jsPDF } = window.jspdf;

  // ── Orientation changed to Landscape ────────────────────────────────────────
  // Landscape A4: 297 x 210 mm
  const doc      = new jsPDF({ orientation: 'landscape', unit: 'mm', format: 'a4' });
  const PAGE_W   = 297;
  const PAGE_H   = 210;
  const MARGIN   = 14;
  const CONTENT_W = PAGE_W - (MARGIN * 2);

  const now        = new Date();
  const dateStr    = now.toLocaleDateString('en-MY', { day: 'numeric', month: 'long', year: 'numeric' });
  const monthLabel = document.getElementById('month-select')?.selectedOptions[0]?.text || 'All';

  // ── Header bar ───────────────────────────────────────────────────────────────
  doc.setFillColor(17, 24, 39);
  doc.rect(0, 0, PAGE_W, 25, 'F');
  doc.setFont('helvetica', 'bold');
  doc.setFontSize(16);
  doc.setTextColor(16, 185, 129);
  doc.text('Task Tracker', MARGIN, 10);
  doc.setFontSize(9);
  doc.setTextColor(160, 160, 160);
  doc.text('Export: ' + monthLabel + '  \u2022  Generated: ' + dateStr, MARGIN, 17);

  // ── KPI strip ────────────────────────────────────────────────────────────────
  const kpiTasks = getTasksForCurrentFilter();
  const kpi      = computeKPI(kpiTasks);
  const kpiItems = [
    { label: 'Total',       val: kpi.total },
    { label: 'Not started', val: kpi.todo  },
    { label: 'In progress', val: kpi.inprog },
    { label: 'Done',         val: kpi.done  },
    { label: 'Completion',   val: kpi.total ? Math.round(kpi.done / kpi.total * 100) + '%' : '0%' },
  ];
  
  // KPI width now scales to the wider landscape page
  const kpiW = (CONTENT_W - (kpiItems.length - 1) * 2) / kpiItems.length;
  let kx = MARGIN;
  kpiItems.forEach(k => {
    doc.setFillColor(241, 242, 245);
    doc.roundedRect(kx, 28, kpiW, 14, 2, 2, 'F');
    doc.setFont('helvetica', 'normal');
    doc.setFontSize(7);
    doc.setTextColor(107, 114, 128);
    doc.text(k.label, kx + 3, 33);
    doc.setFont('helvetica', 'bold');
    doc.setFontSize(12);
    doc.setTextColor(17, 24, 39);
    doc.text(String(k.val), kx + 3, 40);
    kx += kpiW + 2;
  });

  // ── Fetch subtasks ──────────────────────────────────────────────────────────
  const visibleOwners = allOwners.filter(o => {
    if (isAdmin && activeDepartment !== 'all' && o.department !== activeDepartment) return false;
    return true;
  });

  const visibleTasks = [];
  visibleOwners.forEach(owner => {
    sortedTasks(filteredTasks(owner.owner_code)).forEach(t => visibleTasks.push(t));
  });

  const subtaskMap = {};
  await Promise.all(visibleTasks.map(async t => {
    try {
      const r = await fetch(API + 'tasks.php?id=' + t.id);
      const d = await r.json();
      subtaskMap[t.id] = d.subtasks || [];
    } catch (e) {
      subtaskMap[t.id] = [];
    }
  }));

  // ── Per-owner tables ──────────────────────────────────────────────────────────
  let startY = 48;

  // Optimized Column widths for Landscape (Total ~269mm)
  const colWidths = {
    0: 12,   // #
    1: 130,  // Task / Sub-task (Expanded)
    2: 45,   // Category (Expanded)
    3: 25,   // Priority
    4: 30,   // Status
    5: 27,   // Due
  };

  visibleOwners.forEach(owner => {
    const tasks = sortedTasks(filteredTasks(owner.owner_code));
    if (!tasks.length) return;

    if (startY > PAGE_H - 40) { doc.addPage(); startY = 14; }

    doc.setFont('helvetica', 'bold');
    doc.setFontSize(10);
    doc.setTextColor(17, 24, 39);
    doc.text(
      bulletize(owner.name) + (owner.department ? '  [' + bulletize(owner.department) + ']' : ''),
      MARGIN,
      startY + 5
    );
    startY += 9;

    const tableBody = [];

    tasks.forEach((t, i) => {
      const priMap  = { high: 'High', med: 'Medium', low: 'Low' };
      const statMap = { todo: 'Not started', inprog: 'In progress', done: 'Done' };
      const due     = t.due_date
        ? new Date(t.due_date).toLocaleDateString('en-MY', { day: 'numeric', month: 'short', year: 'numeric' })
        : '\u2014';
      const subs    = subtaskMap[t.id] || [];

      tableBody.push({
        isTask: true,
        data: [
          i + 1,
          bulletize(t.name),
          bulletize(t.category),
          priMap[t.priority] || t.priority,
          statMap[t.status]  || t.status,
          due,
        ],
        task: t,
      });

      subs.forEach(s => {
        const isDone = Number(s.is_done) === 1;
        tableBody.push({
          isTask: false,
          data: [
            '',
            s.label,
            '', '', '',
            isDone ? 'Done' : 'Pending',
          ],
          isDone,
        });
      });
    });

    doc.autoTable({
      head: [['#', 'Task / Sub-task', 'Category', 'Priority', 'Status', 'Due']],
      body: tableBody.map(r => r.data),
      startY,
      margin: { left: MARGIN, right: MARGIN },
      tableWidth: CONTENT_W,
      styles: {
        fontSize: 8.5,
        cellPadding: 3,
        font: 'helvetica',
        textColor: [17, 24, 39],
        overflow: 'linebreak',
      },
      headStyles: {
        fillColor: [17, 24, 39],
        textColor: [255, 255, 255],
        fontStyle: 'bold',
      },
      columnStyles: {
        0: { cellWidth: colWidths[0] },
        1: { cellWidth: colWidths[1] },
        2: { cellWidth: colWidths[2] },
        3: { cellWidth: colWidths[3] },
        4: { cellWidth: colWidths[4] },
        5: { cellWidth: colWidths[5] },
      },
      didParseCell: (data) => {
        if (data.section !== 'body') return;
        const row = tableBody[data.row.index];
        if (!row) return;

        if (row.isTask) {
          data.cell.styles.fontStyle = 'bold';
          const status = row.task.status;
          if (status === 'done')   data.cell.styles.textColor = [15, 118, 101];
          if (status === 'inprog') data.cell.styles.textColor = [136, 84, 0];

          if (data.column.index === 3) {
            const pri = row.task.priority;
            if (pri === 'high') data.cell.styles.textColor = [185, 28, 28];
            if (pri === 'med')  data.cell.styles.textColor = [161, 98, 7];
            if (pri === 'low')  data.cell.styles.textColor = [21, 128, 61];
          }
        } else {
          data.cell.styles.fillColor = [248, 249, 250];
          data.cell.styles.fontStyle = 'normal';
          data.cell.styles.fontSize  = 7.5;
          data.cell.styles.textColor = [100, 100, 100];
          data.cell.styles.overflow = 'linebreak';

          if (data.column.index === 1 && row.isDone) {
            data.cell.styles.textColor = [156, 163, 175];
          }
        }
      },
      didDrawPage: (data) => { startY = data.cursor.y + 6; },
    });

    startY = doc.lastAutoTable.finalY + 10;
  });

  // ── Footer ──────────────────────────────────────────────────────────────────
  const pageCount = doc.internal.getNumberOfPages();
  const footerY   = PAGE_H - 8;
  for (let i = 1; i <= pageCount; i++) {
    doc.setPage(i);
    doc.setFontSize(7);
    doc.setTextColor(150, 150, 150);
    doc.text('Task Tracker  \u2022  Page ' + i + ' of ' + pageCount, MARGIN, footerY);
    doc.text('Exported ' + dateStr, PAGE_W - MARGIN, footerY, { align: 'right' });
  }

  const filename = 'tasks-' + now.getFullYear() + '-' + String(now.getMonth() + 1).padStart(2, '0') + '.pdf';
  doc.save(filename);
  showToast('PDF exported \u2713');
}