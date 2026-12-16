/** "ข้อมูลโครงการ": the cabinet table's search / filters / pages, and which alert popover is open (one at a time). */
export default function pmoProjectInfo(rows) {
    const STATUS = { not_started: ['ยังไม่เริ่ม', 'bg-slate-100 text-slate-600'], in_progress: ['กำลังผลิต', 'bg-blue-50 text-blue-700'],
        completed: ['เสร็จแล้ว', 'bg-emerald-50 text-emerald-700'], on_hold: ['พักไว้', 'bg-amber-50 text-amber-700'] };
    const RISK = { high: ['สูง', 'text-red-600'], watch: ['เฝ้าระวัง', 'text-orange-600'], ok: ['ปกติ', 'text-slate-500'], none: ['-', 'text-slate-400'] };
    return {
        rows, q: '', status: '', type: '', risk: '', page: 1, per: 30, alert: null, filters: false,
        // one MO with several cabinets (#1, #2 …): a row of its own, folded; ▸ opens it. "แยกทุกตู้" lists them all as before
        byMo: true, opened: {},
        activeFilters() { return [this.status, this.type, this.risk].filter(Boolean).length; },
        filtered() {
            const q = this.q.trim().toLowerCase();
            return this.rows.filter((r) => (! q || (r.mo + ' ' + (r.model || '')).toLowerCase().includes(q))
                && (! this.status || r.status === this.status)
                && (! this.type || r.type === this.type)
                && (! this.risk || (this.risk === 'delayed' ? r.delayed : (this.risk === 'late-tasks' ? r.lateTasks > 0 : r.risk === this.risk))));
        },
        hasUnits() { return this.rows.some((r) => r.unit); },
        /** the table's lines: a cabinet, or an MO's folded row (its cabinets under it when opened) - the pages count these */
        top() {
            const rows = this.filtered();
            if (! this.byMo) return rows;
            const many = {};
            rows.forEach((r) => { if (r.unit) many[r.moNo] = (many[r.moNo] || 0) + 1; });
            const out = [], seen = {};
            rows.forEach((r) => {
                if (! r.unit || many[r.moNo] < 2) { out.push(r); return; }
                if (seen[r.moNo]) { seen[r.moNo].units.push(r); return; }
                seen[r.moNo] = { group: true, id: 'mo-' + r.moNo, moNo: r.moNo, units: [r] };
                out.push(seen[r.moNo]);
            });
            out.forEach((g) => { if (g.group) Object.assign(g, this.sum(g.units)); });
            return out;
        },
        sum(units) {
            const by = [...units].sort((a, b) => (a.unit || 0) - (b.unit || 0));
            const slow = by.reduce((m, r) => (r.progress < m.progress ? r : m), by[0]);
            const dated = by.filter((r) => r.dueKey).sort((a, b) => a.dueKey.localeCompare(b.dueKey));
            const open = by.filter((r) => r.status !== 'completed' && r.daysLeft !== null).sort((a, b) => a.daysLeft - b.daysLeft);
            return {
                units: by, no: by[0].no, model: by[0].model, site: by[0].site.replace(/ #\d+$/, ''),
                progress: Math.round(by.reduce((n, r) => n + r.progress, 0) / by.length),
                done: by.filter((r) => r.progress >= 100).length,
                current: slow.current, currentColor: slow.currentColor, currentDept: slow.currentDept,
                due: dated.length ? dated[0].due : null, daysLeft: open.length ? open[0].daysLeft : null,
                lateTasks: by.reduce((n, r) => n + (r.lateTasks || 0), 0),
            };
        },
        isOpen(g) { return !! this.opened[g.moNo] || this.q.trim() !== ''; },   // a search shows the cabinets it found
        toggle(g) { this.opened = { ...this.opened, [g.moNo]: ! this.opened[g.moNo] }; },
        pages() { return Math.max(1, Math.ceil(this.top().length / this.per)); },
        paged() {
            this.page = Math.min(this.page, this.pages());
            return this.top().slice((this.page - 1) * this.per, this.page * this.per)
                .flatMap((e) => (e.group && this.isOpen(e) ? [e, ...e.units.map((r) => ({ ...r, child: true }))] : [e]));
        },
        statusLabel: (s) => (STATUS[s] || [s])[0], statusClass: (s) => (STATUS[s] || ['', 'bg-slate-100 text-slate-600'])[1],
        riskLabel: (r) => RISK[r][0], riskClass: (r) => RISK[r][1],
        // the due column only speaks up when it matters: late (red) or within a week (orange)
        dueLabel: (d) => d === null ? '' : (d < 0 ? '· เลย ' + (-d) + ' วัน' : (d === 0 ? '· วันนี้' : '· ' + d + ' วัน')),
        dueClass: (d) => d === null ? '' : (d < 0 ? 'text-red-600' : (d <= 7 ? 'text-orange-600' : 'text-slate-400')),
    };
}
