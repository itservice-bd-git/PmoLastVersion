import Alpine from 'alpinejs';
import flatpickr from 'flatpickr';
import Sortable from 'sortablejs';
import checklistEditor from './checklist-editor';
import registerActivityTree from './activity-tree';
import registerAssignment from './assignment';
import registerTemplateEditor from './template-editor';
import registerCabinetPage from './cabinet-page';
import cabinetParts from './cabinet-parts';
import moImport from './mo-import';
import pmoBell from './bell';
import statusReport from './status-report';
import pmoProjectInfo from './project-info';
import noticeRules from './notice-rules';
import permissionTable from './permissions';
import pushDevice from './push-device';
import embedBridge from './embed-bridge';
import { registerWorkDays } from './work-days';
import pmoProjectDates from './project-dates';
import watchSession from './session-expiry';
import pmWeek from './pm-week';
import pageLoader from './page-loader';
import registerConfirmSheet from './confirm-sheet';

window.Alpine = Alpine;
window.Sortable = Sortable;
window.pmoProjectDates = pmoProjectDates;   // x-data of "เลื่อน / แก้วัน" (projects/partials/_dates), also fetched into Planning
window.flatpickr = flatpickr; // for date fields created after page load (e.g. the project modal on My Department)

Alpine.data('checklistEditor', checklistEditor);   // x-checklist-editor (cabinet + template pages)
Alpine.data('cabinetParts', cabinetParts);         // cabinets/show, the "อุปกรณ์" tab
Alpine.data('moImport', moImport);                 // projects/mo-import, "สร้างตู้จาก MO"
// Settings > สีสถานะ Checklist: every list of the cabinet page puts its items' statuses here (ownerId => [{ id, done, tags }]),
// so "สถานะในตู้นี้" and the Task headers add them up as they change
Alpine.store('checklistTags', {
    lists: {},
    tally(owners = null) {
        const n = {};
        Object.entries(this.lists).forEach(([o, items]) => {
            if (owners && !owners.includes(Number(o))) return;
            items.forEach((i) => i.tags.forEach((t) => { n[t] = n[t] || { n: 0 }; n[t].n++; }));
        });
        return (window.pmoChecklistStatuses || []).filter((s) => n[s.id]).map((s) => ({ ...s, ...n[s.id] }));
    },
});
registerActivityTree();                             // x-activity-tree
registerAssignment();                               // cabinet / project / dispatch: handing work to departments
registerTemplateEditor();                           // cabinet-templates/show
registerCabinetPage();                              // cabinets/show
Alpine.data('pmoBell', pmoBell);                    // the top bar's bell (layouts/app)
Alpine.data('statusReport', statusReport);          // x-status-report: the daily report / urgent alerts window
Alpine.data('pmoProjectInfo', pmoProjectInfo);      // projects/show "ข้อมูลโครงการ"
Alpine.data('noticeRules', noticeRules);            // Settings > แจ้งเตือน Checklist
Alpine.data('permissionTable', permissionTable);    // Settings > สิทธิ์การใช้งาน
Alpine.data('pushDevice', pushDevice);              // Settings > การแจ้งเตือน: web push on this device
embedBridge();                                     // x-embed-layout pages inside Planning's รอบส่ง window
registerWorkDays();                                // "จำนวนวัน" beside a Sub Task's start / due dates (work-days.js)
watchSession();                                    // logged out (left open too long): back to log in, then to this page - before Alpine starts, so its first calls are watched too
registerConfirmSheet();                             // every page: "are you sure?" as a sheet from the bottom (data-confirm / pmoConfirm)
pageLoader();                                       // every page: the orange line along the top (and "กำลังโหลด…" when slow) while the next page comes
pmWeek();                                           // dashboard สัปดาห์นี้: change the week without loading the whole page
// One page's own script is fetched only on that page (the rest stop carrying ~1/3 of the bundle), before Alpine starts so its
// components exist when the page's x-data asks for them.
const PAGE_SCRIPTS = [
    ['[x-data^="planningBoard"]', () => import('./planning').then((m) => m.default())],          // /planning/board
    ['[x-data^="deliveriesPage"]', () => import('./deliveries').then((m) => m.default())],       // /deliveries
    // reports/today (workSummary), reports/projects (projectSummary, built on workSummary), the dashboard's project panel
    ['[x-data^="workSummary"], [x-data^="projectSummary"], [x-data^="projectPanelHost"]', async () => {
        (await import('./work-summary')).default();
        (await import('./project-summary')).default();
    }],
];
Promise.all(PAGE_SCRIPTS.filter(([sel]) => document.querySelector(sel)).map(([, load]) => load()))
    .catch((e) => console.error(e))
    .finally(() => Alpine.start());

/**
 * Dates are shown dd/mm/yyyy in พ.ศ. everywhere (e.g. 15/09/2569); the value a form sends / a page stores stays
 * yyyy-mm-dd (ค.ศ.). Typing accepts either year (2569 or 2026).
 */
const pad2 = (n) => String(n).padStart(2, '0');
const thaiFormat = (date, fmt) => {
    if (fmt === 'Y-m-d') return date.getFullYear() + '-' + pad2(date.getMonth() + 1) + '-' + pad2(date.getDate());
    const day = pad2(date.getDate()) + '/' + pad2(date.getMonth() + 1) + '/' + (date.getFullYear() + 543);
    return fmt.includes('H') ? day + ' ' + pad2(date.getHours()) + ':' + pad2(date.getMinutes()) : day;
};
const thaiParse = (str, fmt) => {
    if (!str) return undefined;
    const s = String(str).trim();
    let m = s.match(/^(\d{4})-(\d{2})-(\d{2})/);
    if (m) return new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3]));
    m = s.match(/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/);
    if (!m) return undefined;
    const y = Number(m[3]) > 2400 ? Number(m[3]) - 543 : Number(m[3]);
    const d = new Date(y, Number(m[2]) - 1, Number(m[1]));
    return d.getMonth() === Number(m[2]) - 1 ? d : undefined;
};
window.thaiDate = (iso) => { const d = thaiParse(iso); return d ? thaiFormat(d, 'd/m/Y') : ''; };
window.thaiFormat = thaiFormat;   // for date fields made by page scripts (flatpickr({ formatDate: window.thaiFormat, parseDate: window.thaiParse }))
window.thaiParse = thaiParse;

/**
 * A day-and-time field: shown dd/mm/yyyy HH:mm (พ.ศ.), sent yyyy-mm-dd HH:mm (ค.ศ.); typing takes either year.
 * onChange gets the value to send ('' when cleared).
 */
const dtParse = (str) => {
    const s = String(str || '').trim();
    const t = s.match(/(\d{1,2}):(\d{2})$/);
    const day = thaiParse(s.replace(/\s*\d{1,2}:\d{2}$/, ''));
    if (!day) return undefined;
    if (t) day.setHours(Number(t[1]), Number(t[2]));
    return day;
};
window.thaiDateTime = (el, value, onChange) => flatpickr(el, {
    enableTime: true, time_24hr: true, dateFormat: 'Y-m-d H:i', altInput: true, altFormat: 'd/m/Y H:i', altInputClass: el.className,
    formatDate: (d, f) => (f.startsWith('Y') ? thaiFormat(d, 'Y-m-d') + ' ' + pad2(d.getHours()) + ':' + pad2(d.getMinutes()) : thaiFormat(d, f)),
    parseDate: dtParse, allowInput: true, disableMobile: true, defaultDate: value || null,
    onChange: (d, v) => onChange(v),
});

/**
 * Native <input type="date"> renders its display in the visitor's own browser/OS locale (often mm/dd/yyyy, ค.ศ.), which
 * the server can't override. flatpickr shows a dd/mm/yyyy (พ.ศ.) text field instead while the original input stays (hidden)
 * and keeps the yyyy-mm-dd value - so forms, x-model and @change handlers work unchanged. Inputs added later (Alpine
 * templates, fetch) are picked up too, and the visible field follows the original: its value set from code, disabled,
 * hidden (x-show) and classes.
 */
const nativeValue = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value');

function enhanceDate(el) {
    el.setAttribute('data-flatpickr-init', '1');
    // disableMobile: on a phone flatpickr would put the phone's own date field in instead (its locale, often ค.ศ.) - the
    // พ.ศ. calendar is the same on every screen
    const fp = flatpickr(el, { dateFormat: 'Y-m-d', altInput: true, altFormat: 'd/m/Y', formatDate: thaiFormat, parseDate: thaiParse, altInputClass: el.className, allowInput: true, disableMobile: true });
    const alt = fp.altInput;
    if (!alt) return;
    // a <label for> of the original (now hidden) input points at the field people see and type in
    if (el.id) {
        alt.id = el.id + '-shown';
        document.querySelectorAll('label[for="' + CSS.escape(el.id) + '"]').forEach((l) => { l.htmlFor = alt.id; });
    }
    // an aria-label / title on the original (a field with no visible label, e.g. a checklist item's date) names the shown one too
    for (const name of ['aria-label', 'title']) {
        if (el.hasAttribute(name) && !alt.hasAttribute(name)) alt.setAttribute(name, el.getAttribute(name));
    }
    let syncing = false;
    // a value set from code (x-model, :value, el.value = …) shows in the visible field too
    Object.defineProperty(el, 'value', {
        configurable: true,
        get() { return nativeValue.get.call(this); },
        set(v) {
            nativeValue.set.call(this, v);
            if (syncing) return;
            syncing = true;
            try { fp.setDate(v || null, false); } finally { syncing = false; }
        },
    });
    const mirror = () => {
        alt.disabled = el.disabled;
        alt.style.display = el.style.display === 'none' ? 'none' : '';
        alt.className = el.className.split(/\s+/).filter((c) => c && c !== 'flatpickr-input' && c !== 'active').join(' ') + ' flatpickr-input';
    };
    mirror();
    new MutationObserver(mirror).observe(el, { attributes: true, attributeFilter: ['disabled', 'style', 'class'] });
}

// not one already done, nor a field flatpickr made itself (its phone field, .flatpickr-mobile): enhancing that one made
// flatpickr add another, and so on - the page froze on phones as soon as a form with a date opened (ส่งถึงแล้ว, 2026-11)
const DATE_TODO = 'input[type="date"]:not([data-flatpickr-init]):not(.flatpickr-mobile)';

function initDatePickers(root = document) {
    root.querySelectorAll(DATE_TODO).forEach(enhanceDate);
}

document.addEventListener('DOMContentLoaded', () => {
    initDatePickers();
    // date inputs that appear later (Alpine x-if / x-for, fetched HTML); a removed one takes its calendar with it
    new MutationObserver((records) => {
        for (const r of records) {
            r.addedNodes.forEach((n) => { if (n.nodeType === 1) { if (n.matches && n.matches('input[type="date"]')) { if (n.matches(DATE_TODO)) enhanceDate(n); } else initDatePickers(n); } });
            r.removedNodes.forEach((n) => {
                if (n.nodeType !== 1) return;
                (n._flatpickr ? [n] : [...(n.querySelectorAll ? n.querySelectorAll('[data-flatpickr-init]') : [])]).forEach((x) => { if (x._flatpickr) x._flatpickr.destroy(); });
            });
        }
    }).observe(document.body, { childList: true, subtree: true });
});

/**
 * A photo from a phone's camera (3-5 MB) made small before it goes up - quicker on a site's mobile data, and well under
 * the server's upload limits: its long side to 1600 px, JPEG. Anything else (PDF, a small picture) as it is; a picture the
 * browser cannot draw too. Another kind of picture (WEBP, ...) is always turned into a JPEG. Used by งานจัดส่ง's ส่งถึงแล้ว and the driver's page (driver/show).
 */
window.pmoShrinkImage = function (file, max = 1600) {
    const type = file.type || '';
    const jpegOrPng = /^image\/(jpeg|png)$/.test(type);
    // another kind of picture (an Android gallery's WEBP, ...) always becomes a JPEG: the server takes JPG / PNG / PDF only
    const other = type.startsWith('image/') && !jpegOrPng;
    const small = file.size < 700 * 1024;
    if (!other && (!jpegOrPng || small)) return Promise.resolve(file);   // not a picture, or a JPEG / PNG small enough
    return new Promise((resolve) => {
        const url = URL.createObjectURL(file), img = new Image();
        img.onload = () => {
            const k = Math.min(1, max / Math.max(img.naturalWidth, img.naturalHeight));
            const c = document.createElement('canvas');
            c.width = Math.round(img.naturalWidth * k); c.height = Math.round(img.naturalHeight * k);
            c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
            URL.revokeObjectURL(url);
            c.toBlob((blob) => resolve(blob && (other || blob.size < file.size)
                ? new File([blob], file.name.replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg', lastModified: file.lastModified }) : file), 'image/jpeg', 0.82);
        };
        img.onerror = () => { URL.revokeObjectURL(url); resolve(file); };
        img.src = url;
    });
};

// Exposed so pages that insert new date inputs via fetch (no full reload)
// can enhance them the same way without duplicating this setup.
window.initDatePickers = initDatePickers;

/**
 * "บันทึกแล้ว" and the like (2026-12-04): a small capsule under the top bar, in the middle (#app-toast-container in
 * layouts/app, where the page's own session('success') / ('error') is already drawn). Success goes by itself after a few
 * seconds, an error stays longer and has ×; pointing at one holds it. Plain CSS (.app-toast in app.css): built here, not
 * scanned by Tailwind.
 */
const TOAST_ICON = {
    success: '<path stroke-linecap="round" stroke-linejoin="round" d="m5 12.5 4.5 4.5L19 7.5"/>',
    error: '<path stroke-linecap="round" d="M12 7v6.5M12 17h.01"/>',
    warning: '<path stroke-linecap="round" d="M12 7v6.5M12 17h.01"/>',
    info: '<path stroke-linecap="round" d="M12 11v6M12 7.5h.01"/>',
};
const TOAST_LIFE = { success: 3500, info: 4500, warning: 6000, error: 8000 };

function armToast(toast, type) {
    let timer;
    const drop = () => { clearTimeout(timer); toast.classList.remove('app-toast-show'); setTimeout(() => toast.remove(), 220); };
    const arm = () => { clearTimeout(timer); timer = setTimeout(drop, TOAST_LIFE[type] || 4000); };
    toast.addEventListener('mouseenter', () => clearTimeout(timer));
    toast.addEventListener('mouseleave', arm);
    toast.querySelector('.app-toast-close')?.addEventListener('click', drop);
    requestAnimationFrame(() => requestAnimationFrame(() => toast.classList.add('app-toast-show')));
    arm();
}

function showToast(message, type = 'success') {
    if (!TOAST_ICON[type]) type = 'success';
    let container = document.getElementById('app-toast-container');
    if (!container) {
        container = document.createElement('div');
        container.id = 'app-toast-container';
        document.body.appendChild(container);
    }
    const toast = document.createElement('div');
    toast.className = 'app-toast app-toast-' + type;
    toast.setAttribute('role', type === 'error' ? 'alert' : 'status');
    toast.innerHTML = '<span class="app-toast-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6">'
        + TOAST_ICON[type] + '</svg></span><span class="app-toast-text"></span>'
        + '<button type="button" class="app-toast-close" aria-label="ปิด"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" d="M6 6l12 12M18 6 6 18"/></svg></button>';
    toast.querySelector('.app-toast-text').textContent = message;
    container.prepend(toast);
    [...container.querySelectorAll('.app-toast')].slice(3).forEach((t) => t.remove());   // three at most
    armToast(toast, type);
}

// the page's own message (session success / error), drawn by the server already: let it go the same way
document.querySelectorAll('#app-toast-container .app-toast[data-type]').forEach((t) => armToast(t, t.dataset.type));

window.showToast = showToast;

// "ไม่รับงาน": opens the reason dialog (components/reject-dialog, in layouts/app); resolves to the reason, or null when cancelled
window.askRejectReason = ({ title, detail } = {}) => new Promise((resolve) => {
    window.dispatchEvent(new CustomEvent('ask-reject-reason', { detail: { title, detail, resolve } }));
});

// A page's tab (?tab=...) kept in the address bar as it changes, so the browser's Back / a reload / a shared link
// returns to the same tab. The default tab is left out of the URL.
window.keepTabInUrl = (tab, defaultTab) => {
    try {
        const u = new URL(location.href);
        if (tab === defaultTab) u.searchParams.delete('tab'); else u.searchParams.set('tab', tab);
        history.replaceState(history.state, '', u);
    } catch (e) { /* old browser: the tab is just not remembered */ }
};
