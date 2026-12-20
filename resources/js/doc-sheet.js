/* ---------- the calculation table on a proforma / commercial invoice ----------
 * Columns by the sheet's letters (see App\Support\Invoices\DocumentSheet):
 *   H = E × G · I = H × logistics / ΣH · J = (H + I) / E · K = H × commission % · M = H + I + K · L = M / E
 *   N = L × rate · O = N × E · P = ROUND(N; 2) · Q = P × E
 * A figure typed by hand stands instead of its formula (dot). Typing a figure puts the later columns back on their
 * formulas, so they follow it; a new quantity does so only with the amounts — a price typed by hand stays. With the
 * automatic calculation stopped nothing moves but the cell being typed. cfg.round: «Round» of the invoice's columns
 * (letter → digits): ROUND(formula; digits); with a rounded L, M = L × E.
 */
const ALL = ['E', 'G', 'H', 'I', 'J', 'K', 'L', 'M', 'N', 'O', 'P', 'Q'];
// which hand-typed columns return to the formula when this one is typed
const AFTER = {
    E: 'HIKMOQ', G: 'HIJKLMNOPQ', H: 'IJKLMNOPQ', I: 'JLMNOPQ', J: 'LMNOPQ', K: 'LMNOPQ', L: 'MNOPQ', M: 'LNOPQ', N: 'OPQ', O: 'NPQ', P: 'Q', Q: '',
    logistics: 'IJLMNOPQ', commission: 'KLMNOPQ', rate: 'NOPQ',
};
const roundTo = (v, d) => Math.round(Number((v * 10 ** d).toPrecision(15))) / 10 ** d;   // as PHP's round(): 1.005 → 1.01
const round2 = (v) => roundTo(v, 2);

export default (cfg, fmt) => ({
    rows: [], savedGoods: 0, rnd: { ...(cfg.round || {}) }, auto: cfg.auto, at: null, seq: 0,
    par: { logistics: '', commission: '', rate: '' },
    // step 3: where the rate comes from — the day's CBAR rates or a forecast (AZN per unit), as on the seller's invoice
    fx: { source: 'forecast', date: '', base: '', target: '', ...(cfg.fx || {}) }, cb: null, cbLoading: false, cbError: '', ask: null,
    freight: cfg.freight, insurance: cfg.insurance, extras: cfg.extras || [], proformaTotal: cfg.proformaTotal, savedTotal: cfg.savedTotal,

    init() {
        for (const k of Object.keys(this.par)) this.par[k] = this.trim(cfg[k], k === 'rate' ? 8 : 4, 0);
        this.rows = cfg.rows.map((r) => this.row(r));
        if (this.auto) {
            this.compute();
            // what the document says stands: a price or a total the formulas do not give is kept as typed by hand
            this.rows.forEach((r, i) => { const p = cfg.rows[i].P; if (p !== null && Math.abs(r.n.P - p) > 0.00005) { r.t.P = true; r.n.P = p; } });
            this.compute();
            this.rows.forEach((r, i) => { const q = cfg.rows[i].Q; if (q !== null && Math.abs(r.n.Q - q) >= 0.005) { r.t.Q = true; r.n.Q = q; } });
        }
        this.rows.forEach((r) => { r.s = { ...r.n }; });   // as the page was opened: what a save changed
        this.savedGoods = this.sum('H');
        this.paint();
        this.loadRates(false);
    },
    row(r) {
        const n = {}, t = {};
        ALL.forEach((k) => { n[k] = Number(r.n?.[k] ?? 0); t[k] = (r.t || []).includes(k); });
        n.E = Number(r.E ?? 0);
        if (r.P !== null) n.P = Number(r.P);
        if (r.Q !== null) n.Q = Number(r.Q);
        return { key: ++this.seq, description: r.description, hs_code: r.hs_code, uom: r.uom, n, t, v: {}, blank: !!r.blank };
    },
    num(v) { const n = parseFloat(String(v ?? '').replace(/\s/g, '').replace(',', '.')); return isNaN(n) ? 0 : n; },
    trim(v, max, min) {
        let [i, f = ''] = fmt(Number(v) || 0, max).split(',');
        f = f.replace(/0+$/, '').padEnd(min, '0');
        return f ? i + ',' + f : i;
    },
    show(r, k) {
        if (r.blank && !r.t[k]) return '';
        if (k === 'E') return this.trim(r.n.E, 3, 0);
        return k === 'G' || k === 'P' || r.t[k] ? this.trim(r.n[k], 4, 2) : fmt(r.n[k], this.rnd[k] ?? 2);
    },

    compute() {
        const log = this.num(this.par.logistics), fee = this.num(this.par.commission), rate = this.num(this.par.rate);
        this.rows.forEach(({ n, t }) => { if (!t.H) n.H = round2(n.E * n.G); });
        const goods = this.rows.reduce((s, r) => s + r.n.H, 0);
        const R = (k, v, d) => { const g = this.rnd[k] ?? d; return g === undefined ? v : roundTo(v, g); };
        this.rows.forEach(({ n, t }) => {
            const per = (v) => (n.E > 0 ? v / n.E : 0);
            if (!t.I) n.I = R('I', goods > 0 ? n.H * log / goods : 0);
            if (!t.J) n.J = R('J', per(n.H + n.I));
            if (!t.K) n.K = R('K', n.H * fee / 100);
            const sum = (t.J ? n.J * n.E : n.H + n.I) + n.K;
            if (!t.L) n.L = R('L', per(t.M ? n.M : sum));
            if (!t.M) n.M = R('M', t.L || (this.rnd.L !== undefined && n.E > 0) ? n.L * n.E : sum);
            if (!t.N) n.N = R('N', t.O ? per(n.O) : n.L * rate);
            if (!t.O) n.O = R('O', n.N * n.E);
            if (!t.P) n.P = R('P', n.N, 2);
            if (!t.Q) n.Q = R('Q', n.P * n.E, 2);
        });
    },
    /** The figures into the cells; the one being typed is left alone. */
    paint() { this.rows.forEach((r) => ALL.forEach((k) => { if (this.at !== r.key + k) r.v[k] = this.show(r, k); })); },
    refresh() { if (this.auto) this.compute(); this.paint(); },
    release(r, k) { for (const c of AFTER[k]) r.t[c] = false; },

    edit(r, k, value) {
        const empty = value.trim() === '';
        r.v[k] = value; r.n[k] = this.num(value);
        if (k !== 'E' && k !== 'G') r.t[k] = !empty;   // emptied: its formula again
        if (!empty) r.blank = false;
        if (!this.auto) return;
        if (!empty) this.release(r, k);
        this.refresh();
    },
    param(k) {
        if (!this.auto) return;
        this.rows.forEach((r) => this.release(r, k));
        this.refresh();
    },
    askRound(k, label) { this.ask = { k, label }; },
    /** «Round» on a column; null: without it. A figure typed by hand is rounded too. */
    setRound(k, d) {
        if (d === null) delete this.rnd[k]; else this.rnd[k] = d;
        this.rows.forEach((r) => { if (r.t[k] && d !== null) r.n[k] = roundTo(r.n[k], d); this.release(r, k); });
        this.refresh();
    },
    roundTo,
    rf(v) { return this.trim(v, 8, 4); },
    dmy() { const [y, m, d] = (this.fx.date || '').split('-'); return d ? `${d}.${m}.${y}` : '—'; },
    ratio() {
        if (this.fx.source === 'cbar') return this.cb ? this.cb.rate : null;
        const a = this.num(this.fx.base), b = this.num(this.fx.target);
        return a > 0 && b > 0 ? a / b : null;
    },
    /** The CBAR rates of the date; `apply`: the rate follows them when CBAR is the chosen source. */
    async loadRates(apply = true) {
        const date = this.fx.date;
        this.cb = null; this.cbError = '';
        if (!date || !cfg.from || typeof glaustApi === 'undefined') return;
        this.cbLoading = true;
        try {
            const d = await glaustApi(`/ajax/cross-rate?from=${cfg.from}&to=${cfg.to}&date=${encodeURIComponent(date)}`);
            if (date !== this.fx.date) return;   // another date was chosen meanwhile
            if (d.ok) this.cb = d; else this.cbError = d.message;
        } catch (e) { this.cbError = e.message; }
        this.cbLoading = false;
        if (apply && this.fx.source === 'cbar') this.applyRates();
    },
    applyRates() { const v = this.ratio(); if (v && this.auto) { this.par.rate = this.trim(v, 8, 0); this.param('rate'); } },
    roundRate(d) {
        const v = roundTo(this.ratio() ?? this.num(this.par.rate), d);
        if (v > 0) { this.par.rate = this.trim(v, 8, 0); this.param('rate'); }
    },
    leave() { this.at = null; this.refresh(); },
    toggle() { this.auto = !this.auto; this.refresh(); },
    typed() { return this.rows.reduce((s, r) => s + ALL.filter((k) => r.t[k]).length, 0); },
    formulas() { this.rows.forEach((r) => ALL.forEach((k) => { r.t[k] = false; })); this.auto = true; this.refresh(); },

    add() {
        const last = this.rows.at(-1);
        this.rows.push(this.row({ description: '', hs_code: last?.hs_code || '', uom: last?.uom || '', E: 0, P: null, Q: null, blank: true }));
        this.refresh();
        this.$nextTick(() => this.$root.querySelector('tbody tr:last-child textarea')?.focus());
    },
    remove(i) { if (this.rows.length > 1) { this.rows.splice(i, 1); this.refresh(); } },
    move(i, d) { const j = i + d; if (j >= 0 && j < this.rows.length) [this.rows[i], this.rows[j]] = [this.rows[j], this.rows[i]]; },

    calc(r) {
        const n = {}, b = {};
        'GHIJKLMNO'.split('').forEach((k) => { n[k] = r.n[k]; if (r.s && Math.abs(r.n[k] - r.s[k]) >= 0.00005) b[k] = r.s[k]; });
        return JSON.stringify({ n, t: ALL.filter((k) => r.t[k]), b });
    },
    sheet() { return JSON.stringify({ auto: this.auto, logistics: this.num(this.par.logistics), commission: this.num(this.par.commission), rate: this.num(this.par.rate), round: this.rnd, fx: { source: this.fx.source, date: this.fx.date, base: this.num(this.fx.base), target: this.num(this.fx.target) } }); },
    sum(k) { return this.rows.reduce((s, r) => s + (r.n[k] || 0), 0); },
    /** The change of the purchase amount: our debt to the seller follows it. */
    goodsDiff() { return round2(this.sum('H') - this.savedGoods); },
    subtotal() { return round2(this.rows.reduce((s, r) => s + round2(r.n.Q || 0), 0)); },
    total() { return round2(this.subtotal() + this.num(this.freight) + this.num(this.insurance) + this.extras.reduce((s, x) => s + this.num(x.amount), 0)); },
    diff() { return this.proformaTotal === null ? null : round2(this.total() - this.proformaTotal); },
    fmt: (v) => fmt(v, 2),
});
