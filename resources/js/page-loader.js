// Every page (2026-12-02): the moment a link or a form leaves the page, a thin orange line runs along the top; when the next
// page is slow to come (over SLOW_MS: the dashboard, สรุปงานรายโครงการ and Planning take 1-5 s on the shared host) a quiet
// "กำลังโหลด…" shows in the middle too. Nothing for what stays on the page: a #link, a new tab, an export / download, a
// modifier click, and whatever Alpine stopped (@click.prevent, @submit.prevent, a confirm sheet said no). Pages left by a script
// (a whole table row as a link, a filter that sends its form, a reload after saving, ออกจากระบบ) are caught on beforeunload.
// Styles: app.css .page-load-*.
const SLOW_MS = 600;
const GIVE_UP_MS = 15000;   // a download or a cancelled load never unloads the page: put it away by then

let bar;
let veil;
let slow;
let giveUp;
let quiet = false;   // the next beforeunload is a download (an export), not a page: no line for it

/** an export by script (window.location = …/export): tell the loader first - window.pageLoaderSkip() */
function skipNext() {
    quiet = true;
    setTimeout(() => { quiet = false; }, 1500);
}

function parts() {
    if (bar) return;
    bar = document.createElement('div');
    bar.className = 'page-load-bar';
    bar.setAttribute('aria-hidden', 'true');
    veil = document.createElement('div');
    veil.className = 'page-load-veil';
    veil.setAttribute('role', 'status');
    veil.innerHTML = '<span class="page-load-pill"><span class="page-load-spin" aria-hidden="true"></span>กำลังโหลด…</span>';
    document.body.append(bar, veil);
}

function start() {
    if (bar && bar.classList.contains('is-on')) return;
    parts();
    bar.classList.add('is-on');
    slow = setTimeout(() => veil.classList.add('is-on'), SLOW_MS);
    giveUp = setTimeout(stop, GIVE_UP_MS);
}

function stop() {
    clearTimeout(slow);
    clearTimeout(giveUp);
    bar?.classList.remove('is-on');
    veil?.classList.remove('is-on');
}

/** whether going to this link leaves the page for another page of this site, in this tab */
function leaves(link) {
    if (link.target && link.target !== '_self') return false;
    if (link.hasAttribute('download')) return false;
    const url = new URL(link.href, location.href);
    if (url.origin !== location.origin || !/^https?:$/.test(url.protocol)) return false;
    if (url.pathname === location.pathname && url.search === location.search) return false;   // #anchor on this page
    if (/export|download/i.test(url.pathname) || /\.(pdf|xlsx?|csv|zip|docx?)$/i.test(url.pathname)) return false;

    return true;
}

export default function pageLoader() {
    // decided once every handler of the click has had its say (setTimeout 0): Alpine's .prevent and the other scripts' own
    // document listeners (pm-week's week buttons, cabinet-page, assignment) that keep a link on the page
    document.addEventListener('click', (event) => {
        if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        const link = event.target.closest?.('a[href]');
        if (!link) return;
        setTimeout(() => {
            if (event.defaultPrevented) return;
            if (leaves(link)) start(); else skipNext();   // an export link / mailto: the beforeunload it brings is not a page
        }, 0);
    });
    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (form.target && form.target !== '_self') return;
        if (/export|download/i.test(form.getAttribute('action') || '')) return;
        setTimeout(() => { if (!event.defaultPrevented) start(); }, 0);
    });
    // any other way out: a script setting location, form.submit(), a reload. Decided after every handler ran - a page that
    // asks "leave without saving?" (permissions.js) and is told to stay has prevented it by then
    window.addEventListener('beforeunload', (event) => {
        setTimeout(() => { if (!event.defaultPrevented && !quiet) start(); }, 0);
    });
    window.pageLoaderSkip = skipNext;
    // back / forward brings the old page back as it was (with the line on): put it away
    window.addEventListener('pageshow', stop);
}
