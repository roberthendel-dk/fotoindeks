// Motiver: genrefotos, steder, bygninger, natur og stemninger – billeder, der ikke handler om en bestemt person.
import { api, type Motif, type MotifListItem } from '../api.js';
import { $$, esc, initials } from '../util.js';
import { toast, visBadge } from '../ui.js';
import { store } from '../main.js';
import { checked, seg, segValue, splitList, val } from '../rel.js';
import { detailHead, dlRow, makeRegistry, repeater, stamp, std, textSection, type Ctx } from './registry.js';
import { bindLinks, linksSection } from './links.js';
import { bindMissing, editImage, imageGrid, imgTag, looseUpload } from './images.js';
import { shareSlot } from '../share.js';

const aliasRow = (a = '') => `<div class="rep-row" data-rep="alias" style="grid-template-columns:1fr auto"><input class="input" name="alias" value="${esc(a)}" aria-label="Andet navn"><button type="button" class="btn sm ghost" data-remove>Fjern</button></div>`;

function typeOptions(selected = ''): string {
  return (store.meta?.motif_types ?? []).map((t) => `<option value="${esc(t.id)}" ${t.id === selected ? 'selected' : ''}>${esc(t.name)}</option>`).join('');
}

const reg = makeRegistry<MotifListItem, Motif>({
  key: 'motiver',
  api: '/motifs',
  title: 'Motiver',
  one: 'motiv',
  article: 'et',
  def: 'motivet',
  searchPlaceholder: 'Motiv, sted eller emne …',
  nav: 'letters',
  defaultSort: 'navn',
  sorts: [['navn', 'Navn'], ['type', 'Type'], ['billeder', 'Antal billeder'], ['oprettet', 'Oprettet'], ['aendret', 'Senest ændret']],
  filters: () => [['type', 'type', typeOptions(), 'Alle typer']],
  row: (m) => ({
    title: m.name,
    sub: m.match ? `<span class="match">${esc(m.match)}</span>` : esc([m.type_name, m.place].filter(Boolean).join(', ')),
    meta: m.image_count ? `${m.image_count} bill.` : '',
    group: m.letter === '#' ? '0–9' : m.letter,
  }),
  view: renderMotif,
  editForm: (m) => {
    const x = m!;
    return `<h2>Navn og type</h2>
      <div class="field"><label for="m-name">Navn *</label><input class="input" id="m-name" name="name" value="${esc(x.name)}" required></div>
      <div class="field"><label>Andre navne</label>${repeater('m-alias', x.aliases.map(aliasRow), aliasRow(), '+ Tilføj navn')}</div>
      <div class="grid-2">
        <div class="field"><label for="m-type">Type</label><select class="input" id="m-type" name="type">${typeOptions(x.type)}</select></div>
        <div class="field"><label for="m-place">Sted</label><input class="input" id="m-place" name="place" value="${esc(x.place ?? '')}" placeholder="Fx Næstved bymidte"></div>
      </div>
      <div class="field"><label for="m-tags">Emneord (tags)</label><input class="input" id="m-tags" name="tags" value="${esc(x.tags.join(', '))}" placeholder="Adskil med komma"></div>
      <h2>Beskrivelse og noter</h2>
      <div class="field"><label for="m-desc">Kort offentlig beskrivelse</label><textarea class="input" id="m-desc" name="description_public" rows="3">${esc(x.description_public ?? '')}</textarea>
        <label class="check"><input type="checkbox" name="description_visible" ${x.description_visible ? 'checked' : ''}> Vis beskrivelsen udadtil</label></div>
      <div class="field"><label for="m-notes">Interne noter</label><textarea class="input" id="m-notes" name="notes_internal" rows="3">${esc(x.notes_internal ?? '')}</textarea></div>
      <h2>Synlighed</h2>
      <div class="field">${seg('visibility', [['ikke_offentlig', 'Ikke-offentlig'], ['godkendte', 'Kun godkendte'], ['offentlig', 'Offentlig']], x.visibility)}
        <div class="hint">Motivets synlighed. Hvert billede har sin egen synlighed – et billede vises kun, hvis både billedet og motivet må ses.</div></div>`;
  },
  collect: (form) => ({
    name: val(form, 'name'),
    aliases: $$('[data-rep="alias"] input', form).map((i) => (i as HTMLInputElement).value),
    type: val(form, 'type'), place: val(form, 'place'), tags: splitList(val(form, 'tags')),
    description_public: val(form, 'description_public'), description_visible: checked(form, 'description_visible'), notes_internal: val(form, 'notes_internal'),
    visibility: segValue(form, 'visibility'),
  }),
  quickFields: () => `<div class="field" style="margin:0"><label for="mq-name">Navn</label><input class="input" id="mq-name" name="name" autocomplete="off" required placeholder="Fx Politibiler"></div>
    <div class="grid-2" style="gap:8px"><div class="field" style="margin:0"><label for="mq-type">Type</label><select class="input" id="mq-type" name="type">${typeOptions('genre')}</select></div>
    <div class="field" style="margin:0"><label for="mq-place">Sted</label><input class="input" id="mq-place" name="place"></div></div>`,
  quickCollect: (form) => ({ name: val(form, 'name'), type: val(form, 'type'), place: val(form, 'place') }),
  duplicates: (name, except) => api('/motifs/duplicates', { query: { name, except } }),
});

export const renderMotifs = reg.render;

function renderMotif(m: Motif, box: HTMLElement, ctx: Ctx): void {
  const reload = () => ctx.refresh(m.uid);
  const imgs = m.images.items;
  const cover = imgs.find((i) => i.uid === m.images.primary) ?? imgs[0];
  const facts = [`<span>${esc(m.type_name)}</span>`, m.place ? `<span>${esc(m.place)}</span>` : '', `<span><b>Billeder</b>${imgs.length}</span>`, visBadge(m.visibility), m.deleted ? '' : shareSlot('motif', m.uid, m.visibility)].join('');
  const preview = m.deleted ? '' : `<a class="btn sm ghost" href="/motiv/${encodeURIComponent(m.slug)}/" target="_blank" rel="noopener">Se i preview</a>`;
  box.innerHTML = `
    ${detailHead({ kicker: 'Motiv', name: m.name, aka: m.aliases.map((a) => 'Også: ' + esc(a)).join(' · '), facts, initials: initials(m.name), avatar: cover ? `<div class="av big photo ithumb" aria-hidden="true">${imgTag(cover, 'lille')}</div>` : undefined, actions: std(m, preview) })}
    <div class="section" id="mo-images">
      <div class="section-h"><h2>Billeder (${imgs.length})</h2>${m.deleted ? '' : '<button class="btn sm" type="button" data-act="upload">+ Tilføj billeder</button>'}</div>
      ${imgs.length ? imageGrid(imgs, { primary: m.images.primary, star: !m.deleted }) : '<p class="muted" style="margin:4px 0">Ingen billeder endnu. Upload her, eller markér et eksisterende billede med motivet (klik på billedet → + Markér).</p>'}
    </div>
    ${linksSection(m.archive_links, m.deleted)}
    ${m.tags.length ? `<div class="section"><dl class="dl">${dlRow('Emneord', m.tags.join(', '))}</dl></div>` : ''}
    ${textSection('Beskrivelse', m.description_public, m.description_visible ? visBadge(m.visibility) : visBadge('ikke_offentlig'))}
    ${textSection('Interne noter', m.notes_internal, '<span class="muted" style="font-size:12px">Vises aldrig udadtil</span>')}
    ${stamp(m)}`;
  const sec = box.querySelector('#mo-images') as HTMLElement;
  bindMissing(sec);
  sec.addEventListener('click', (e) => {
    const t = e.target as HTMLElement;
    if (t.closest('[data-act="upload"]')) {
      void ctx.guarded(async () => { const n = await looseUpload({ uid: m.uid, name: m.name }); if (n) { toast(`${n} ${n === 1 ? 'billede' : 'billeder'} tilføjet`); await reload(); } });
      return;
    }
    const star = t.closest('[data-star]') as HTMLElement | null;
    if (star) {
      const uid = star.dataset.star!;
      void ctx.guarded(async () => {
        await api('/primary-image', { method: 'PUT', body: { kind: 'motif', target: m.uid, image: uid === m.images.primary ? null : uid } });
        toast(uid === m.images.primary ? 'Forsidebilledet er fjernet' : 'Forsidebilledet er valgt');
        await reload();
      });
      return;
    }
    const im = t.closest('[data-img]') as HTMLElement | null;
    if (im) void editImage(im.dataset.img!).then((ok) => { if (ok) void reload(); }).catch((err: Error) => toast(err.message, true));
  });
  bindLinks(box, 'motif', m.uid, m.name, reload, ctx.guarded);
}
