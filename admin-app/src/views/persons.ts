// Personregistret: liste (søgning, filtre, A–Å, sortering), detaljer, redigering, hurtig oprettelse og liste med navne.
import { api, ApiError, config, type CategoryNode, type Duplicate, type Person, type PersonList, type PersonListItem, type StatusValue, type Visibility } from '../api.js';
import { $, $$, COMMON_COUNTRIES, countryName, debounce, esc, fmtNum, fmtSortDate, initials, LETTERS } from '../util.js';
import { confirmDialog, legend, statusDot, STATUS_LABEL, toast, VIS_LABEL, visBadge } from '../ui.js';
import { loadCategories, navigate, store } from '../main.js';
import { bindSeg, editMembership, endMembership, fmtPeriod, formDialog, membershipFields, PART_OPTIONS, pickEntity, readMembership, seg as segCtl, segValue as segVal, visCell, visSelect } from '../rel.js';
import { outsideLine } from './bands.js';
import { avatar, bindProfileImages, profileImages } from './images.js';
import { bindLinks, linksSection } from './links.js';
import type { Membership } from '../api.js';
import { shareSlot } from '../share.js';

interface Filters {
  q: string;
  category: string;
  status: string;
  visibility: string;
  letter: string;
  sort: string;
  order: string;
  papirkurv: boolean;
  uden_kategori: boolean;
}

const EMPTY: Filters = { q: '', category: '', status: '', visibility: '', letter: '', sort: '', order: '', papirkurv: false, uden_kategori: false };

const state = {
  f: { ...EMPTY } as Filters,
  loadedKey: '',
  items: [] as PersonListItem[],
  total: 0,
  page: 1,
  letters: {} as Record<string, number>,
  selected: null as string | null,
  person: null as Person | null,
  mode: 'view' as 'view' | 'edit',
  dirty: false,
  panel: '' as '' | 'quick' | 'bulk',
};

export function personsKey(): string {
  return '';
}

function filtersFromUrl(): Filters {
  const p = new URLSearchParams(location.search);
  return {
    q: p.get('q') ?? '',
    category: p.get('kategori') ?? '',
    status: p.get('status') ?? '',
    visibility: p.get('synlighed') ?? '',
    letter: p.get('bogstav') ?? '',
    sort: p.get('sort') ?? '',
    order: p.get('order') ?? '',
    papirkurv: p.get('papirkurv') === '1',
    uden_kategori: p.get('uden_kategori') === '1',
  };
}

function queryString(f: Filters): string {
  const p = new URLSearchParams();
  if (f.q) p.set('q', f.q);
  if (f.category) p.set('kategori', f.category);
  if (f.status) p.set('status', f.status);
  if (f.visibility) p.set('synlighed', f.visibility);
  if (f.letter) p.set('bogstav', f.letter);
  if (f.sort) p.set('sort', f.sort);
  if (f.order) p.set('order', f.order);
  if (f.papirkurv) p.set('papirkurv', '1');
  if (f.uden_kategori) p.set('uden_kategori', '1');
  const s = p.toString();
  return s ? '?' + s : '';
}

function pathFor(uid: string | null, edit = false): string {
  return 'personer' + (uid ? '/' + uid + (edit ? '/rediger' : '') : '') + queryString(state.f);
}

/** Opdaterer adressen uden at genindlæse (søgning og filtre huskes i URL'en). */
function syncUrl(replace = true): void {
  const url = config.base + pathFor(state.selected, state.mode === 'edit');
  if (replace) history.replaceState(null, '', url);
  else history.pushState(null, '', url);
}

// ---------------------------------------------------------------- Montering

export async function renderPersons(target: HTMLElement, rest: string[], _sameSection: boolean): Promise<void> {
  const params = new URLSearchParams(location.search);
  state.f = filtersFromUrl();
  if (!document.getElementById('p-list')) {
    mount(target);
    bindGlobalKeys();
    // Ny DOM: hent liste og detaljer igen, og luk eventuelle paneler.
    state.loadedKey = '';
    state.person = null;
    state.panel = '';
  }
  syncControls();

  const listKey = JSON.stringify(state.f);
  if (listKey !== state.loadedKey) {
    await loadList(true);
  }

  const uid = rest[0] && /^[0-9A-HJKMNP-TV-Z]{26}$/.test(rest[0]) ? rest[0] : null;
  const mode = rest[1] === 'rediger' ? 'edit' : 'view';
  if (uid !== state.selected || mode !== state.mode || !state.person) {
    state.selected = uid;
    state.mode = mode;
    await loadDetail();
  }
  markSelected();
  document.getElementById('app')?.classList.toggle('show-detail', !!uid);

  if (params.get('ny') === '1' && state.panel !== 'quick') {
    openPanel('quick');
    params.delete('ny');
  }
}

function mount(target: HTMLElement): void {
  target.innerHTML = `
  <section class="col list-col" aria-label="Personliste">
    <div class="colhead">
      <h1>Personer <span class="count" id="p-count"></span>
        <span style="margin-left:auto;display:flex;gap:6px">
          <button class="btn sm" type="button" id="p-bulk-btn">Indsæt liste</button>
          <button class="btn sm primary" type="button" id="p-new" title="Ny person (N)">+ Ny</button>
        </span></h1>
      <label class="search" style="margin-top:10px"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/></svg>
        <input id="p-q" type="search" placeholder="Navn, kunstnernavn, kategori …" aria-label="Søg personer" autocomplete="off"><kbd>/</kbd></label>
      <div class="filters">
        <select id="p-cat" aria-label="Kategori"></select>
        <select id="p-status" aria-label="Fotograferingsstatus"><option value="">Alle statusser</option>${(Object.keys(STATUS_LABEL) as StatusValue[]).map((s) => `<option value="${s}">${esc(STATUS_LABEL[s])}</option>`).join('')}</select>
        <select id="p-vis" aria-label="Synlighed"><option value="">Al synlighed</option>${(Object.keys(VIS_LABEL) as Visibility[]).map((v) => `<option value="${v}">${esc(VIS_LABEL[v])}</option>`).join('')}</select>
        <select id="p-sort" aria-label="Sortering"><option value="">Sortér: navn</option>${Object.entries(store.meta?.sorts ?? {}).filter(([k]) => k !== 'navn').map(([k, v]) => `<option value="${esc(k)}">Sortér: ${esc(v.toLowerCase())}</option>`).join('')}</select>
        <button class="btn sm ghost" type="button" id="p-order" title="Vend rækkefølgen">↑↓</button>
        <select id="p-more-f" aria-label="Flere filtre"><option value="">Flere filtre</option><option value="uden_kategori">Uden kategori</option><option value="papirkurv">Papirkurven</option></select>
      </div>
      <nav class="alpha" id="p-alpha" aria-label="Alfabetisk navigation"></nav>
    </div>
    <div id="p-panel"></div>
    <ul class="list" id="p-list" role="listbox" aria-label="Personer" tabindex="-1"></ul>
    <div class="more" id="p-more"></div>
    <div class="list-foot">${legend()}</div>
  </section>
  <main class="col main detail" id="p-detail" aria-label="Detaljer"></main>`;

  const q = $('#p-q') as HTMLInputElement;
  q.addEventListener('input', debounce(() => { state.f.q = q.value.trim(); state.f.letter = ''; void applyFilters(); }, 180));
  q.addEventListener('keydown', (e) => {
    if (e.key === 'ArrowDown') { e.preventDefault(); moveSelection(1); }
    if (e.key === 'Escape' && q.value) { q.value = ''; state.f.q = ''; void applyFilters(); }
  });
  ($('#p-cat') as HTMLSelectElement).addEventListener('change', (e) => { state.f.category = (e.target as HTMLSelectElement).value; void applyFilters(); });
  ($('#p-status') as HTMLSelectElement).addEventListener('change', (e) => { state.f.status = (e.target as HTMLSelectElement).value; void applyFilters(); });
  ($('#p-vis') as HTMLSelectElement).addEventListener('change', (e) => { state.f.visibility = (e.target as HTMLSelectElement).value; void applyFilters(); });
  ($('#p-sort') as HTMLSelectElement).addEventListener('change', (e) => { state.f.sort = (e.target as HTMLSelectElement).value; state.f.order = ''; void applyFilters(); });
  ($('#p-order') as HTMLButtonElement).addEventListener('click', () => { state.f.order = state.f.order === 'desc' ? 'asc' : 'desc'; void applyFilters(); });
  ($('#p-more-f') as HTMLSelectElement).addEventListener('change', (e) => {
    const v = (e.target as HTMLSelectElement).value;
    state.f.uden_kategori = v === 'uden_kategori';
    state.f.papirkurv = v === 'papirkurv';
    void applyFilters();
  });
  $('#p-alpha')?.addEventListener('click', (e) => {
    const b = (e.target as HTMLElement).closest('button[data-l]');
    if (!b) return;
    const l = b.getAttribute('data-l') ?? '';
    state.f.letter = state.f.letter === l ? '' : l;
    void applyFilters();
  });
  $('#p-list')?.addEventListener('click', (e) => {
    const li = (e.target as HTMLElement).closest('li[data-uid]');
    if (li) void select(li.getAttribute('data-uid'));
  });
  $('#p-list')?.addEventListener('keydown', (e) => {
    if (e.key === 'ArrowDown') { e.preventDefault(); moveSelection(1); }
    if (e.key === 'ArrowUp') { e.preventDefault(); moveSelection(-1); }
  });
  $('#p-more')?.addEventListener('click', (e) => { if ((e.target as HTMLElement).closest('button')) void loadList(false); });
  $('#p-new')?.addEventListener('click', () => openPanel(state.panel === 'quick' ? '' : 'quick'));
  $('#p-bulk-btn')?.addEventListener('click', () => openPanel(state.panel === 'bulk' ? '' : 'bulk'));
}

function categoryOptions(tree: CategoryNode[], selected: string, allLabel: string): string {
  const opt = (c: CategoryNode, indent: string) => `<option value="${esc(c.uid)}" ${c.uid === selected ? 'selected' : ''}>${indent}${esc(c.name)}${c.is_active ? '' : ' (deaktiveret)'}</option>`;
  return `<option value="">${esc(allLabel)}</option>` + tree.map((t) => opt(t, '') + (t.children ?? []).map((c) => opt(c, '   ')).join('')).join('');
}

function syncControls(): void {
  const q = $('#p-q') as HTMLInputElement;
  if (document.activeElement !== q) q.value = state.f.q;
  ($('#p-cat') as HTMLSelectElement).innerHTML = categoryOptions(store.categories, state.f.category, 'Alle kategorier');
  ($('#p-status') as HTMLSelectElement).value = state.f.status;
  ($('#p-vis') as HTMLSelectElement).value = state.f.visibility;
  ($('#p-sort') as HTMLSelectElement).value = state.f.sort;
  ($('#p-more-f') as HTMLSelectElement).value = state.f.papirkurv ? 'papirkurv' : state.f.uden_kategori ? 'uden_kategori' : '';
  for (const id of ['p-cat', 'p-status', 'p-vis', 'p-sort', 'p-more-f']) {
    const el = document.getElementById(id) as HTMLSelectElement;
    el.classList.toggle('on', el.value !== '');
  }
  const ord = $('#p-order') as HTMLButtonElement;
  ord.textContent = state.f.order === 'desc' ? '↓ Faldende' : '↑ Stigende';
}

async function applyFilters(): Promise<void> {
  syncControls();
  syncUrl();
  await loadList(true);
  markSelected();
}

// ---------------------------------------------------------------- Liste

async function loadList(reset: boolean): Promise<void> {
  const page = reset ? 1 : state.page + 1;
  const key = JSON.stringify(state.f);
  const res = await api<PersonList>('/persons', {
    query: {
      q: state.f.q, category: state.f.category, status: state.f.status, visibility: state.f.visibility, letter: state.f.letter,
      sort: state.f.sort, order: state.f.order, trash: state.f.papirkurv ? 1 : '', uncategorized: state.f.uden_kategori ? 1 : '', page, per_page: 60,
    },
  });
  if (key !== JSON.stringify(state.f)) return; // en nyere søgning er på vej
  state.loadedKey = key;
  state.items = reset ? res.items : state.items.concat(res.items);
  state.total = res.total;
  state.page = res.page;
  state.letters = res.letters ?? {};
  renderList();
}

function renderList(): void {
  const count = $('#p-count') as HTMLElement;
  count.textContent = fmtNum(state.total) + (state.f.papirkurv ? ' i papirkurven' : '');
  const alpha = $('#p-alpha') as HTMLElement;
  alpha.innerHTML = LETTERS.map((l) => {
    const n = state.letters[l] ?? 0;
    return `<button type="button" data-l="${l}" class="${state.f.letter === l ? 'on' : ''}" ${n === 0 && state.f.letter !== l ? 'disabled' : ''} title="${n} personer" aria-pressed="${state.f.letter === l}">${l === '#' ? '0–9' : l}</button>`;
  }).join('');

  const list = $('#p-list') as HTMLElement;
  if (state.items.length === 0) {
    const hasFilter = JSON.stringify(state.f) !== JSON.stringify(EMPTY);
    list.innerHTML = `<li class="empty-state">${hasFilter
      ? '<b>Ingen personer matcher</b>Prøv en anden søgning, eller fjern et filter.'
      : state.f.papirkurv ? '<b>Papirkurven er tom</b>' : '<b>Ingen personer endnu</b>Opret den første med “+ Ny” eller tasten N.'}</li>`;
  } else {
    let lastLetter = '';
    const grouped = !state.f.q && (state.f.sort === '' || state.f.sort === 'navn');
    list.innerHTML = state.items.map((p) => {
      const head = grouped && p.letter !== lastLetter ? `<li class="group-h" role="presentation">${esc(p.letter === '#' ? '0–9' : p.letter)}</li>` : '';
      lastLetter = p.letter;
      const sub = p.match
        ? `<span class="match">${esc(p.match)}</span>`
        : esc([p.profession, p.categories.map((c) => c.name).slice(0, 2).join(', ')].filter(Boolean).join(' · ') || ' ');
      const meta = p.last_photo_date ? `${esc(p.last_photo_date.slice(0, 4))}<br>${p.event_count} beg.` : `<span class="muted">${p.status_manual ? 'manuel' : ''}</span>`;
      return `${head}<li class="row" role="option" tabindex="-1" data-uid="${esc(p.uid)}" aria-selected="false">
        ${p.primary_image ? `<div class="av photo ithumb" aria-hidden="true"><img src="${esc(p.primary_image)}" alt="" loading="lazy"></div>` : `<div class="av ini" aria-hidden="true">${esc(initials(p.display_name))}</div>`}
        <div style="min-width:0"><div class="nm">${statusDot(p.status)}<span class="t">${esc(p.display_name)}</span></div><div class="sub">${sub}</div></div>
        <div class="meta">${meta}</div></li>`;
    }).join('');
  }
  const more = $('#p-more') as HTMLElement;
  more.innerHTML = state.items.length < state.total ? `<button class="btn sm" type="button">Vis flere (${fmtNum(state.total - state.items.length)} tilbage)</button>` : '';
}

function markSelected(): void {
  for (const li of $$('#p-list li[data-uid]')) {
    const on = li.getAttribute('data-uid') === state.selected;
    li.classList.toggle('sel', on);
    li.setAttribute('aria-selected', String(on));
  }
}

function moveSelection(delta: number): void {
  const rows = $$('#p-list li[data-uid]');
  if (rows.length === 0) return;
  const idx = rows.findIndex((r) => r.getAttribute('data-uid') === state.selected);
  const next = rows[Math.max(0, Math.min(rows.length - 1, idx === -1 ? 0 : idx + delta))];
  next.focus();
  next.scrollIntoView({ block: 'nearest' });
  void select(next.getAttribute('data-uid'));
}

async function select(uid: string | null, edit = false): Promise<void> {
  if (state.dirty && !(await confirmDialog('Kassér ændringer?', 'Du har ændringer, der ikke er gemt.', 'Kassér ændringer', true))) return;
  state.dirty = false;
  navigate(pathFor(uid, edit));
}

// ---------------------------------------------------------------- Detaljer

async function loadDetail(): Promise<void> {
  const box = $('#p-detail') as HTMLElement;
  if (!state.selected) {
    state.person = null;
    box.innerHTML = `<div class="detail-empty"><div><b>Vælg en person</b>Søg med <kbd>/</kbd>, gå i listen med piletasterne, eller opret en ny med <kbd>N</kbd>.</div></div>`;
    return;
  }
  // Fjern den forrige persons knapper med det samme, så man ikke kan komme til at handle på den forkerte person.
  box.innerHTML = `<div class="detail-empty" aria-busy="true"><div class="muted">Henter …</div></div>`;
  try {
    state.person = await api<Person>('/persons/' + state.selected);
  } catch (e) {
    state.person = null;
    box.innerHTML = `<div class="detail-empty"><div><b>Personen kunne ikke vises</b>${esc((e as Error).message)}</div></div>`;
    return;
  }
  if (state.mode === 'edit') renderEdit(state.person);
  else renderView(state.person);
}

function renderView(p: Person): void {
  const box = $('#p-detail') as HTMLElement;
  const cats = p.categories.map((c) => esc(c.name)).join(', ');
  const aka = [p.artist_name && p.artist_name !== p.display_name ? `Kunstnernavn: ${esc(p.artist_name)}` : '', ...p.aliases.map((a) => `${esc(store.meta?.alias_types[a.type] ?? 'Alias')}: ${esc(a.alias)}`)].filter(Boolean).join(' · ');
  const birth = p.birth.year ? [p.birth.day ? `${p.birth.day}.` : '', p.birth.month ? new Date(2000, p.birth.month - 1, 1).toLocaleString('da-DK', { month: 'long' }) : '', p.birth.year].filter(Boolean).join(' ') : '';
  const manual = p.status.override !== null;
  const statusNote = manual && p.status.computed !== p.status.override
    ? `<div class="note" style="margin-top:10px">Status er sat manuelt. Ud fra registreringerne ville den være: <b>${esc(STATUS_LABEL[p.status.computed])}</b>. <button type="button" class="btn sm" id="d-clear-override">Brug beregnet status</button></div>` : '';

  box.innerHTML = `
    ${p.deleted ? `<div class="note warn trash-banner">Personen ligger i papirkurven. <button class="btn sm" type="button" id="d-restore">Gendan</button></div>` : ''}
    <header class="detail-head">
      ${avatar(p.images, initials(p.display_name))}
      <div>
        <button class="btn sm ghost mobile-back" type="button" id="d-back">‹ Til listen</button>
        <div class="muted" style="font-size:12.5px">${cats || 'Ingen kategori'}</div>
        <h1>${esc(p.display_name)}</h1>
        ${aka ? `<div class="aka">${aka}</div>` : ''}
        <div class="facts">
          <span>${statusDot(p.status.value)} ${esc(STATUS_LABEL[p.status.value])}${manual ? ' <span class="badge manual">manuel</span>' : ''}</span>
          ${visBadge(p.visibility)}${p.basic_only ? '<span class="badge">kun basisoplysninger</span>' : ''}${p.deleted ? '' : shareSlot('person', p.uid, p.visibility)}
        </div>
      </div>
      <div style="display:flex;gap:6px">${p.deleted ? '' : `<a class="btn sm ghost" href="/person/${encodeURIComponent(p.slug)}/" target="_blank" rel="noopener">Se i preview</a><button class="btn sm" type="button" id="d-edit" title="Redigér (E)">Redigér</button><button class="btn sm ghost" type="button" id="d-trash">Læg i papirkurv</button>`}</div>
    </header>
    <nav class="tabs"><a class="on" aria-current="page">Overblik</a></nav>
    <div class="stats-strip">
      <div><b>${esc(fmtSortDate(p.counts.first_photo))}</b><span>Første fotografering</span></div>
      <div><b>${esc(fmtSortDate(p.counts.last_photo))}</b><span>Seneste</span></div>
      <div><b>${p.counts.events}</b><span>Begivenheder</span></div>
      <div><b>${p.counts.images}</b><span>Billeder</span></div>
    </div>
    ${outsideLine(p.perspectives.gk, p.perspectives.pub, p.counts.events)}
    <div class="section">${statusNote}
      <dl class="dl" style="margin-top:12px">
        ${row('Fulde navn', [p.first_name, p.middle_name, p.last_name].filter(Boolean).join(' '))}
        ${row('Profession', p.profession)}
        ${row('Nationalitet', p.nationalities.map(countryName).join(', '))}
        ${row('Født', birth)}${row('Død', p.death_year ? String(p.death_year) : '')}
        ${row('Tags', p.tags.join(', '))}
        ${p.external_links.length ? `<dt>Eksterne links</dt><dd>${p.external_links.map((l) => `<div><a href="${esc(l.url)}" target="_blank" rel="noopener noreferrer">${esc(l.label || l.url)} ↗</a> ${visBadge(l.visibility)}</div>`).join('')}</dd>` : ''}
      </dl>
    </div>
    ${relationsHtml(p)}
    ${profileImages(p.images, p.deleted)}
    ${linksSection(p.archive_links, p.deleted)}
    ${p.description_public ? `<div class="section"><div class="section-h"><h2>Beskrivelse</h2>${p.description_visible ? visBadge(p.visibility) : visBadge('ikke_offentlig')}</div><p class="muted-2" style="margin:0;max-width:64ch;white-space:pre-line">${esc(p.description_public)}</p></div>` : ''}
    ${p.notes_internal ? `<div class="section"><div class="section-h"><h2>Interne noter</h2><span class="muted" style="font-size:12px">Vises aldrig udadtil</span></div><p class="muted-2" style="margin:0;max-width:64ch;white-space:pre-line">${esc(p.notes_internal)}</p></div>` : ''}
    <div class="section muted" style="font-size:12px">Oprettet ${esc(p.created_at.slice(0, 10))} · senest ændret ${esc(p.updated_at.slice(0, 16).replace(' ', ' kl. '))} (UTC)</div>`;

  bindRelations(p);
  bindProfileImages(box, 'person', { uid: p.uid, name: p.display_name }, () => refreshAfterChange(p.uid));
  bindLinks(box, 'person', p.uid, p.display_name, () => refreshAfterChange(p.uid), guarded);
  $('#d-edit')?.addEventListener('click', () => void select(p.uid, true));
  $('#d-back')?.addEventListener('click', () => void select(null));
  $('#d-trash')?.addEventListener('click', async () => {
    if (!(await confirmDialog('Læg i papirkurven?', `${p.display_name} fjernes fra listerne, men kan gendannes fra papirkurven. Begivenheder og links, som andre bruger, påvirkes ikke.`, 'Læg i papirkurv', true))) return;
    await guarded(async () => {
      await api('/persons/' + p.uid, { method: 'DELETE' });
      toast(`${p.display_name} er lagt i papirkurven`);
      await refreshAfterChange(null);
    });
  });
  $('#d-restore')?.addEventListener('click', () => guarded(async () => {
    await api('/persons/' + p.uid + '/restore', { method: 'POST' });
    toast(`${p.display_name} er gendannet`);
    state.f.papirkurv = false;
    await refreshAfterChange(p.uid);
  }));
  $('#d-clear-override')?.addEventListener('click', () => guarded(async () => {
    await api('/persons/' + p.uid, { method: 'PUT', body: { status_override: null } });
    toast('Status beregnes nu ud fra registreringerne');
    await refreshAfterChange(p.uid);
  }));
}

// ---------------------------------------------------------------- Relationer på personprofilen

function relationsHtml(p: Person): string {
  const groups = [...p.bands, ...p.organizations];
  const mRow = (m: Membership) => {
    const g = m.group!;
    const path = m.kind === 'band' ? 'bands' : 'organisationer';
    return `<tr data-mid="${m.id}" data-kind="${m.kind}" class="${m.is_current ? '' : 'former-row'}">
      <td><a href="${esc(config.base + path + '/' + g.uid)}" data-link="${path}/${esc(g.uid)}"><b>${esc(g.name)}</b></a> <span class="tag">${m.kind === 'band' ? 'band' : 'organisation'}</span>${g.deleted ? ' <span class="badge">papirkurv</span>' : ''}</td>
      <td>${esc([m.detail, m.role].filter(Boolean).join(', ') || '—')}</td>
      <td class="num">${esc(fmtPeriod(m.start, m.end, m.is_current))}${m.is_current ? '' : ' <span class="muted">(tidligere)</span>'}</td>
      <td>${visCell(m.visibility, m.visibility)}</td>
      <td class="r" style="white-space:nowrap"><button class="btn sm ghost" type="button" data-m="edit">Ret</button>${m.is_current ? '<button class="btn sm ghost" type="button" data-m="end">Afslut</button>' : ''}<button class="btn sm ghost" type="button" data-m="remove" aria-label="Fjern">✕</button></td></tr>`;
  };
  const partLabel = (v: string | undefined) => (v ? store.meta?.participation[v as keyof NonNullable<typeof store.meta>['participation']] ?? v : '');
  const actions = p.deleted ? '' : '<span style="display:flex;gap:6px">';
  return `<div class="section" id="d-groups">
      <div class="section-h"><h2>Bands og organisationer</h2>${actions ? actions + '<button class="btn sm" type="button" data-rel="band">+ Band</button><button class="btn sm" type="button" data-rel="organization">+ Organisation</button></span>' : ''}</div>
      ${groups.length === 0 ? '<p class="muted" style="margin:4px 0">Ingen medlemskaber.</p>' : `<div class="tbl-wrap"><table class="t"><thead><tr><th>Band / organisation</th><th>Rolle</th><th>Periode</th><th>Synlighed</th><th></th></tr></thead><tbody>${groups.map(mRow).join('')}</tbody></table></div>`}
    </div>
    <div class="section" id="d-events">
      <div class="section-h"><h2>Begivenheder (${p.events.length})</h2>${actions ? actions + '<button class="btn sm" type="button" data-rel="event">+ Begivenhed</button></span>' : ''}</div>
      ${p.events.length === 0 ? '<p class="muted" style="margin:4px 0">Ikke registreret ved nogen begivenhed.</p>' : `<div class="tbl-wrap"><table class="t"><thead><tr><th>Dato</th><th>Begivenhed</th><th>Fotograferet</th><th>Synlighed</th></tr></thead><tbody>
        ${p.events.map((e) => `<tr><td class="num" style="white-space:nowrap">${esc(e.event.date_label ?? '—')}</td>
          <td><a href="${esc(config.base + 'begivenheder/' + e.event.uid)}" data-link="begivenheder/${esc(e.event.uid)}"><b>${esc(e.event.name)}</b></a>${e.photoshoots?.length ? `<div class="muted" style="font-size:12px">${esc(e.photoshoots.join(', '))}</div>` : ''}${e.event.deleted ? ' <span class="badge">papirkurv</span>' : ''}</td>
          <td>${esc(partLabel(e.participation))}${e.via_shoot_only ? ' <span class="muted">(via fotografering)</span>' : ''}</td><td>${visCell(e.visibility, e.effective)}</td></tr>`).join('')}
      </tbody></table></div>`}
    </div>`;
}

function bindRelations(p: Person): void {
  const reload = () => refreshAfterChange(p.uid);
  const groups = [...p.bands, ...p.organizations];
  $('#d-groups')?.addEventListener('click', (e) => {
    const b = (e.target as HTMLElement).closest('button[data-m]') as HTMLButtonElement | null;
    if (!b) return;
    const tr = b.closest('tr[data-mid]') as HTMLElement;
    const m = groups.find((x) => String(x.id) === tr.dataset.mid && x.kind === tr.dataset.kind);
    if (!m) return;
    void guarded(async () => {
      if (b.dataset.m === 'edit' && (await editMembership(m, `${m.group!.name}: ${p.display_name}`))) { toast('Gemt'); await reload(); }
      if (b.dataset.m === 'end' && (await endMembership(m, `${p.display_name} i ${m.group!.name}`))) { toast('Afsluttet – historikken er bevaret'); await reload(); }
      if (b.dataset.m === 'remove') {
        if (!(await confirmDialog('Fjern helt?', 'Brug kun "Fjern" til fejlregistreringer. Brug "Afslut", hvis personen er stoppet, så historikken bevares.', 'Fjern', true))) return;
        await api(`/memberships/${m.kind}/${m.id}`, { method: 'DELETE' });
        toast('Fjernet');
        await reload();
      }
    });
  });
  for (const b of document.querySelectorAll<HTMLButtonElement>('button[data-rel]')) {
    b.addEventListener('click', () => void guarded(async () => {
      const kind = b.dataset.rel as 'band' | 'organization' | 'event';
      if (kind === 'event') {
        const ev = await pickEntity(['event'], `Tilføj ${p.display_name} til en begivenhed`, { exclude: p.events.map((x) => x.event.uid) });
        if (!ev?.uid) return;
        const ok = await formDialog(`${p.display_name} ved ${ev.name}`, `<div class="field"><label>Fotograferet</label>${segCtl('part', PART_OPTIONS, 'individuel')}</div><div class="field"><label>Synlighed for deltagelsen</label>${visSelect('visibility', config.defaultVisibility)}</div>`, 'Tilføj', async (form) => {
          await api(`/events/${ev.uid}/persons`, { method: 'POST', body: { person: p.uid, participation: segVal(form, 'part') || 'individuel', visibility: (form.querySelector('[name="visibility"]') as HTMLSelectElement).value } });
        }, { onOpen: (form) => bindSeg(form) });
        if (ok) { toast('Tilføjet til begivenheden'); await reload(); }
        return;
      }
      const g = await pickEntity([kind], `Tilføj ${p.display_name} til ${kind === 'band' ? 'et band' : 'en organisation'}`, { create: true });
      if (!g) return;
      const ok = await formDialog(`${p.display_name} i ${g.name}${g.uid ? '' : ' (ny)'}`, membershipFields(kind, null), 'Tilføj', async (form) => {
        const groupUid = g.uid ?? (await api<{ uid: string }>(kind === 'band' ? '/bands' : '/organizations', { method: 'POST', body: { name: g.name } })).uid;
        g.uid = groupUid;
        await api(`/memberships/${kind}`, { method: 'POST', body: { person: p.uid, group: groupUid, ...readMembership(form) } });
      }, { wide: true });
      if (ok) { toast('Medlemskabet er tilføjet'); await reload(); }
    }));
  }
}

function row(label: string, value: string | null | undefined): string {
  return value ? `<dt>${esc(label)}</dt><dd>${esc(value)}</dd>` : '';
}

async function refreshAfterChange(uid: string | null): Promise<void> {
  state.loadedKey = '';
  state.person = null;
  await loadCategories();
  navigate(pathFor(uid), true);
}

async function guarded(fn: () => Promise<void>): Promise<void> {
  try {
    await fn();
  } catch (e) {
    toast((e as Error).message, true);
  }
}

// ---------------------------------------------------------------- Redigering

function catPicker(selected: string[]): string {
  const box = (c: CategoryNode) => `<label><input type="checkbox" name="cat" value="${esc(c.uid)}" ${selected.includes(c.uid) ? 'checked' : ''}> ${esc(c.name)}${c.is_active ? '' : ' <span class="muted">(deaktiveret)</span>'}</label>`;
  return `<div class="cat-picker" role="group" aria-label="Kategorier">${store.categories.map((t) => `<div class="grp">${box(t)}<div class="sub">${(t.children ?? []).map(box).join('')}</div></div>`).join('')}</div>`;
}

function aliasRow(a: { alias: string; type: string } = { alias: '', type: 'tidligere_navn' }): string {
  const types = store.meta?.alias_types ?? {};
  return `<div class="rep-row" data-rep="alias"><input class="input" name="alias" value="${esc(a.alias)}" aria-label="Alias"><select class="input" name="alias_type" aria-label="Type">${Object.entries(types).map(([k, v]) => `<option value="${esc(k)}" ${k === a.type ? 'selected' : ''}>${esc(v)}</option>`).join('')}</select><button type="button" class="btn sm ghost" data-remove aria-label="Fjern">Fjern</button></div>`;
}

function linkRow(l: { label: string | null; url: string; visibility: Visibility } = { label: '', url: '', visibility: config.defaultVisibility }): string {
  return `<div class="rep-row links" data-rep="link"><input class="input" name="link_label" value="${esc(l.label ?? '')}" placeholder="Fx Wikipedia" aria-label="Tekst"><input class="input" name="link_url" value="${esc(l.url)}" placeholder="https://" aria-label="Adresse" inputmode="url"><select class="input" name="link_vis" aria-label="Synlighed">${(Object.keys(VIS_LABEL) as Visibility[]).map((v) => `<option value="${v}" ${v === l.visibility ? 'selected' : ''}>${esc(VIS_LABEL[v])}</option>`).join('')}</select><button type="button" class="btn sm ghost" data-remove>Fjern</button></div>`;
}

function seg(name: string, options: [string, string][], value: string): string {
  return `<div class="seg" role="radiogroup" aria-label="${esc(name)}">${options.map(([v, l]) => `<button type="button" role="radio" data-seg="${esc(name)}" data-v="${esc(v)}" class="${v === value ? 'on' : ''}" aria-checked="${v === value}">${esc(l)}</button>`).join('')}</div>`;
}

function renderEdit(p: Person): void {
  const box = $('#p-detail') as HTMLElement;
  const months = ['januar', 'februar', 'marts', 'april', 'maj', 'juni', 'juli', 'august', 'september', 'oktober', 'november', 'december'];
  box.innerHTML = `
    <header class="detail-head" style="grid-template-columns:1fr auto">
      <div><div class="muted" style="font-size:12.5px">Redigerer</div><h1>${esc(p.display_name)}</h1></div>
      <div class="muted" style="font-size:12px;align-self:center"><kbd>Ctrl</kbd>+<kbd>↵</kbd> gemmer · <kbd>Esc</kbd> annullerer</div>
    </header>
    <form class="form" id="edit-form" novalidate>
      <h2>Navn</h2>
      <div class="field"><label for="f-display">Visningsnavn *</label><input class="input" id="f-display" name="display_name" value="${esc(p.display_name)}" required><div class="dup" id="f-dup" aria-live="polite"></div></div>
      <div class="grid-3">
        <div class="field"><label for="f-first">Fornavn</label><input class="input" id="f-first" name="first_name" value="${esc(p.first_name ?? '')}"></div>
        <div class="field"><label for="f-middle">Mellemnavn</label><input class="input" id="f-middle" name="middle_name" value="${esc(p.middle_name ?? '')}"></div>
        <div class="field"><label for="f-last">Efternavn</label><input class="input" id="f-last" name="last_name" value="${esc(p.last_name ?? '')}"></div>
      </div>
      <div class="grid-2">
        <div class="field"><label for="f-artist">Kunstnernavn</label><input class="input" id="f-artist" name="artist_name" value="${esc(p.artist_name ?? '')}"></div>
        <div class="field"><label for="f-prof">Profession</label><input class="input" id="f-prof" name="profession" value="${esc(p.profession ?? '')}" placeholder="Fx sanger og sangskriver"></div>
      </div>
      <div class="field"><label>Tidligere navne og andre stavemåder</label><div id="f-aliases">${p.aliases.map(aliasRow).join('')}</div><button type="button" class="btn sm" data-add="alias">+ Tilføj navn</button></div>

      <h2>Kategorier og tags</h2>
      ${catPicker(p.categories.map((c) => c.uid))}
      <div class="field" style="margin-top:12px"><label for="f-tags">Tags</label><input class="input" id="f-tags" name="tags" value="${esc(p.tags.join(', '))}" placeholder="Adskil med komma"></div>

      <h2>Personlige oplysninger</h2>
      <div class="grid-2">
        <div class="field"><label>Født (år, måned, dag – udfyld det, du kender)</label><div class="grid-date">
          <input class="input" name="birth_year" inputmode="numeric" placeholder="År" value="${esc(p.birth.year ?? '')}" aria-label="Fødselsår">
          <select class="input" name="birth_month" aria-label="Fødselsmåned"><option value="">–</option>${months.map((m, i) => `<option value="${i + 1}" ${p.birth.month === i + 1 ? 'selected' : ''}>${m.slice(0, 3)}</option>`).join('')}</select>
          <input class="input" name="birth_day" inputmode="numeric" placeholder="Dag" value="${esc(p.birth.day ?? '')}" aria-label="Fødselsdag"></div></div>
        <div class="field"><label for="f-death">Dødsår</label><input class="input" id="f-death" name="death_year" inputmode="numeric" value="${esc(p.death_year ?? '')}" style="max-width:120px"></div>
      </div>
      <div class="field"><label for="f-nat">Nationalitet</label><input class="input" id="f-nat" name="nationalities" list="f-countries" value="${esc(p.nationalities.join(', '))}" placeholder="Landekoder, fx DK, SE"><datalist id="f-countries">${COMMON_COUNTRIES.map((c) => `<option value="${c}">${esc(countryName(c))}</option>`).join('')}</datalist><div class="hint" id="f-nat-hint">${esc(p.nationalities.map(countryName).join(', '))}</div></div>

      <h2>Beskrivelse, noter og links</h2>
      <div class="field"><label for="f-desc">Kort offentlig beskrivelse</label><textarea class="input" id="f-desc" name="description_public" rows="3">${esc(p.description_public ?? '')}</textarea>
        <label class="check"><input type="checkbox" name="description_visible" ${p.description_visible ? 'checked' : ''}> Vis beskrivelsen udadtil (efter personens synlighed)</label></div>
      <div class="field"><label for="f-notes">Interne noter</label><textarea class="input" id="f-notes" name="notes_internal" rows="3">${esc(p.notes_internal ?? '')}</textarea><div class="hint">Vises aldrig udadtil.</div></div>
      <div class="field"><label>Eksterne links</label><div id="f-links">${p.external_links.map(linkRow).join('')}</div><button type="button" class="btn sm" data-add="link">+ Tilføj link</button></div>

      <h2>Fotograferingsstatus og synlighed</h2>
      <div class="field"><label>Fotograferingsstatus</label>
        ${seg('status_override', [['', 'Beregn automatisk'], ['individuel', 'Individuelt'], ['gruppe', 'I gruppe'], ['relateret', 'Ikke bekræftet'], ['ukendt_begivenhed', 'Begivenhed ukendt']], p.status.override ?? '')}
        <div class="hint">Automatisk ud fra registreringerne: ${esc(STATUS_LABEL[p.status.computed])}.</div></div>
      <div class="field"><label>Synlighed</label>${seg('visibility', [['ikke_offentlig', 'Ikke-offentlig'], ['godkendte', 'Kun godkendte'], ['offentlig', 'Offentlig']], p.visibility)}
        <div class="hint">Ikke-offentlig ses ikke af nogen udefra. Kun godkendte kræver adgangskode eller invitation.</div></div>
      <label class="check"><input type="checkbox" name="basic_only" ${p.basic_only ? 'checked' : ''}> Vis kun basisoplysninger (navn, kategori, profession og land)</label>
    </form>
    <div class="form-bar"><span class="inline-msg" id="f-err" role="alert"></span><span style="display:flex;gap:8px"><button class="btn" type="button" id="f-cancel">Annullér</button><button class="btn primary" type="button" id="f-save">Gem ændringer</button></span></div>`;

  const form = $('#edit-form') as HTMLFormElement;
  form.addEventListener('input', () => { state.dirty = true; });
  form.addEventListener('click', (e) => {
    const t = e.target as HTMLElement;
    const segBtn = t.closest('button[data-seg]') as HTMLButtonElement | null;
    if (segBtn) {
      for (const b of $$(`button[data-seg="${segBtn.dataset.seg}"]`, form)) { b.classList.toggle('on', b === segBtn); b.setAttribute('aria-checked', String(b === segBtn)); }
      state.dirty = true;
    }
    const add = t.closest('[data-add]')?.getAttribute('data-add');
    if (add === 'alias') { $('#f-aliases', form)?.insertAdjacentHTML('beforeend', aliasRow()); ($('#f-aliases [data-rep]:last-child input', form) as HTMLInputElement)?.focus(); }
    if (add === 'link') { $('#f-links', form)?.insertAdjacentHTML('beforeend', linkRow()); ($('#f-links [data-rep]:last-child input', form) as HTMLInputElement)?.focus(); }
    if (t.closest('[data-remove]')) { t.closest('[data-rep]')?.remove(); state.dirty = true; }
  });
  const nat = $('#f-nat', form) as HTMLInputElement;
  nat.addEventListener('input', () => { ($('#f-nat-hint', form) as HTMLElement).textContent = splitList(nat.value).map((c) => countryName(c.toUpperCase())).join(', '); });
  const display = $('#f-display', form) as HTMLInputElement;
  display.addEventListener('input', debounce(() => void showDuplicates(display.value, $('#f-dup', form), p.uid), 300));
  $('#f-cancel')?.addEventListener('click', () => { state.dirty = false; void select(p.uid); });
  $('#f-save')?.addEventListener('click', () => void save(p));
  display.focus();
}

function splitList(v: string): string[] {
  return v.split(',').map((s) => s.trim()).filter(Boolean);
}

function segValue(form: HTMLElement, name: string): string {
  return ($(`button[data-seg="${name}"].on`, form) as HTMLElement | null)?.dataset.v ?? '';
}

function collect(form: HTMLFormElement): Record<string, unknown> {
  const v = (n: string) => ((form.elements.namedItem(n) as HTMLInputElement | null)?.value ?? '').trim();
  const checked = (n: string) => !!(form.elements.namedItem(n) as HTMLInputElement | null)?.checked;
  return {
    display_name: v('display_name'), first_name: v('first_name'), middle_name: v('middle_name'), last_name: v('last_name'),
    artist_name: v('artist_name'), profession: v('profession'),
    aliases: $$('[data-rep="alias"]', form).map((r) => ({ alias: ($('input', r) as HTMLInputElement).value, type: ($('select', r) as HTMLSelectElement).value })),
    categories: $$('input[name="cat"]:checked', form).map((c) => (c as HTMLInputElement).value),
    tags: splitList(v('tags')),
    birth: { year: v('birth_year') || null, month: v('birth_month') || null, day: v('birth_day') || null },
    death_year: v('death_year') || null,
    nationalities: splitList(v('nationalities')).map((c) => c.toUpperCase()),
    description_public: v('description_public'), description_visible: checked('description_visible'),
    notes_internal: v('notes_internal'),
    external_links: $$('[data-rep="link"]', form).map((r) => ({ label: ($('input[name="link_label"]', r) as HTMLInputElement).value, url: ($('input[name="link_url"]', r) as HTMLInputElement).value, visibility: ($('select', r) as HTMLSelectElement).value })),
    status_override: segValue(form, 'status_override') || null,
    visibility: segValue(form, 'visibility'),
    basic_only: checked('basic_only'),
  };
}

async function save(p: Person): Promise<void> {
  const form = $('#edit-form') as HTMLFormElement;
  const err = $('#f-err') as HTMLElement;
  const btn = $('#f-save') as HTMLButtonElement;
  err.textContent = '';
  btn.disabled = true;
  try {
    await api('/persons/' + p.uid, { method: 'PUT', body: collect(form) });
    state.dirty = false;
    toast('Ændringerne er gemt');
    await refreshAfterChange(p.uid);
  } catch (e) {
    err.textContent = (e as Error).message;
    if (e instanceof ApiError && e.fields.display_name) ($('#f-display') as HTMLInputElement).setAttribute('aria-invalid', 'true');
  } finally {
    btn.disabled = false;
  }
}

async function showDuplicates(name: string, box: HTMLElement | null, exceptUid?: string): Promise<void> {
  if (!box) return;
  if (name.trim().length < 3) { box.innerHTML = ''; return; }
  try {
    const dups = await api<Duplicate[]>('/persons/duplicates', { query: { name, except: exceptUid } });
    if (!box.isConnected) return;
    box.innerHTML = dups.length
      ? `<div class="note warn" style="font-size:12.5px">${dups.map((d) => `${d.exact ? 'Findes allerede' : `Ligner (${d.score} %)`}: <a href="${esc(config.base + 'personer/' + d.uid)}" data-open="${esc(d.uid)}"><b>${esc(d.display_name)}</b></a>${d.profession || d.categories.length ? ` <span class="muted">${esc([d.profession, ...d.categories.slice(0, 2)].filter(Boolean).join(', '))}</span>` : ''}`).join('<br>')}</div>`
      : '';
    box.querySelectorAll('a[data-open]').forEach((a) => a.addEventListener('click', (e) => { e.preventDefault(); state.dirty = false; void select(a.getAttribute('data-open')); }));
  } catch { box.innerHTML = ''; }
}

// ---------------------------------------------------------------- Hurtig oprettelse og liste med navne

function openPanel(panel: '' | 'quick' | 'bulk'): void {
  state.panel = panel;
  const box = $('#p-panel') as HTMLElement;
  if (panel === '') { box.innerHTML = ''; return; }
  if (panel === 'quick') {
    box.innerHTML = `<form class="panel quick" id="q-form" novalidate><div class="panel-b" style="display:grid;gap:10px">
      <div class="field" style="margin:0"><label for="q-name">Navn</label><input class="input" id="q-name" autocomplete="off" required><div class="dup" id="q-dup" aria-live="polite"></div></div>
      <div class="field" style="margin:0"><label for="q-cat">Kategori</label><select class="input" id="q-cat">${categoryOptions(store.categories, '', 'Ingen kategori')}</select></div>
      <div class="field" style="margin:0"><label>Status</label>${seg('q_status', [['individuel', 'Individuelt'], ['gruppe', 'I gruppe'], ['', 'Ikke bekræftet']], '')}</div>
      <div style="display:flex;justify-content:space-between;align-items:center;gap:8px"><span class="inline-msg" id="q-err" role="alert"></span>
        <span style="display:flex;gap:6px;margin-left:auto"><button class="btn sm ghost" type="button" id="q-cancel">Annullér</button><button class="btn sm primary" type="submit">Gem</button></span></div>
      <div class="muted" style="font-size:12px">Alt andet kan tilføjes bagefter. Arkivlinks kommer med billeder og links i fase 4.</div>
    </div></form>`;
    const form = $('#q-form') as HTMLFormElement;
    const name = $('#q-name') as HTMLInputElement;
    name.focus();
    name.addEventListener('input', debounce(() => void showDuplicates(name.value, $('#q-dup')), 250));
    form.addEventListener('click', (e) => {
      const b = (e.target as HTMLElement).closest('button[data-seg]') as HTMLButtonElement | null;
      if (b) for (const x of $$('button[data-seg="q_status"]', form)) { x.classList.toggle('on', x === b); x.setAttribute('aria-checked', String(x === b)); }
    });
    $('#q-cancel')?.addEventListener('click', () => openPanel(''));
    form.addEventListener('keydown', (e) => { if (e.key === 'Escape') openPanel(''); });
    form.addEventListener('submit', (e) => {
      e.preventDefault();
      void guarded(async () => {
        ($('#q-err') as HTMLElement).textContent = '';
        try {
          const cat = ($('#q-cat') as HTMLSelectElement).value;
          const created = await api<Person>('/persons', { method: 'POST', body: { display_name: name.value, categories: cat ? [cat] : [], status_override: segValue(form, 'q_status') || null } });
          toast(`${created.display_name} er oprettet`);
          openPanel('');
          await refreshAfterChange(created.uid);
        } catch (err) {
          ($('#q-err') as HTMLElement).textContent = (err as Error).message;
        }
      });
    });
    return;
  }
  box.innerHTML = `<div class="panel quick"><div class="panel-b" style="display:grid;gap:10px">
    <div class="field" style="margin:0"><label for="b-text">Indsæt navne – ét pr. linje</label><textarea class="input" id="b-text" rows="6" placeholder="Ida Marstrand&#10;Jonas Brix&#10;…"></textarea></div>
    <div style="display:flex;gap:6px;justify-content:flex-end"><button class="btn sm ghost" type="button" id="b-cancel">Annullér</button><button class="btn sm primary" type="button" id="b-check">Kontrollér navne</button></div>
    <div id="b-result"></div></div></div>`;
  ($('#b-text') as HTMLTextAreaElement).focus();
  $('#b-cancel')?.addEventListener('click', () => openPanel(''));
  $('#b-check')?.addEventListener('click', () => void guarded(bulkCheck));
}

async function bulkCheck(): Promise<void> {
  const text = ($('#b-text') as HTMLTextAreaElement).value;
  const rows = await api<{ name: string; status: string; matches: Duplicate[] }[]>('/persons/bulk-preview', { method: 'POST', body: { text } });
  const res = $('#b-result') as HTMLElement;
  if (rows.length === 0) { res.innerHTML = '<p class="muted">Der er ingen navne i feltet.</p>'; return; }
  const label: Record<string, string> = { ny: 'Ny', findes: 'Findes', mulig: 'Mulig dublet', gentaget: 'Gentaget' };
  res.innerHTML = `<table class="t bulk-table"><thead><tr><th class="cb"></th><th>Navn</th><th>Fund</th></tr></thead><tbody>${rows.map((r, i) => `<tr>
      <td><input type="checkbox" data-i="${i}" ${r.status === 'ny' ? 'checked' : ''} ${r.status === 'gentaget' || r.status === 'findes' ? 'disabled' : ''} aria-label="Opret ${esc(r.name)}"></td>
      <td><b>${esc(r.name)}</b></td>
      <td><span class="state ${esc(r.status)}">${esc(label[r.status] ?? r.status)}</span> ${r.matches.slice(0, 2).map((m) => `<span class="muted">${esc(m.display_name)} (${m.score} %)</span>`).join(', ')}</td></tr>`).join('')}</tbody></table>
    <div class="field" style="margin:10px 0 0"><label for="b-cat">Kategori til de nye</label><select class="input" id="b-cat">${categoryOptions(store.categories, '', 'Ingen kategori')}</select></div>
    <div style="display:flex;justify-content:space-between;align-items:center;margin-top:10px"><span class="muted" style="font-size:12px">Mulige dubletter oprettes kun, hvis du sætter flueben.</span><button class="btn sm primary" type="button" id="b-create">Opret valgte</button></div>`;
  $('#b-create')?.addEventListener('click', () => void guarded(async () => {
    const names = $$('input[data-i]:checked', res).map((c) => rows[Number((c as HTMLInputElement).dataset.i)].name);
    if (names.length === 0) { toast('Vælg mindst ét navn', true); return; }
    const cat = ($('#b-cat') as HTMLSelectElement).value;
    const out = await api<{ created: string[] }>('/persons/bulk-create', { method: 'POST', body: { names, categories: cat ? [cat] : [] } });
    toast(`${out.created.length} personer er oprettet`);
    openPanel('');
    await refreshAfterChange(null);
  }));
}

// ---------------------------------------------------------------- Tastatur

let keysBound = false;
function bindGlobalKeys(): void {
  if (keysBound) return;
  keysBound = true;
  document.addEventListener('keydown', (e) => {
    if (!document.getElementById('p-list')) return;
    const t = e.target as HTMLElement;
    const typing = t.matches('input, textarea, select, [contenteditable]');
    if ((e.ctrlKey || e.metaKey) && e.key === 'Enter' && state.mode === 'edit') {
      e.preventDefault();
      if (state.person) void save(state.person);
      return;
    }
    if (e.key === 'Escape' && state.mode === 'edit' && !document.querySelector('dialog[open]')) {
      e.preventDefault();
      if (state.person) void select(state.person.uid);
      return;
    }
    if (typing || e.ctrlKey || e.metaKey || e.altKey || document.querySelector('dialog[open]')) return;
    if (e.key === '/') { e.preventDefault(); ($('#p-q') as HTMLInputElement).focus(); }
    else if (e.key === 'n' || e.key === 'N') { e.preventDefault(); openPanel('quick'); }
    else if ((e.key === 'e' || e.key === 'E') && state.selected && state.mode === 'view') { e.preventDefault(); void select(state.selected, true); }
    else if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); moveSelection(e.key === 'ArrowDown' ? 1 : -1); }
  });
  window.addEventListener('beforeunload', (e) => { if (state.dirty) { e.preventDefault(); } });
}
