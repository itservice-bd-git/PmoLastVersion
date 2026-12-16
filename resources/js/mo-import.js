// projects/mo-import: "สร้างตู้จาก MO". Read the MO export (a file, or rows pasted), show per MO what it would do (MoImport::plan),
// let the person set how many cabinets, change / take out / add lines, then send the list as it should be in each cabinet
// (MoImport::apply).
//
// A line from the plan: status "add" (not in the cabinet), "match" (the cabinet has one with that code - "have"), "gone" (in the
// cabinet, not in the file). Whether a match changes is decided here, once the quantity per cabinet is known: the MO's
// quantity is for all its cabinets ("รวมทุกตู้", divided) or for one ("ต่อ 1 ตู้").
export default function moImport({ previewUrl, applyUrl, backUrl }) {
    const csrf = () => document.querySelector('meta[name="csrf-token"]').content;
    const isInt = (n) => Math.abs(n - Math.round(n)) < 1e-9;
    const num = (v) => (v === null || v === undefined || v === '' || Number.isNaN(Number(v)) ? null : Number(v));
    let keys = 0;

    return {
        plan: null, templates: [], fileName: '', text: '', pasting: false,
        loading: false, saving: false, error: '', result: null,

        async read(form) {
            this.error = ''; this.result = null; this.loading = true;
            try {
                const res = await fetch(previewUrl, { method: 'POST', body: form, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() } });
                const d = await res.json().catch(() => ({}));
                if (!res.ok) { this.error = d.message || 'อ่านไฟล์ไม่สำเร็จ'; this.plan = null; return; }
                this.templates = d.templates;
                const def = (d.templates.find((t) => t.default) || d.templates[0] || {}).id || null;
                this.plan = d.mos.map((m) => {
                    // an MO with cabinets already: new ones are made unless "อัปเดตตู้เดิม" is picked
                    const kept = m.lines.map((l) => this.row(l, { use: l.status !== 'gone' }));
                    const fresh = (m.fresh || []).map((l) => this.row(l, { use: true }));
                    return {
                        // one MO opens with its lines shown; several open folded, a card at a time
                        open: d.mos.length === 1,
                        ...m, templateId: def, dueDate: '', showSame: false, total: true, mode: 'new',
                        count: 1, lines: m.state === 'update' ? fresh : kept, kept, fresh,
                    };
                });
            } catch (e) { this.error = 'อ่านไฟล์ไม่สำเร็จ'; }
            finally { this.loading = false; }
        },
        row(l, more = {}) {
            return { have: null, wasCode: null, wasName: null, locked: false, manual: false, edited: false, editing: false, per: '', draft: null, ...l, key: ++keys, ...more };
        },
        pick(ev) {
            const f = ev.target.files[0];
            if (!f) return;
            this.fileName = f.name;
            const form = new FormData(); form.append('file', f);
            this.read(form);
            ev.target.value = '';
        },
        drop(ev) {
            const f = ev.dataTransfer.files[0];
            if (!f) return;
            this.fileName = f.name;
            const form = new FormData(); form.append('file', f);
            this.read(form);
        },
        readText() {
            if (!this.text.trim()) return;
            this.fileName = '';
            const form = new FormData(); form.append('text', this.text);
            this.read(form);
        },

        /** An MO with cabinets already: make new ones in this project ("new", the default), or change theirs ("update"). */
        isNew(m) { return m.mode === 'new'; },
        setMode(m, mode) {
            if (m.mode === mode || m.state !== 'update') return;
            m.mode = mode;
            m.lines = mode === 'new' ? m.fresh : m.kept;
            m.count = mode === 'new' ? 1 : m.cabinets.length;
        },

        // ---------------------------------------------------------------- quantities and what each line does
        units(m) { return Math.max(1, Math.min(50, parseInt(m.count, 10) || 1)); },
        /** The line's quantity in each cabinet: the one typed, else the MO's (divided among them, rounded up to 1 decimal: 5 / 3 = 1.7). */
        perCab(m, l) {
            if (num(l.per) !== null) return num(l.per);
            const q = num(l.qty);
            if (q === null) return null;
            const n = this.units(m);
            if (!m.total || n === 1) return q;
            return Math.ceil((q / n) * 10 - 1e-9) / 10;
        },
        /** Divided into a fraction (5 / 3 = 1.7): it goes in so, unless another number is typed - shown to be looked at. */
        fraction(m, l) {
            const q = num(l.qty);
            return l.use && l.status !== 'gone' && q !== null && m.total && this.units(m) > 1 && num(l.per) === null && !isInt(q / this.units(m));
        },
        changed(m, l) {
            if (l.status !== 'match' || !l.have) return true;
            return l.have.code !== l.code || l.have.name !== l.name || num(l.have.qty) !== this.perCab(m, l);
        },
        /** add / update / same / gone / delete / skip - what the row will do, for its badge and the counts. */
        state(m, l) {
            if (l.status === 'gone') return l.use ? 'delete' : 'gone';
            if (!l.use) return 'skip';
            if (l.status === 'add') return 'add';
            return this.changed(m, l) ? 'update' : 'same';
        },
        badge(m, l) {
            const s = this.state(m, l);
            if (s === 'add' && l.manual) return ['เพิ่มเอง', 'bg-amber-100 text-amber-800'];
            if ((s === 'add' || s === 'update') && l.edited) return ['แก้แล้ว', 'bg-violet-100 text-violet-700'];
            return {
                add: ['เพิ่ม', 'bg-blue-100 text-blue-700'], update: ['แก้', 'bg-amber-100 text-amber-800'], same: ['ตรงกัน', 'bg-slate-100 text-slate-600'],
                gone: [l.locked ? 'ไม่อยู่ใน MO · ติ๊กแล้ว' : 'ไม่อยู่ใน MO', 'bg-red-50 text-red-700'], delete: ['ลบ', 'bg-red-100 text-red-700'],
                skip: ['ไม่เพิ่ม', 'bg-slate-100 text-slate-500'],
            }[s];
        },
        fractions(m) { return m.lines.filter((l) => this.fraction(m, l)).length; },
        count(m, s) { return m.lines.filter((l) => this.state(m, l) === s).length; },
        visible(m) { return m.lines.filter((l) => m.showSame || l.editing || this.state(m, l) !== 'same'); },
        template(m) { return this.templates.find((t) => t.id === Number(m.templateId)) || {}; },
        qty(v) { return num(v) === null ? '' : String(Number(Number(v).toFixed(2))); },
        unitList(m) { return Array.from({ length: Math.min(this.units(m), 12) }, (_, i) => i + 1); },

        // ---------------------------------------------------------------- changing lines
        edit(l) { l.draft = { code: l.code, name: l.name, qty: l.qty ?? '', kind: l.kind }; l.editing = true; },
        keep(m, l) {
            const d = l.draft;
            if (!String(d.code).trim() || !String(d.name).trim()) { this.error = 'ใส่รหัสและรายละเอียดก่อน'; return; }
            this.error = '';
            const was = { code: l.code, name: l.name, qty: num(l.qty), kind: l.kind };
            Object.assign(l, { code: String(d.code).trim(), name: String(d.name).trim(), qty: num(d.qty), kind: d.kind, editing: false, draft: null, use: true });
            if (!l.manual) l.edited = l.edited || was.code !== l.code || was.name !== l.name || was.qty !== l.qty || was.kind !== l.kind;
        },
        cancel(m, l) {
            if (l.manual && !l.code && !l.name) { m.lines = m.lines.filter((x) => x !== l); return; }
            l.editing = false; l.draft = null;
        },
        toggle(m, l) {
            if (l.manual) { m.lines = m.lines.filter((x) => x !== l); return; }
            if (l.locked) return;
            l.use = !l.use;
        },
        allOpen() { return (this.plan || []).every((m) => m.open); },
        openAll(open) { (this.plan || []).forEach((m) => { m.open = open; }); },
        addLine(m) {
            m.open = true;
            const l = this.row({ code: '', name: '', qty: null, kind: 'part', status: 'add' }, { manual: true, use: true });
            m.lines.push(l);
            this.edit(l);
            this.$nextTick(() => document.getElementById('mo-edit-code-' + l.key)?.focus());
        },

        // ---------------------------------------------------------------- saving
        get doable() { return this.plan || []; },
        blocked(m) { return m.lines.some((l) => l.editing); },
        does(m) { return this.isNew(m) || m.lines.some((l) => ['add', 'update', 'delete'].includes(this.state(m, l))); },
        /** Nothing to write: the button just goes back to the project. */
        get idle() { return !this.doable.some((m) => this.does(m)); },
        get ready() { return this.doable.some((m) => this.does(m)) && !this.doable.some((m) => this.does(m) && this.blocked(m)); },
        get label() {
            const made = this.doable.filter((m) => this.isNew(m)).reduce((n, m) => n + this.units(m), 0);
            const upd = this.doable.filter((m) => !this.isNew(m) && this.does(m)).reduce((n, m) => n + m.cabinets.length, 0);
            return [made ? 'สร้าง ' + made + ' ตู้' : '', upd ? 'อัปเดต ' + upd + ' ตู้' : ''].filter(Boolean).join(' · ') || 'ตกลง';
        },
        payload(m) {
            const action = (l) => ({ add: 'add', update: 'update', delete: 'delete' }[this.state(m, l)] || 'keep');
            return {
                mo: m.mo, state: this.isNew(m) ? 'new' : 'update', cabinetId: m.cabinets ? m.cabinets[0].id : null, count: this.units(m),
                name: m.name || null, templateId: m.templateId || null, dueDate: m.dueDate || null,
                partsSubtask: m.partsSubtask || null, bodySubtask: m.bodySubtask || null,
                lines: m.lines.filter((l) => l.code && l.name && !(l.status === 'add' && !l.use)).map((l) => ({
                    code: l.code, wasCode: l.wasCode, wasName: l.wasName, name: l.name, qty: l.status === 'gone' ? num(l.qty) : this.perCab(m, l), kind: l.kind, action: action(l),
                })),
            };
        },
        async save() {
            if (this.idle) { window.location.href = backUrl; return; }
            if (this.saving || !this.ready) return;
            this.saving = true; this.error = '';
            try {
                const res = await fetch(applyUrl, { method: 'POST', body: JSON.stringify({ mos: this.doable.filter((m) => this.does(m)).map((m) => this.payload(m)) }),
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() } });
                const d = await res.json().catch(() => ({}));
                if (!res.ok) { this.error = d.message || (d.errors ? Object.values(d.errors)[0][0] : 'บันทึกไม่สำเร็จ'); return; }
                this.result = d; this.plan = null;
            } catch (e) { this.error = 'บันทึกไม่สำเร็จ'; }
            finally { this.saving = false; }
        },
    };
}
