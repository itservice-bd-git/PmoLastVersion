// the top bar's bell (layouts/app): polls notifications.feed every 15 s. Since 2026-12-04 everything comes out of the bell:
// a new notice is a bubble pointing at it (the bell rings once), and an urgent one opens the bell itself at "ต้องทำ"
// (it used to be a window over the page, components/status-report).
const csrf = () => document.querySelector('meta[name="csrf-token"]').content;

// what a notice is about, in a word and a colour (the word, so not by colour alone); a kind not here shows no word
const KINDS = {
    assigned: ['งานใหม่', 'blue'], waiting: ['รอรับงาน', 'blue'],
    overdue: ['เลยกำหนด', 'red'], alert: ['แจ้งถึงแผนก', 'red'], rejected: ['ไม่รับงาน', 'red'], delivery_rejected: ['ขนส่งไม่รับงาน', 'red'],
    mention: ['แท็กคุณ', 'violet'],
    due_soon: ['ใกล้ครบกำหนด', 'amber'], delivery_todo: ['งานจัดส่ง', 'amber'], delivery: ['การจัดส่ง', 'amber'],
    accepted: ['รับงานแล้ว', 'green'], started: ['เริ่มงาน', 'green'], completed: ['เสร็จงาน', 'green'], project_done: ['ปิดโครงการ', 'green'],
    comment: ['ความคิดเห็น', 'slate'], due_changed: ['เลื่อนวัน', 'slate'], project_rescheduled: ['เลื่อนวัน', 'slate'],
};
const TONE = {   // written out whole, so Tailwind keeps them
    blue: ['bg-blue-600', 'text-blue-800'], red: ['bg-red-600', 'text-red-800'], violet: ['bg-violet-600', 'text-violet-800'],
    amber: ['bg-amber-500', 'text-amber-800'], green: ['bg-emerald-600', 'text-emerald-800'], slate: ['bg-slate-400', 'text-slate-600'],
};

export default function pmoBell(cfg) {
    // a notice is "new" when it was not on the list yet, or the project's notice gained an event (its time / latest line moved)
    const stamp = (n) => n.at + '|' + (n.latest || n.body || '');
    const items = (f) => f.todo.concat(f.feed);
    return {
        cfg, feed: cfg.feed, open: false, tab: 'all', fresh: new Set(), urgentOpen: false,
        bubble: null, bubbleMore: 0, bubbleTimer: null, ringing: false,
        tag: null, seen: new Set(cfg.feed.urgent), known: new Map(items(cfg.feed).map((n) => [n.id, stamp(n)])), started: false,
        init() {
            if (this.started) return;   // once per page, however init() is reached
            this.started = true;
            const poll = () => { if (!document.hidden) this.refresh(); };
            setInterval(poll, 15000);   // same pace as Planning's refresh
            document.addEventListener('visibilitychange', poll);
            // urgent ones not acknowledged yet: open at "ต้องทำ" on every page until they are (as the alert window did)
            if (this.feed.urgent.length) this.$nextTick(() => this.openUrgent());
        },
        kind(n) { const k = KINDS[n && n.kind]; return k ? { label: k[0], dot: TONE[k[1]][0], text: TONE[k[1]][1] } : null; },
        urgentIds() { return new Set(this.feed.urgent.map((u) => String(u).split(':')[0])); },
        isUrgent(n) { return !n.acked && this.urgentIds().has(n.id); },
        urgentLeft() { return this.feed.todo.filter((n) => this.isUrgent(n)).length; },
        // "ใหม่" while the bell is open shows what was new when it opened (the server already counts it seen)
        isNew(n) { return n.new || this.fresh.has(n.id); },
        toggle() {
            if (this.open) { this.close(); return; }
            this.show('all');
        },
        show(tab) {
            this.dropBubble();
            this.open = true;
            this.tab = tab;
            this.fresh = new Set(items(this.feed).filter((n) => n.new).map((n) => n.id));
            if (this.feed.unread > 0 || this.fresh.size) { this.feed.unread = 0; this.post(cfg.seen); }
        },
        openUrgent() { this.ring(); this.urgentOpen = true; this.show('todo'); },
        close() { this.open = false; this.urgentOpen = false; this.fresh = new Set(); },
        ack(n) { n.acked = true; this.post(cfg.ack.replace('__ID__', n.id)); },
        ackAll() { this.feed.todo.forEach((n) => { n.acked = true; }); this.post(cfg.ackAll); },
        ring() { this.ringing = false; this.$nextTick(() => { this.ringing = true; setTimeout(() => { this.ringing = false; }, 800); }); },

        // ---- the bubble: the newest notice, pointing at the bell; goes after 9 s (held while pointed at / focused) ----
        showBubble(n, more) {
            this.bubble = { ...n, readUrl: cfg.read.replace('__ID__', n.id) };
            this.bubbleMore = more;
            this.ring();
            this.armBubble();
        },
        armBubble() { clearTimeout(this.bubbleTimer); this.bubbleTimer = setTimeout(() => this.dropBubble(), 9000); },
        holdBubble() { clearTimeout(this.bubbleTimer); },
        dropBubble() { clearTimeout(this.bubbleTimer); this.bubble = null; },
        ackBubble() {
            const n = this.feed.todo.find((x) => x.id === this.bubble.id);
            if (n) n.acked = true;
            this.post(cfg.ack.replace('__ID__', this.bubble.id));
            this.dropBubble();
        },

        async post(url) {
            try {
                const res = await fetch(url, { method: 'POST', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf() } });
                if (res.ok) this.take(await res.json(), false);
            } catch (e) { /* offline: the next refresh catches up */ }
        },
        async refresh() {
            try {
                const res = await fetch(cfg.url, { headers: { 'Accept': 'application/json', ...(this.tag ? { 'If-None-Match': this.tag } : {}) } });
                if (res.status === 304) return;   // nothing new since the last ask
                if (res.ok) { this.tag = res.headers.get('ETag'); this.take(await res.json(), true); }
            } catch (e) { /* offline: keep what we have */ }
        },
        take(feed, announce) {
            const fresh = feed.urgent.filter((id) => !this.seen.has(id));
            feed.urgent.forEach((id) => this.seen.add(id));
            const news = items(feed).filter((n) => n.new && this.known.get(n.id) !== stamp(n));
            items(feed).forEach((n) => this.known.set(n.id, stamp(n)));
            this.feed = feed;
            if (!announce) return;
            if (fresh.length) { this.openUrgent(); return; }   // urgent: the bell opens at "ต้องทำ"
            if (news.length && !this.open) this.showBubble(news[0], Math.max(news.length, feed.unread) - 1);
        },
    };
}
