// The cabinet page's "อุปกรณ์" tab (cabinets/partials/_parts): the cabinet's parts, one row each, a column per Sub Task that
// works through them. A cell ticks that Sub Task's own copy of the item through the usual checklist toggle; the whole table is
// read again after it (a receiver's tick may tick the source's too) and whenever the page's lists move (checklists-live).
export default function cabinetParts({ url, toggleUrl, data }) {
    return {
        columns: data.columns || [],
        rows: data.rows || [],
        body: data.body || [],
        opened: false,         // the tab was looked at: its rows are built only then (a big cabinet has hundreds)
        filter: null,          // a column index: only the rows still open there
        tag: null,             // a status id (สินค้าสต๊อก …): only the rows carrying it
        statuses: window.pmoChecklistStatuses || [],   // Settings > สีสถานะ Checklist, as the page has them
        busy: {},              // checklist id => being saved
        kept: [],              // rows ticked while a filter is on: they stay in sight until it changes (not gone from under the finger)
        asked: 0,              // the last read asked for
        tickedAt: 0,           // the read asked for when the last tick went out: older reads are not taken

        init() {
            const look = (t) => { if (t === 'parts') this.opened = true; };
            look(this.tab);
            this.$watch('tab', look);
            window.addEventListener('checklists-live', () => this.reload());
            this.$watch('filter', () => { this.kept = []; });
        },
        get shown() {
            const rows = this.tag === null ? this.rows : this.rows.filter((r) => (r.tags || []).includes(this.tag));
            return this.filter === null ? rows : rows.filter((r) => (r.cells[this.filter] && !r.cells[this.filter].done) || this.kept.includes(r.key));
        },
        tagsOf(r) { return (r.tags || []).map((id) => this.statuses.find((s) => s.id === id)).filter(Boolean); },
        /** the statuses the rows carry, with how many each */
        get tagList() {
            return this.statuses.map((s) => ({ ...s, n: this.rows.filter((r) => (r.tags || []).includes(s.id)).length })).filter((s) => s.n > 0);
        },
        chip(s) { return 'background:' + s.bg + ';color:' + s.fg; },
        open(i) {
            return this.rows.filter((r) => r.cells[i] && !r.cells[i].done).length;
        },
        pct(c) {
            return c.total ? Math.round((c.done / c.total) * 100) : 0;
        },
        cellTitle(c, cell) {
            if (!cell) return '';
            return cell.done ? c.name + ' · ' + (cell.by || '') + (cell.at ? ' ' + cell.at : '') : c.name;
        },
        async reload() {
            const mine = ++this.asked;
            try {
                const res = await fetch(url, { headers: { Accept: 'application/json' } });
                if (!res.ok) return;
                const d = await res.json();
                // asked for before a tick, or one still on its way: it may put a box back - the tick's own read follows
                if (mine <= this.tickedAt || Object.keys(this.busy).length) return;
                this.columns = d.columns; this.rows = d.rows; this.body = d.body;
            } catch (e) { /* the next change tries again */ }
        },
        async tick(i, cell, row = null) {
            if (!cell || this.busy[cell.id] || !this.columns[i].can) return;
            this.busy[cell.id] = true;
            this.tickedAt = this.asked;
            window.dispatchEvent(new CustomEvent('checklist-ticking'));
            if (row && this.filter !== null && !this.kept.includes(row.key)) this.kept.push(row.key);
            const want = !cell.done;
            cell.done = want;
            try {
                const res = await fetch(toggleUrl.replace('__ID__', cell.id), {
                    method: 'PATCH',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
                    body: JSON.stringify({ is_completed: want }),
                });
                if (!res.ok) {
                    cell.done = !want;
                    let msg = 'บันทึกไม่สำเร็จ';
                    try { msg = (await res.json()).message || msg; } catch (e) { /* not JSON */ }
                    window.showToast(msg, 'error');
                }
            } catch (e) {
                cell.done = !want;
                window.showToast('บันทึกไม่สำเร็จ', 'error');
            } finally {
                delete this.busy[cell.id];
                this.tickedAt = this.asked;
                this.reload();
            }
        },
    };
}
