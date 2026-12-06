// Bandregistret og bandprofilen (medlemmer med perioder, fotograferede begivenheder).
import { api, config, type Band, type BandListItem, type Membership } from '../api.js';
import { $$, COMMON_COUNTRIES, countryName, esc, fmtSortDate, initials } from '../util.js';
import { confirmDialog, statusDot, STATUS_LABEL, toast, visBadge } from '../ui.js';
import { store } from '../main.js';
import { categoryChecks, editMembership, endMembership, fmtPeriod, formDialog, limitInputs, limitLabel, membershipFields, pickEntity, readCategories, readLimit, readMembership, seg, segValue, splitList, val, checked, visCell } from '../rel.js';
import { detailHead, previewLink, dlRow, makeRegistry, repeater, stamp, std, textSection, type Ctx } from './registry.js';
import { openConcert } from './concert.js';
import { avatar, bindProfileImages, profileImages } from './images.js';
import { bindLinks, linksSection } from './links.js';
import { shareSlot } from '../share.js';

const ALIAS_TYPES: [string, string][] = [['tidligere_navn', 'Tidligere navn'], ['stavemaade', 'Stavemåde'], ['andet', 'Andet']];

function aliasRow(a: { alias: string; type: string } = { alias: '', type: 'tidligere_navn' }): string {
  return `<div class="rep-row" data-rep="alias"><input class="input" name="alias" value="${esc(a.alias)}" aria-label="Andet navn"><select class="input" name="alias_type" aria-label="Type">${ALIAS_TYPES.map(([k, v]) => `<option value="${k}" ${k === a.type ? 'selected' : ''}>${esc(v)}</option>`).join('')}</select><button type="button" class="btn sm ghost" data-remove>Fjern</button></div>`;
}

export function memberRows(members: Membership[], kind: 'band' | 'organization'): string {
  const cur = members.filter((m) => m.is_current);
  const old = members.filter((m) => !m.is_current);
  const row = (m: Membership) => {
    const p = m.person!;
    const role = [m.detail, m.role].filter(Boolean).join(', ');
    return `<tr data-mid="${m.id}">
      <td><a href="${esc(config.base + 'personer/' + p.uid)}" data-link="personer/${esc(p.uid)}"><b>${esc(p.name)}</b></a>${p.deleted ? ' <span class="badge">papirkurv</span>' : ''}</td>
      <td>${esc(role || '—')}</td>
      <td class="num">${esc(fmtPeriod(m.start, m.end, m.is_current))}</td>
      ${kind === 'band' ? `<td class="r num">${p.images}</td><td style="white-space:nowrap" title="${esc(STATUS_LABEL[p.status])}">${statusDot(p.status)} <span class="muted" style="font-size:12px">${esc(SHORT[p.status])}</span></td>` : ''}
      <td>${visCell(m.visibility, worst(m.visibility, p.visibility))}</td>
      <td class="r" style="white-space:nowrap"><button class="btn sm ghost" type="button" data-m="edit">Ret</button>${m.is_current ? '<button class="btn sm ghost" type="button" data-m="end">Afslut</button>' : ''}<button class="btn sm ghost" type="button" data-m="remove" aria-label="Fjern">✕</button></td></tr>`;
  };
  const head = `<thead><tr><th>Navn</th><th>${kind === 'band' ? 'Instrument / rolle' : 'Titel / rolle'}</th><th>Periode</th>${kind === 'band' ? '<th class="r">Egne billeder</th><th>Fotograferet</th>' : ''}<th>Synlighed</th><th></th></tr></thead>`;
  if (members.length === 0) return `<p class="muted" style="margin:4px 0">Ingen ${kind === 'band' ? 'medlemmer' : 'personer'} endnu.</p>`;
  return `<div class="tbl-wrap"><table class="t">${head}<tbody>${cur.map(row).join('')}</tbody></table></div>
    ${old.length ? `<details class="former" ${cur.length === 0 ? 'open' : ''}><summary>Tidligere ${kind === 'band' ? 'medlemmer' : 'tilknyttede'} (${old.length})</summary><div class="tbl-wrap"><table class="t">${head}<tbody>${old.map(row).join('')}</tbody></table></div></details>` : ''}`;
}

const SHORT = { individuel: 'Individuelt', gruppe: 'Kun i gruppe', relateret: 'Ikke bekræftet', ukendt_begivenhed: 'Beg. ukendt' } as const;
const RANK = { ikke_offentlig: 0, godkendte: 1, offentlig: 2 } as const;
function worst(a: keyof typeof RANK, b: keyof typeof RANK): keyof typeof RANK {
  return RANK[a] <= RANK[b] ? a : b;
}

/** Knapper i medlemstabellen: ret, afslut og fjern. */
export function bindMembers(box: HTMLElement, members: Membership[], ctx: Ctx, onChange: () => Promise<void>): void {
  box.addEventListener('click', (e) => {
    const b = (e.target as HTMLElement).closest('button[data-m]') as HTMLButtonElement | null;
    if (!b) return;
    const tr = b.closest('tr[data-mid]') as HTMLElement;
    const m = members.find((x) => String(x.id) === tr.dataset.mid);
    if (!m) return;
    const name = m.person?.name ?? m.group?.name ?? '';
    void ctx.guarded(async () => {
      if (b.dataset.m === 'edit' && (await editMembership(m, `${m.kind === 'band' ? 'Medlemskab' : 'Tilknytning'}: ${name}`))) { toast('Gemt'); await onChange(); }
      if (b.dataset.m === 'end' && (await endMembership(m, name))) { toast('Afsluttet – historikken er bevaret'); await onChange(); }
      if (b.dataset.m === 'remove') {
        if (!(await confirmDialog('Fjern helt?', `Brug kun "Fjern" til fejlregistreringer. Er ${name} stoppet, så brug "Afslut", så historikken bevares.`, 'Fjern', true))) return;
        await api(`/memberships/${m.kind}/${m.id}`, { method: 'DELETE' });
        toast('Fjernet');
        await onChange();
      }
    });
  });
}

/** Tilføj en eksisterende eller ny person som medlem. */
export async function addMember(kind: 'band' | 'organization', groupUid: string, groupName: string, createNew: boolean): Promise<boolean> {
  let personUid: string | undefined;
  let personName = '';
  if (!createNew) {
    const picked = await pickEntity(['person'], `Tilføj eksisterende person til ${groupName}`, { create: false });
    if (!picked?.uid) return false;
    personUid = picked.uid;
    personName = picked.name;
  }
  const nameField = createNew ? `<div class="field"><label for="m-name">Navn på den nye person *</label><input class="input" id="m-name" name="new_name" required autocomplete="off"></div>` : `<p style="margin-top:0"><b>${esc(personName)}</b></p>`;
  return formDialog(createNew ? `Ny person i ${groupName}` : `Medlemskab: ${personName}`, nameField + membershipFields(kind, null), 'Tilføj', async (form) => {
    let uid = personUid;
    if (createNew) {
      const created = await api<{ uid: string }>('/persons', { method: 'POST', body: { display_name: val(form, 'new_name'), visibility: val(form, 'visibility') } });
      uid = created.uid;
    }
    await api(`/memberships/${kind}`, { method: 'POST', body: { person: uid, group: groupUid, ...readMembership(form) } });
  }, { wide: true });
}

const reg = makeRegistry<BandListItem, Band>({
  key: 'bands',
  api: '/bands',
  title: 'Bands',
  one: 'band',
  article: 'et',
  def: 'bandet',
  searchPlaceholder: 'Band, tidligere navn, medlem, genre …',
  nav: 'letters',
  defaultSort: 'navn',
  sorts: [['navn', 'Navn'], ['seneste', 'Seneste fotografering'], ['foerste', 'Første fotografering'], ['begivenheder', 'Antal begivenheder'], ['billeder', 'Antal billeder'], ['dannet', 'Dannet'], ['oprettet', 'Oprettet'], ['aendret', 'Senest ændret']],
  filters: () => [
    ['kategori', 'category', categoryOptions(), 'Alle kategorier'],
    ['aktiv', 'active', '<option value="aktivt">Aktive bands</option><option value="oploest">Opløste bands</option>', 'Aktive og opløste'],
  ],
  headerButtons: () => '<button class="btn sm" type="button" data-action="concert">Registrér koncert</button>',
  onHeaderClick: (a) => { if (a === 'concert') void openConcert({}); },
  row: (b) => ({
    title: b.name,
    sub: b.match ? `<span class="match">${esc(b.match)}</span>` : esc([b.genre, membersText(b), b.dissolved_year ? `opløst ${b.dissolved_year}` : ''].filter(Boolean).join(', ') || ' '),
    meta: b.last_photo_date ? `${esc(b.last_photo_date.slice(0, 4))}<br>${b.event_count} beg.` : '',
    group: b.letter === '#' ? '0–9' : b.letter,
  }),
  view: renderBand,
  editForm: (b) => {
    const x = b!;
    return `<h2>Navn</h2>
      <div class="field"><label for="b-name">Navn *</label><input class="input" id="b-name" name="name" value="${esc(x.name)}" required></div>
      <div class="field"><label>Tidligere navne og andre stavemåder</label>${repeater('b-alias', x.aliases.map(aliasRow), aliasRow(), '+ Tilføj navn')}</div>
      <h2>Oplysninger</h2>
      <div class="grid-3">
        <div class="field"><label for="b-genre">Genre</label><input class="input" id="b-genre" name="genre" value="${esc(x.genre ?? '')}"></div>
        <div class="field"><label for="b-founded">Dannet (år)</label><input class="input" id="b-founded" name="founded_year" inputmode="numeric" value="${esc(x.founded_year ?? '')}"></div>
        <div class="field"><label for="b-diss">Opløst (år)</label><input class="input" id="b-diss" name="dissolved_year" inputmode="numeric" value="${esc(x.dissolved_year ?? '')}"></div>
      </div>
      <div class="field"><label for="b-country">Land</label><input class="input" id="b-country" name="country" list="b-countries" value="${esc(x.country ?? '')}" placeholder="Landekode, fx DK" style="max-width:160px"><datalist id="b-countries">${COMMON_COUNTRIES.map((c) => `<option value="${c}">${esc(countryName(c))}</option>`).join('')}</datalist></div>
      <h2>Kategorier og tags</h2>
      ${categoryChecks(x.categories.map((c) => c.uid))}
      <div class="field" style="margin-top:12px"><label for="b-tags">Tags</label><input class="input" id="b-tags" name="tags" value="${esc(x.tags.join(', '))}" placeholder="Adskil med komma"></div>
      <h2>Beskrivelse og noter</h2>
      <div class="field"><label for="b-desc">Kort offentlig beskrivelse</label><textarea class="input" id="b-desc" name="description_public" rows="3">${esc(x.description_public ?? '')}</textarea>
        <label class="check"><input type="checkbox" name="description_visible" ${x.description_visible ? 'checked' : ''}> Vis beskrivelsen udadtil (efter bandets synlighed)</label></div>
      <div class="field"><label for="b-notes">Interne noter</label><textarea class="input" id="b-notes" name="notes_internal" rows="3">${esc(x.notes_internal ?? '')}</textarea><div class="hint">Vises aldrig udadtil.</div></div>
      <h2>Billeder og synlighed</h2>
      ${limitInputs(x.image_limit, 'Arv betyder: begivenhedens grænse, ellers standarden. Grænsen gælder pr. begivenhed.')}
      <div class="field"><label>Synlighed</label>${seg('visibility', [['ikke_offentlig', 'Ikke-offentlig'], ['godkendte', 'Kun godkendte'], ['offentlig', 'Offentlig']], x.visibility)}</div>
      <label class="check"><input type="checkbox" name="basic_only" ${x.basic_only ? 'checked' : ''}> Vis kun basisoplysninger (navn, kategori og land)</label>`;
  },
  collect: (form) => ({
    name: val(form, 'name'),
    aliases: $$('[data-rep="alias"]', form).map((r) => ({ alias: (r.querySelector('input') as HTMLInputElement).value, type: (r.querySelector('select') as HTMLSelectElement).value })),
    genre: val(form, 'genre'), founded_year: val(form, 'founded_year') || null, dissolved_year: val(form, 'dissolved_year') || null,
    country: val(form, 'country'), categories: readCategories(form), tags: splitList(val(form, 'tags')),
    description_public: val(form, 'description_public'), description_visible: checked(form, 'description_visible'), notes_internal: val(form, 'notes_internal'),
    ...readLimit(form), visibility: segValue(form, 'visibility'), basic_only: checked(form, 'basic_only'),
  }),
  quickFields: () => `<div class="field" style="margin:0"><label for="bq-name">Bandets navn</label><input class="input" id="bq-name" name="name" autocomplete="off" required></div>
    <div class="grid-2" style="gap:8px"><div class="field" style="margin:0"><label for="bq-genre">Genre</label><input class="input" id="bq-genre" name="genre"></div>
    <div class="field" style="margin:0"><label for="bq-cat">Kategori</label><select class="input" id="bq-cat" name="cat1"><option value="">Ingen</option>${categoryOptions()}</select></div></div>`,
  quickCollect: (form) => ({ name: val(form, 'name'), genre: val(form, 'genre'), categories: val(form, 'cat1') ? [val(form, 'cat1')] : [] }),
  duplicates: (name, except) => api('/bands/duplicates', { query: { name, except } }),
});

export const renderBands = reg.render;

function membersText(b: BandListItem): string {
  if (b.members_current === 0 && b.members_former === 0) return '';
  return `${b.members_current} nuv.${b.members_former ? `, ${b.members_former} tidl.` : ''}`;
}

export function categoryOptions(): string {
  return store.categories.map((t) => `<option value="${esc(t.uid)}">${esc(t.name)}</option>` + (t.children ?? []).map((c) => `<option value="${esc(c.uid)}">   ${esc(c.name)}</option>`).join('')).join('');
}

/** "Udefra: 3 begivenheder offentligt, 5 for godkendte" – viser, at ikke-offentlige begivenheder ikke tæller med. */
export function outsideLine(gk: { events: number }, pub: { events: number }, admin: number): string {
  if (admin === gk.events && admin === pub.events) return '';
  return `<div class="hint" style="margin:6px 28px 0">Set udefra: ${pub.events} ${pub.events === 1 ? 'begivenhed' : 'begivenheder'} offentligt og ${gk.events} for godkendte brugere. Ikke-offentlige begivenheder og relationer tæller aldrig med udadtil.</div>`;
}

function renderBand(b: Band, box: HTMLElement, ctx: Ctx): void {
  const reload = () => ctx.refresh(b.uid);
  const facts = [
    b.genre ? `<span>${esc(b.genre)}</span>` : '',
    b.country ? `<span>${esc(countryName(b.country))}</span>` : '',
    b.founded_year ? `<span><b>Dannet</b>${b.founded_year}</span>` : '',
    b.dissolved_year ? `<span><b>Opløst</b>${b.dissolved_year}</span>` : '',
    `<span><b>Billedgrænse</b>${esc(limitLabel(b.image_limit))}</span>`,
    visBadge(b.visibility), b.basic_only ? '<span class="badge">kun basisoplysninger</span>' : '', b.deleted ? '' : shareSlot('band', b.uid, b.visibility),
  ].join('');
  const aka = b.aliases.map((a) => `${a.type === 'tidligere_navn' ? 'Tidligere navn' : 'Også'}: ${esc(a.alias)}`).join(' · ');
  const c = b.counts.admin;
  box.innerHTML = `
    ${detailHead({ kicker: esc(b.categories.map((x) => x.name).join(', ') || 'Band'), name: b.name, aka, facts, avatar: avatar(b.images, initials(b.name)), actions: std(b, b.deleted ? '' : previewLink('band', b.slug) + '<button class="btn sm primary" type="button" data-act="concert">Registrér koncert</button>') })}
    <div class="stats-strip">
      <div><b>${c.events}</b><span>Begivenheder</span></div><div><b>${c.images}</b><span>Bandbilleder</span></div>
      <div><b>${esc(fmtSortDate(c.first_photo))}</b><span>Første</span></div><div><b>${esc(fmtSortDate(c.last_photo))}</b><span>Seneste</span></div>
    </div>
    ${outsideLine(b.counts.gk, b.counts.pub, c.events)}
    <div class="section" id="b-members">
      <div class="section-h"><h2>Medlemmer</h2><span style="display:flex;gap:6px">${b.deleted ? '' : '<button class="btn sm" type="button" data-act="add-existing">+ Eksisterende person</button><button class="btn sm" type="button" data-act="add-new">+ Ny person</button>'}</span></div>
      ${memberRows(b.members, 'band')}
      <div class="note" style="margin-top:10px;font-size:12.5px">At bandet er fotograferet, gør ikke medlemmerne individuelt fotograferede. Markér dem på den enkelte begivenhed.</div>
    </div>
    <div class="section">
      <div class="section-h"><h2>Fotograferede begivenheder (${b.events.length})</h2></div>
      ${b.events.length === 0 ? '<p class="muted" style="margin:4px 0">Ingen endnu. Brug “Registrér koncert”, eller tilføj bandet på en begivenhed.</p>' : `<div class="tbl-wrap"><table class="t"><thead><tr><th>Dato</th><th>Begivenhed</th><th>Individuelt fotograferede medlemmer</th><th>Grænse</th><th>Synlighed</th></tr></thead><tbody>
        ${b.events.map((e) => `<tr><td class="num" style="white-space:nowrap">${esc(e.event.date_label ?? '—')}</td>
          <td><a href="${esc(config.base + 'begivenheder/' + e.event.uid)}" data-link="begivenheder/${esc(e.event.uid)}"><b>${esc(e.event.name)}</b></a>${e.location ? `<div class="muted" style="font-size:12px">${esc(e.location)}</div>` : ''}${e.event.deleted ? ' <span class="badge">papirkurv</span>' : ''}</td>
          <td>${esc((e.individual_members ?? []).join(', ') || '—')}</td><td class="num">${esc(limitLabel(e.image_limit))}</td><td>${visCell(e.visibility, e.effective)}</td></tr>`).join('')}
      </tbody></table></div>`}
    </div>
    ${profileImages(b.images, b.deleted)}
    ${linksSection(b.archive_links, b.deleted)}
    ${b.tags.length ? `<div class="section"><dl class="dl">${dlRow('Tags', b.tags.join(', '))}</dl></div>` : ''}
    ${textSection('Beskrivelse', b.description_public, b.description_visible ? visBadge(b.visibility) : visBadge('ikke_offentlig'))}
    ${textSection('Interne noter', b.notes_internal, '<span class="muted" style="font-size:12px">Vises aldrig udadtil</span>')}
    ${stamp(b)}`;
  bindMembers(box.querySelector('#b-members') as HTMLElement, b.members, ctx, reload);
  bindProfileImages(box, 'band', { uid: b.uid, name: b.name }, reload);
  bindLinks(box, 'band', b.uid, b.name, reload, ctx.guarded);
  box.querySelector('[data-act="concert"]')?.addEventListener('click', () => void openConcert({ band: { uid: b.uid, name: b.name } }));
  box.querySelector('[data-act="add-existing"]')?.addEventListener('click', () => void ctx.guarded(async () => { if (await addMember('band', b.uid, b.name, false)) { toast('Medlemmet er tilføjet'); await reload(); } }));
  box.querySelector('[data-act="add-new"]')?.addEventListener('click', () => void ctx.guarded(async () => { if (await addMember('band', b.uid, b.name, true)) { toast('Personen er oprettet og tilføjet'); await reload(); } }));
}
