// Oversigter: personer, bands, organisationer, begivenheder og billeder med gruppering, to sorteringsniveauer,
// filtre, gemte visninger, masseredigering og eksport. Hele tilstanden står i adressen, så en visning kan deles og gemmes.
import { api, config, downloadHref, type BulkResult, type FilterValue, type OverviewDim, type OverviewMeta, type OverviewResult, type OverviewType, type OverviewItem } from '../api.js';
import { $, $$, esc, fmtNum, fmtSortDate } from '../util.js';
import { STATUS_LABEL, statusDot, toast, visBadge, confirmDialog } from '../ui.js';
import { formDialog, val } from '../rel.js';
import { navigate, store } from '../main.js';

let meta: OverviewMeta | null = null;
const selected = new Set<string>();
let selectAll = false;
let lastKey = '';

const DETAIL: Record<OverviewType, string> = { persons: 'personer', bands: 'bands', organizations: 'organisationer', events: 'begivenheder', images: '' };
const NOUN: Record<OverviewType, [string, string]> = { persons: ['person', 'personer'], bands: ['band', 'bands'], organizations: ['organisation', 'organisationer'], events: ['begivenhed', 'begivenheder'], images: ['billede', 'billeder'] };
const RANGE_KINDS = ['num', 'date', 'year', 'month'];

function params(): URLSearchParams {
  return new URLSearchParams(location.search);
}

function currentType(p = params()): OverviewType {
  const t = p.get('type') as OverviewType | null;
  return t && t in NOUN ? t : 'persons';
}

function setParams(mut: (p: URLSearchParams) => void, push = false): void {
  const p = params();
  mut(p);
  p.delete('page');
  const qs = p.toString();
  const url = config.base.replace(/\/$/, '') + '/oversigter' + (qs ? '?' + qs : '');
  if (push) history.pushState(null, '', url);
  else history.replaceState(null, '', url);
  void renderLists(document.getElementById('view') as HTMLElement);
}

function filtersOf(p: URLSearchParams): Record<string, string> {
  const f: Record<string, string> = {};
  p.forEach((v, k) => { const m = /^f\[(\w+)\]$/.exec(k); if (m && v !== '') f[m[1]] = v; });
  return f;
}

/** Oversigtens filtre som querystreng til API'et og eksport (uden side og sammenfoldning). */
function apiQuery(p: URLSearchParams, keep: string[] = ['type', 'q', 'g', 's1', 's2', 'collapsed', 'page']): string {
  const out = new URLSearchParams();
  p.forEach((v, k) => { if (keep.includes(k) || /^f\[\w+\]$/.test(k)) out.append(k, v); });
  return out.toString();
}

export async function renderLists(target: HTMLElement): Promise<void> {
  meta ??= await api<OverviewMeta>('/overviews/meta');
  const p = params();
  const type = currentType(p);
  const dims = meta.types.find((t) => t.type === type)?.dims ?? [];
  const dim = (k: string) => dims.find((d) => d.key === k);
  const key = type + '|' + apiQuery(p, ['type', 'q']) + [...p.keys()].filter((k) => k.startsWith('f[')).join();
  if (key !== lastKey) { selected.clear(); selectAll = false; lastKey = key; }

  if (!target.querySelector('.lists')) {
    target.innerHTML = `<main class="col main"><div class="page lists"><div class="page-head"><div><h1>Oversigter</h1><p>Indlæser …</p></div></div></div></main>`;
  }
  const res = await api<OverviewResult>('/overviews?' + apiQuery(p));
  const f = filtersOf(p);
  const [s1, d1] = (p.get('s1') ?? '').split(':');
  const [s2, d2] = (p.get('s2') ?? '').split(':');
  const g = p.get('g') ?? '';
  const views = meta.views.filter((v) => v.type === type);
  const activeView = views.find((v) => v.query === apiQuery(p, ['type', 'q', 'g', 's1', 's2']));
  const sortable = dims;
  const opt = (list: OverviewDim[], value: string, empty: string) => `<option value="">${esc(empty)}</option>` + list.map((d) => `<option value="${esc(d.key)}" ${d.key === value ? 'selected' : ''}>${esc(d.label)}</option>`).join('');
  const dirBtn = (name: string, dir: string, on: boolean) => `<button type="button" class="btn sm" data-dir="${name}" ${on ? '' : 'disabled'} aria-label="Skift retning" title="${dir === 'desc' ? 'Faldende' : 'Stigende'}">${dir === 'desc' ? '↓' : '↑'}</button>`;
  const [one, many] = NOUN[type];
  const chips = Object.entries(f).map(([k, v]) => `<span class="chip on">${esc(dim(k)?.label ?? k)}: ${esc(filterText(v))} <button type="button" class="x" data-unfilter="${esc(k)}" aria-label="Fjern filteret ${esc(dim(k)?.label ?? k)}">×</button></span>`).join('');
  const selCount = selectAll ? res.total : selected.size;

  target.innerHTML = `<main class="col main"><div class="page lists">
    <div class="page-head"><div><h1>Oversigter</h1><p>Gruppér, sortér og filtrér. Adressen husker visningen, så den kan gemmes og deles.</p></div>
      <div class="lists-actions">
        <label class="sr-only" for="fi-views">Gemte visninger</label>
        <select id="fi-views" class="input"><option value="">Gemte visninger${views.length ? ` (${views.length})` : ''}</option>${views.map((v) => `<option value="${esc(v.uid)}" ${activeView?.uid === v.uid ? 'selected' : ''}>${esc(v.name)}</option>`).join('')}</select>
        ${activeView ? `<button type="button" class="btn" data-a="delete-view" title="Slet den gemte visning">Slet visning</button>` : ''}
        <button type="button" class="btn" data-a="save-view">Gem visning</button>
        <details class="menu"><summary class="btn">Eksportér</summary><div class="menu-b">
          ${['xlsx', 'csv', 'json'].map((fmt) => `<a href="${esc(downloadHref({ kind: 'export', type, format: fmt }, apiQuery(p, ['q', 's1', 's2'])))}" download>${{ xlsx: 'Excel (.xlsx)', csv: 'CSV (semikolon)', json: 'JSON' }[fmt]}</a>`).join('')}
          <span class="muted">${fmtNum(res.total)} ${res.total === 1 ? one : many} med de aktuelle filtre</span></div></details>
      </div></div>
    <div class="seg type-tabs" role="tablist" aria-label="Oversigt">${meta.types.map((t) => `<button type="button" role="tab" aria-selected="${t.type === type}" class="${t.type === type ? 'on' : ''}" data-type="${t.type}">${esc(t.label)}</button>`).join('')}</div>
    <div class="lists-bar">
      <input class="input" type="search" name="q" value="${esc(p.get('q') ?? '')}" placeholder="Søg i ${esc(many)}" aria-label="Søg">
      <label>Gruppér <select class="input" name="g">${opt(dims.filter((d) => d.group), g, 'Ingen gruppering')}</select></label>
      <label>Sortér <select class="input" name="s1">${opt(sortable, s1, 'Standard')}</select></label>${dirBtn('s1', d1 || 'asc', !!s1)}
      <label>Derefter <select class="input" name="s2">${opt(sortable, s2, '—')}</select></label>${dirBtn('s2', d2 || 'asc', !!s2)}
      <button type="button" class="btn" data-a="filter">+ Filter</button>
    </div>
    ${chips ? `<div class="chips lists-chips">${chips}<button type="button" class="btn sm" data-a="clear">Ryd filtre</button></div>` : ''}
    <div class="lists-sum" aria-live="polite"><span><b>${fmtNum(res.total)}</b> ${res.total === 1 ? one : many}${res.entries > res.total ? ` <span class="muted">· ${fmtNum(res.entries)} rækker, fordi nogle står under flere grupper</span>` : ''}</span>
      <span class="bulkbar">${selCount ? `<b>${fmtNum(selCount)}</b> valgt ${!selectAll && selected.size && res.total > selected.size ? `<button type="button" class="btn sm" data-a="select-all">Vælg alle ${fmtNum(res.total)}</button>` : ''}<button type="button" class="btn sm" data-a="unselect">Fravælg</button>` : '<span class="muted">Vælg rækker for at masseredigere</span>'}
        <button type="button" class="btn primary sm" data-a="bulk" ${selCount ? '' : 'disabled'}>Masseredigér</button></span></div>
    <div class="tbl-wrap"><table class="t lists-t"><thead>${head(type)}</thead><tbody>${body(type, res)}</tbody></table></div>
    ${res.pages > 1 ? `<div class="list-foot"><button type="button" class="btn sm" data-page="${res.page - 1}" ${res.page <= 1 ? 'disabled' : ''}>Forrige</button><span class="muted">Side ${res.page} af ${res.pages}</span><button type="button" class="btn sm" data-page="${res.page + 1}" ${res.page >= res.pages ? 'disabled' : ''}>Næste</button></div>` : ''}
  </div></main>`;

  bind(target, type, res, dims);
}

function filterText(v: string): string {
  if (v.includes('..')) {
    const [a, b] = v.split('..');
    return a && b ? `${a}–${b}` : a ? `fra ${a}` : `til ${b}`;
  }
  const n = v.split(',').length;
  return n > 1 ? `${n} valgt` : v === '__ingen__' ? 'uden værdi' : (filterLabels.get(v) ?? v);
}
const filterLabels = new Map<string, string>();

function head(type: OverviewType): string {
  const cb = '<th class="cb"><input type="checkbox" data-a="page-all" aria-label="Vælg alle på siden"></th>';
  switch (type) {
    case 'persons': return `<tr>${cb}<th>Navn</th><th>Kategorier</th><th>Status</th><th class="r">Beg.</th><th class="r">Billeder</th><th>Seneste</th><th>Synlighed</th></tr>`;
    case 'bands': return `<tr>${cb}<th>Navn</th><th class="r">Medlemmer</th><th class="r">Beg.</th><th class="r">Billeder</th><th>Seneste</th><th>Synlighed</th></tr>`;
    case 'organizations': return `<tr>${cb}<th>Navn</th><th class="r">Personer</th><th>Synlighed</th></tr>`;
    case 'events': return `<tr>${cb}<th>Dato</th><th>Navn</th><th class="r">Deltagere</th><th class="r">Billeder</th><th>Synlighed</th></tr>`;
    default: return `<tr>${cb}<th></th><th>Billede</th><th>Dato</th><th>Personer og bands</th><th>Synlighed</th></tr>`;
  }
}

function cols(type: OverviewType): number {
  return { persons: 8, bands: 7, organizations: 4, events: 6, images: 6 }[type];
}

function body(type: OverviewType, res: OverviewResult): string {
  if (!res.items.length && !res.groups.some((g) => g.collapsed)) {
    return `<tr><td colspan="${cols(type)}"><div class="empty-inline">Ingen ${esc(NOUN[type][1])} matcher. Ret filtrene, eller ryd dem.</div></td></tr>`;
  }
  const rows: string[] = [];
  let prev: string | null | undefined;
  const groupsShown = new Set(res.items.map((i) => i.group));
  for (const gr of res.groups) {
    if (gr.collapsed) groupsShown.add(gr.key);
  }
  const groupRow = (gk: string) => {
    const gr = res.groups.find((x) => x.key === gk);
    if (!gr) return '';
    return `<tr class="grp"><td colspan="${cols(type)}"><button type="button" class="grp-t" data-collapse="${esc(gr.key)}" aria-expanded="${!gr.collapsed}"><span class="caret" aria-hidden="true">${gr.collapsed ? '▸' : '▾'}</span> ${esc(gr.label)} <span class="muted">${fmtNum(gr.count)}</span></button></td></tr>`;
  };
  // Sammenfoldede grupper står i rækkefølge sammen med de åbne på siden.
  const order = res.groups.map((x) => x.key);
  const pending = res.groups.filter((x) => x.collapsed).map((x) => x.key);
  for (const it of res.items) {
    if (it.group !== prev && it.group != null) {
      const idx = order.indexOf(it.group);
      while (pending.length && order.indexOf(pending[0]) < idx) rows.push(groupRow(pending.shift() as string));
      rows.push(groupRow(it.group));
    }
    prev = it.group;
    rows.push(row(type, it));
  }
  if (res.page === res.pages) for (const k of pending) rows.push(groupRow(k));
  return rows.join('');
}

function row(type: OverviewType, it: OverviewItem): string {
  const on = selectAll || selected.has(it.uid);
  const cb = `<td class="cb"><input type="checkbox" data-uid="${esc(it.uid)}" ${on ? 'checked' : ''} aria-label="Vælg ${esc(it.name)}"></td>`;
  const link = DETAIL[type] ? `<a href="${esc(DETAIL[type])}/${esc(it.uid)}" data-link="${esc(DETAIL[type])}/${esc(it.uid)}"><b>${esc(it.name)}</b></a>` : `<b>${esc(it.name)}</b>`;
  const also = it.also?.length ? `<div class="muted also">Også under ${esc(it.also.join(', '))}</div>` : '';
  const sub = it.sub ? `<div class="muted">${esc(it.sub)}</div>` : '';
  const n = (v?: number) => `<td class="r num">${fmtNum(v ?? 0)}</td>`;
  const cls = on ? ' class="sel"' : '';
  switch (type) {
    case 'persons':
      return `<tr${cls}>${cb}<td>${link}${sub}${also}</td><td class="muted">${esc((it.categories ?? []).join(', '))}</td><td>${it.status ? `${statusDot(it.status)} ${esc(STATUS_LABEL[it.status])}${it.status_manual ? ' <span class="muted">(manuel)</span>' : ''}` : ''}</td>${n(it.events)}${n(it.images)}<td class="num muted">${esc(fmtSortDate(it.last ?? null))}</td><td>${visBadge(it.visibility)}</td></tr>`;
    case 'bands':
      return `<tr${cls}>${cb}<td>${link}${sub}${also}</td>${n(it.members)}${n(it.events)}${n(it.images)}<td class="num muted">${esc(fmtSortDate(it.last ?? null))}</td><td>${visBadge(it.visibility)}</td></tr>`;
    case 'organizations':
      return `<tr${cls}>${cb}<td>${link}${sub}${also}</td>${n(it.members)}<td>${visBadge(it.visibility)}</td></tr>`;
    case 'events':
      return `<tr${cls}>${cb}<td class="num muted" style="white-space:nowrap">${esc(it.date ?? 'Uden dato')}</td><td>${link}${sub}${also}</td>${n(it.participants)}${n(it.images)}<td>${visBadge(it.visibility)}</td></tr>`;
    default: {
      const ev = it.event_uid ? `<a href="begivenheder/${esc(it.event_uid)}" data-link="begivenheder/${esc(it.event_uid)}">${esc(it.event ?? '')}</a>` : '<span class="muted">Uden begivenhed</span>';
      return `<tr${cls}>${cb}<td style="width:64px"><img class="lists-thumb" src="${esc(it.thumb ?? '')}" alt="" loading="lazy" width="56" height="42"></td><td><b>${esc(it.name)}</b><div class="muted">${ev}${it.location ? ' · ' + esc(it.location) : ''}</div>${also}</td><td class="num muted">${esc(fmtSortDate(it.date ?? null))}</td><td>${esc([...(it.persons ?? []), ...(it.bands ?? [])].join(', '))}</td><td>${visBadge(it.visibility)}</td></tr>`;
    }
  }
}

function bind(root: HTMLElement, type: OverviewType, res: OverviewResult, dims: OverviewDim[]): void {
  const q = $('input[name="q"]', root) as HTMLInputElement;
  let t: number | undefined;
  q.addEventListener('input', () => {
    window.clearTimeout(t);
    t = window.setTimeout(() => setParams((p) => (q.value ? p.set('q', q.value) : p.delete('q'))), 300);
  });
  if (document.activeElement === document.body && params().get('q')) { q.focus(); q.setSelectionRange(q.value.length, q.value.length); }

  for (const name of ['g', 's1', 's2']) {
    ($(`select[name="${name}"]`, root) as HTMLSelectElement).addEventListener('change', (e) => {
      const v = (e.target as HTMLSelectElement).value;
      setParams((p) => {
        if (!v) p.delete(name);
        else p.set(name, name === 'g' ? v : `${v}:${(p.get(name) ?? '').split(':')[1] || 'asc'}`);
        if (name === 'g') p.delete('collapsed');
      });
    });
  }
  ($('#fi-views', root) as HTMLSelectElement).addEventListener('change', (e) => {
    const v = meta?.views.find((x) => x.uid === (e.target as HTMLSelectElement).value);
    if (v) navigate('oversigter?' + v.query);
  });

  root.onclick = async (e) => {
    const el = e.target as HTMLElement;
    const tab = el.closest('[data-type]')?.getAttribute('data-type');
    if (tab) { navigate('oversigter?type=' + tab); return; }
    const dir = el.closest('[data-dir]')?.getAttribute('data-dir');
    if (dir) {
      setParams((p) => { const [k, d] = (p.get(dir) ?? '').split(':'); if (k) p.set(dir, `${k}:${d === 'desc' ? 'asc' : 'desc'}`); });
      return;
    }
    const unf = el.closest('[data-unfilter]')?.getAttribute('data-unfilter');
    if (unf) { setParams((p) => p.delete(`f[${unf}]`)); return; }
    const col = el.closest('[data-collapse]')?.getAttribute('data-collapse');
    if (col !== null && col !== undefined) {
      setParams((p) => {
        const set = new Set((p.get('collapsed') ?? '').split(',').filter(Boolean));
        if (set.has(col)) set.delete(col); else set.add(col);
        if (set.size) p.set('collapsed', [...set].join(',')); else p.delete('collapsed');
      });
      return;
    }
    const page = el.closest('[data-page]')?.getAttribute('data-page');
    if (page) {
      const p = params();
      p.set('page', page);
      history.replaceState(null, '', config.base.replace(/\/$/, '') + '/oversigter?' + p.toString());
      await renderLists(root);
      root.querySelector('.tbl-wrap')?.scrollIntoView({ block: 'start' });
      return;
    }
    const a = el.closest('[data-a]')?.getAttribute('data-a');
    if (a === 'clear') setParams((p) => [...p.keys()].filter((k) => k.startsWith('f[')).forEach((k) => p.delete(k)));
    else if (a === 'filter') void addFilter(type, dims);
    else if (a === 'save-view') void saveView(type);
    else if (a === 'delete-view') void deleteView(type);
    else if (a === 'select-all') { selectAll = true; void renderLists(root); }
    else if (a === 'unselect') { selectAll = false; selected.clear(); void renderLists(root); }
    else if (a === 'bulk') void bulkDialog(type, res.total, root);
  };
  root.onchange = (e) => {
    const el = e.target as HTMLInputElement;
    if (el.dataset.a === 'page-all') {
      selectAll = false;
      for (const it of res.items) { if (el.checked) selected.add(it.uid); else selected.delete(it.uid); }
      void renderLists(root);
    } else if (el.dataset.uid) {
      if (selectAll) { selectAll = false; res.items.forEach((it) => selected.add(it.uid)); }
      if (el.checked) selected.add(el.dataset.uid); else selected.delete(el.dataset.uid);
      el.closest('tr')?.classList.toggle('sel', el.checked);
      updateBulkBar(root, res.total);
    }
  };
}

function updateBulkBar(root: HTMLElement, total: number): void {
  const bar = $('.bulkbar', root);
  if (!bar) return;
  const n = selected.size;
  bar.innerHTML = `${n ? `<b>${fmtNum(n)}</b> valgt ${total > n ? `<button type="button" class="btn sm" data-a="select-all">Vælg alle ${fmtNum(total)}</button>` : ''}<button type="button" class="btn sm" data-a="unselect">Fravælg</button>` : '<span class="muted">Vælg rækker for at masseredigere</span>'}
    <button type="button" class="btn primary sm" data-a="bulk" ${n ? '' : 'disabled'}>Masseredigér</button>`;
}

// ---- Filtre

async function addFilter(type: OverviewType, dims: OverviewDim[]): Promise<void> {
  const current = filtersOf(params());
  await formDialog('Tilføj filter', `<label class="field"><span>Felt</span><select class="input" name="dim">${dims.map((d) => `<option value="${esc(d.key)}" data-kind="${esc(d.kind)}">${esc(d.label)}</option>`).join('')}</select></label><div class="filter-vals"></div>`, 'Brug filter', async (form) => {
    const d = dims.find((x) => x.key === val(form, 'dim'));
    if (!d) throw new Error('Vælg et felt.');
    let value = '';
    if ($('input[name="from"]', form)) {
      const from = val(form, 'from');
      const to = val(form, 'to');
      if (!from && !to) throw new Error('Skriv en fra- eller til-værdi.');
      value = `${from}..${to}`;
    } else {
      value = $$('input[name="v"]:checked', form).map((c) => (c as HTMLInputElement).value).join(',');
      if (!value) throw new Error('Vælg mindst én værdi.');
    }
    setParams((p) => p.set(`f[${d.key}]`, value));
  }, {
    wide: true,
    onOpen: (form) => {
      const sel = $('select[name="dim"]', form) as HTMLSelectElement;
      const box = $('.filter-vals', form) as HTMLElement;
      const load = async () => {
        const d = dims.find((x) => x.key === sel.value);
        if (!d) return;
        const cur = current[d.key] ?? '';
        if (RANGE_KINDS.includes(d.kind)) {
          const [a = '', b = ''] = cur.includes('..') ? cur.split('..') : [];
          const ph = d.kind === 'date' ? ['2020-01-01', '2024-12-31'] : d.kind === 'year' ? ['2015', '2024'] : d.kind === 'month' ? ['6', '8'] : ['0', '10'];
          box.innerHTML = `<p class="muted">Udfyld den ene eller begge. ${d.kind === 'date' ? 'Datoer skrives som år-måned-dag; år alene virker også.' : ''}</p><div class="grid-2"><label class="field"><span>Fra</span><input class="input" name="from" value="${esc(a)}" placeholder="${ph[0]}"></label><label class="field"><span>Til</span><input class="input" name="to" value="${esc(b)}" placeholder="${ph[1]}"></label></div>`;
          return;
        }
        box.innerHTML = '<p class="muted">Henter værdier …</p>';
        const vals = await api<FilterValue[]>('/overviews/values', { query: { type, dim: d.key } });
        const chosen = new Set(cur.split(','));
        vals.forEach((v) => filterLabels.set(v.key, v.label));
        box.innerHTML = `<input class="input" type="search" placeholder="Find værdi" aria-label="Find værdi" data-find><div class="checks filter-list">${vals.map((v) => `<label><input type="checkbox" name="v" value="${esc(v.key)}" ${chosen.has(v.key) ? 'checked' : ''}> ${esc(v.label)} <span class="muted">${fmtNum(v.count)}</span></label>`).join('')}
          <label><input type="checkbox" name="v" value="__ingen__" ${chosen.has('__ingen__') ? 'checked' : ''}> <i>Uden ${esc(d.label.toLowerCase())}</i></label></div>`;
        ($('[data-find]', box) as HTMLInputElement).addEventListener('input', (e) => {
          const s = (e.target as HTMLInputElement).value.toLowerCase();
          $$('.filter-list label', box).forEach((l) => { l.hidden = !!s && !l.textContent?.toLowerCase().includes(s); });
        });
      };
      sel.addEventListener('change', () => void load());
      void load();
    },
  });
}

// ---- Gemte visninger

async function saveView(type: OverviewType): Promise<void> {
  const query = apiQuery(params(), ['type', 'q', 'g', 's1', 's2']) || 'type=' + type;
  await formDialog('Gem visning', `<label class="field"><span>Navn</span><input class="input" name="name" maxlength="190" required placeholder="Fx Koncerter 2024 efter sted"></label><p class="muted">Gemmer type, søgning, filtre, gruppering og sortering. Et eksisterende navn overskrives.</p>`, 'Gem', async (form) => {
    const r = await api<{ uid: string; replaced: boolean }>('/views', { method: 'POST', body: { name: val(form, 'name'), type, query } });
    meta = null;
    toast(r.replaced ? 'Visningen er opdateret' : 'Visningen er gemt');
  });
  void renderLists(document.getElementById('view') as HTMLElement);
}

async function deleteView(type: OverviewType): Promise<void> {
  const q = apiQuery(params(), ['type', 'q', 'g', 's1', 's2']);
  const v = meta?.views.find((x) => x.type === type && x.query === q);
  if (!v || !(await confirmDialog('Slet visning', `Slet den gemte visning "${v.name}"? Selve dataene røres ikke.`, 'Slet', true))) return;
  await api(`/views/${v.uid}`, { method: 'DELETE' });
  meta = null;
  toast('Visningen er slettet');
  void renderLists(document.getElementById('view') as HTMLElement);
}

// ---- Masseredigering

function bulkForm(type: OverviewType): string {
  const flat = store.categories.flatMap((c) => [{ uid: c.uid, name: c.name }, ...(c.children ?? []).map((s) => ({ uid: s.uid, name: `${c.name} / ${s.name}` }))]);
  const catSel = (name: string, label: string) => `<label class="field"><span>${label}</span><select class="input" name="${name}"><option value="">—</option>${flat.map((c) => `<option value="${esc(c.uid)}">${esc(c.name)}</option>`).join('')}</select></label>`;
  const hasCats = ['persons', 'bands', 'organizations'].includes(type);
  const hasLimit = ['persons', 'bands', 'events'].includes(type);
  return `<p class="muted" style="margin-top:0">Kun de felter, du udfylder, ændres. Du ser konsekvenserne, før noget gemmes.</p>
    <label class="field"><span>Synlighed</span><select class="input" name="visibility"><option value="">Uændret</option><option value="ikke_offentlig">Ikke-offentlig</option><option value="godkendte">Kun godkendte</option><option value="offentlig">Offentlig</option></select></label>
    ${hasCats ? `<div class="grid-2">${catSel('cat_add', 'Tilføj kategori')}${catSel('cat_remove', 'Fjern kategori')}</div>` : ''}
    <div class="grid-2"><label class="field"><span>Tilføj tags</span><input class="input" name="tags_add" placeholder="Kommasepareret"></label><label class="field"><span>Fjern tags</span><input class="input" name="tags_remove" placeholder="Kommasepareret"></label></div>
    ${type === 'persons' ? `<label class="field"><span>Fotograferingsstatus</span><select class="input" name="status_override"><option value="__uaendret__">Uændret</option><option value="">Beregn automatisk</option>${Object.entries(STATUS_LABEL).map(([k, l]) => `<option value="${k}">${esc(l)} (manuel)</option>`).join('')}</select></label>` : ''}
    ${hasCats ? `<label class="field"><span>Visning udefra</span><select class="input" name="basic_only"><option value="">Uændret</option><option value="1">Kun grundoplysninger</option><option value="0">Alle oplysninger</option></select></label>` : ''}
    ${hasLimit ? `<div class="grid-2"><label class="field"><span>Billedgrænse</span><select class="input" name="image_limit_mode"><option value="">Uændret</option><option value="arv">Arv</option><option value="tal">Fast antal</option><option value="ubegraenset">Ubegrænset</option></select></label><label class="field"><span>Antal</span><input class="input" type="number" min="0" max="999" name="image_limit"></label></div>` : ''}
    <div class="bulk-preview" aria-live="polite"></div>`;
}

function readOps(form: HTMLElement): Record<string, unknown> {
  const split = (s: string) => s.split(',').map((x) => x.trim()).filter(Boolean);
  const ops: Record<string, unknown> = {};
  const v = (n: string) => (form.querySelector(`[name="${n}"]`) as HTMLInputElement | null)?.value ?? '';
  if (v('visibility')) ops.visibility = v('visibility');
  if (v('cat_add')) ops.categories_add = [v('cat_add')];
  if (v('cat_remove')) ops.categories_remove = [v('cat_remove')];
  if (v('tags_add')) ops.tags_add = split(v('tags_add'));
  if (v('tags_remove')) ops.tags_remove = split(v('tags_remove'));
  if (form.querySelector('[name="status_override"]') && v('status_override') !== '__uaendret__') ops.status_override = v('status_override');
  if (v('basic_only')) ops.basic_only = v('basic_only') === '1';
  if (v('image_limit_mode')) { ops.image_limit_mode = v('image_limit_mode'); ops.image_limit = v('image_limit') || null; }
  return ops;
}

function effectsHtml(r: BulkResult, type: OverviewType): string {
  const [one, many] = NOUN[type];
  return `<div class="bulk-result"><p><b>${fmtNum(r.changed)}</b> af ${fmtNum(r.selected)} ${r.selected === 1 ? one : many} ændres${r.unchanged ? `; ${fmtNum(r.unchanged)} har det allerede sådan` : ''}.</p>
    <ul class="ops">${r.operations.map((o) => `<li>${esc(o)}</li>`).join('')}</ul>
    ${r.effects.length ? `<h4>Konsekvenser</h4><ul class="effects">${r.effects.map((e) => `<li class="${e.kind}"><b>${esc(e.text)}</b>${e.names.length ? `<div class="muted">${esc(e.names.join(', '))}${e.count > e.names.length ? ` og ${fmtNum(e.count - e.names.length)} til` : ''}</div>` : ''}</li>`).join('')}</ul>` : '<p class="muted">Ingen følger for, hvad der kan ses udefra.</p>'}</div>`;
}

async function bulkDialog(type: OverviewType, total: number, root: HTMLElement): Promise<void> {
  const payloadBase = selectAll ? { type, query: { q: params().get('q') ?? '', f: filtersOf(params()) } } : { type, uids: [...selected] };
  const count = selectAll ? total : selected.size;
  let previewed: string | null = null;
  const ok = await formDialog(`Masseredigér ${fmtNum(count)} ${count === 1 ? NOUN[type][0] : NOUN[type][1]}`, bulkForm(type), 'Se konsekvenser', async (form) => {
    const ops = readOps(form);
    const sig = JSON.stringify(ops);
    const btn = $('button[type="submit"]', form) as HTMLButtonElement;
    if (previewed === sig + '#none') return;
    if (previewed !== sig) {
      const r = await api<BulkResult>('/bulk/preview', { method: 'POST', body: { ...payloadBase, ops } });
      ($('.bulk-preview', form) as HTMLElement).innerHTML = effectsHtml(r, type);
      previewed = sig;
      btn.textContent = r.changed ? `Gennemfør for ${fmtNum(r.changed)}` : 'Luk';
      if (!r.changed) previewed = sig + '#none';
      throw new Error(''); // hold dialogen åben, så konsekvenserne kan læses
    }
    const r = await api<BulkResult>('/bulk', { method: 'POST', body: { ...payloadBase, ops } });
    toast(`${fmtNum(r.changed)} ${r.changed === 1 ? NOUN[type][0] : NOUN[type][1]} ændret`);
  }, {
    wide: true,
    onOpen: (form) => {
      form.addEventListener('input', () => {
        if (previewed === null) return;
        previewed = null;
        ($('.bulk-preview', form) as HTMLElement).innerHTML = '';
        ($('button[type="submit"]', form) as HTMLButtonElement).textContent = 'Se konsekvenser';
      });
    },
  });
  if (ok) { selected.clear(); selectAll = false; meta = null; await renderLists(root); }
}
