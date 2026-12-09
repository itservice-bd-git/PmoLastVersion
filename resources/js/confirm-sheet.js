// "Are you sure?" for the whole app (2026-12-04): a sheet that rises from the bottom (components/confirm-sheet) in place of
// the browser's own confirm box, which showed the site's address and a bare "OK".
//
//   await window.pmoConfirm({ title, body, ok, tone, type })   -> true / false
//     title  the question, naming the thing ("ลบรถ 6 ล้อเครน?")
//     body   what happens after (optional)
//     ok     the button, saying the action ("ลบรถ"), never "ตกลง"
//     tone   'danger' (red: delete, cancel) or 'primary' (blue); worked out from the words when left out
//     type   a word to type before the button works (deleting a project: its number)
//
// Forms and buttons ask without any script of their own:
//   <form data-confirm="ลบกฎนี้?" data-confirm-ok="ลบกฎ" ...>                      asks on submit
//   <button type="submit" data-confirm="คืนค่าเริ่มต้น?" data-confirm-ok="...">      asks on click, then submits with it
// data-confirm holds the whole message: the question up to its "?", then what happens after (or set data-confirm-body).
// Optional: data-confirm-tone, data-confirm-type.

const DANGER = /^(ลบ|ยกเลิก|เอา.*ออก|ล้าง|ไม่รับ)/;

// "ลบตัวเลือกนี้? โครงการที่เลือกไว้จะถูกล้างค่า" -> the question and what follows it; "(...)" around the rest comes off
export function splitMessage(message) {
    const text = String(message || '').trim();
    const at = text.search(/\?(\s|$)/);
    if (at < 0) {
        const nl = text.indexOf('\n');
        return nl < 0 ? { title: text, body: '' } : { title: text.slice(0, nl).trim(), body: text.slice(nl + 1).trim() };
    }
    const body = text.slice(at + 1).trim().replace(/^\((.*)\)$/s, '$1');
    return { title: text.slice(0, at + 1).trim(), body };
}

export function pmoConfirm(opts = {}) {
    const o = typeof opts === 'string' ? splitMessage(opts) : { ...opts };
    if (!o.ok) o.ok = 'ยืนยัน';
    if (!o.tone) o.tone = DANGER.test(o.ok) || DANGER.test(o.title || '') ? 'danger' : 'primary';
    if (!o.cancel) o.cancel = /^ยกเลิก/.test(o.ok) ? 'ไม่ยกเลิก' : 'ยกเลิก';   // "ยกเลิก" beside "ยกเลิกรอบส่ง" would read as the same thing
    return new Promise((resolve) => {
        window.dispatchEvent(new CustomEvent('pmo-confirm', { detail: { ...o, resolve } }));
    });
}

const optionsOf = (el) => {
    const d = el.dataset;
    const m = splitMessage(d.confirm);
    return { title: m.title, body: d.confirmBody ?? m.body, ok: d.confirmOk, tone: d.confirmTone, type: d.confirmType };
};

export default function registerConfirmSheet() {
    window.pmoConfirm = pmoConfirm;

    // a form: hold the submit, ask, then send it again with the same submit button (its name / value / formaction)
    document.addEventListener('submit', async (e) => {
        const form = e.target;
        if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-confirm')) return;
        if (form.dataset.confirmed) { delete form.dataset.confirmed; return; }
        e.preventDefault();
        e.stopImmediatePropagation();
        const submitter = e.submitter && e.submitter.form === form ? e.submitter : null;
        if (await pmoConfirm(optionsOf(form))) {
            form.dataset.confirmed = '1';
            submitter ? form.requestSubmit(submitter) : form.requestSubmit();
        }
    }, true);

    // a button or a link that asks on its own (e.g. a second submit button of a form)
    document.addEventListener('click', async (e) => {
        const el = e.target.closest('button[data-confirm], a[data-confirm]');
        if (!el || el.disabled) return;
        if (el.dataset.confirmed) { delete el.dataset.confirmed; return; }
        e.preventDefault();
        e.stopImmediatePropagation();
        if (!(await pmoConfirm(optionsOf(el)))) return;
        if (el.tagName === 'A') { window.location.href = el.href; return; }
        if (el.form && el.type === 'submit') {
            if (el.form.hasAttribute('data-confirm')) el.form.dataset.confirmed = '1';   // asked once is enough
            el.form.requestSubmit(el);
            return;
        }
        el.dataset.confirmed = '1';
        el.click();
    }, true);
}
