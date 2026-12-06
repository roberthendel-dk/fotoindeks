// Arkivlinks: manuelle links (Jottacloud, egne gallerier m.m.), gemt én gang og knyttet til mange profiler.
import { api, config, type ArchiveLink, type ArchiveLinkDetail } from '../api.js';
import { $, esc } from '../util.js';
import { confirmDialog, toast, visBadge } from '../ui.js';
import { store } from '../main.js';
import { dateInputs, fmtParts, formDialog, pickEntity, readDate, seg, segValue, val, visCell, visSelect } from '../rel.js';
import { detailHead, makeRegistry, stamp, type Ctx } from './registry.js';
import { shareSlot } from '../share.js';

const TARGET_LABEL: Record<string, string> = { person: 'Person', band: 'Band', organization: 'Organisation', event: 'Begivenhed', photoshoot: 'Fotografering' };
const TARGET_PATH: Record<string, string> = { person: 'personer', band: 'bands', organization: 'organisationer', event: 'begivenheder' };

function typeOptions(selected = ''): string {
  return Object.entries(store.meta?.link_types ?? {}).map(([k, v]) => `<option value="${k}" ${k === selected ? 'selected' : ''}>${esc(v)}</option>`).join('');
}

function providerOptions(selected: number | null = null): string {
  return (store.meta?.providers ?? []).map((p) => `<option value="${p.id}" ${p.id === selected ? 'selected' : ''}>${esc(p.name)}</option>`).join('');
}

/** "Åbn ↗" – altid i ny fane og uden at sende adressen på Fotoindeks videre. */
export function openLink(url: string, label = 'Åbn ↗'): string {
  return `<a class="btn sm" href="${esc(url)}" target="_blank" rel="noopener noreferrer">${esc(label)}</a>`;
}

const reg = makeRegistry<ArchiveLink & { profiles: number }, ArchiveLinkDetail>({
  key: 'arkivlinks',
  api: '/archive-links',
  title: 'Arkivlinks',
  one: 'arkivlink',
  article: 'et',
  def: 'linket',
  searchPlaceholder: 'Titel eller adresse …',
  nav: 'none',
  trash: false,
  orderToggle: false,
  defaultSort: 'nyeste',
  sorts: [['nyeste', 'Nyeste'], ['titel', 'Titel'], ['brug', 'Antal profiler']],
  filters: () => [
    ['type', 'type', typeOptions(), 'Alle typer'],
    ['udbyder', 'provider', providerOptions(), 'Alle udbydere'],
    ['brug', 'unused', '<option value="1">Ikke i brug</option>', 'I brug og ubrugte'],
  ],
  row: (l) => ({
    title: l.title,
    sub: esc(`${store.meta?.link_types[l.link_type] ?? l.link_type} · ${l.host}`),
    meta: `${l.profiles} ${l.profiles === 1 ? 'profil' : 'profiler'}`,
  }),
  view: renderLink,
  editForm: (l) => {
    const x = l!;
    return `<h2>Link</h2>
      <div class="field"><label for="al-title">Titel *</label><input class="input" id="al-title" name="title" value="${esc(x.title)}" required></div>
      <div class="field"><label for="al-url">Adresse *</label><input class="input" id="al-url" name="url" value="${esc(x.url)}" required><div class="hint">Ændrer Jottacloud en adresse, så ret den her – den opdateres på alle profiler.</div></div>
      <div class="grid-2">
        <div class="field"><label for="al-prov">Arkivudbyder</label><select class="input" id="al-prov" name="provider"><option value="">Ingen</option>${providerOptions(x.provider_id)}</select></div>
        <div class="field"><label for="al-type">Linktype</label><select class="input" id="al-type" name="link_type">${typeOptions(x.link_type)}</select></div>
      </div>
      ${dateInputs('date', x.date, 'Dato eller årstal')}
      <div class="field"><label>Synlighed i preview</label>${seg('visibility', [['ikke_offentlig', 'Ikke-offentlig'], ['godkendte', 'Kun godkendte'], ['offentlig', 'Offentlig']], x.visibility)}
        <div class="hint">Et Jottacloud-link, der er vist i preview, kan kopieres og deles videre. Det kan kun tilbagekaldes i Jottacloud.</div></div>
      <div class="field"><label for="al-notes">Interne noter</label><textarea class="input" id="al-notes" name="notes_internal" rows="3">${esc(x.notes_internal ?? '')}</textarea></div>`;
  },
  collect: (form) => ({ title: val(form, 'title'), url: val(form, 'url'), provider: val(form, 'provider') || null, link_type: val(form, 'link_type'), date: readDate(form, 'date'), visibility: segValue(form, 'visibility'), notes_internal: val(form, 'notes_internal') }),
  quickFields: () => `<div class="field" style="margin:0"><label for="alq-url">Adresse</label><input class="input" id="alq-url" name="url" autocomplete="off" required placeholder="https://www.jottacloud.com/s/…"></div>
    <div class="field" style="margin:0"><label for="alq-name">Titel</label><input class="input" id="alq-name" name="name" autocomplete="off" placeholder="Fx Nordlys 2025 – alle udvalgte"></div>
    <div class="field" style="margin:0"><label for="alq-type">Linktype</label><select class="input" id="alq-type" name="link_type">${typeOptions('album')}</select></div>
    <div class="muted" style="font-size:12px">Fotoindeks henter intet fra linket. Nye links får standardsynligheden (Brugere og adgang).</div>`,
  quickCollect: (form) => ({ url: val(form, 'url'), title: val(form, 'name'), link_type: val(form, 'link_type') }),
  dupField: 'url',
  duplicates: async (url) => {
    const r = await api<{ link: ArchiveLink | null }>('/archive-links/check', { query: { url } });
    return r.link ? [{ uid: r.link.uid, name: r.link.title, score: 100, exact: true }] : [];
  },
});

export const renderLinks = reg.render;

function renderLink(l: ArchiveLinkDetail, box: HTMLElement, ctx: Ctx): void {
  const facts = [`<span>${esc(store.meta?.link_types[l.link_type] ?? l.link_type)}</span>`, l.provider ? `<span>${esc(l.provider)}</span>` : '', fmtParts(l.date) ? `<span>${esc(fmtParts(l.date))}</span>` : '', l.event ? `<span><b>Begivenhed</b>${esc(l.event.name)}</span>` : '', visBadge(l.visibility), l.deleted ? '' : shareSlot('archive_link', l.uid, l.visibility)].join('');
  const used = l.targets.length + l.images;
  box.innerHTML = `
    ${detailHead({ kicker: `<span class="num">${esc(l.host)}</span>`, name: l.title, facts, actions: `${openLink(l.url)}<button class="btn sm" type="button" data-act="edit" data-need="arkivlinks">Redigér</button><button class="btn sm ghost" type="button" data-act="delete" data-need="arkivlinks">Slet link</button>` })}
    <div class="note" style="margin:0 28px;font-size:12.5px">Lagret én gang. Ændringer slår igennem på alle ${l.targets.length} ${l.targets.length === 1 ? 'profil' : 'profiler'}${l.images ? ` og ${l.images} billeder` : ''}.</div>
    <div class="section" id="al-targets">
      <div class="section-h"><h2>Bruges på</h2><button class="btn sm" type="button" data-act="attach" data-need="arkivlinks">+ Tilknyt profil</button></div>
      ${l.targets.length === 0 ? '<p class="muted" style="margin:4px 0">Ikke i brug på nogen profil.</p>' : `<div class="tbl-wrap"><table class="t"><thead><tr><th>Profil</th><th>Type</th><th class="r">Nr. på profilen</th><th>Synlighed</th><th></th></tr></thead><tbody>
        ${l.targets.map((t) => `<tr data-type="${t.type}" data-uid="${esc(t.uid)}"><td>${TARGET_PATH[t.type] ? `<a href="${esc(config.base + TARGET_PATH[t.type] + '/' + t.uid)}" data-link="${TARGET_PATH[t.type]}/${esc(t.uid)}"><b>${esc(t.name)}</b></a>` : `<b>${esc(t.name)}</b>`}${t.deleted ? ' <span class="badge">papirkurv</span>' : ''}</td><td>${esc(TARGET_LABEL[t.type])}</td><td class="r num">${t.position}</td><td>${visCell(l.visibility, rankMin(l.visibility, t.visibility))}</td><td class="r"><button class="btn sm ghost" type="button" data-detach data-need="arkivlinks">Fjern</button></td></tr>`).join('')}
      </tbody></table></div>`}
      <div class="hint" style="margin-top:8px">Fjernes linket fra en profil, slettes det ikke. Linket kan først slettes, når det ikke bruges nogen steder.</div>
    </div>
    ${l.notes_internal ? `<div class="section"><div class="section-h"><h2>Interne noter</h2></div><p class="muted-2" style="margin:0;white-space:pre-line">${esc(l.notes_internal)}</p></div>` : ''}
    <div class="section muted" style="font-size:12px">Links indsættes manuelt. Fotoindeks henter intet fra Jottacloud. ${used ? '' : 'Linket er ikke i brug og kan slettes.'}</div>
    ${stamp(l)}`;
  box.querySelector('[data-act="attach"]')?.addEventListener('click', () => void ctx.guarded(async () => {
    const p = await pickEntity(['person', 'band', 'organization', 'event'], `Tilknyt "${l.title}" til en profil`, { exclude: l.targets.map((t) => t.uid) });
    if (!p?.uid) return;
    await api(`/archive-links/${l.uid}/targets`, { method: 'POST', body: { type: p.type, target: p.uid } });
    toast(`Tilknyttet ${p.name}`);
    await ctx.refresh(l.uid);
  }));
  box.querySelector('#al-targets')?.addEventListener('click', (e) => {
    const b = (e.target as HTMLElement).closest('[data-detach]');
    if (!b) return;
    const tr = b.closest('tr') as HTMLElement;
    void ctx.guarded(async () => {
      await api(`/archive-links/${l.uid}/targets/${tr.dataset.type}/${tr.dataset.uid}`, { method: 'DELETE' });
      toast('Fjernet fra profilen – linket findes stadig');
      await ctx.refresh(l.uid);
    });
  });
  box.querySelector('[data-act="delete"]')?.addEventListener('click', () => void ctx.guarded(async () => {
    if (used) { toast(`Linket bruges stadig på ${l.targets.length} profiler og ${l.images} billeder. Fjern det fra dem først.`, true); return; }
    if (!(await confirmDialog('Slet arkivlinket?', `"${l.title}" bruges ingen steder. Delingen i Jottacloud påvirkes ikke.`, 'Slet', true))) return;
    await api('/archive-links/' + l.uid, { method: 'DELETE' });
    toast('Linket er slettet');
    await ctx.refresh(null);
  }));
}

function rankMin(a: ArchiveLink['visibility'], b: ArchiveLink['visibility']): ArchiveLink['visibility'] {
  const r = { ikke_offentlig: 0, godkendte: 1, offentlig: 2 } as const;
  return r[a] <= r[b] ? a : b;
}

// ---------------------------------------------------------------- Sektion på profiler

export function linksSection(links: ArchiveLink[], deleted: boolean): string {
  return `<div class="section" id="sec-links">
    <div class="section-h"><h2>Arkivlinks (${links.length})</h2>${deleted ? '' : '<button class="btn sm" type="button" data-links="add">+ Link</button>'}</div>
    ${links.length === 0 ? '<p class="muted" style="margin:4px 0">Ingen links til Jottacloud eller gallerier.</p>' : `<ul class="links">${links.map((l) => `<li data-luid="${esc(l.uid)}">
      <div><a href="${esc(config.base + 'arkivlinks/' + l.uid)}" data-link="arkivlinks/${esc(l.uid)}"><b>${esc(l.title)}</b></a>
        <div class="muted" style="font-size:12px">${esc(store.meta?.link_types[l.link_type] ?? l.link_type)} · ${esc(l.host)}${fmtParts(l.date) ? ' · ' + esc(fmtParts(l.date)) : ''}</div></div>
      <div style="display:flex;gap:6px;align-items:center">${visCell(l.visibility, l.effective ?? l.visibility)}${openLink(l.url)}${deleted ? '' : '<button class="btn sm ghost" type="button" data-links="detach" aria-label="Fjern fra profilen">✕</button>'}</div></li>`).join('')}</ul>`}
  </div>`;
}

/** Knapper i linksektionen: tilføj (nyt eller eksisterende) og fjern fra profilen. */
export function bindLinks(box: HTMLElement, type: 'person' | 'band' | 'organization' | 'event' | 'motif', uid: string, name: string, reload: () => Promise<void>, guarded: (fn: () => Promise<void>) => Promise<void>): void {
  const sec = box.querySelector('#sec-links');
  sec?.addEventListener('click', (e) => {
    const b = (e.target as HTMLElement).closest('[data-links]') as HTMLElement | null;
    if (!b) return;
    void guarded(async () => {
      if (b.dataset.links === 'detach') {
        const l = b.closest('li') as HTMLElement;
        await api(`/archive-links/${l.dataset.luid}/targets/${type}/${uid}`, { method: 'DELETE' });
        toast('Fjernet fra profilen – linket findes stadig');
        await reload();
        return;
      }
      let picked: string | null = null;
      const ok = await formDialog(`Link på ${name}`, `
        <div class="field"><label for="ln-url">Adresse</label><input class="input" id="ln-url" name="url" autocomplete="off" placeholder="https://www.jottacloud.com/s/…"><div id="ln-found" class="hint"></div></div>
        <div class="field"><label for="ln-title">Titel</label><input class="input" id="ln-title" name="title" placeholder="Fx Ida Marstrand – albumportræt"></div>
        <div class="grid-2"><div class="field"><label for="ln-type">Linktype</label><select class="input" id="ln-type" name="link_type">${typeOptions('album')}</select></div>
          <div class="field"><label>Synlighed</label>${visSelect('visibility', config.defaultVisibility)}</div></div>
        <p style="margin:0"><button type="button" class="btn sm" id="ln-pick">Vælg et eksisterende link …</button></p>`, 'Tilføj', async (form) => {
        if (picked) {
          await api(`/archive-links/${picked}/targets`, { method: 'POST', body: { type, target: uid } });
          return;
        }
        const res = await api<ArchiveLink & { existing: boolean }>('/archive-links', { method: 'POST', body: { url: val(form, 'url'), title: val(form, 'title'), link_type: val(form, 'link_type'), visibility: val(form, 'visibility'), targets: [{ type, uid }] } });
        if (res.existing) toast(`Linket fandtes allerede ("${res.title}") og er genbrugt`);
      }, {
        onOpen: (form) => {
          const url = $('#ln-url', form) as HTMLInputElement;
          url.addEventListener('input', () => void api<{ link: ArchiveLink | null }>('/archive-links/check', { query: { url: url.value } }).then((r) => {
            ($('#ln-found', form) as HTMLElement).innerHTML = r.link ? `Findes allerede: <b>${esc(r.link.title)}</b>. Det genbruges – titel og synlighed ændres ikke.` : '';
          }).catch(() => undefined));
          ($('#ln-pick', form) as HTMLElement).addEventListener('click', () => void pickEntity(['archive_link'], 'Vælg arkivlink').then((p) => { if (p?.uid) { picked = p.uid; form.requestSubmit(); } }));
        },
      });
      if (ok) { toast('Linket er tilføjet'); await reload(); }
    });
  });
}
