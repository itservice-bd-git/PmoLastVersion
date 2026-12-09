export default function statusReport(cfg) {
    const get = (k, d) => { try { return localStorage.getItem(k) ?? d; } catch (e) { return d; } };
    const set = (k, v) => { try { localStorage.setItem(k, v); } catch (e) { /* storage blocked - preference just won't stick */ } };

    return {
        cfg, open: false, step: 'report', data: null,
        pref: get('statusReport.pref', 'daily'),

        async load() {
            const res = await fetch(cfg.url, { headers: { 'Accept': 'application/json' } });
            if (!res.ok) throw new Error('status report ' + res.status);
            this.data = await res.json();
        },

        // Page load: the daily report if the preference allows and there is work - not while urgent notices wait to be
        // acknowledged: the bell opens at "ต้องทำ" for those (bell.js, 2026-12-04), and the report comes on a later page
        async init() {
            try {
                await this.load();
                if (this.data.alerts.length > 0) return;
                const due = this.pref === 'always' || (this.pref === 'daily' && get('statusReport.lastShown', '') !== this.data.date);
                if (due && this.data.totals.pending > 0) { this.markShown(); this.step = 'report'; this.open = true; }
            } catch (e) { /* the popup is a convenience - never break the page over it */ }
        },

        async openReport() {
            try { await this.load(); this.step = 'report'; this.open = true; } catch (e) { window.showToast && window.showToast('โหลดรายงานไม่สำเร็จ', 'error'); }
        },

        markShown() { set('statusReport.lastShown', this.data.date); },
        savePref() { set('statusReport.pref', this.pref); },
        close() { this.open = false; },
    };
}
