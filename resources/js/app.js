import Alpine from 'alpinejs';
import collapse from '@alpinejs/collapse';
import focus from '@alpinejs/focus';
import docSheet from './doc-sheet';

window.Alpine = Alpine;
Alpine.plugin(collapse);
Alpine.plugin(focus);

/*
 * Installable app (PWA): the service worker from the manifest link's data-sw, and the browser's install offer kept for
 * the header's «Yüklə» button — it comes early, before Alpine starts.
 */
const manifestLink = document.querySelector('link[rel="manifest"][data-sw]');
if (manifestLink && 'serviceWorker' in navigator && window.isSecureContext) {
    window.addEventListener('load', () => navigator.serviceWorker.register(manifestLink.dataset.sw).catch(() => {}));
}
window.__pwaPrompt = null;
window.addEventListener('beforeinstallprompt', (e) => {
    e.preventDefault();
    window.__pwaPrompt = e;
    window.dispatchEvent(new CustomEvent('glaust:pwa'));
});
window.addEventListener('appinstalled', () => {
    window.__pwaPrompt = null;
    window.dispatchEvent(new CustomEvent('glaust:pwa'));
});

/** UI text from the layout's window.__i18n (Azerbaijani text is the key). */
const t = (s) => (window.__i18n && window.__i18n[s]) || s;
const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';
const reducedMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;
const pageData = (id, fallback = null) => {
    const el = document.getElementById(id);
    if (!el) return fallback;
    try { return JSON.parse(el.textContent); } catch { return fallback; }
};

/**
 * JSON helper. Server AJAX endpoints answer HTTP 200 with {ok:false, message} for
 * business errors because the hosting CDN strips bodies from 4xx responses.
 */
async function api(url, { method = 'GET', body = null } = {}) {
    const res = await fetch(url, {
        method,
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': csrf(),
            ...(body ? { 'Content-Type': 'application/json' } : {}),
        },
        body: body ? JSON.stringify(body) : null,
        credentials: 'same-origin',
    });
    if (res.status === 401 || res.status === 419) {
        window.location.reload();
        throw new Error('Sessiya bitib');
    }
    let data = null;
    try { data = await res.json(); } catch { /* empty body */ }
    if (!res.ok || !data) throw new Error(data?.message || t('Server xətası') + ' (' + res.status + ')');
    return data;
}
window.glaustApi = api;

// localStorage can throw (private mode, blocked storage); Alpine expressions cannot hold try/catch.
window.glaustPref = {
    get(key) { try { return localStorage.getItem(key); } catch { return null; } },
    set(key, value) { try { localStorage.setItem(key, value); } catch { /* ignore */ } },
};

// Same output as the PHP num() helper: "1 234 567,50" (NBSP grouping, comma decimals),
// independent of the browser's Intl locale data.
const fmt = (value, decimals = 2) => {
    const n = Number(value) || 0;
    const [int, frac] = Math.abs(n).toFixed(decimals).split('.');
    const grouped = int.replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
    return (n < 0 && Number(Math.abs(n).toFixed(decimals)) !== 0 ? '-' : '') + grouped + (frac ? ',' + frac : '');
};

const fmtRate = (rate) => {
    const s = Number(rate).toFixed(8).replace(/0+$/, '');
    const [i, f = ''] = s.split('.');
    return i + ',' + f.padEnd(4, '0');
};
window.glaustFmt = { fmt, fmtRate };
// The bank's fee rule of a currency in force on a date for a bank (its key, as BankFeeRule::bankKey), from
// BankFeeRule::timeline() ([{bank, currency, from, percent, minimum, maximum}, ...], oldest first): the bank's own
// rule, else the rule for every bank.
const feeRuleOn = (fees, cur, date, bank) => {
    let own = null, all = null;
    (fees || []).forEach((r) => {
        if (r.currency !== cur || (r.from !== null && date && r.from > date)) return;
        if (r.bank === null) all = r; else if (bank && r.bank === bank) own = r;
    });
    return own || all;
};
window.glaustFeeRule = feeRuleOn;

/* ---------- theme ---------- */
Alpine.store('theme', {
    mode: document.documentElement.dataset.theme || 'system',
    get dark() { return document.documentElement.classList.contains('dark'); },
    set(mode) {
        this.mode = mode;
        try { localStorage.setItem('glaust-theme', mode); } catch { /* private mode */ }
        applyTheme(mode);
        api('/profile/theme', { method: 'POST', body: { theme: mode } }).catch(() => {});
    },
});
function applyTheme(mode) {
    const dark = mode === 'dark' || (mode === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
    document.documentElement.classList.toggle('dark', dark);
    document.documentElement.dataset.theme = mode;
    window.dispatchEvent(new CustomEvent('glaust:theme', { detail: { dark } }));
}
window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', () => {
    if (Alpine.store('theme').mode === 'system') applyTheme('system');
});

/* ---------- toasts ---------- */
Alpine.store('toasts', {
    items: [],
    push(type, message, timeout = 4500) {
        const id = Date.now() + Math.random();
        this.items.push({ id, type, message });
        setTimeout(() => this.remove(id), timeout);
    },
    remove(id) { this.items = this.items.filter((t) => t.id !== id); },
});
window.glaustApi = api;
window.toast = (type, message) => Alpine.store('toasts').push(type, message);

/* ---------- confirm dialog for destructive forms ---------- */
Alpine.store('confirm', {
    open: false, title: '', message: '', action: 'Sil', form: null,
    ask(form) {
        this.form = form;
        this.title = form.dataset.confirmTitle || t('Əminsiniz?');
        this.message = form.dataset.confirm || t('Bu əməliyyat geri qaytarıla bilməz.');
        this.action = form.dataset.confirmAction || 'Sil';
        this.open = true;
    },
    accept() { const f = this.form; this.open = false; this.form = null; if (f) { f.dataset.confirmed = '1'; f.requestSubmit ? f.requestSubmit() : f.submit(); } },
    cancel() { this.open = false; this.form = null; },
});
document.addEventListener('submit', (e) => {
    const form = e.target;
    if (form instanceof HTMLFormElement && form.dataset.confirm !== undefined && form.dataset.confirmed !== '1') {
        e.preventDefault();
        Alpine.store('confirm').ask(form);
    }
}, true);

/* ---------- currency ticker (header) ---------- */
Alpine.data('ticker', () => ({
    loading: true, ok: false, stale: false, date: null, items: [], error: null, focus: 0,
    async init() {
        await this.load();
        setInterval(() => this.load(), 30 * 60 * 1000);
        // Mobile: one currency at a time, flipping every 3.5 s.
        setInterval(() => { if (this.items.length) this.focus = (this.focus + 1) % this.items.length; }, 3500);
    },
    async load() {
        try {
            const d = await api('/ajax/ticker');
            Object.assign(this, { ok: d.ok, stale: d.stale, date: d.date, items: d.items || [], error: d.ok ? null : d.message });
        } catch (e) {
            this.ok = false; this.error = e.message;
        } finally { this.loading = false; }
    },
    get duration() { return Math.max(24, this.items.length * 7) + 's'; },
    get dateLabel() { if (!this.date) return ''; const [y, m, d] = this.date.split('-'); return `${d}.${m}.${y}`; },
    rate: (r) => fmtRate(r),
    change: (c) => (c === null ? '—' : (c > 0 ? '+' : '') + fmt(c, 2) + '%'),
}));

/* ---------- my day: today's tasks + reminders (header) ---------- */
Alpine.data('myDay', () => ({
    open: false, tab: 'tasks', loading: true, ringing: false, lastReminderIds: null,
    tasks: { overdue: [], today: [], upcoming: [] }, reminders: [], counts: { tasks: 0, reminders: 0, overdue: 0 },
    async init() {
        await this.load();
        setInterval(() => this.load(), 60 * 1000);
    },
    async load() {
        try {
            const d = await api('/ajax/my-day');
            const ids = d.reminders.map((r) => r.id);
            if (this.lastReminderIds && ids.some((id) => !this.lastReminderIds.includes(id))) this.ring();
            this.lastReminderIds = ids;
            Object.assign(this, { tasks: d.tasks, reminders: d.reminders, counts: d.counts });
        } catch { /* keep last state */ } finally { this.loading = false; }
    },
    ring() { if (reducedMotion()) return; this.ringing = false; requestAnimationFrame(() => { this.ringing = true; setTimeout(() => (this.ringing = false), 1900); }); },
    toggle(tab) { if (this.open && this.tab === tab) { this.open = false; return; } this.tab = tab; this.open = true; },
    async complete(task) {
        task.done = true;
        try { await api(`/ajax/tasks/${task.id}/complete`, { method: 'POST' }); toast('success', t('Tapşırıq tamamlandı')); setTimeout(() => this.load(), 450); }
        catch (e) { task.done = false; toast('error', e.message); }
    },
    async read(r) {
        this.reminders = this.reminders.filter((x) => x.id !== r.id);
        this.counts.reminders = Math.max(0, this.counts.reminders - 1);
        try { await api(`/ajax/reminders/${r.id}/read`, { method: 'POST' }); } catch (e) { toast('error', e.message); this.load(); }
    },
    async snooze(r, minutes) {
        this.reminders = this.reminders.filter((x) => x.id !== r.id);
        this.counts.reminders = Math.max(0, this.counts.reminders - 1);
        try { await api(`/ajax/reminders/${r.id}/snooze`, { method: 'POST', body: { minutes } }); toast('info', t('Xatırlatma ertələndi')); }
        catch (e) { toast('error', e.message); this.load(); }
    },
    get taskTotal() { return this.counts.tasks; },
}));

/* ---------- command palette (Ctrl+K) ---------- */
Alpine.data('palette', () => ({
    open: false, query: '', active: 0, remote: [], searching: false, timer: null,
    commands: pageData('glaust-commands', []),
    init() {
        window.addEventListener('keydown', (e) => {
            if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); this.show(); }
        });
        window.addEventListener('glaust:palette', () => this.show());
    },
    show() { this.open = true; this.query = ''; this.remote = []; this.active = 0; this.$nextTick(() => this.$refs.input?.focus()); },
    norm: (s) => s.toLocaleLowerCase('az').normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/ı/g, 'i').replace(/ə/g, 'e'),
    get local() {
        const q = this.norm(this.query.trim());
        const list = q ? this.commands.filter((c) => this.norm(c.label + ' ' + (c.keywords || '')).includes(q)) : this.commands;
        return list.slice(0, q ? 8 : 12);
    },
    get results() { return [...this.local, ...this.remote]; },
    search() {
        clearTimeout(this.timer);
        this.active = 0;
        if (this.query.trim().length < 2) { this.remote = []; return; }
        this.timer = setTimeout(async () => {
            this.searching = true;
            try { this.remote = (await api('/ajax/search?q=' + encodeURIComponent(this.query.trim()))).results; }
            catch { this.remote = []; } finally { this.searching = false; }
        }, 220);
    },
    move(d) { const n = this.results.length; if (n) this.active = (this.active + d + n) % n; this.$nextTick(() => this.$refs.list?.querySelector('[data-active="true"]')?.scrollIntoView({ block: 'nearest' })); },
    go(item = this.results[this.active]) { if (item?.url) window.location.href = item.url; },
}));

/* ---------- keyboard shortcuts: "g d", "n p", "?" ---------- */
Alpine.data('shortcuts', () => ({
    help: false, buffer: '', timer: null,
    map: pageData('glaust-shortcuts', []),
    init() {
        window.addEventListener('keydown', (e) => {
            const t = e.target;
            if (e.ctrlKey || e.metaKey || e.altKey) return;
            if (t.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(t.tagName)) return;
            if (e.key === '?') { e.preventDefault(); this.help = !this.help; return; }
            if (e.key === 'Escape') { this.help = false; return; }
            if (e.key === '/') { e.preventDefault(); window.dispatchEvent(new Event('glaust:palette')); return; }
            if (e.key.length !== 1) return;
            this.buffer = (this.buffer + ' ' + e.key.toLowerCase()).trim().split(' ').slice(-2).join(' ');
            clearTimeout(this.timer);
            this.timer = setTimeout(() => (this.buffer = ''), 900);
            const hit = this.map.find((s) => s.keys === this.buffer);
            if (hit) { this.buffer = ''; window.location.href = hit.url; }
        });
    },
}));

/* ---------- another order of the goods: only here, or on the other documents too? ----------
 * The window is partials/reorder-ask; true — the others too, false — only here, null — not saved.
 * A form with x-ask-order="moved" asks when it is sent and `moved` holds. */
const askOrder = () => new Promise((resolve) => window.dispatchEvent(new CustomEvent('ask-order', { detail: { resolve } })));
/** Do the lines (each with `was`: its place when the page was opened) stand in another order? */
window.glaustMoved = (list) => { const w = list.map((r) => r.was).filter((v) => v !== null && v !== undefined && v !== '').map(Number); return w.some((v, i) => i > 0 && v < w[i - 1]); };
/* The Commercial Invoice's number and date (form data-fields: the saved ones, the other documents): what was changed and on
 * which of them it would change too. One with another value than this document had is not ticked by itself. */
const askFields = (changes) => new Promise((resolve) => window.dispatchEvent(new CustomEvent('ask-fields', { detail: { resolve, changes } })));
const changedFields = (form) => {
    const cfg = JSON.parse(form.dataset.fields || 'null');
    if (!cfg) return [];
    const show = (k, v) => (k === 'doc_date' ? v.split('-').reverse().join('.') : v);
    return Object.entries(cfg.saved).map(([k, from]) => {
        const to = (form.elements[k]?.value ?? from).trim();
        const docs = to === '' || to === from ? [] : cfg.docs.filter((d) => d[k] !== to).map((d) => ({ id: d.id, title: d.title, now: show(k, d[k]), on: d[k] === from }));
        return { field: k, label: cfg.labels[k], from: show(k, from), to: show(k, to), docs };
    }).filter((c) => c.docs.length);
};
Alpine.directive('ask-order', (el, { expression }, { evaluate, cleanup }) => {
    let answered = false;
    const onSubmit = async (e) => {
        if (answered) return;
        const moved = evaluate(expression), changes = changedFields(el);
        if (!moved && !changes.length) return;
        e.preventDefault();
        e.stopImmediatePropagation();
        const send = [];
        if (changes.length) {
            const yes = await askFields(changes);
            if (yes === null) return;
            if (yes) changes.forEach((c) => c.docs.filter((d) => d.on).forEach((d) => send.push([`apply_others[${c.field}][]`, d.id])));
        }
        if (moved) {
            const others = await askOrder();
            if (others === null) return;
            send.push(['reorder_others', others ? '1' : '0']);
        }
        el.querySelectorAll('input[data-answer]').forEach((n) => n.remove());
        for (const [name, value] of send) {
            const input = document.createElement('input');
            Object.assign(input, { type: 'hidden', name, value });
            input.dataset.answer = '';
            el.append(input);
        }
        answered = true;
        el.requestSubmit();
        answered = false;
    };
    el.addEventListener('submit', onSubmit, true);
    cleanup(() => el.removeEventListener('submit', onSubmit, true));
});

/* ---------- table rows dragged by their handle ([data-grip]; ↑ / ↓ on it do the same) ----------
 * x-sort-rows="rows.splice(to, 0, ...rows.splice(from, 1))" on a tbody whose rows an x-for draws: only the list is moved,
 * Alpine moves the rows itself. x-sort-rows.save="/url" on a tbody drawn by the server: the new order of the rows'
 * data-id goes to the url (data-ask: first asks about the other documents), then the page is shown again. */
Alpine.directive('sort-rows', (el, { expression, modifiers }, { evaluateLater, cleanup }) => {
    const rows = () => [...el.children].filter((n) => n.tagName === 'TR');
    const saves = modifiers.includes('save');
    const run = saves ? null : evaluateLater(expression);
    let sortable = null, gone = false, busy = false;
    const save = async () => {
        busy = true;
        sortable?.option('disabled', true);
        const others = el.dataset.ask === undefined ? false : await askOrder();
        if (others === null) { window.location.reload(); return; }   // not saved: the rows as they were
        try {
            const r = await api(expression, { method: 'PATCH', body: { order: rows().map((n) => Number(n.dataset.id)), others } });
            if (!r.ok) toast('error', r.message);
            setTimeout(() => window.location.reload(), r.ok ? 0 : 1600);
        } catch (e) { toast('error', e.message); setTimeout(() => window.location.reload(), 1600); }
    };
    const onKey = (e) => {
        const grip = e.target.closest?.('[data-grip]');
        if (!grip || busy || !['ArrowUp', 'ArrowDown'].includes(e.key)) return;
        e.preventDefault();
        const list = rows(), from = list.indexOf(grip.closest('tr')), to = from + (e.key === 'ArrowUp' ? -1 : 1);
        if (from < 0 || to < 0 || to >= list.length) return;
        if (saves) { list[to][to < from ? 'before' : 'after'](list[from]); save(); return; }
        run(() => {}, { scope: { from, to } });
        Alpine.nextTick(() => rows()[to]?.querySelector('[data-grip]')?.focus());
    };
    el.addEventListener('keydown', onKey);
    import('sortablejs').then(({ default: Sortable }) => {
        if (gone) return;
        sortable = Sortable.create(el, {
            draggable: 'tr', handle: '[data-grip]', animation: reducedMotion() ? 0 : 180, ghostClass: 'opacity-40',
            onEnd: (evt) => {
                const from = evt.oldDraggableIndex, to = evt.newDraggableIndex;
                if (from === to || from === undefined || to === undefined) return;
                if (saves) { save(); return; }
                const others = rows().filter((n) => n !== evt.item);   // back where it was: the list decides the order
                if (others[from]) others[from].before(evt.item); else others.at(-1).after(evt.item);
                run(() => {}, { scope: { from, to } });
            },
        });
    });
    cleanup(() => { gone = true; el.removeEventListener('keydown', onKey); sortable?.destroy(); });
});

/* ---------- animated number: x-countup="1234.5" x-countup:decimals="2" ---------- */
Alpine.directive('countup', (el, { expression, modifiers }, { evaluate }) => {
    const target = Number(evaluate(expression)) || 0;
    const decimals = modifiers.includes('int') ? 0 : Number(el.dataset.decimals ?? 2);
    const suffix = el.dataset.suffix ?? '';
    const render = (v) => { el.textContent = fmt(v, decimals) + suffix; };
    if (reducedMotion()) { render(target); return; }
    const start = performance.now();
    const dur = 900;
    const tick = (now) => {
        const p = Math.min(1, (now - start) / dur);
        render(target * (1 - Math.pow(1 - p, 3)));
        if (p < 1) requestAnimationFrame(tick);
    };
    requestAnimationFrame(tick);
});

/* ---------- charts: <div x-chart='{"type":"bar", ...}'> (ApexCharts, lazy-loaded) ---------- */
const palette = ['#0f9d8a', '#6366f1', '#e9a23b', '#e5484d', '#64748b', '#8b5cf6', '#0ea5e9', '#84cc16'];
function themed(config) {
    const dark = document.documentElement.classList.contains('dark');
    const css = getComputedStyle(document.documentElement);
    const muted = css.getPropertyValue('--g-muted').trim();
    const line = css.getPropertyValue('--g-line').trim();
    const money = config.money;
    const yFmt = (v) => (v === null || v === undefined ? '' : money ? fmt(v, 0) + ' ₼' : fmt(v, config.decimals ?? 0));
    return {
        colors: config.colors || palette,
        ...config.options,
        chart: {
            type: config.type, height: config.height || 300, fontFamily: 'IBM Plex Sans, sans-serif', foreColor: muted,
            toolbar: { show: false }, zoom: { enabled: false }, background: 'transparent',
            animations: { enabled: !reducedMotion(), speed: 650, animateGradually: { enabled: true, delay: 90 } },
            stacked: config.stacked || false,
            sparkline: { enabled: !!config.sparkline },
        },
        theme: { mode: dark ? 'dark' : 'light' },
        series: config.series,
        // Only pass labels / categories that exist: undefined keys broke ApexCharts' redraw on resize.
        ...(config.labels ? { labels: config.labels } : {}),
        xaxis: { ...(config.categories ? { categories: config.categories } : {}), axisBorder: { show: false }, axisTicks: { show: false }, labels: { style: { fontSize: '12px' } }, ...(config.xaxis || {}) },
        yaxis: config.yaxis || { labels: { formatter: yFmt, style: { fontSize: '12px' } } },
        grid: { borderColor: line, strokeDashArray: 4, padding: { left: 6, right: 6 } },
        dataLabels: { enabled: false },
        // legend: false — the page draws its own (e.g. a list with amounts under a donut)
        legend: { show: config.legend !== false, position: 'bottom', fontSize: '13px', markers: { size: 6, shape: 'circle' }, itemMargin: { horizontal: 10, vertical: 4 } },
        stroke: config.stroke || (config.type === 'area' || config.type === 'line' ? { curve: 'smooth', width: 2.5 } : { width: config.type === 'donut' ? 2 : 0, colors: config.type === 'donut' ? [css.getPropertyValue('--g-surface').trim()] : undefined }),
        fill: config.type === 'area' ? { type: 'gradient', gradient: { shadeIntensity: 1, opacityFrom: 0.32, opacityTo: 0.02, stops: [0, 95] } } : { opacity: 1 },
        plotOptions: {
            bar: { borderRadius: 5, borderRadiusApplication: 'end', columnWidth: config.columnWidth || '52%', horizontal: !!config.horizontal, barHeight: '62%' },
            pie: { donut: { size: '72%', labels: { show: true, name: { fontSize: '13px' }, value: { fontSize: '22px', fontWeight: 600, color: css.getPropertyValue('--g-ink').trim(), formatter: (v) => (money ? fmt(Number(v), 0) + ' ₼' : v) }, total: { show: true, label: config.totalLabel || t('Cəmi'), color: muted, formatter: (w) => { const s = w.globals.seriesTotals.reduce((a, b) => a + b, 0); return money ? fmt(s, 0) + ' ₼' : s; } } } } },
        },
        tooltip: { theme: dark ? 'dark' : 'light', y: { formatter: (v) => (money ? fmt(v, 2) + ' ₼' : config.rate ? fmtRate(v) + ' ₼' : fmt(v, config.decimals ?? 0)) } },
        markers: { size: config.type === 'line' ? 0 : 0, hover: { size: 5 } },
        noData: { text: t('Məlumat yoxdur') },
    };
}
Alpine.directive('chart', (el, { expression }, { evaluate, cleanup }) => {
    const config = evaluate(expression);
    let chart = null;
    let disposed = false;
    let pending = null;
    // Single-flight: the observer, the fallback timer and a theme switch can all ask for a draw while
    // the lazy import is still loading; a second draw destroyed a chart mid-render (Uncaught in promise).
    const draw = () => (pending ??= (async () => {
        const { default: ApexCharts } = await import('apexcharts');
        if (disposed) return;
        chart?.destroy();
        el.innerHTML = '';
        chart = new ApexCharts(el, themed(config));
        await chart.render().catch(() => {});
    })().finally(() => { pending = null; }));
    const io = new IntersectionObserver((entries) => {
        if (entries.some((e) => e.isIntersecting)) { io.disconnect(); draw(); }
    }, { rootMargin: '120px' });
    io.observe(el);
    // Elements already on screen are drawn even if the observer never fires (headless / print).
    setTimeout(() => { if (!chart && !pending) { io.disconnect(); draw(); } }, 1200);
    const onTheme = () => chart && draw();
    window.addEventListener('glaust:theme', onTheme);
    cleanup(() => { disposed = true; io.disconnect(); window.removeEventListener('glaust:theme', onTheme); chart?.destroy(); });
});

/* ---------- searchable remote select ---------- */
// cfg.depends: name of another combobox (the party). Its value filters this list
// (&counterparty_id=...); picking an item that carries party_id fills that combobox;
// switching the party to someone else clears a now-foreign selection.
Alpine.data('combobox', (cfg) => ({
    open: false, query: '', items: [], active: 0, loading: false, timer: null,
    value: cfg.value ?? '', label: cfg.label ?? '', partyId: cfg.partyId ?? null,
    init() {
        this.$watch('open', (o) => { if (o) { this.query = ''; this.fetch(); this.$nextTick(() => this.$refs.q?.focus()); } });
        window.addEventListener('combobox:set:' + cfg.name, (e) => this.pick(e.detail));
        if (cfg.depends) {
            window.addEventListener('combobox-change', (e) => {
                if (e.detail.name !== cfg.depends || !this.value) return;
                const party = e.detail.item?.id ?? null;
                if (party !== null && this.partyId !== null && String(party) !== String(this.partyId)) this.pick(null);
            });
        }
    },
    dependsValue() {
        return cfg.depends ? (document.querySelector(`input[type=hidden][name="${cfg.depends}"]`)?.value || '') : '';
    },
    fetch() {
        clearTimeout(this.timer);
        this.timer = setTimeout(async () => {
            this.loading = true;
            try {
                const sep = cfg.url.includes('?') ? '&' : '?';
                const party = this.dependsValue();
                this.items = (await api(cfg.url + sep + 'q=' + encodeURIComponent(this.query) + (party ? '&' + (cfg.dependsParam || 'counterparty_id') + '=' + encodeURIComponent(party) : ''))).results;
                this.active = 0;
            } catch { this.items = []; } finally { this.loading = false; }
        }, 180);
    },
    pick(item) {
        this.value = item ? item.id : ''; this.label = item ? item.label : ''; this.open = false;
        this.partyId = item?.party_id ?? null;
        this.$dispatch('combobox-change', { name: cfg.name, item });
        if (cfg.depends && item?.party_id && String(this.dependsValue()) !== String(item.party_id)) {
            window.dispatchEvent(new CustomEvent('combobox:set:' + cfg.depends, { detail: { id: item.party_id, label: item.party, type: item.party_type } }));
        }
    },
    move(d) { const n = this.items.length; if (n) this.active = (this.active + d + n) % n; },
}));

/* ---------- official rate lookup for money forms ---------- */
/* ---------- logistics act & its payment terms ----------
 * One component for "add a logistics act" (mode new) and "pay an act" (mode pay).
 * The act is valued at CBAR of its date in AZN / RUB / EUR. Payment terms: all RUB, all EUR or
 * split into any number of parts; each part = an amount in its own currency on its own date, from an
 * account in that currency, the bank's rate (act currency -> part currency), and the bank fee
 * (the rule in force on the part's date: own rule, or the EUR rule with its limits converted at CBAR) added on top.
 */
Alpine.data('logisticsPay', (cfg) => ({
    mode: cfg.mode || 'new',
    currency: cfg.currency || 'EUR',
    amount: cfg.amount ?? '',
    actDate: cfg.actDate || cfg.today,
    payDate: cfg.today,
    today: cfg.today,
    plan: cfg.plan === 'today' ? 'invoice' : (cfg.plan || 'invoice'),   // invoice = paid on the invoice date | later = another date
    plannedDate: cfg.plannedDate || '',
    hasAct: !!cfg.hasAct,
    remind: false,
    terms: '',
    parts: [],
    accounts: cfg.accounts || [],
    fees: cfg.fees || [],
    feeDefault: cfg.feeAccount || '',
    rates: {},
    errors: {},
    init() {
        this.$watch('actDate', () => { this.followPayDate(); this.load(); });
        this.$watch('plan', () => this.followPayDate());
        this.$watch('plannedDate', () => this.followPayDate());
        this.followPayDate();
        this.$watch('payDate', (v, old) => { this.syncDates(old); this.load(); });
        this.$watch('currency', () => { this.load(); this.reflow(); });
        this.$watch('amount', () => this.reflow());
        this.load();
        if (cfg.part) {   // editing one payment: the form opens with it
            this.terms = 'split';
            this.parts = [{ ...this.part(cfg.part.currency, 0), ...cfg.part }];
            this.payDate = cfg.part.date;
            this.load();
        } else if (this.mode === 'pay') this.setTerms(this.currency === 'RUB' ? 'RUB' : 'EUR');
    },
    num(v) { const n = parseFloat(String(v ?? '').replace(/[\s ]/g, '').replace(',', '.')); return isNaN(n) ? 0 : n; },
    r2: (v) => Math.round(v * 100) / 100,
    fmt: (v) => fmt(v, 2),
    rf: (v) => (v ? fmtRate(v) : '—'),
    key: (cur, date) => cur + '@' + date,
    rate(cur, date) { return cur === 'AZN' ? 1 : (this.rates[this.key(cur, date)] ?? null); },
    async fetchRate(cur, date) {
        if (cur === 'AZN' || !date || this.rates[this.key(cur, date)] !== undefined) return;
        this.rates[this.key(cur, date)] = null;
        try {
            const d = await api(`/ajax/rate?currency=${encodeURIComponent(cur)}&date=${encodeURIComponent(date)}`);
            this.rates = { ...this.rates, [this.key(cur, date)]: d.ok ? d.rate : null };
            if (!d.ok) this.errors = { ...this.errors, rate: d.message };
        } catch (e) { this.errors = { ...this.errors, rate: e.message }; }
    },
    load() {
        this.errors = {};
        const curs = new Set([this.currency, 'RUB', 'EUR', ...this.parts.map((p) => p.currency), ...this.parts.map((p) => this.feeCur(p)).filter(Boolean)]);
        const dates = new Set([this.actDate, this.payDate, ...this.parts.map((p) => p.date)]);
        curs.forEach((c) => dates.forEach((d) => this.fetchRate(c, d)));
    },
    // the act at CBAR of its date
    actIn(cur) {
        const a = this.rate(this.currency, this.actDate), b = this.rate(cur, this.actDate);
        return a && b ? this.r2(this.num(this.amount) * a / b) : null;
    },
    total() { return this.num(this.amount); },
    // ---- payment terms ----
    // A part is an amount in its own currency, paid on its own date from an account in that currency.
    // How much of the act it settles = amount / bank rate (act currency -> part currency); until the bank
    // rate is entered the CBAR rate of the part's date gives an estimate, shown as such.
    setTerms(t) {
        this.terms = t;
        const total = this.total();
        if (t === 'split') {
            const half = this.r2(total / 2);
            this.parts = [this.part('RUB', half), this.part('EUR', this.r2(total - half))];
        } else {
            this.parts = [this.part(t, total)];
        }
        this.load();
    },
    part(currency, target) {
        const acc = this.accounts.find((a) => a.currency === currency);
        return {
            currency, target: target || 0, amount: '', amountTouched: false,
            account: acc ? String(acc.id) : '', bankRate: '', bankRateAzn: '', fee: '', feeTouched: false, feeIncluded: false,
            feeOwn: true, feeOwnVal: '', feeOwnTouched: false,   // typed in the fee account's currency when it differs
            feeAccount: cfg.feeAccount || '', feeByBank: false, feeRate: '',   // TuranBank's manat account unless another is chosen; '' = the part's own account
            date: this.payDate,
        };
    },
    addPart() { this.parts.push(this.part(this.parts.at(-1)?.currency || 'RUB', Math.max(0, this.remaining() ?? 0))); this.load(); },
    removePart(i) { this.parts.splice(i, 1); if (!this.parts.length) this.terms = ''; },
    reflow() { if (this.terms && this.terms !== 'split' && this.parts.length === 1) this.parts[0].target = this.total(); },
    changeCurrency(p) {
        if (!this.options(p.currency).some((a) => String(a.id) === p.account)) p.account = this.options(p.currency)[0] ? String(this.options(p.currency)[0].id) : '';
        p.bankRate = ''; p.bankRateAzn = ''; p.feeTouched = false; p.feeByBank = false; p.feeRate = ''; p.feeOwnTouched = false; p.feeOwnVal = '';
        this.load();
    },
    setAmount(p, v) { p.amount = v; p.amountTouched = v !== ''; },
    options(cur) { return this.accounts.filter((a) => a.currency === cur); },
    account(p) { return this.accounts.find((a) => String(a.id) === String(p.account)); },
    same(p) { return p.currency === this.currency; },
    pd(p) { return p.date || this.payDate; },
    cross(p) { if (!p.date) return null; const a = this.rate(this.currency, p.date), b = this.rate(p.currency, p.date); return a && b ? a / b : null; },
    // paid in a currency other than manat: the bank's rate is typed as "1 RUB = ? AZN" and the act currency
    // is taken at CBAR of the day (1 EUR = CBAR EUR in AZN ÷ AZN per RUB); paid in manat: "1 EUR = ? AZN"
    perAzn(p) { return !this.same(p) && p.currency !== 'AZN'; },
    bank(p) {
        if (this.same(p)) return 1;
        if (this.perAzn(p)) { const a = this.rate(this.currency, p.date), x = this.num(p.bankRateAzn); return a && x ? a / x : null; }
        return this.num(p.bankRate) || null;
    },
    // the rate used for this part: the bank's when entered, otherwise CBAR (estimate)
    used(p) { return this.bank(p) ?? this.cross(p); },
    estimated(p) { return !this.same(p) && !this.bank(p); },
    // the amount typed may include the bank fee: then the carrier gets the amount minus the fee
    included(p) { return p.feeIncluded && p.amountTouched; },
    gross(p) { return this.num(p.amount) || null; },
    pay(p) {
        if (this.included(p)) { const g = this.gross(p); return g ? this.r2(g - this.fee(p)) : null; }
        if (p.amountTouched) return this.num(p.amount) || null;
        const r = this.used(p);
        return r && p.target ? this.r2(p.target * r) : null;
    },
    amountShown(p) { return p.amountTouched ? p.amount : (this.pay(p) ?? ''); },
    covered(p) { const r = this.used(p), x = this.pay(p); return r && x ? this.r2(x / r) : null; },   // in the act currency
    coveredCbar(p) { const r = this.cross(p), x = this.pay(p); return r && x ? this.r2(x / r) : null; },
    payCbar(p) { const c = this.covered(p), r = this.cross(p); return c !== null && r ? this.r2(c * r) : null; },
    diff(p) { return this.bank(p) && !this.same(p) && this.pay(p) !== null && this.payCbar(p) !== null ? this.r2(this.pay(p) - this.payCbar(p)) : null; },
    rule(p) {
        const bank = this.accounts.find((a) => String(a.id) === String(p.account))?.bank;
        const own = feeRuleOn(this.fees, p.currency, this.pd(p), bank);
        if (own) return { percent: own.percent, min: own.minimum, max: own.maximum ?? null };
        const eur = feeRuleOn(this.fees, 'EUR', this.pd(p), bank), er = this.rate('EUR', this.pd(p)), cr = this.rate(p.currency, this.pd(p));
        if (!eur || !er || !cr) return null;
        const f = er / cr;
        return { percent: eur.percent, min: this.r2(eur.minimum * f), max: eur.maximum != null ? this.r2(eur.maximum * f) : null };
    },
    ruleFee(p) {
        const r = this.rule(p), pay = this.included(p) ? this.gross(p) : this.pay(p);
        if (!r || pay === null) return 0;
        let fee = Math.max(pay * r.percent / 100, r.min);
        if (r.max !== null) fee = Math.min(fee, r.max);
        return this.r2(fee);
    },
    fee(p) {
        if (this.feeOwnTyped(p)) {   // back in the part's currency at CBAR of the day
            const a = this.rate(this.feeCur(p), this.pd(p)), b = this.rate(p.currency, this.pd(p));
            return a && b ? this.r2(this.num(p.feeOwnVal) * a / b) : 0;
        }
        return p.feeTouched ? this.num(p.fee) : this.ruleFee(p);
    },
    feeOwnMode(p) { return p.feeOwn && this.feeConvertible(p); },
    feeOwnTyped(p) { return this.feeOwnMode(p) && p.feeOwnTouched; },
    feeInOwn(p, own) {   // switching the currency it is typed in takes the figure along
        if (own === p.feeOwn) return;
        if (!own && p.feeOwnTouched) { p.fee = String(this.fee(p)); p.feeTouched = true; }
        p.feeOwnTouched = false; p.feeOwnVal = ''; p.feeByBank = false; p.feeOwn = own;
    },
    feeIn(p, cur) { const a = this.rate(p.currency, this.pd(p)), b = this.rate(cur, this.pd(p)); return a && b ? this.r2(this.fee(p) * a / b) : null; },
    // the fee off another account: converted at CBAR of the day, or at the bank's rate typed for it
    feeAcct(p) { return this.accounts.find((a) => String(a.id) === String(p.feeAccount || p.account)); },
    feeCur(p) { return this.feeAcct(p)?.currency; },
    feeSeparate(p) { return !p.feeIncluded && !!p.feeAccount && String(p.feeAccount) !== String(p.account); },
    feeConvertible(p) { return this.feeSeparate(p) && this.feeCur(p) !== p.currency; },
    feeBankMode(p) { return this.feeConvertible(p) && p.feeByBank && !this.feeOwnMode(p); },
    feeCbar(p) { return this.feeIn(p, this.feeCur(p)); },
    feeAcc(p) {
        if (!this.feeConvertible(p)) return this.fee(p);
        if (this.feeOwnTyped(p)) return this.num(p.feeOwnVal);
        if (this.feeBankMode(p)) return this.num(p.feeRate) ? this.r2(this.fee(p) * this.num(p.feeRate)) : null;
        return this.feeCbar(p);
    },
    feeDiff(p) { const a = this.feeAcc(p), c = this.feeCbar(p); return this.feeBankMode(p) && a !== null && c !== null ? this.r2(a - c) : null; },
    debit(p) { return this.pay(p) !== null ? this.r2(this.pay(p) + (this.feeSeparate(p) ? 0 : this.fee(p))) : null; },
    // totals in the act currency
    settled() { return this.r2(this.parts.reduce((s, p) => s + (this.covered(p) ?? 0), 0)); },
    remaining() { return this.r2(this.total() - this.settled()); },
    remainingAfter(i) { return this.r2(this.total() - this.parts.slice(0, i + 1).reduce((s, p) => s + (this.covered(p) ?? 0), 0)); },
    anyEstimate() { return this.parts.some((p) => this.pay(p) !== null && this.estimated(p)); },
    partOk(p) { return !!p.date && p.date <= this.today && this.pay(p) > 0 && !!p.account && !!this.bank(p) && (!this.fee(p) || this.feeAcc(p) !== null); },
    // the payment date of every part follows the common date until a part gets its own
    syncDates(old) { this.parts.forEach((p) => { if (!p.date || p.date === old) p.date = this.payDate; }); },
    // new invoice: paid now on the invoice date, or on another date that is not in the future
    payNow() { return this.mode === 'pay' || this.plan === 'invoice' || (!!this.plannedDate && this.plannedDate <= this.today); },
    followPayDate() {
        if (this.mode !== 'new') return;
        const d = this.plan === 'invoice' ? this.actDate : this.plannedDate;
        if (d && d <= this.today) this.payDate = d;
    },
    canSubmit() {
        if (this.mode === 'new' && (!this.total() || !this.currency)) return false;
        if (this.mode === 'new' && this.plan === 'later' && !this.plannedDate) return false;
        if (this.mode === 'new' && !this.payNow()) return true;
        return this.parts.length > 0 && this.parts.every((p) => this.partOk(p)) && this.settled() > 0 && this.remaining() >= -0.05;
    },
}));

Alpine.data('rateLookup', (cfg) => ({
    currency: cfg.currency || 'AZN', date: cfg.date || '', amount: cfg.amount || '',
    cbar: cfg.cbar || null, applied: cfg.applied || '', error: null, loading: false, override: !!cfg.override,
    init() {
        this.$watch('currency', () => this.lookup());
        this.$watch('date', () => this.lookup());
        if (!this.cbar) this.lookup();
    },
    async lookup() {
        this.error = null;
        if (this.currency === 'AZN') { this.cbar = 1; if (!this.override) this.applied = 1; return; }
        if (!this.date) return;
        this.loading = true;
        try {
            const d = await api(`/ajax/rate?currency=${encodeURIComponent(this.currency)}&date=${encodeURIComponent(this.date)}`);
            if (d.ok) { this.cbar = d.rate; if (!this.override) this.applied = d.rate; } else { this.cbar = null; this.error = d.message; }
        } catch (e) { this.cbar = null; this.error = e.message; } finally { this.loading = false; }
    },
    get appliedRate() { return this.override ? parseFloat(String(this.applied).replace(',', '.')) || 0 : (this.cbar || 0); },
    get azn() { const a = parseFloat(String(this.amount).replace(/\s/g, '').replace(',', '.')) || 0; return a * this.appliedRate; },
    get cbarAzn() { const a = parseFloat(String(this.amount).replace(/\s/g, '').replace(',', '.')) || 0; return a * (this.cbar || 0); },
    money: (v) => fmt(v, 2),
    rate: (r) => (r ? fmtRate(r) : '—'),
}));

/* ---------- kanban (SortableJS, lazy-loaded) ---------- */
Alpine.data('kanban', (moveUrl) => ({
    async init() {
        const { default: Sortable } = await import('sortablejs');
        this.$el.querySelectorAll('[data-column]').forEach((col) => {
            Sortable.create(col, {
                group: 'kanban', animation: reducedMotion() ? 0 : 180, ghostClass: 'opacity-40', dragClass: 'rotate-1',
                onEnd: async (evt) => {
                    const id = evt.item.dataset.id;
                    const status = evt.to.dataset.column;
                    const order = [...evt.to.querySelectorAll('[data-id]')].map((n) => n.dataset.id);
                    this.recount();
                    try { await api(moveUrl.replace('__ID__', id), { method: 'POST', body: { status, order } }); }
                    catch (e) { toast('error', e.message); setTimeout(() => window.location.reload(), 900); }
                },
            });
        });
    },
    recount() { this.$el.querySelectorAll('[data-count-for]').forEach((c) => { c.textContent = this.$el.querySelector(`[data-column="${c.dataset.countFor}"]`).querySelectorAll('[data-id]').length; }); },
}));

/* ---------- Layihə idarəetməsi: the Trades' board — drag between stages, the card in a drawer ---------- */
Alpine.data('workflowBoard', (base, back) => ({
    cardOpen: false, cardHtml: '', cardUrl: '', loading: false, calendarOpen: false, current: null,
    async boot(open) {
        if (open) this.openCard(open);
        const board = this.$refs.board;
        if (!board) return;
        const { default: Sortable } = await import('sortablejs');
        board.querySelectorAll('[data-column]').forEach((col) => {
            Sortable.create(col, {
                group: 'workflow', draggable: '[data-movable]', animation: reducedMotion() ? 0 : 180, ghostClass: 'opacity-40', dragClass: 'rotate-1',
                delay: 120, delayOnTouchOnly: true,
                onEnd: async (evt) => {
                    if (evt.from === evt.to && evt.oldIndex === evt.newIndex) return;
                    const [c, d] = evt.item.dataset.id.split('-');
                    const order = [...evt.to.querySelectorAll('[data-id]')].map((n) => n.dataset.id).filter((k) => k.split('-')[0] === c).map((k) => k.split('-')[1]);
                    this.recount();
                    try {
                        const r = await api(`${base}/${c}/${d}/move`, { method: 'POST', body: { stage: evt.to.dataset.column, order } });
                        if (!r.ok) { toast('error', r.message); setTimeout(() => window.location.reload(), 1600); return; }
                        if (evt.from !== evt.to) toast('success', t('Addım') + ': ' + r.stage);
                    } catch (e) { toast('error', e.message); setTimeout(() => window.location.reload(), 1200); }
                },
            });
        });
    },
    recount() {
        this.$el.querySelectorAll('[data-count-for]').forEach((c) => {
            const col = this.$el.querySelector(`[data-column="${c.dataset.countFor}"]`);
            if (!col) return;
            const limit = c.textContent.includes('/') ? '/' + c.textContent.split('/')[1] : '';
            c.textContent = col.querySelectorAll('[data-id]').length + limit;
        });
    },
    async openCard(key) {
        const [c, d] = String(key).split('-');
        if (!c || !d) return;
        this.current = key; this.cardOpen = true; this.loading = true; this.cardHtml = '';
        this.cardUrl = `${base}/${c}/${d}?back=${encodeURIComponent(back)}`;
        try {
            const res = await fetch(this.cardUrl, { headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' }, credentials: 'same-origin' });
            if (!res.ok) throw new Error(t('Kart açılmadı') + ' (' + res.status + ')');
            this.cardHtml = await res.text();
            const u = new URL(window.location.href); u.searchParams.set('open', key); history.replaceState(null, '', u);
        } catch (e) { toast('error', e.message); this.cardOpen = false; }
        this.loading = false;
    },
    closeCard() {
        this.cardOpen = false; this.cardHtml = '';
        const u = new URL(window.location.href); u.searchParams.delete('open'); history.replaceState(null, '', u);
    },
}));

/* ---------- dashboard widget layout (hide / reorder) ---------- */
Alpine.data('dashboardLayout', (initial, all) => ({
    editing: false, order: initial.order, hidden: initial.hidden, all,
    visible(key) { return !this.hidden.includes(key); },
    toggle(key) { this.hidden = this.visible(key) ? [...this.hidden, key] : this.hidden.filter((k) => k !== key); },
    move(key, d) {
        const i = this.order.indexOf(key); const j = i + d;
        if (i < 0 || j < 0 || j >= this.order.length) return;
        const o = [...this.order]; [o[i], o[j]] = [o[j], o[i]]; this.order = o;
    },
    pos(key) { return this.order.indexOf(key); },
    async save() {
        this.editing = false;
        try { await api('/dashboard/layout', { method: 'POST', body: { order: this.order, hidden: this.hidden } }); toast('success', t('Panel yadda saxlanıldı')); }
        catch (e) { toast('error', e.message); }
    },
}));

/* ---------- small helpers ---------- */
Alpine.data('repeater', (rows, blank) => ({
    rows: rows.length ? rows : [],
    add() { this.rows.push({ ...blank, _k: Date.now() + Math.random() }); },
    remove(i) { this.rows.splice(i, 1); },
}));

document.addEventListener('alpine:init', () => {});
/**
 * «Yüklə»: installs the app. Chrome / Edge / Android offer their own dialog; Safari (iPhone, iPad, Mac) has none,
 * so the steps are shown instead. Hidden once the app runs installed.
 */
Alpine.data('pwaInstall', () => ({
    help: false,
    installed: false,
    canPrompt: false,
    platform: 'other',
    init() {
        const ua = navigator.userAgent;
        const ios = /iPad|iPhone|iPod/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
        const safari = /Safari/.test(ua) && !/Chrome|Chromium|CriOS|Edg|OPR|Firefox|FxiOS/.test(ua);
        this.platform = ios ? 'ios' : (safari && /Macintosh/.test(ua) ? 'mac-safari' : (/Android/.test(ua) ? 'android' : 'desktop'));
        const sync = () => {
            this.installed = window.matchMedia('(display-mode: standalone)').matches || window.matchMedia('(display-mode: window-controls-overlay)').matches
                || window.navigator.standalone === true;
            this.canPrompt = !!window.__pwaPrompt;
        };
        sync();
        window.addEventListener('glaust:pwa', sync);
        window.matchMedia('(display-mode: standalone)').addEventListener?.('change', sync);
    },
    async install() {
        const offer = window.__pwaPrompt;
        if (!offer) {
            window.dispatchEvent(new CustomEvent('glaust:pwa-help'));   // the steps, in the page-level dialog
            return;
        }
        offer.prompt();
        try { await offer.userChoice; } catch { /* dismissed */ }
        window.__pwaPrompt = null;
        this.canPrompt = false;
    },
}));

/* ---------- Mailbox: new letters read by the AI pop up at the top-right ---------- */
Alpine.data('mailPop', (cfg) => ({
    cfg, items: [],
    get shown() { return this.items.slice(0, 2); },
    init() {
        setTimeout(() => this.load(), 2500);
        setInterval(() => { if (!document.hidden) this.load(); }, 60 * 1000);
        document.addEventListener('visibilitychange', () => { if (!document.hidden) this.load(); });
    },
    async load() {
        try {
            const d = await api(cfg.url);
            const known = new Set(this.items.map((m) => m.id));
            const fresh = (d.items || []).filter((m) => !known.has(m.id));
            this.items = [...fresh, ...this.items.filter((m) => (d.items || []).some((x) => x.id === m.id))];
        } catch { /* quiet: tried again in a minute */ }
    },
    async close(m) {
        this.items = this.items.filter((x) => x.id !== m.id);
        try { await api(cfg.dismiss + '/' + m.id + '/dismiss', { method: 'POST' }); } catch { /* shown again next time */ }
    },
    async closeAll() {
        this.items = [];
        try { await api(cfg.all, { method: 'POST' }); } catch { /* shown again next time */ }
    },
}));

/* ---------- AI assistant: the chat at the bottom-right corner of every page ---------- */
Alpine.data('assistant', (cfg) => ({
    open: false, wide: false, loading: false, busy: false, ready: cfg.ready,
    conv: Number(localStorage.getItem('glaust-assistant-conv')) || null,
    messages: [], list: [], showList: false, text: '', files: [], error: '', over: false,
    // voice: the browser's speech recognition (Chrome, Edge) writes what is said into the box; checked, then sent
    listening: false, voice: false, rec: null, started: 0, tick: 0, ticker: null,
    voiceLang: localStorage.getItem('glaust-voice-lang') || 'az-AZ',
    saveLang() { localStorage.setItem('glaust-voice-lang', this.voiceLang); if (this.listening) { this.stopVoice(); this.$nextTick(() => this.startVoice()); } },
    clock() { const s = Math.floor(this.tick / 1000); return Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0'); },
    voiceNote: '',
    toggleVoice() { this.listening ? this.stopVoice() : this.startVoice(); },
    startVoice() {
        const SR = window.SpeechRecognition || window.webkitSpeechRecognition;
        if (!SR) { this.error = cfg.labels.noVoice; return; }
        this.error = ''; this.voiceNote = '';
        // Safari (Mac, iPhone) recognises speech through Apple Dictation: no Azerbaijani there — Turkish is the closest it has
        const safari = /^((?!chrome|chromium|crios|fxios|edg|android).)*safari/i.test(navigator.userAgent);
        let lang = this.voiceLang;
        if (safari && lang === 'az-AZ') { lang = 'tr-TR'; this.voiceNote = cfg.labels.safariAz; }
        const r = new SR();
        r.lang = lang; r.continuous = true; r.interimResults = true; r.maxAlternatives = 1;
        const base = this.text.trim() ? this.text.trim() + ' ' : '';
        let said = '';
        r.onresult = (e) => {
            let interim = '';
            for (let i = e.resultIndex; i < e.results.length; i++) {
                const t = e.results[i][0].transcript;
                if (e.results[i].isFinal) said += t.trim() + ' '; else interim += t;
            }
            this.text = (base + said + interim).replace(/\s+/g, ' ').trimStart();
            this.voice = true;
        };
        r.onerror = async (e) => {
            if (safari && (e.error === 'not-allowed' || e.error === 'service-not-allowed')) {
                // Safari says «not allowed» both for the microphone and for Dictation being off: the microphone asked directly tells which
                this.stopVoice();
                try { (await navigator.mediaDevices.getUserMedia({ audio: true })).getTracks().forEach((t) => t.stop()); this.error = cfg.labels.safariDictation; }
                catch (x) { this.error = x?.name === 'NotFoundError' ? cfg.labels.noMic : cfg.labels.safariMic; }
                return;
            }
            const msg = { 'not-allowed': cfg.labels.micDenied, 'service-not-allowed': cfg.labels.micDenied, 'audio-capture': cfg.labels.noMic,
                network: cfg.labels.voiceNet, 'language-not-supported': cfg.labels.voiceLang }[e.error];
            if (msg) { this.error = msg; this.stopVoice(); }
        };
        // Chrome ends a session after a pause: go on listening until the user stops (3 minutes at most)
        r.onend = () => {
            if (this.listening && Date.now() - this.started < 180000) { try { r.start(); } catch { this.stopVoice(); } } else if (this.listening) { this.stopVoice(); }
        };
        try { r.start(); } catch { this.error = cfg.labels.noVoice; return; }
        this.rec = r; this.listening = true; this.started = Date.now(); this.tick = 0;
        this.ticker = setInterval(() => { this.tick = Date.now() - this.started; }, 500);
    },
    stopVoice() {
        this.listening = false;
        clearInterval(this.ticker);
        try { this.rec?.stop(); } catch { /* already stopped */ }
        this.rec = null;
        this.$nextTick(() => this.$refs.input?.focus());
    },
    toggle() { this.open = !this.open; if (this.open) { this.load(); this.$nextTick(() => this.$refs.input?.focus()); } },
    async load() {
        if (!this.conv || this.messages.length) { this.scroll(); return; }
        this.loading = true;
        try { const d = await api(cfg.base + '/conversations/' + this.conv); this.messages = d.messages; }
        catch { this.conv = null; localStorage.removeItem('glaust-assistant-conv'); }
        this.loading = false; this.scroll();
    },
    async history() {
        this.showList = !this.showList;
        if (this.showList) { try { this.list = (await api(cfg.base + '/conversations')).conversations; } catch (e) { this.error = e.message; } }
    },
    async forget(id) {
        if (!confirm(cfg.labels.forget)) return;
        try { await api(cfg.base + '/conversations/' + id, { method: 'DELETE' }); } catch (e) { this.error = e.message; return; }
        this.list = this.list.filter((c) => c.id !== id);
        if (id === this.conv) this.fresh();
        toast('success', cfg.labels.deleted);
    },
    async forgetAll() {
        if (!confirm(cfg.labels.forgetAll)) return;
        try { await api(cfg.base + '/conversations', { method: 'DELETE' }); } catch (e) { this.error = e.message; return; }
        this.list = []; this.fresh();
        toast('success', cfg.labels.deleted);
    },
    pickConv(id) { this.conv = id; localStorage.setItem('glaust-assistant-conv', id); this.messages = []; this.showList = false; this.load(); },
    fresh() { this.conv = null; this.messages = []; this.error = ''; this.showList = false; localStorage.removeItem('glaust-assistant-conv'); this.$nextTick(() => this.$refs.input?.focus()); },
    add(list) {
        for (const f of Array.from(list || [])) {
            if (this.files.length >= 5) break;
            f.preview = f.type.startsWith('image/') ? URL.createObjectURL(f) : null;
            this.files.push(f);
        }
    },
    paste(e) {
        const imgs = Array.from(e.clipboardData?.items || []).filter((i) => i.kind === 'file').map((i) => i.getAsFile()).filter(Boolean);
        if (imgs.length) { e.preventDefault(); this.add(imgs.map((f, i) => (f.name && f.name !== 'image.png' ? f : new File([f], 'ekran-' + (Date.now() + i) + '.png', { type: f.type })))); }
    },
    drop(e) { this.over = false; this.add(e.dataTransfer.files); },
    remove(i) { this.files.splice(i, 1); },
    key(e) { if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); this.send(); } },
    scroll() { this.$nextTick(() => { const b = this.$refs.body; if (b) b.scrollTop = b.scrollHeight; }); },
    async send() {
        if (this.listening) this.stopVoice();
        const text = this.text.trim();
        if (this.busy || (!text && !this.files.length)) return;
        const fd = new FormData();
        fd.append('text', text);
        if (this.conv) fd.append('conversation', this.conv);
        fd.append('page', location.pathname + location.search);
        fd.append('title', document.title);
        if (this.voice) fd.append('voice', '1');
        this.files.forEach((f) => fd.append('files[]', f));
        this.messages.push({ id: 'u' + Date.now(), role: 'user', html: text.replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c])).replace(/\n/g, '<br>'),
            voice: this.voice, files: this.files.map((f) => ({ name: f.name, kind: f.type.startsWith('image/') ? 'image' : 'document', preview: f.preview })) });
        this.text = ''; this.files = []; this.voice = false; this.error = ''; this.busy = true; this.scroll();
        try {
            const res = await fetch(cfg.base + '/send', { method: 'POST', body: fd, credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf() } });
            if (res.status === 419) { location.reload(); return; }
            const d = await res.json();
            if (d.conversation) { this.conv = d.conversation; localStorage.setItem('glaust-assistant-conv', d.conversation); }
            if (!d.ok) { this.error = d.message || cfg.labels.error; }
            else { this.messages.push(d.message); if (d.ticket) toast('success', cfg.labels.ticket.replace(':n', d.ticket.id)); }
        } catch { this.error = cfg.labels.error; }
        this.busy = false; this.scroll();
    },
}));

// the calculation table on a proforma / commercial invoice
Alpine.data('docSheet', (cfg) => docSheet(cfg, fmt));
// the specification's line under each good's name: asked, then guessed by the AI for every line (the form is saved by the user)
Alpine.data('lineNotes', (cfg) => ({
    on: !!cfg.on, ask: false, busy: false,
    async fill() {
        this.ask = false;
        this.busy = true;
        try {
            const d = await api(cfg.url, { method: 'POST', body: { items: this.lines.map((l) => ({ name: l.description, hs_code: l.hs_code, uom: l.uom })) } });
            if (!d.ok) { window.toast('error', d.message); return; }
            this.lines.forEach((l, i) => { l.note = d.notes[i] ?? ''; });
            this.on = true;
            window.toast('success', cfg.done);
        } catch (e) {
            window.toast('error', e.message);
        } finally {
            this.busy = false;
        }
    },
    clear() { this.lines.forEach((l) => { l.note = ''; }); this.on = false; },
}));

// every Alpine.data above: components registered after start are unknown to the page
Alpine.start();

// Flash messages rendered by the server.
for (const f of pageData('glaust-flash', [])) toast(f.type, f.message);
