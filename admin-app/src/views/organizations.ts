// Organisationer: klubber, landshold, partier, virksomheder, institutioner, medier m.m.
import { api, config, type OrgListItem, type Organization } from '../api.js';
import { $$, COMMON_COUNTRIES, countryName, esc, initials } from '../util.js';
import { toast, visBadge } from '../ui.js';
import { store } from '../main.js';
import { categoryChecks, checked, readCategories, seg, segValue, splitList, val, visCell } from '../rel.js';
import { detailHead, dlRow, makeRegistry, repeater, stamp, std, textSection, type Ctx } from './registry.js';
import { addMember, bindMembers, categoryOptions, memberRows } from './bands.js';
import { bindLinks, linksSection } from './links.js';
import { shareSlot } from '../share.js';

const aliasRow = (a = '') => `<div class="rep-row" data-rep="alias" style="grid-template-columns:1fr auto"><input class="input" name="alias" value="${esc(a)}" aria-label="Andet navn"><button type="button" class="btn sm ghost" data-remove>Fjern</button></div>`;

function typeOptions(selected: number | null = null): string {
  return (store.meta?.organization_types ?? []).map((t) => `<option value="${t.id}" ${t.id === selected ? 'selected' : ''}>${esc(t.name)}</option>`).join('');
}

const reg = makeRegistry<OrgListItem, Organization>({
  key: 'organisationer',
  api: '/organizations',
  title: 'Organisationer',
  one: 'organisation',
  article: 'en',
  def: 'organisationen',
  searchPlaceholder: 'Klub, parti, virksomhed, by …',
  nav: 'letters',
  defaultSort: 'navn',
  sorts: [['navn', 'Navn'], ['type', 'Type'], ['oprettet', 'Oprettet'], ['aendret', 'Senest ændret']],
  filters: () => [
    ['type', 'type', typeOptions(), 'Alle typer'],
    ['kategori', 'category', categoryOptions(), 'Alle kategorier'],
  ],
  row: (o) => ({
    title: o.name,
    sub: o.match ? `<span class="match">${esc(o.match)}</span>` : esc([o.type, o.city, o.members_current ? `${o.members_current} pers.` : ''].filter(Boolean).join(', ') || ' '),
    meta: o.event_count ? `${o.event_count} beg.` : '',
    group: o.letter === '#' ? '0–9' : o.letter,
  }),
  view: renderOrg,
  editForm: (o) => {
    const x = o!;
    return `<h2>Navn og type</h2>
      <div class="field"><label for="o-name">Navn *</label><input class="input" id="o-name" name="name" value="${esc(x.name)}" required></div>
      <div class="field"><label>Andre navne og forkortelser</label>${repeater('o-alias', x.aliases.map(aliasRow), aliasRow(), '+ Tilføj navn')}</div>
      <div class="grid-3">
        <div class="field"><label for="o-type">Type</label><select class="input" id="o-type" name="type"><option value="">Ingen</option>${typeOptions(x.type?.id ?? null)}</select></div>
        <div class="field"><label for="o-city">By</label><input class="input" id="o-city" name="city" value="${esc(x.city ?? '')}"></div>
        <div class="field"><label for="o-country">Land</label><input class="input" id="o-country" name="country" list="o-countries" value="${esc(x.country ?? '')}" placeholder="Fx DK"><datalist id="o-countries">${COMMON_COUNTRIES.map((c) => `<option value="${c}">${esc(countryName(c))}</option>`).join('')}</datalist></div>
      </div>
      <h2>Kategorier og tags</h2>
      ${categoryChecks(x.categories.map((c) => c.uid))}
      <div class="field" style="margin-top:12px"><label for="o-tags">Tags</label><input class="input" id="o-tags" name="tags" value="${esc(x.tags.join(', '))}" placeholder="Adskil med komma"></div>
      <h2>Beskrivelse og noter</h2>
      <div class="field"><label for="o-desc">Kort offentlig beskrivelse</label><textarea class="input" id="o-desc" name="description_public" rows="3">${esc(x.description_public ?? '')}</textarea>
        <label class="check"><input type="checkbox" name="description_visible" ${x.description_visible ? 'checked' : ''}> Vis beskrivelsen udadtil</label></div>
      <div class="field"><label for="o-notes">Interne noter</label><textarea class="input" id="o-notes" name="notes_internal" rows="3">${esc(x.notes_internal ?? '')}</textarea></div>
      <h2>Synlighed</h2>
      <div class="field">${seg('visibility', [['ikke_offentlig', 'Ikke-offentlig'], ['godkendte', 'Kun godkendte'], ['offentlig', 'Offentlig']], x.visibility)}</div>
      <label class="check"><input type="checkbox" name="basic_only" ${x.basic_only ? 'checked' : ''}> Vis kun basisoplysninger (navn, kategori og land)</label>`;
  },
  collect: (form) => ({
    name: val(form, 'name'),
    aliases: $$('[data-rep="alias"] input', form).map((i) => (i as HTMLInputElement).value),
    type: val(form, 'type') || null, city: val(form, 'city'), country: val(form, 'country'),
    categories: readCategories(form), tags: splitList(val(form, 'tags')),
    description_public: val(form, 'description_public'), description_visible: checked(form, 'description_visible'), notes_internal: val(form, 'notes_internal'),
    visibility: segValue(form, 'visibility'), basic_only: checked(form, 'basic_only'),
  }),
  quickFields: () => `<div class="field" style="margin:0"><label for="oq-name">Navn</label><input class="input" id="oq-name" name="name" autocomplete="off" required></div>
    <div class="grid-2" style="gap:8px"><div class="field" style="margin:0"><label for="oq-type">Type</label><select class="input" id="oq-type" name="type"><option value="">Ingen</option>${typeOptions()}</select></div>
    <div class="field" style="margin:0"><label for="oq-city">By</label><input class="input" id="oq-city" name="city"></div></div>`,
  quickCollect: (form) => ({ name: val(form, 'name'), type: val(form, 'type') || null, city: val(form, 'city') }),
  duplicates: (name, except) => api('/organizations/duplicates', { query: { name, except } }),
});

export const renderOrganizations = reg.render;

function renderOrg(o: Organization, box: HTMLElement, ctx: Ctx): void {
  const reload = () => ctx.refresh(o.uid);
  const facts = [o.type ? `<span>${esc(o.type.name)}</span>` : '', o.city ? `<span>${esc(o.city)}</span>` : '', o.country ? `<span>${esc(countryName(o.country))}</span>` : '', visBadge(o.visibility), o.basic_only ? '<span class="badge">kun basisoplysninger</span>' : '', o.deleted ? '' : shareSlot('organization', o.uid, o.visibility)].join('');
  box.innerHTML = `
    ${detailHead({ kicker: esc(o.categories.map((x) => x.name).join(', ') || 'Organisation'), name: o.name, aka: o.aliases.map((a) => 'Også: ' + esc(a)).join(' · '), facts, initials: initials(o.name), actions: std(o) })}
    <div class="section" id="o-members">
      <div class="section-h"><h2>Personer (${o.members.length})</h2><span style="display:flex;gap:6px">${o.deleted ? '' : '<button class="btn sm" type="button" data-act="add-existing">+ Eksisterende person</button><button class="btn sm" type="button" data-act="add-new">+ Ny person</button>'}</span></div>
      ${memberRows(o.members, 'organization')}
    </div>
    <div class="section">
      <div class="section-h"><h2>Begivenheder (${o.events.length})</h2></div>
      ${o.events.length === 0 ? '<p class="muted" style="margin:4px 0">Ingen endnu. Tilføj organisationen som deltager på en begivenhed.</p>' : `<div class="tbl-wrap"><table class="t"><thead><tr><th>Dato</th><th>Begivenhed</th><th>Synlighed</th></tr></thead><tbody>
        ${o.events.map((e) => `<tr><td class="num" style="white-space:nowrap">${esc(e.event.date_label ?? '—')}</td><td><a href="${esc(config.base + 'begivenheder/' + e.event.uid)}" data-link="begivenheder/${esc(e.event.uid)}"><b>${esc(e.event.name)}</b></a></td><td>${visCell(e.visibility, e.effective)}</td></tr>`).join('')}
      </tbody></table></div>`}
    </div>
    ${linksSection(o.archive_links, o.deleted)}
    ${o.tags.length ? `<div class="section"><dl class="dl">${dlRow('Tags', o.tags.join(', '))}</dl></div>` : ''}
    ${textSection('Beskrivelse', o.description_public, o.description_visible ? visBadge(o.visibility) : visBadge('ikke_offentlig'))}
    ${textSection('Interne noter', o.notes_internal, '<span class="muted" style="font-size:12px">Vises aldrig udadtil</span>')}
    ${stamp(o)}`;
  bindMembers(box.querySelector('#o-members') as HTMLElement, o.members, ctx, reload);
  bindLinks(box, 'organization', o.uid, o.name, reload, ctx.guarded);
  box.querySelector('[data-act="add-existing"]')?.addEventListener('click', () => void ctx.guarded(async () => { if (await addMember('organization', o.uid, o.name, false)) { toast('Tilføjet'); await reload(); } }));
  box.querySelector('[data-act="add-new"]')?.addEventListener('click', () => void ctx.guarded(async () => { if (await addMember('organization', o.uid, o.name, true)) { toast('Personen er oprettet og tilføjet'); await reload(); } }));
}
