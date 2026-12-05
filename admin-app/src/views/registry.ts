// Fælles liste + detaljer for bands, organisationer og begivenheder (samme mønster som personregistret):
// søgning, filtre, A–Å eller år, sortering, tilstand i URL'en, tastatur, detaljer, redigering, hurtig oprettelse og papirkurv.
import { api, ApiError, config, type Visibility } from '../api.js';
import { $, $$, debounce, esc, fmtNum, LETTERS } from '../util.js';
import { confirmDialog, toast, VIS_LABEL } from '../ui.js';
import { loadCategories, navigate } from '../main.js';
import { bindLimit, bindSeg } from '../rel.js';

export interface Ctx {
  /** Genindlæs liste og detaljer (efter en ændring). */
  refresh(uid?: string | null): Promise<void>;
  select(uid: string | null, edit?: boolean): Promise<void>;
  setDirty(v: boolean): void;
  guarded(fn: () => Promise<void>): Promise<void>;
}

export interface Def<L extends { uid: string }, D extends { uid: string; name: string; deleted: boolean }> {
  key: string; // url-sektion, fx "bands"
  api: string; // fx "/bands"
  title: string; // "Bands"
  one: string; // "band"
  article: 'et' | 'en';
  def: string; // "bandet"
  searchPlaceholder: string;
  nav: 'letters' | 'years' | 'none';
  /** Ekstra filtre: [url-nøgle, api-nøgle, html for <option>'er, første option-tekst]. */
  filters: () => [string, string, string, string][];
  sorts: [string, string][];
  defaultSort: string;
  row: (item: L) => { title: string; sub: string; meta: string; dot?: string; group?: string };
  view: (d: D, box: HTMLElement, ctx: Ctx) => void;
  editForm: (d: D | null) => string;
  collect: (form: HTMLFormElement) => Record<string, unknown>;
  /** Hurtig oprettelse: HTML for felterne og hvad der sendes. Navnefeltet hedder altid "name". */
  quickFields: () => string;
  quickCollect: (form: HTMLFormElement) => Record<string, unknown>;
  /** Feltet, der udløser dubletkontrollen (standard: name). */
  dupField?: string;
  duplicates?: (name: string, except?: string) => Promise<{ uid: string; name: string; score: number; exact: boolean; date?: string | null }[]>;
  headerButtons?: () => string;
  /** Kan rækkefølgen vendes? (standard: ja) */
  orderToggle?: boolean;
  /** Har typen en papirkurv? (standard: ja) */
  trash?: boolean;
  onHeaderClick?: (action: string) => void;
}

interface State {
  f: Record<string, string>;
  loadedKey: string;
  items: { uid: string }[];
  total: number;
  page: number;
  facets: Record<string, number>;
  selected: string | null;
  detail: unknown;
  mode: 'view' | 'edit';
  dirty: boolean;
  quick: boolean;
}

const states: Record<string, State> = {};

export function makeRegistry<L extends { uid: string }, D extends { uid: string; name: string; deleted: boolean }>(def: Def<L, D>) {
  const K = def.key;
  const st: State = states[K] ??= { f: {}, loadedKey: '', items: [], total: 0, page: 1, facets: {}, selected: null, detail: null, mode: 'view', dirty: false, quick: false };
  const navKey = def.nav === 'letters' ? 'bogstav' : def.nav === 'years' ? 'aar' : '';
  const filterKeys = () => ['q', ...(navKey ? [navKey] : []), 'synlighed', 'sort', 'order', 'papirkurv', ...def.filters().map((f) => f[0])];
  const id = (s: string) => `${K}-${s}`;
  const el = (s: string) => document.getElementById(id(s)) as HTMLElement;

  function fromUrl(): Record<string, string> {
    const p = new URLSearchParams(location.search);
    const f: Record<string, string> = {};
    for (const k of filterKeys()) f[k] = p.get(k) ?? '';
    return f;
  }
  function qs(): string {
    const p = new URLSearchParams();
    for (const k of filterKeys()) if (st.f[k]) p.set(k, st.f[k]);
    const s = p.toString();
    return s ? '?' + s : '';
  }
  function pathFor(uid: string | null, edit = false): string {
    return K + (uid ? '/' + uid + (edit ? '/rediger' : '') : '') + qs();
  }
  function syncUrl(): void {
    history.replaceState(null, '', config.base + pathFor(st.selected, st.mode === 'edit'));
  }

  const ctx: Ctx = {
    refresh: async (uid) => { st.loadedKey = ''; st.detail = null; await loadCategories(); navigate(pathFor(uid === undefined ? st.selected : uid), true); },
    select: async (uid, edit = false) => {
      if (st.dirty && !(await confirmDialog('Kassér ændringer?', 'Du har ændringer, der ikke er gemt.', 'Kassér ændringer', true))) return;
      st.dirty = false;
      navigate(pathFor(uid, edit));
    },
    setDirty: (v) => { st.dirty = v; },
    guarded: async (fn) => { try { await fn(); } catch (e) { toast((e as Error).message, true); } },
  };

  // ---------------------------------------------------------------- Montering

  async function render(target: HTMLElement, rest: string[]): Promise<void> {
    st.f = fromUrl();
    if (!document.getElementById(id('list'))) {
      mount(target);
      st.loadedKey = '';
      st.detail = null;
      st.quick = false;
    }
    syncControls();
    if (JSON.stringify(st.f) !== st.loadedKey) await loadList(true);
    const uid = rest[0] && /^[0-9A-HJKMNP-TV-Z]{26}$/.test(rest[0]) ? rest[0] : null;
    const mode = rest[1] === 'rediger' ? 'edit' : 'view';
    if (uid !== st.selected || mode !== st.mode || !st.detail) {
      st.selected = uid;
      st.mode = mode;
      await loadDetail();
    }
    markSelected();
    document.getElementById('app')?.classList.toggle('show-detail', !!uid);
    if (new URLSearchParams(location.search).get('ny') === '1' && !st.quick) openQuick();
  }

  function mount(target: HTMLElement): void {
    const extra = def.filters().map(([k, , opts, all]) => `<select data-f="${esc(k)}" aria-label="${esc(all)}"><option value="">${esc(all)}</option>${opts}</select>`).join('');
    target.innerHTML = `
    <section class="col list-col" aria-label="${esc(def.title)}">
      <div class="colhead">
        <h1>${esc(def.title)} <span class="count" id="${id('count')}"></span>
          <span style="margin-left:auto;display:flex;gap:6px">${def.headerButtons?.() ?? ''}<button class="btn sm primary" type="button" id="${id('new')}" title="Ny (N)">+ Ny</button></span></h1>
        <label class="search" style="margin-top:10px"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/></svg>
          <input id="${id('q')}" type="search" placeholder="${esc(def.searchPlaceholder)}" aria-label="Søg ${esc(def.title.toLowerCase())}" autocomplete="off"><kbd>/</kbd></label>
        <div class="filters">${extra}
          <select data-f="synlighed" aria-label="Synlighed"><option value="">Al synlighed</option>${(Object.keys(VIS_LABEL) as Visibility[]).map((v) => `<option value="${v}">${esc(VIS_LABEL[v])}</option>`).join('')}</select>
          <select data-f="sort" aria-label="Sortering">${def.sorts.map(([k, l]) => `<option value="${k === def.defaultSort ? '' : esc(k)}">Sortér: ${esc(l.toLowerCase())}</option>`).join('')}</select>
          <button class="btn sm ghost" type="button" id="${id('order')}" title="Vend rækkefølgen" ${def.orderToggle === false ? 'hidden' : ''}></button>
          ${def.trash === false ? '' : '<select data-f="papirkurv" aria-label="Flere filtre"><option value="">Aktive</option><option value="1">Papirkurven</option></select>'}
        </div>
        <nav class="alpha ${def.nav === 'years' ? 'years' : ''}" id="${id('nav')}" ${def.nav === 'none' ? 'hidden' : ''} aria-label="${def.nav === 'letters' ? 'Alfabetisk navigation' : 'År'}"></nav>
      </div>
      <div id="${id('panel')}"></div>
      <ul class="list" id="${id('list')}" role="listbox" aria-label="${esc(def.title)}" tabindex="-1"></ul>
      <div class="more" id="${id('more')}"></div>
    </section>
    <main class="col main detail" id="${id('detail')}" aria-label="Detaljer"></main>`;

    const q = el('q') as HTMLInputElement;
    q.addEventListener('input', debounce(() => { st.f.q = q.value.trim(); if (navKey) st.f[navKey] = ''; void apply(); }, 180));
    q.addEventListener('keydown', (e) => {
      if (e.key === 'ArrowDown') { e.preventDefault(); move(1); }
      if (e.key === 'Escape' && q.value) { q.value = ''; st.f.q = ''; void apply(); }
    });
    for (const s of $$('select[data-f]', target)) {
      s.addEventListener('change', () => {
        const k = s.dataset.f as string;
        st.f[k] = (s as HTMLSelectElement).value;
        if (k === 'sort') st.f.order = '';
        void apply();
      });
    }
    el('order').addEventListener('click', () => { st.f.order = currentOrder() === 'desc' ? 'asc' : 'desc'; void apply(); });
    el('nav').addEventListener('click', (e) => {
      const b = (e.target as HTMLElement).closest('button[data-n]');
      if (!b) return;
      const v = b.getAttribute('data-n') ?? '';
      if (!navKey) return;
      st.f[navKey] = st.f[navKey] === v ? '' : v;
      void apply();
    });
    el('list').addEventListener('click', (e) => {
      const li = (e.target as HTMLElement).closest('li[data-uid]');
      if (li) void ctx.select(li.getAttribute('data-uid'));
    });
    el('list').addEventListener('keydown', (e) => {
      if (e.key === 'ArrowDown') { e.preventDefault(); move(1); }
      if (e.key === 'ArrowUp') { e.preventDefault(); move(-1); }
    });
    el('more').addEventListener('click', (e) => { if ((e.target as HTMLElement).closest('button')) void loadList(false); });
    el('new').addEventListener('click', () => (st.quick ? closeQuick() : openQuick()));
    target.querySelector('.colhead h1')?.addEventListener('click', (e) => {
      const a = (e.target as HTMLElement).closest('[data-action]')?.getAttribute('data-action');
      if (a) def.onHeaderClick?.(a);
    });
    bindKeys();
  }

  function currentOrder(): string {
    if (st.f.order) return st.f.order;
    const sort = st.f.sort || def.defaultSort;
    return def.nav === 'years' && sort === 'dato' ? 'desc' : 'asc';
  }

  function syncControls(): void {
    const q = el('q') as HTMLInputElement;
    if (document.activeElement !== q) q.value = st.f.q ?? '';
    for (const s of $$('select[data-f]', document.getElementById('view') as HTMLElement)) {
      (s as HTMLSelectElement).value = st.f[s.dataset.f as string] ?? '';
      s.classList.toggle('on', (s as HTMLSelectElement).value !== '');
    }
    el('order').textContent = currentOrder() === 'desc' ? '↓ Faldende' : '↑ Stigende';
  }

  async function apply(): Promise<void> {
    syncControls();
    syncUrl();
    await loadList(true);
    markSelected();
  }

  // ---------------------------------------------------------------- Liste

  async function loadList(reset: boolean): Promise<void> {
    const page = reset ? 1 : st.page + 1;
    const key = JSON.stringify(st.f);
    const query: Record<string, unknown> = { q: st.f.q, visibility: st.f.synlighed, sort: st.f.sort, order: st.f.order, trash: st.f.papirkurv ? 1 : '', page, per_page: 60 };
    if (def.nav === 'letters') query.letter = st.f.bogstav;
    else if (def.nav === 'years') query.year = st.f.aar;
    for (const [urlKey, apiKey] of def.filters()) query[apiKey] = st.f[urlKey];
    const res = await api<{ items: L[]; total: number; page: number; letters?: Record<string, number>; years?: Record<string, number> }>(def.api, { query });
    if (key !== JSON.stringify(st.f)) return;
    st.loadedKey = key;
    st.items = reset ? res.items : st.items.concat(res.items);
    st.total = res.total;
    st.page = res.page;
    st.facets = (def.nav === 'letters' ? res.letters : res.years) ?? {};
    renderList();
  }

  function renderList(): void {
    el('count').textContent = fmtNum(st.total) + (st.f.papirkurv ? ' i papirkurven' : '');
    const nav = el('nav');
    if (def.nav === 'letters') {
      nav.innerHTML = LETTERS.map((l) => {
        const n = st.facets[l] ?? 0;
        return `<button type="button" data-n="${l}" class="${st.f.bogstav === l ? 'on' : ''}" ${n === 0 && st.f.bogstav !== l ? 'disabled' : ''} aria-pressed="${st.f.bogstav === l}" title="${n}">${l === '#' ? '0–9' : l}</button>`;
      }).join('');
    } else if (def.nav === 'years') {
      const years = Object.keys(st.facets).sort((a, b) => Number(b) - Number(a));
      nav.innerHTML = years.map((y) => `<button type="button" data-n="${y}" class="${st.f.aar === y ? 'on' : ''}" aria-pressed="${st.f.aar === y}" title="${st.facets[y]} begivenheder">${y === '0' ? 'Uden år' : y}</button>`).join('');
    }
    const list = el('list');
    if (st.items.length === 0) {
      const filtered = filterKeys().some((k) => st.f[k]);
      list.innerHTML = `<li class="empty-state">${filtered ? `<b>Ingen ${esc(def.title.toLowerCase())} matcher</b>Prøv en anden søgning, eller fjern et filter.` : `<b>Ingen ${esc(def.title.toLowerCase())} endnu</b>Opret det første med “+ Ny” eller tasten N.`}</li>`;
    } else {
      let lastGroup = '';
      list.innerHTML = (st.items as L[]).map((item) => {
        const r = def.row(item);
        const head = r.group !== undefined && r.group !== lastGroup ? `<li class="group-h" role="presentation">${esc(r.group)}</li>` : '';
        if (r.group !== undefined) lastGroup = r.group;
        return `${head}<li class="row" role="option" tabindex="-1" data-uid="${esc(item.uid)}" aria-selected="false">
          <div style="min-width:0;grid-column:1 / 3"><div class="nm">${r.dot ?? ''}<span class="t">${esc(r.title)}</span></div><div class="sub">${r.sub}</div></div>
          <div class="meta">${r.meta}</div></li>`;
      }).join('');
    }
    el('more').innerHTML = st.items.length < st.total ? `<button class="btn sm" type="button">Vis flere (${fmtNum(st.total - st.items.length)} tilbage)</button>` : '';
  }

  function markSelected(): void {
    for (const li of $$(`#${id('list')} li[data-uid]`)) {
      const on = li.getAttribute('data-uid') === st.selected;
      li.classList.toggle('sel', on);
      li.setAttribute('aria-selected', String(on));
    }
  }

  function move(delta: number): void {
    const rows = $$(`#${id('list')} li[data-uid]`);
    if (rows.length === 0) return;
    const idx = rows.findIndex((r) => r.getAttribute('data-uid') === st.selected);
    const next = rows[Math.max(0, Math.min(rows.length - 1, idx === -1 ? 0 : idx + delta))];
    next.focus();
    next.scrollIntoView({ block: 'nearest' });
    void ctx.select(next.getAttribute('data-uid'));
  }

  // ---------------------------------------------------------------- Detaljer og redigering

  async function loadDetail(): Promise<void> {
    const box = el('detail');
    if (!st.selected) {
      st.detail = null;
      box.innerHTML = `<div class="detail-empty"><div><b>Vælg ${esc(def.article)} ${esc(def.one)}</b>Søg med <kbd>/</kbd>, gå i listen med piletasterne, eller opret ny med <kbd>N</kbd>.</div></div>`;
      return;
    }
    box.innerHTML = `<div class="detail-empty" aria-busy="true"><div class="muted">Henter …</div></div>`;
    try {
      st.detail = await api<D>(`${def.api}/${st.selected}`);
    } catch (e) {
      st.detail = null;
      box.innerHTML = `<div class="detail-empty"><div><b>Kunne ikke vises</b>${esc((e as Error).message)}</div></div>`;
      return;
    }
    if (st.mode === 'edit') renderEdit(st.detail as D);
    else renderView(st.detail as D);
  }

  function renderView(d: D): void {
    const box = el('detail');
    def.view(d, box, ctx);
    box.insertAdjacentHTML('afterbegin', d.deleted ? `<div class="note warn trash-banner">${esc(cap(def.def))} ligger i papirkurven. <button class="btn sm" type="button" data-act="restore">Gendan</button></div>` : '');
    $('[data-act="back"]', box)?.addEventListener('click', () => void ctx.select(null));
    $('[data-act="edit"]', box)?.addEventListener('click', () => void ctx.select(d.uid, true));
    $('[data-act="trash"]', box)?.addEventListener('click', async () => {
      if (!(await confirmDialog('Læg i papirkurven?', `${d.name} fjernes fra listerne, men kan gendannes. Personer, begivenheder og billeder, som andre bruger, påvirkes ikke.`, 'Læg i papirkurv', true))) return;
      await ctx.guarded(async () => {
        await api(`${def.api}/${d.uid}`, { method: 'DELETE' });
        toast(`${d.name} er lagt i papirkurven`);
        await ctx.refresh(null);
      });
    });
    $('[data-act="restore"]', box)?.addEventListener('click', () => ctx.guarded(async () => {
      await api(`${def.api}/${d.uid}/restore`, { method: 'POST' });
      toast(`${d.name} er gendannet`);
      st.f.papirkurv = '';
      await ctx.refresh(d.uid);
    }));
  }

  function renderEdit(d: D): void {
    const box = el('detail');
    box.innerHTML = `
      <header class="detail-head" style="grid-template-columns:1fr auto">
        <div><div class="muted" style="font-size:12.5px">Redigerer</div><h1>${esc(d.name)}</h1></div>
        <div class="muted" style="font-size:12px;align-self:center"><kbd>Ctrl</kbd>+<kbd>↵</kbd> gemmer · <kbd>Esc</kbd> annullerer</div>
      </header>
      <form class="form" id="${id('form')}" novalidate>${def.editForm(d)}</form>
      <div class="form-bar"><span class="inline-msg" id="${id('err')}" role="alert"></span><span style="display:flex;gap:8px"><button class="btn" type="button" id="${id('cancel')}">Annullér</button><button class="btn primary" type="button" id="${id('save')}">Gem ændringer</button></span></div>`;
    const form = el('form') as HTMLFormElement;
    form.addEventListener('input', () => { st.dirty = true; });
    bindLimit(form);
    bindSeg(form, () => { st.dirty = true; });
    form.addEventListener('click', (e) => {
      const t = e.target as HTMLElement;
      const add = t.closest('[data-add]') as HTMLElement | null;
      if (add) {
        const tpl = document.getElementById(add.dataset.add as string) as HTMLTemplateElement | null;
        const into = form.querySelector(`[data-rep-box="${add.dataset.add}"]`);
        if (tpl && into) { into.appendChild(tpl.content.cloneNode(true)); ($('input', into.lastElementChild as HTMLElement) as HTMLInputElement | null)?.focus(); }
      }
      if (t.closest('[data-remove]')) { t.closest('[data-rep]')?.remove(); st.dirty = true; }
    });
    el('cancel').addEventListener('click', () => { st.dirty = false; void ctx.select(d.uid); });
    el('save').addEventListener('click', () => void save(d));
    ($('input', form) as HTMLInputElement | null)?.focus();
  }

  async function save(d: D): Promise<void> {
    const form = el('form') as HTMLFormElement;
    const err = el('err');
    const btn = el('save') as HTMLButtonElement;
    err.textContent = '';
    btn.disabled = true;
    try {
      await api(`${def.api}/${d.uid}`, { method: 'PUT', body: def.collect(form) });
      st.dirty = false;
      toast('Ændringerne er gemt');
      await ctx.refresh(d.uid);
    } catch (e) {
      err.textContent = (e as Error).message;
      if (e instanceof ApiError) for (const f of Object.keys(e.fields)) form.querySelector(`[name="${f}"], [name="${f}_year"]`)?.setAttribute('aria-invalid', 'true');
    } finally {
      btn.disabled = false;
    }
  }

  // ---------------------------------------------------------------- Hurtig oprettelse

  function closeQuick(): void {
    st.quick = false;
    el('panel').innerHTML = '';
  }

  function openQuick(): void {
    st.quick = true;
    el('panel').innerHTML = `<form class="panel quick" id="${id('qf')}" novalidate><div class="panel-b" style="display:grid;gap:10px">
      ${def.quickFields()}
      <div class="dup" id="${id('dup')}" aria-live="polite"></div>
      <div style="display:flex;justify-content:space-between;align-items:center;gap:8px"><span class="inline-msg" id="${id('qerr')}" role="alert"></span>
        <span style="display:flex;gap:6px;margin-left:auto"><button class="btn sm ghost" type="button" id="${id('qcancel')}">Annullér</button><button class="btn sm primary" type="submit">Opret</button></span></div>
    </div></form>`;
    const form = el('qf') as HTMLFormElement;
    bindSeg(form);
    const name = $('[name="name"]', form) as HTMLInputElement;
    name.focus();
    const dupBox = el('dup');
    if (def.duplicates) {
      const field = $(`[name="${def.dupField ?? 'name'}"]`, form) as HTMLInputElement;
      const check = debounce(async () => {
        if (field.value.trim().length < 3) { dupBox.innerHTML = ''; return; }
        try {
          const dups = await def.duplicates!(field.value);
          if (!dupBox.isConnected) return;
          dupBox.innerHTML = dups.length ? `<div class="note warn" style="font-size:12.5px">${dups.map((x) => `${x.exact ? 'Findes allerede' : `Ligner (${x.score} %)`}: <a href="${esc(config.base + K + '/' + x.uid)}" data-open="${esc(x.uid)}"><b>${esc(x.name)}</b></a>${x.date ? ` <span class="muted">${esc(x.date.slice(0, 4))}</span>` : ''}`).join('<br>')}</div>` : '';
          for (const a of $$('a[data-open]', dupBox)) a.addEventListener('click', (e) => { e.preventDefault(); closeQuick(); void ctx.select(a.getAttribute('data-open')); });
        } catch { dupBox.innerHTML = ''; }
      }, 250);
      form.addEventListener('input', check);
    }
    el('qcancel').addEventListener('click', closeQuick);
    form.addEventListener('keydown', (e) => { if (e.key === 'Escape') closeQuick(); });
    form.addEventListener('submit', (e) => {
      e.preventDefault();
      void (async () => {
        el('qerr').textContent = '';
        try {
          const created = await api<{ uid: string; name: string }>(def.api, { method: 'POST', body: def.quickCollect(form) });
          toast(`${created.name} er oprettet`);
          closeQuick();
          await ctx.refresh(created.uid);
        } catch (err) {
          el('qerr').textContent = (err as Error).message;
        }
      })();
    });
  }

  // ---------------------------------------------------------------- Tastatur

  let keysBound = false;
  function bindKeys(): void {
    if (keysBound) return;
    keysBound = true;
    document.addEventListener('keydown', (e) => {
      if (!document.getElementById(id('list'))) return;
      const t = e.target as HTMLElement;
      const typing = t.matches('input, textarea, select, [contenteditable]');
      if ((e.ctrlKey || e.metaKey) && e.key === 'Enter' && st.mode === 'edit' && !document.querySelector('dialog[open]')) {
        e.preventDefault();
        if (st.detail) void save(st.detail as D);
        return;
      }
      if (e.key === 'Escape' && st.mode === 'edit' && !document.querySelector('dialog[open]')) {
        e.preventDefault();
        if (st.detail) void ctx.select((st.detail as D).uid);
        return;
      }
      if (typing || e.ctrlKey || e.metaKey || e.altKey || document.querySelector('dialog[open]')) return;
      if (e.key === '/') { e.preventDefault(); (el('q') as HTMLInputElement).focus(); }
      else if (e.key === 'n' || e.key === 'N') { e.preventDefault(); openQuick(); }
      else if ((e.key === 'e' || e.key === 'E') && st.selected && st.mode === 'view') { e.preventDefault(); void ctx.select(st.selected, true); }
      else if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); move(e.key === 'ArrowDown' ? 1 : -1); }
    });
    window.addEventListener('beforeunload', (e) => { if (st.dirty) e.preventDefault(); });
  }

  return { render, ctx };
}

export function cap(s: string): string {
  return s.charAt(0).toUpperCase() + s.slice(1);
}

/** Fælles hoved for en profil: kategorier/undertitel, navn, fakta og knapper. */
export function detailHead(opts: { kicker: string; name: string; aka?: string; facts: string; actions: string; initials?: string; avatar?: string }): string {
  const av = opts.avatar ?? (opts.initials ? `<div class="av ini big" aria-hidden="true">${esc(opts.initials)}</div>` : '');
  return `<header class="detail-head"${av ? '' : ' style="grid-template-columns:1fr auto"'}>
    ${av}
    <div>
      <button class="btn sm ghost mobile-back" type="button" data-act="back">‹ Til listen</button>
      <div class="muted" style="font-size:12.5px">${opts.kicker}</div>
      <h1>${esc(opts.name)}</h1>
      ${opts.aka ? `<div class="aka">${opts.aka}</div>` : ''}
      <div class="facts">${opts.facts}</div>
    </div>
    <div style="display:flex;gap:6px;flex-wrap:wrap;justify-content:flex-end">${opts.actions}</div>
  </header>`;
}

/** "Se i preview": åbner profilen i temaet (som godkendt bruger; skift perspektiv i bjælken dér). */
export function previewLink(kind: 'person' | 'band' | 'begivenhed', slug: string): string {
  return `<a class="btn sm ghost" href="/${kind}/${encodeURIComponent(slug)}/" target="_blank" rel="noopener">Se i preview</a>`;
}

export function std(d: { deleted: boolean }, extra = ''): string {
  return d.deleted ? '' : `${extra}<button class="btn sm" type="button" data-act="edit" title="Redigér (E)">Redigér</button><button class="btn sm ghost" type="button" data-act="trash">Læg i papirkurv</button>`;
}

export function dlRow(label: string, value: string | null | undefined, raw = false): string {
  return value ? `<dt>${esc(label)}</dt><dd>${raw ? value : esc(value)}</dd>` : '';
}

export function textSection(title: string, text: string | null, note = ''): string {
  return text ? `<div class="section"><div class="section-h"><h2>${esc(title)}</h2>${note}</div><p class="muted-2" style="margin:0;max-width:64ch;white-space:pre-line">${esc(text)}</p></div>` : '';
}

export function stamp(d: { created_at: string; updated_at: string }): string {
  return `<div class="section muted" style="font-size:12px">Oprettet ${esc(d.created_at.slice(0, 10))} · senest ændret ${esc(d.updated_at.slice(0, 16).replace(' ', ' kl. '))} (UTC)</div>`;
}

/** Gentagne rækker (aliasser m.m.) via <template>. */
export function repeater(key: string, rows: string[], rowTpl: string, addLabel: string): string {
  return `<div data-rep-box="${key}">${rows.join('')}</div><template id="${key}">${rowTpl}</template><button type="button" class="btn sm" data-add="${key}">${esc(addLabel)}</button>`;
}
