// Begivenheder: liste med år, begivenhedsside med deltagere, fotograferinger og serie.
import { api, config, type Band, type EventBand, type EventDetail, type EventListItem, type EventPerson, type Participation, type Photoshoot, type Visibility } from '../api.js';
import { $, $$, esc } from '../util.js';
import { confirmDialog, statusDot, toast, VIS_LABEL, visBadge } from '../ui.js';
import { navigate, store } from '../main.js';
import { bindLimit, bindSeg, checked, dateInputs, fmtParts, formDialog, limitInputs, limitLabel, PART_OPTIONS, pickEntity, readDate, readLimit, seg, segValue, splitList, val, visCell, visSelect } from '../rel.js';
import { detailHead, previewLink, makeRegistry, stamp, std, textSection, type Ctx } from './registry.js';
import { openConcert } from './concert.js';
import { bindMissing, editImage, eventGallery, eventUpload, openImageManager } from './images.js';
import { bindLinks, linksSection } from './links.js';
import { shareSlot } from '../share.js';

function typeOptions(selected: number | null = null): string {
  return (store.meta?.event_types ?? []).map((t) => `<option value="${t.id}" ${t.id === selected ? 'selected' : ''}>${esc(t.name)}</option>`).join('');
}

let seriesCache: { uid: string; name: string }[] = [];
async function loadSeries(): Promise<void> {
  try { seriesCache = await api('/series'); } catch { seriesCache = []; }
}

const reg = makeRegistry<EventListItem, EventDetail>({
  key: 'begivenheder',
  api: '/events',
  title: 'Begivenheder',
  one: 'begivenhed',
  article: 'en',
  def: 'begivenheden',
  searchPlaceholder: 'Begivenhed, serie, sted, deltager …',
  nav: 'years',
  defaultSort: 'dato',
  sorts: [['dato', 'Dato'], ['navn', 'Navn'], ['oprettet', 'Oprettet'], ['aendret', 'Senest ændret']],
  filters: () => [
    ['type', 'type', typeOptions(), 'Alle typer'],
    ['serie', 'series', seriesCache.map((s) => `<option value="${esc(s.uid)}">${esc(s.name)}</option>`).join(''), 'Alle serier'],
  ],
  headerButtons: () => '<button class="btn sm" type="button" data-action="concert">Registrér koncert</button>',
  onHeaderClick: (a) => { if (a === 'concert') void openConcert({}); },
  row: (e) => ({
    title: e.name,
    sub: e.match ? `<span class="match">${esc(e.match)}</span>` : esc([e.type, e.location].filter(Boolean).join(', ') || ' '),
    meta: `${esc(e.date_label ?? 'Uden dato')}<br>${e.persons + e.bands} delt.`,
    dot: e.visibility === 'ikke_offentlig' ? '<span class="lock" title="Ikke-offentlig" aria-label="Ikke-offentlig">●</span>' : '',
  }),
  view: renderEvent,
  editForm: (e) => {
    const x = e!;
    return `<h2>Begivenhed</h2>
      <div class="field"><label for="e-name">Navn *</label><input class="input" id="e-name" name="name" value="${esc(x.name)}" required></div>
      <div class="grid-2">
        <div class="field"><label for="e-type">Type</label><select class="input" id="e-type" name="type"><option value="">Ingen</option>${typeOptions(x.type?.id ?? null)}</select></div>
        <div class="field"><label for="e-series">Serie</label><input class="input" id="e-series" name="series" list="e-series-list" value="${esc(x.series?.name ?? '')}" placeholder="Fx Nordlys Festival"><datalist id="e-series-list">${seriesCache.map((s) => `<option value="${esc(s.name)}">`).join('')}</datalist><div class="hint">Skriv et nyt navn for at oprette en serie.</div></div>
      </div>
      <div class="grid-2">${dateInputs('start', x.start, 'Dato (fra)')}${dateInputs('end', x.end, 'Til (ved flere dage)')}</div>
      <h2>Sted og arrangør</h2>
      <div class="grid-3">
        <div class="field"><label for="e-loc">Sted</label><input class="input" id="e-loc" name="loc_name" value="${esc(x.location?.name ?? '')}" placeholder="Fx Strandparken"></div>
        <div class="field"><label for="e-city">By</label><input class="input" id="e-city" name="loc_city" value="${esc(x.location?.city ?? '')}"></div>
        <div class="field"><label for="e-country">Land</label><input class="input" id="e-country" name="loc_country" value="${esc(x.location?.country ?? '')}" placeholder="Fx DK"></div>
      </div>
      <div class="field"><label for="e-org">Arrangør</label><input class="input" id="e-org" name="organizer" value="${esc(x.organizer ?? '')}"></div>
      <div class="field"><label for="e-tags">Tags</label><input class="input" id="e-tags" name="tags" value="${esc(x.tags.join(', '))}" placeholder="Adskil med komma"></div>
      <h2>Beskrivelse og noter</h2>
      <div class="field"><label for="e-desc">Kort offentlig beskrivelse</label><textarea class="input" id="e-desc" name="description_public" rows="3">${esc(x.description_public ?? '')}</textarea>
        <label class="check"><input type="checkbox" name="description_visible" ${x.description_visible ? 'checked' : ''}> Vis beskrivelsen udadtil</label></div>
      <div class="field"><label for="e-notes">Interne noter</label><textarea class="input" id="e-notes" name="notes_internal" rows="3">${esc(x.notes_internal ?? '')}</textarea></div>
      <h2>Billeder og synlighed</h2>
      ${limitInputs(x.image_limit, `Arv betyder standarden (${x.image_limit.default ?? 5}). Grænsen kan også sættes for den enkelte person eller det enkelte band ved begivenheden.`)}
      <div class="field"><label>Synlighed</label>${seg('visibility', [['ikke_offentlig', 'Ikke-offentlig'], ['godkendte', 'Kun godkendte'], ['offentlig', 'Offentlig']], x.visibility)}
        <div class="hint">En ikke-offentlig begivenhed kan ikke ses eller spores udefra – heller ikke i deltagernes tal, datoer og status.</div></div>`;
  },
  collect: (form) => {
    const series = val(form, 'series');
    const loc = { name: val(form, 'loc_name'), city: val(form, 'loc_city'), country: val(form, 'loc_country') };
    return {
      name: val(form, 'name'), type: val(form, 'type') || null,
      series: series ? (seriesCache.find((s) => s.name.toLowerCase() === series.toLowerCase())?.uid ?? { name: series }) : null,
      start: readDate(form, 'start'), end: readDate(form, 'end'),
      location: loc.name || loc.city ? loc : null,
      organizer: val(form, 'organizer'), tags: splitList(val(form, 'tags')),
      description_public: val(form, 'description_public'), description_visible: checked(form, 'description_visible'), notes_internal: val(form, 'notes_internal'),
      ...readLimit(form), visibility: segValue(form, 'visibility'),
    };
  },
  quickFields: () => `<div class="field" style="margin:0"><label for="eq-name">Navn</label><input class="input" id="eq-name" name="name" autocomplete="off" required placeholder="Fx Nordlys Festival 2026"></div>
    ${dateInputs('start', null, 'Dato')}
    <div class="grid-2" style="gap:8px"><div class="field" style="margin:0"><label for="eq-loc">Sted</label><input class="input" id="eq-loc" name="loc_name"></div>
    <div class="field" style="margin:0"><label for="eq-city">By</label><input class="input" id="eq-city" name="loc_city"></div></div>
    <div class="field" style="margin:0"><label for="eq-type">Type</label><select class="input" id="eq-type" name="type"><option value="">Ingen</option>${typeOptions()}</select></div>
    <div class="muted" style="font-size:12px">Nye begivenheder får standardsynligheden (Brugere og adgang).</div>`,
  quickCollect: (form) => ({
    name: val(form, 'name'), start: readDate(form, 'start'), type: val(form, 'type') || null,
    location: val(form, 'loc_name') || val(form, 'loc_city') ? { name: val(form, 'loc_name'), city: val(form, 'loc_city') } : null,
    series: checked(form, 'use_series') ? val(form, 'series_uid') : null,
  }),
  duplicates: async (name) => {
    const year = ($('[name="start_year"]', document.getElementById('begivenheder-panel') as HTMLElement) as HTMLInputElement | null)?.value;
    const res = await api<{ duplicates: { uid: string; name: string; score: number; exact: boolean; date: string | null }[]; series: { uid: string; name: string } | null }>('/events/suggest', { query: { name, year } });
    const box = document.getElementById('begivenheder-series-hint');
    if (box) box.remove();
    if (res.series) {
      document.getElementById('begivenheder-dup')?.insertAdjacentHTML('afterend', `<label class="check" id="begivenheder-series-hint"><input type="checkbox" name="use_series" checked> Del af serien <b>${esc(res.series.name)}</b><input type="hidden" name="series_uid" value="${esc(res.series.uid)}"></label>`);
    }
    return res.duplicates;
  },
});

export async function renderEvents(target: HTMLElement, rest: string[]): Promise<void> {
  if (seriesCache.length === 0) await loadSeries();
  await reg.render(target, rest);
}

// ---------------------------------------------------------------- Begivenhedssiden

function renderEvent(e: EventDetail, box: HTMLElement, ctx: Ctx): void {
  const reload = async () => { await loadSeries(); await ctx.refresh(e.uid); };
  const s = e.summary;
  const limitText = e.image_limit.mode === 'arv' ? `arv (standard ${e.image_limit.default ?? 5})` : limitLabel(e.image_limit);
  const kicker = e.series ? `Serie: <a href="${esc(config.base + 'begivenheder?serie=' + e.series.uid)}" data-series="${esc(e.series.uid)}">${esc(e.series.name)}</a>` : esc(e.type?.name ?? 'Begivenhed');
  const facts = [
    e.type && e.series ? `<span>${esc(e.type.name)}</span>` : '',
    `<span>${esc(e.date_label ?? 'Uden dato')}</span>`,
    e.location ? `<span>${esc(e.location.label)}</span>` : '',
    e.organizer ? `<span><b>Arrangør</b>${esc(e.organizer)}</span>` : '',
    `<span><b>Billedgrænse</b>${esc(limitText)}</span>`,
    visBadge(e.visibility), e.deleted ? '' : shareSlot('event', e.uid, e.visibility),
  ].join('');
  const inBand = new Set<string>();
  for (const b of e.bands) for (const m of b.members) if (m.participation) inBand.add(m.uid);
  const personByUid = new Map(e.persons.map((p) => [p.person.uid, p]));
  const solo = e.persons.filter((p) => !inBand.has(p.person.uid));

  const personRow = (p: EventPerson, indent: boolean) => `<tr data-kind="person" data-uid="${esc(p.person.uid)}">
      <td style="white-space:nowrap;${indent ? 'padding-left:26px' : ''}"><a href="${esc(config.base + 'personer/' + p.person.uid)}" data-link="personer/${esc(p.person.uid)}">${indent ? '' : '<b>'}${esc(p.person.name)}${indent ? '' : '</b>'}</a> ${statusDot(p.person.status)}</td>
      <td>${seg('part-' + p.person.uid, PART_OPTIONS, p.participation)}</td>
      <td class="r num"><button class="btn sm ghost ${p.limit.over ? 'err' : ''}" type="button" data-row="images" title="Billeder af ${esc(p.person.name)} – grænse: ${esc(p.limit.label)}">${p.limit.count} / ${p.limit.limit === null ? '∞' : p.limit.limit}${p.limit.source === 'ved_begivenhed' ? ' •' : ''}</button></td>
      <td>${visSelect('vis', p.visibility, 'Synlighed for deltagelsen')} ${p.effective !== p.visibility ? `<div class="eff">Gælder: ${esc(VIS_LABEL[p.effective].toLowerCase())}</div>` : ''}</td>
      <td class="r"><button class="btn sm ghost" type="button" data-row="remove" aria-label="Fjern ${esc(p.person.name)}">✕</button></td></tr>`;
  const bandRow = (b: EventBand) => `<tr data-kind="band" data-uid="${esc(b.band.uid)}" class="band-row">
      <td><a href="${esc(config.base + 'bands/' + b.band.uid)}" data-link="bands/${esc(b.band.uid)}"><b>${esc(b.band.name)}</b></a> <span class="tag">band</span></td>
      <td><span class="muted">Bandet samlet</span> <button class="btn sm ghost" type="button" data-row="members">Medlemmer …</button></td>
      <td class="r num"><button class="btn sm ghost ${b.limit.over ? 'err' : ''}" type="button" data-row="images" title="Bandbilleder – grænse: ${esc(b.limit.label)}">${b.limit.count} / ${b.limit.limit === null ? '∞' : b.limit.limit}${b.limit.source === 'ved_begivenhed' ? ' •' : ''}</button></td>
      <td>${visSelect('vis', b.visibility, 'Synlighed for bandets deltagelse')} ${b.effective !== b.visibility ? `<div class="eff">Gælder: ${esc(VIS_LABEL[b.effective].toLowerCase())}</div>` : ''}</td>
      <td class="r"><button class="btn sm ghost" type="button" data-row="remove" aria-label="Fjern ${esc(b.band.name)}">✕</button></td></tr>
      ${b.members.filter((m) => m.participation).map((m) => personByUid.get(m.uid)).filter((p): p is EventPerson => !!p).map((p) => personRow(p, true)).join('')}`;
  const orgRow = (o: EventDetail['organizations'][number]) => `<tr data-kind="organization" data-uid="${esc(o.organization.uid)}">
      <td><a href="${esc(config.base + 'organisationer/' + o.organization.uid)}" data-link="organisationer/${esc(o.organization.uid)}"><b>${esc(o.organization.name)}</b></a> <span class="tag">organisation</span></td>
      <td class="muted">—</td><td></td>
      <td>${visSelect('vis', o.visibility, 'Synlighed')} ${o.effective !== o.visibility ? `<div class="eff">Gælder: ${esc(VIS_LABEL[o.effective].toLowerCase())}</div>` : ''}</td>
      <td class="r"><button class="btn sm ghost" type="button" data-row="remove">✕</button></td></tr>`;
  const empty = e.persons.length + e.bands.length + e.organizations.length === 0;

  box.innerHTML = `
    ${detailHead({ kicker, name: e.name, facts, actions: std(e, e.deleted ? '' : previewLink('begivenhed', e.slug) + '<button class="btn sm" type="button" data-act="shoot">+ Fotografering</button><button class="btn sm" type="button" data-act="concert">Registrér koncert</button>') })}
    <div class="stats-strip" style="grid-template-columns:repeat(5,auto)">
      <div><b>${s.individuel}</b><span>Individuelt</span></div><div><b>${s.gruppe}</b><span>I gruppe</span></div><div><b>${s.relateret}</b><span>Ikke bekræftet</span></div>
      <div><b>${s.bands}</b><span>Bands</span></div><div><b>${s.images}</b><span>Billeder</span></div>
    </div>
    <div class="section" id="ev-part">
      <div class="section-h"><h2>Deltagere</h2>${e.deleted ? '' : `<span style="display:flex;gap:6px;align-items:center;flex-wrap:wrap">
        <label class="muted" style="font-size:12px" for="ev-all-vis">Alle relationer:</label><select class="input sm" id="ev-all-vis" style="width:auto">${(Object.keys(VIS_LABEL) as Visibility[]).map((v) => `<option value="${v}" ${v === e.visibility ? 'selected' : ''}>${esc(VIS_LABEL[v])}</option>`).join('')}</select><button class="btn sm" type="button" data-act="all-vis">Anvend</button>
        <button class="btn sm primary" type="button" data-act="add">+ Tilføj deltager</button></span>`}</div>
      ${empty ? '<div class="empty-inline"><b>Ingen deltagere endnu</b><span class="muted">Tilføj personer, bands eller organisationer – flere ad gangen.</span></div>' : `<div class="tbl-wrap"><table class="t part-table"><thead><tr><th>Deltager</th><th>Fotograferet</th><th class="r">Billeder / grænse</th><th>Synlighed</th><th></th></tr></thead><tbody>
        ${e.bands.map(bandRow).join('')}${solo.map((p) => personRow(p, false)).join('')}${e.organizations.map(orgRow).join('')}
      </tbody></table></div>`}
      <div class="hint" style="margin-top:8px">Nye deltagelser får standardsynligheden (${esc(VIS_LABEL[config.defaultVisibility].toLowerCase())}). Den strengeste af begivenheden, deltagelsen og profilen gælder udadtil.</div>
    </div>
    <div class="section" id="ev-shoots">
      <div class="section-h"><h2>Fotograferinger (${e.photoshoots.length})</h2></div>
      ${e.photoshoots.length === 0 ? '<p class="muted" style="margin:4px 0">Ingen underopdeling. Brug “+ Fotografering” til fx en bestemt scene eller en portrætsession under begivenheden.</p>' : e.photoshoots.map((p) => shootPanel(p)).join('')}
    </div>
    <div class="section" id="ev-images">
      <div class="section-h"><h2>Billeder (${e.images.length})</h2>${e.deleted ? '' : '<button class="btn sm" type="button" data-act="upload">+ Tilføj billeder</button>'}</div>
      ${eventGallery(e)}
    </div>
    ${linksSection(e.archive_links, e.deleted)}
    ${e.series_events.length ? `<div class="section"><div class="section-h"><h2>Andre år i serien</h2></div><ul class="plain">${e.series_events.map((x) => `<li><a href="${esc(config.base + 'begivenheder/' + x.uid)}" data-link="begivenheder/${esc(x.uid)}">${esc(x.name)}</a> <span class="muted">· ${x.participants} deltagere</span> ${visBadge(x.visibility)}</li>`).join('')}</ul></div>` : ''}
    ${e.tags.length ? `<div class="section"><dl class="dl"><dt>Tags</dt><dd>${esc(e.tags.join(', '))}</dd></dl></div>` : ''}
    ${textSection('Beskrivelse', e.description_public, e.description_visible ? visBadge(e.visibility) : visBadge('ikke_offentlig'))}
    ${textSection('Interne noter', e.notes_internal, '<span class="muted" style="font-size:12px">Vises aldrig udadtil</span>')}
    ${stamp(e)}`;

  const part = $('#ev-part', box) as HTMLElement;
  // Skift deltagelse direkte i tabellen.
  bindSeg(part, (name, v) => {
    if (!name.startsWith('part-')) return;
    void ctx.guarded(async () => { await api(`/events/${e.uid}/persons`, { method: 'POST', body: { person: name.slice(5), participation: v } }); toast('Gemt'); await reload(); });
  });
  part.addEventListener('change', (ev) => {
    const sel = ev.target as HTMLSelectElement;
    if (sel.name !== 'vis') return;
    const tr = sel.closest('tr') as HTMLElement;
    const kind = tr.dataset.kind as 'person' | 'band' | 'organization';
    const path = { person: 'persons', band: 'bands', organization: 'organizations' }[kind];
    void ctx.guarded(async () => { await api(`/events/${e.uid}/${path}`, { method: 'POST', body: { [kind]: tr.dataset.uid, visibility: sel.value } }); toast('Synligheden er gemt'); await reload(); });
  });
  part.addEventListener('click', (ev) => {
    const b = (ev.target as HTMLElement).closest('button[data-row]') as HTMLButtonElement | null;
    if (!b) return;
    const tr = b.closest('tr') as HTMLElement;
    const kind = tr.dataset.kind as 'person' | 'band' | 'organization';
    const uid = tr.dataset.uid as string;
    const path = { person: 'persons', band: 'bands', organization: 'organizations' }[kind];
    const name = (tr.querySelector('a') as HTMLElement).textContent ?? '';
    void ctx.guarded(async () => {
      if (b.dataset.row === 'remove') {
        const note = kind === 'person' ? 'Personen fjernes også fra begivenhedens fotograferinger. Personen selv slettes ikke.' : kind === 'band' ? 'Bandet fjernes fra begivenheden. Medlemmernes egen deltagelse bevares.' : 'Organisationen fjernes fra begivenheden.';
        if (!(await confirmDialog(`Fjern ${name}?`, note, 'Fjern', true))) return;
        await api(`/events/${e.uid}/${path}/${uid}`, { method: 'DELETE' });
        toast(`${name} er fjernet fra begivenheden`);
        await reload();
      }
      if (b.dataset.row === 'images' && kind !== 'organization') {
        if (await openImageManager(kind, { uid, name }, { uid: e.uid, name: e.name })) { toast('Billederne er gemt'); await reload(); }
      }
      if (b.dataset.row === 'members') {
        const eb = e.bands.find((x) => x.band.uid === uid);
        if (eb && (await chooseMembers(e, eb.band.uid, eb.band.name, false))) { toast('Medlemmerne er opdateret'); await reload(); }
      }
    });
  });
  const gal = $('#ev-images', box) as HTMLElement;
  bindMissing(gal);
  gal.addEventListener('click', (ev) => {
    const g = (ev.target as HTMLElement).closest('[data-img]') as HTMLElement | null;
    if (g) void ctx.guarded(async () => { if (await editImage(g.dataset.img!)) await reload(); });
  });
  $('[data-act="upload"]', box)?.addEventListener('click', () => void ctx.guarded(async () => { const n = await eventUpload(e); if (n) { toast(`${n} ${n === 1 ? 'billede' : 'billeder'} uploadet`); await reload(); } }));
  bindLinks(box, 'event', e.uid, e.name, reload, ctx.guarded);
  $('[data-act="add"]', box)?.addEventListener('click', () => void ctx.guarded(async () => { if (await addParticipant(e)) await reload(); }));
  $('[data-act="all-vis"]', box)?.addEventListener('click', () => void ctx.guarded(async () => {
    const v = ($('#ev-all-vis', box) as HTMLSelectElement).value as Visibility;
    if (!(await confirmDialog('Samme synlighed på alle relationer?', `Alle deltagelser og fotograferinger ved ${e.name} sættes til "${VIS_LABEL[v]}". Profilernes og begivenhedens egen synlighed ændres ikke.`, 'Anvend'))) return;
    await api(`/events/${e.uid}/visibility-all`, { method: 'POST', body: { visibility: v } });
    toast('Synligheden er sat på alle relationer');
    await reload();
  }));
  $('[data-act="concert"]', box)?.addEventListener('click', () => void openConcert({ event: { uid: e.uid, name: e.name } }));
  $('[data-act="shoot"]', box)?.addEventListener('click', () => void ctx.guarded(async () => { if (await shootDialog(e, null)) { toast('Fotograferingen er oprettet'); await reload(); } }));
  $('[data-series]', box)?.addEventListener('click', (ev) => { ev.preventDefault(); navigate('begivenheder?serie=' + e.series!.uid); });
  $('#ev-shoots', box)?.addEventListener('click', (ev) => {
    const b = (ev.target as HTMLElement).closest('button[data-shoot]') as HTMLButtonElement | null;
    if (!b) return;
    const p = e.photoshoots.find((x) => x.uid === b.closest('[data-suid]')?.getAttribute('data-suid'));
    if (!p) return;
    void ctx.guarded(async () => {
      if (b.dataset.shoot === 'edit' && (await shootDialog(e, p))) { toast('Gemt'); await reload(); }
      if (b.dataset.shoot === 'remove') {
        if (!(await confirmDialog(`Fjern fotograferingen "${p.name}"?`, 'Deltagelsen i selve begivenheden bevares.', 'Fjern', true))) return;
        await api('/photoshoots/' + p.uid, { method: 'DELETE' });
        toast('Fotograferingen er fjernet');
        await reload();
      }
    });
  });
}

function shootPanel(p: Photoshoot): string {
  const type = p.shoot_type ? store.meta?.shoot_types[p.shoot_type] ?? p.shoot_type : '';
  const sub = [fmtParts(p.date), type.toLowerCase()].filter(Boolean).join(', ');
  const people = [
    ...p.bands.map((b) => `<span class="chip"><b>${esc(b.name)}</b> <span class="muted">band</span></span>`),
    ...p.persons.map((x) => `<span class="chip">${esc(x.name)} <span class="muted">${esc((store.meta?.participation[x.participation] ?? x.participation).toLowerCase())}</span></span>`),
    ...p.organizations.map((o) => `<span class="chip">${esc(o.name)}</span>`),
  ];
  return `<div class="panel" style="margin-bottom:10px" data-suid="${esc(p.uid)}">
    <div class="panel-h"><h3 style="margin:0;font-size:13.5px">${esc(p.name)}${sub ? ` <span class="muted num" style="font-weight:400">· ${esc(sub)}</span>` : ''}</h3>
      <span style="display:flex;gap:6px;align-items:center">${visBadge(p.visibility)}<button class="btn sm ghost" type="button" data-shoot="edit">Ret</button><button class="btn sm ghost" type="button" data-shoot="remove" aria-label="Fjern fotograferingen">✕</button></span></div>
    <div class="panel-b"><div class="chips">${people.join('') || '<span class="muted">Ingen deltagere</span>'}</div></div></div>`;
}

// ---------------------------------------------------------------- Tilføj deltager

async function addParticipant(e: EventDetail): Promise<boolean> {
  const exclude = [...e.persons.map((p) => p.person.uid), ...e.bands.map((b) => b.band.uid), ...e.organizations.map((o) => o.organization.uid)];
  const picked = await pickEntity(['person', 'band', 'organization'], `Tilføj deltager til ${e.name}`, { create: true, exclude, hint: 'Personer, bands eller organisationer. Vælg et band for at markere medlemmerne.' });
  if (!picked) return false;
  if (picked.type === 'person') {
    const uid = picked.uid ?? (await api<{ uid: string }>('/persons', { method: 'POST', body: { display_name: picked.name } })).uid;
    await api(`/events/${e.uid}/persons`, { method: 'POST', body: { person: uid, participation: 'individuel' } });
    toast(`${picked.name} er tilføjet${picked.uid ? '' : ' (ny person)'}`);
    return true;
  }
  if (picked.type === 'band') {
    if (!picked.uid) {
      const created = await api<{ uid: string }>('/bands', { method: 'POST', body: { name: picked.name } });
      await api(`/events/${e.uid}/bands`, { method: 'POST', body: { band: created.uid } });
      toast(`${picked.name} er oprettet og tilføjet. Tilføj medlemmer på bandets profil.`);
      return true;
    }
    return chooseMembers(e, picked.uid, picked.name, true);
  }
  const uid = picked.uid ?? (await api<{ uid: string }>('/organizations', { method: 'POST', body: { name: picked.name } })).uid;
  await api(`/events/${e.uid}/organizations`, { method: 'POST', body: { organization: uid } });
  toast(`${picked.name} er tilføjet`);
  return true;
}

type MemberChoice = Participation | 'ikke_med';
const CHOICES: [MemberChoice, string][] = [['individuel', 'Individuelt'], ['gruppe', 'I gruppe'], ['relateret', 'Ikke bekr.'], ['ikke_med', 'Ikke med']];

/** Vælg, hvilke medlemmer der var med, og hvordan de blev fotograferet. */
export function memberChooserHtml(members: { uid: string; name: string; role: string | null; is_current: boolean; current: MemberChoice }[]): string {
  const row = (m: (typeof members)[number]) => `<tr data-puid="${esc(m.uid)}"><td><b>${esc(m.name)}</b>${m.role ? ` <span class="muted">${esc(m.role)}</span>` : ''}</td><td>${seg('mc-' + m.uid, CHOICES, m.current)}</td></tr>`;
  const cur = members.filter((m) => m.is_current);
  const old = members.filter((m) => !m.is_current);
  if (members.length === 0) return '<p class="muted">Bandet har ingen registrerede medlemmer.</p>';
  return `<table class="t"><tbody>${cur.map(row).join('')}</tbody></table>
    ${old.length ? `<details class="former"><summary>Tidligere medlemmer (${old.length})</summary><table class="t"><tbody>${old.map(row).join('')}</tbody></table></details>` : ''}
    <div class="hint" style="margin-top:8px">At bandet er fotograferet, gør ikke medlemmerne individuelt fotograferede.</div>`;
}

export function readMemberChoices(root: HTMLElement): { person: string; participation: MemberChoice }[] {
  return $$('tr[data-puid]', root).map((tr) => ({ person: tr.dataset.puid as string, participation: (segValue(tr, 'mc-' + tr.dataset.puid) || 'ikke_med') as MemberChoice }));
}

async function chooseMembers(e: EventDetail, bandUid: string, bandName: string, adding: boolean): Promise<boolean> {
  const band = await api<Band>('/bands/' + bandUid);
  const current = new Map(e.persons.map((p) => [p.person.uid, p.participation]));
  const seen = new Set<string>();
  const members = band.members.filter((m) => !m.person!.deleted && !seen.has(m.person!.uid) && seen.add(m.person!.uid)).map((m) => ({
    uid: m.person!.uid, name: m.person!.name, role: m.detail || m.role, is_current: m.is_current,
    current: (current.get(m.person!.uid) ?? (adding && m.is_current ? 'gruppe' : 'ikke_med')) as MemberChoice,
  }));
  return formDialog(`${bandName} ved ${e.name}`, memberChooserHtml(members), adding ? 'Tilføj band' : 'Gem', async (form) => {
    const choices = readMemberChoices(form);
    await api(`/events/${e.uid}/bands`, { method: 'POST', body: { band: bandUid, members: choices } });
    // "Ikke med" for en, der deltog, fjerner deltagelsen.
    for (const c of choices) if (c.participation === 'ikke_med' && current.has(c.person)) await api(`/events/${e.uid}/persons/${c.person}`, { method: 'DELETE' });
  }, { wide: true, onOpen: (form) => bindSeg(form) });
}

// ---------------------------------------------------------------- Fotografering

async function shootDialog(e: EventDetail, p: Photoshoot | null): Promise<boolean> {
  const types = Object.entries(store.meta?.shoot_types ?? {});
  const inShoot = new Map((p?.persons ?? []).map((x) => [x.uid, x.participation]));
  const bandsIn = new Set((p?.bands ?? []).map((b) => b.uid));
  const orgsIn = new Set((p?.organizations ?? []).map((o) => o.uid));
  const body = `<div class="field"><label for="s-name">Navn</label><input class="input" id="s-name" name="name" value="${esc(p?.name ?? '')}" placeholder="Fx Lavvande, Strandscenen"></div>
    <div class="grid-2"><div class="field"><label for="s-type">Type</label><select class="input" id="s-type" name="shoot_type"><option value="">–</option>${types.map(([k, v]) => `<option value="${k}" ${p?.shoot_type === k ? 'selected' : ''}>${esc(v)}</option>`).join('')}</select></div>
      <div class="field"><label>Synlighed</label>${visSelect('visibility', p?.visibility ?? config.defaultVisibility)}</div></div>
    ${dateInputs('date', p?.date ?? { year: e.start.year, month: e.start.month, day: e.start.day }, 'Dato')}
    <h3 class="d-sub">Deltagere fra begivenheden</h3>
    ${e.persons.length + e.bands.length + e.organizations.length === 0 ? '<p class="muted">Tilføj deltagere til begivenheden først.</p>' : `<table class="t"><tbody>
      ${e.bands.map((b) => `<tr><td colspan="2"><label class="check" style="margin:0"><input type="checkbox" name="s_band" value="${esc(b.band.uid)}" ${bandsIn.has(b.band.uid) ? 'checked' : ''}> <b>${esc(b.band.name)}</b> <span class="tag">band</span></label></td></tr>`).join('')}
      ${e.persons.map((x) => `<tr data-spuid="${esc(x.person.uid)}"><td><label class="check" style="margin:0"><input type="checkbox" name="s_person" value="${esc(x.person.uid)}" ${inShoot.has(x.person.uid) ? 'checked' : ''}> ${esc(x.person.name)}</label></td><td>${seg('sp-' + x.person.uid, PART_OPTIONS, inShoot.get(x.person.uid) ?? x.participation)}</td></tr>`).join('')}
      ${e.organizations.map((o) => `<tr><td colspan="2"><label class="check" style="margin:0"><input type="checkbox" name="s_org" value="${esc(o.organization.uid)}" ${orgsIn.has(o.organization.uid) ? 'checked' : ''}> ${esc(o.organization.name)} <span class="tag">organisation</span></label></td></tr>`).join('')}
    </tbody></table>`}
    <div class="field" style="margin-top:10px"><label for="s-notes">Interne noter</label><input class="input" id="s-notes" name="notes_internal" value="${esc(p?.notes_internal ?? '')}"></div>`;
  return formDialog(p ? `Fotografering: ${p.name}` : `Ny fotografering under ${e.name}`, body, p ? 'Gem' : 'Opret', async (form) => {
    const data = {
      name: val(form, 'name'), shoot_type: val(form, 'shoot_type') || null, date: readDate(form, 'date'), visibility: val(form, 'visibility'), notes_internal: val(form, 'notes_internal'),
      persons: $$('input[name="s_person"]:checked', form).map((c) => { const uid = (c as HTMLInputElement).value; return { person: uid, participation: segValue(form, 'sp-' + uid) || 'individuel' }; }),
      bands: $$('input[name="s_band"]:checked', form).map((c) => (c as HTMLInputElement).value),
      organizations: $$('input[name="s_org"]:checked', form).map((c) => (c as HTMLInputElement).value),
    };
    if (p) await api('/photoshoots/' + p.uid, { method: 'PUT', body: data });
    else await api(`/events/${e.uid}/photoshoots`, { method: 'POST', body: data });
  }, { wide: true, onOpen: (form) => bindSeg(form) });
}
