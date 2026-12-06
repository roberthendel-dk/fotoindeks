// Billeder: håndtering pr. profil og begivenhed (upload, genbrug, markeringer, grænse, rækkefølge, primært billede),
// galleri på begivenheden og redigering af et enkelt billede.
import { pickFromLibrary, type LibraryPick } from './library.js';
import { api, config, importLibraryImage, uploadImage, type ArchiveLink, type EventDetail, type Image, type LimitStatus, type TargetImages, type Visibility } from '../api.js';
import { $, $$, esc } from '../util.js';
import { confirmDialog, toast, VIS_LABEL, visBadge } from '../ui.js';
import { bindLimit, dateInputs, formDialog, limitInputs, pickEntity, readDate, readLimit, splitList, val, visSelect } from '../rel.js';

type Kind = 'person' | 'band';
const RANK: Record<Visibility, number> = { ikke_offentlig: 0, godkendte: 1, offentlig: 2 };

/** Billede med pladsholder, hvis filen mangler (CSP tillader ikke inline-handlers, så fejl fanges på roden). */
export function imgTag(img: Image, size: 'lille' | 'mellem' | 'stor' = 'lille', alt = ''): string {
  return `<img src="${esc(abs(img.url[size]))}" alt="${esc(alt || img.caption || '')}" loading="lazy" decoding="async" width="${img.width || ''}" height="${img.height || ''}">`;
}

function abs(u: string): string {
  return u.startsWith('/') ? u : '/' + u;
}

/** Markerer billeder, der ikke kan hentes, med "Billedet mangler". */
export function bindMissing(root: HTMLElement): void {
  root.addEventListener('error', (e) => {
    const t = e.target as HTMLElement;
    if (t.tagName === 'IMG') t.closest('.ithumb, .gthumb')?.classList.add('missing');
  }, true);
}

export function limitText(l: LimitStatus | null | undefined): string {
  if (!l) return '';
  return l.limit === null ? `${l.count} / ingen grænse` : `${l.count} / ${l.limit}`;
}

// ---------------------------------------------------------------- Billedhåndtering for én profil ved én begivenhed

interface Item { img: Image; persons: Set<string>; bands: Set<string>; names: Map<string, string>; visibility: Visibility; changed: boolean }

export async function openImageManager(kind: Kind, target: { uid: string; name: string }, event: { uid: string; name: string }): Promise<boolean> {
  // Profilen giver billederne i profilens rækkefølge og det primære billede.
  const [evd, limit, profile] = await Promise.all([
    api<EventDetail>('/events/' + event.uid),
    api<LimitStatus>('/limits', { query: { kind, target: target.uid, event: event.uid } }),
    api<{ images: TargetImages }>((kind === 'person' ? '/persons/' : '/bands/') + target.uid),
  ]);
  const primary = profile.images.primary;
  const ordered = profile.images.groups.find((g) => g.event?.uid === event.uid)?.images ?? [];

  const items = new Map<string, Item>();
  const mk = (img: Image): Item => ({ img, persons: new Set(img.persons.map((p) => p.uid)), bands: new Set(img.bands.map((b) => b.uid)), names: new Map([...img.persons, ...img.bands].map((x) => [x.uid, x.name])), visibility: img.visibility, changed: false });
  for (const img of ordered) items.set(img.uid, mk(img));
  let order = ordered.map((i) => i.uid);
  const removed = new Map<string, Item>(); // billeder, profilen fjernes fra
  let primaryUid = primary;
  let link: { uid: string; title: string } | null = null;
  const shown = profile.images.shown_per_event;
  // Grænser for alle markerede ved begivenheden (til tællerne på mærkaterne).
  const limits = new Map<string, number | null>();
  for (const p of evd.persons) limits.set(p.person.uid, p.limit.limit);
  for (const b of evd.bands) limits.set(b.band.uid, b.limit.limit);
  limits.set(target.uid, limit.limit);
  // Antal billeder ved begivenheden pr. person/band uden for denne dialog.
  const eventImages = evd.images;
  const baseCount = (uid: string) => eventImages.filter((i) => !items.has(i.uid) && !removed.has(i.uid) && (i.persons.some((p) => p.uid === uid) || i.bands.some((b) => b.uid === uid))).length;
  const countFor = (uid: string) => baseCount(uid) + [...items.values(), ...removed.values()].filter((it) => it.persons.has(uid) || it.bands.has(uid)).length;
  const reuse = () => eventImages.filter((i) => !items.has(i.uid));

  const limitHint = `Gælder nu: ${limit.limit === null ? 'ingen grænse' : limit.limit} (${limit.label}). Lag: ${limit.levels.map((l) => `${({ ved_begivenhed: `${target.name} ved ${event.name}`, person: target.name, band: target.name, begivenhed: event.name, standard: 'standard' } as Record<string, string>)[l.level]}: ${l.mode === 'arv' ? 'arv' : l.mode === 'ubegraenset' ? 'ingen grænse' : l.value}`).join(', ')}.`;
  const levelMine = limit.levels[0];

  const body = `
    <div class="im-head"><div><b>${esc(target.name)}</b> ved ${esc(event.name)}</div><div class="im-count" id="im-count"></div></div>
    <details class="im-limit"><summary>Billedgrænse for ${esc(target.name)} ved denne begivenhed</summary>
      ${limitInputs({ mode: levelMine.mode, value: levelMine.value }, limitHint + ' At sænke grænsen sletter ingen billeder.')}</details>
    <label class="drop" id="im-drop"><input type="file" id="im-files" accept="image/jpeg,image/png,image/webp" multiple hidden>
      <b>Træk billeder hertil, eller vælg filer</b><span class="muted">JPEG, PNG og WebP. Upload én version, fx 1600–2000 px. WordPress laver selv de mindre størrelser, og GPS-data fjernes.</span>
      <span class="muted">Nye billeder får synligheden ${visSelect('im-newvis', config.defaultVisibility, 'Synlighed for nye billeder')}</span></label>
    <div class="lib-row"><button type="button" class="btn" id="im-lib">Vælg fra mediebiblioteket …</button><span class="muted">Hent billeder, der allerede ligger i WordPress.</span></div>
    <div class="hint">Rækkefølgen bestemmer, hvilke billeder profilen viser først (${shown} vises, resten under “Vis alle”). Træk for at flytte, eller brug pilene.</div>
    <div class="igrid" id="im-grid" role="list" aria-label="Billeder af ${esc(target.name)}"></div>
    <div id="im-uploads" class="igrid"></div>
    <details class="im-reuse" id="im-reuse-box"><summary id="im-reuse-sum"></summary><div class="igrid small" id="im-reuse"></div></details>
    <div class="field" style="margin-top:12px"><label>Link til originalerne i Jottacloud (valgfrit, gælder alle billeder her)</label>
      <div style="display:flex;gap:6px;align-items:center;flex-wrap:wrap"><span id="im-link" class="muted">Uændret</span><button type="button" class="btn sm" id="im-link-pick">Vælg link …</button><button type="button" class="btn sm ghost" id="im-link-clear" hidden>Fjern</button></div></div>
    <div class="hint">Ændringer gemmes samlet. Fejler en regel, gemmes ingen af markeringerne. Uploadede billeder er allerede gemt.</div>`;

  let uploaded = 0;
  const saved = await formDialog(`Billeder: ${target.name} · ${event.name}`, body, 'Gem billeder', async (form) => {
    const lim = readLimit(form);
    if (lim.image_limit_mode !== levelMine.mode || (lim.image_limit ?? '') !== String(levelMine.value ?? '')) {
      await api(`/events/${event.uid}/${kind === 'person' ? 'persons' : 'bands'}`, { method: 'POST', body: { [kind]: target.uid, ...lim } });
    }
    const batch = [...items.values(), ...removed.values()].filter((it) => it.changed || link).map((it) => ({ uid: it.img.uid, persons: [...it.persons], bands: [...it.bands], visibility: it.visibility }));
    if (batch.length) await api('/images/batch', { method: 'POST', body: { items: batch, common: link ? { archive_link: link.uid } : {} } });
    if (order.length) await api('/images/order', { method: 'POST', body: { kind, target: target.uid, images: order } });
    if (primaryUid !== primary) await api('/primary-image', { method: 'PUT', body: { kind, target: target.uid, image: primaryUid } });
  }, {
    wide: true,
    onOpen: (form) => {
      bindLimit(form);
      bindMissing(form);
      const grid = $('#im-grid', form) as HTMLElement;
      const render = () => {
        const n = countFor(target.uid);
        const lim = limits.get(target.uid) ?? null;
        ($('#im-count', form) as HTMLElement).innerHTML = `<b class="num">${n} / ${lim === null ? 'ingen grænse' : lim}</b> <span class="muted">${esc(limit.label)}</span>${lim !== null && n > lim ? ' <span class="badge warn">over grænsen</span>' : ''}`;
        grid.innerHTML = order.length === 0 ? '<p class="muted">Ingen billeder endnu.</p>' : order.map((uid, i) => tile(items.get(uid)!, i)).join('');
        const rs = reuse();
        ($('#im-reuse-sum', form) as HTMLElement).textContent = `Genbrug billede fra begivenheden (${rs.length})`;
        ($('#im-reuse-box', form) as HTMLElement).hidden = rs.length === 0;
        ($('#im-reuse', form) as HTMLElement).innerHTML = rs.map((img) => `<button type="button" class="itile pick" data-reuse="${esc(img.uid)}" title="Tilføj ${esc(target.name)} til billedet"><span class="ithumb">${imgTag(img)}</span><span class="muted" style="font-size:11px">${esc([...img.persons, ...img.bands].map((x) => x.name).join(', ') || 'Ingen markeret')}</span></button>`).join('');
      };
      const tile = (it: Item, i: number) => {
        const tags = [...it.persons, ...it.bands].map((uid) => {
          const n = countFor(uid);
          const l = limits.get(uid);
          const over = l !== undefined && l !== null && n > l;
          return `<span class="chip ${over ? 'over' : ''}" title="${over ? 'Over grænsen ved begivenheden' : ''}">${esc(it.names.get(uid) ?? '')} <span class="num muted">${n}/${l === null || l === undefined ? '∞' : l}</span>${uid === target.uid ? '' : `<button type="button" data-untag="${esc(uid)}" aria-label="Fjern ${esc(it.names.get(uid) ?? '')} fra billedet">×</button>`}</span>`;
        }).join('');
        const overNames = [...it.persons, ...it.bands].filter((uid) => { const l = limits.get(uid); return l !== undefined && l !== null && countFor(uid) > l; });
        return `<div class="itile ${uid0(it) === primaryUid ? 'primary' : ''}" draggable="true" data-uid="${esc(it.img.uid)}" role="listitem">
          <div class="ithumb">${imgTag(it.img)}<span class="pos">${i + 1}</span>
            <button type="button" class="star" data-primary aria-pressed="${uid0(it) === primaryUid}" title="${uid0(it) === primaryUid ? 'Primært billede' : 'Gør til primært billede'}">★</button></div>
          <div class="ibody">
            <div style="display:flex;gap:6px;align-items:center">${visSelect('vis-' + it.img.uid, it.visibility, 'Synlighed for billedet')}${it.img.event && RANK[it.img.event.visibility] < RANK[it.visibility] ? `<span class="muted" style="font-size:11px">gælder: ${esc(VIS_LABEL[it.img.event.visibility].toLowerCase())}</span>` : ''}</div>
            <div class="chips">${tags}<button type="button" class="chip add" data-tag aria-label="Markér flere på billedet">+</button></div>
            ${overNames.length ? `<div class="note warn" style="font-size:12px;margin:0">${overNames.map((u) => `${esc(it.names.get(u) ?? '')} er over grænsen ved ${esc(event.name)}.`).join(' ')} Sænk antallet, eller hæv grænsen.</div>` : ''}
            <div class="imove"><button type="button" class="btn sm ghost" data-move="-1" aria-label="Flyt frem">←</button><button type="button" class="btn sm ghost" data-move="1" aria-label="Flyt tilbage">→</button>
              <button type="button" class="btn sm ghost" data-edit>Detaljer</button><button type="button" class="btn sm ghost" data-remove-profile>Fjern fra ${esc(target.name)}</button></div>
          </div></div>`;
      };
      const uid0 = (it: Item) => it.img.uid;
      render();

      // Klik i gitteret.
      grid.addEventListener('click', (e) => {
        const t = e.target as HTMLElement;
        const tileEl = t.closest('.itile') as HTMLElement | null;
        if (!tileEl) return;
        const uid = tileEl.dataset.uid as string;
        const it = items.get(uid)!;
        if (t.closest('[data-primary]')) { primaryUid = primaryUid === uid ? null : uid; render(); }
        const mv = t.closest('[data-move]') as HTMLElement | null;
        if (mv) {
          const i = order.indexOf(uid);
          const j = Math.max(0, Math.min(order.length - 1, i + Number(mv.dataset.move)));
          order.splice(i, 1);
          order.splice(j, 0, uid);
          render();
          ($(`.itile[data-uid="${uid}"] [data-move="${mv.dataset.move}"]`, grid) as HTMLElement | null)?.focus();
        }
        const un = t.closest('[data-untag]') as HTMLElement | null;
        if (un) { it.persons.delete(un.dataset.untag!); it.bands.delete(un.dataset.untag!); it.changed = true; render(); }
        if (t.closest('[data-remove-profile]')) {
          (kind === 'person' ? it.persons : it.bands).delete(target.uid);
          it.changed = true;
          items.delete(uid);
          removed.set(uid, it);
          order = order.filter((x) => x !== uid);
          if (primaryUid === uid) primaryUid = null;
          render();
        }
        if (t.closest('[data-tag]')) {
          void pickEntity(['person', 'band'], 'Markér på billedet', { exclude: [...it.persons, ...it.bands], hint: 'Ét billede kan markeres med mange personer og bands. Grænsen tjekkes, når du gemmer.' }).then((p) => {
            if (!p?.uid) return;
            (p.type === 'band' ? it.bands : it.persons).add(p.uid);
            it.names.set(p.uid, p.name);
            if (!limits.has(p.uid)) void api<LimitStatus>('/limits', { query: { kind: p.type, target: p.uid, event: event.uid } }).then((l) => { limits.set(p.uid!, l.limit); render(); });
            it.changed = true;
            render();
          });
        }
        if (t.closest('[data-edit]')) void editImage(uid).then((ok) => { if (ok) toast('Billedet er gemt'); });
      });
      grid.addEventListener('change', (e) => {
        const sel = e.target as HTMLSelectElement;
        if (!sel.name.startsWith('vis-')) return;
        const it = items.get(sel.name.slice(4));
        if (it) { it.visibility = sel.value as Visibility; it.changed = true; render(); }
      });
      // Træk og slip i rækkefølgen.
      let dragging = '';
      grid.addEventListener('dragstart', (e) => { dragging = ((e.target as HTMLElement).closest('.itile') as HTMLElement)?.dataset.uid ?? ''; (e.target as HTMLElement).closest('.itile')?.classList.add('dragging'); });
      grid.addEventListener('dragend', () => { dragging = ''; render(); });
      grid.addEventListener('dragover', (e) => {
        e.preventDefault();
        const over = (e.target as HTMLElement).closest('.itile') as HTMLElement | null;
        if (!dragging || !over || over.dataset.uid === dragging) return;
        const i = order.indexOf(dragging);
        const j = order.indexOf(over.dataset.uid!);
        order.splice(i, 1);
        order.splice(j, 0, dragging);
        grid.insertBefore($(`.itile[data-uid="${dragging}"]`, grid)!, i < j ? over.nextSibling : over);
      });
      // Genbrug.
      ($('#im-reuse', form) as HTMLElement).addEventListener('click', (e) => {
        const b = (e.target as HTMLElement).closest('[data-reuse]') as HTMLElement | null;
        if (!b) return;
        const img = eventImages.find((i) => i.uid === b.dataset.reuse)!;
        const it = removed.get(img.uid) ?? mk(img);
        removed.delete(img.uid);
        (kind === 'person' ? it.persons : it.bands).add(target.uid);
        it.names.set(target.uid, target.name);
        it.changed = true;
        items.set(img.uid, it);
        order.push(img.uid);
        render();
      });
      // Upload.
      const files = $('#im-files', form) as HTMLInputElement;
      const drop = $('#im-drop', form) as HTMLElement;
      const up = $('#im-uploads', form) as HTMLElement;
      const handle = async (list: FileList | File[] | LibraryPick[], deleteOriginal = false) => {
        for (const f of Array.from(list as ArrayLike<File | LibraryPick>)) {
          const fromLib = !(f instanceof File);
          const row = document.createElement('div');
          row.className = 'itile uploading';
          row.innerHTML = `<div class="ithumb">${fromLib && f.thumb ? `<img src="${esc(f.thumb)}" alt="">` : `<span class="muted">${esc(f.name)}</span>`}</div><div class="ibody"><progress max="100" ${fromLib ? '' : 'value="0"'} aria-label="${fromLib ? 'Henter' : 'Uploader'} ${esc(f.name)}"></progress><div class="muted msg" style="font-size:12px">${fromLib ? 'Henter fra mediebiblioteket …' : 'Uploader …'}</div></div>`;
          up.appendChild(row);
          try {
            const data = { event: event.uid, [kind === 'person' ? 'persons' : 'bands']: [target.uid], visibility: val(form, 'im-newvis') || config.defaultVisibility };
            const img = fromLib
              ? await importLibraryImage(f.id, data, deleteOriginal).then((r) => { if (deleteOriginal && r.original_kept) toast(`${f.name}: originalen blev ikke slettet. ${r.original_kept}`); return r.image; })
              : await uploadImage(f, data, (p) => { ($('progress', row) as HTMLProgressElement).value = p; });
            row.remove();
            uploaded++;
            items.set(img.uid, mk(img));
            eventImages.push(img);
            order.push(img.uid);
            render();
          } catch (err) {
            row.classList.add('failed');
            ($('.msg', row) as HTMLElement).innerHTML = `<span class="err">${esc((err as Error).message)}</span> <button type="button" class="btn sm ghost">Fjern</button>`;
            ($('.msg button', row) as HTMLElement).addEventListener('click', () => row.remove());
          }
        }
      };
      files.addEventListener('change', () => { if (files.files) void handle(files.files); files.value = ''; });
      ($('#im-lib', form) as HTMLElement).addEventListener('click', () => void pickFromLibrary().then((c) => { if (c) void handle(c.picks, c.deleteOriginal); }));
      drop.addEventListener('dragover', (e) => { if (e.dataTransfer?.types.includes('Files')) { e.preventDefault(); drop.classList.add('over'); } });
      drop.addEventListener('dragleave', () => drop.classList.remove('over'));
      drop.addEventListener('drop', (e) => { e.preventDefault(); drop.classList.remove('over'); if (e.dataTransfer?.files.length) void handle(e.dataTransfer.files); });
      drop.addEventListener('click', (e) => { if ((e.target as HTMLElement).closest('select')) e.preventDefault(); });
      // Fælles link.
      ($('#im-link-pick', form) as HTMLElement).addEventListener('click', () => void chooseLink().then((l) => {
        if (!l) return;
        link = l;
        ($('#im-link', form) as HTMLElement).innerHTML = `<b>${esc(l.title)}</b>`;
        ($('#im-link-clear', form) as HTMLElement).hidden = false;
      }));
      ($('#im-link-clear', form) as HTMLElement).addEventListener('click', () => { link = null; ($('#im-link', form) as HTMLElement).textContent = 'Uændret'; ($('#im-link-clear', form) as HTMLElement).hidden = true; });
    },
  });
  return saved || uploaded > 0;
}

/** Vælg et eksisterende arkivlink eller indsæt et nyt (gemmes én gang). */
export async function chooseLink(): Promise<{ uid: string; title: string } | null> {
  let result: { uid: string; title: string } | null = null;
  const ok = await formDialog('Link til originalerne', `
    <div class="field"><label for="cl-url">Adresse</label><input class="input" id="cl-url" name="url" placeholder="https://www.jottacloud.com/s/…" autocomplete="off"><div id="cl-found" class="hint"></div></div>
    <div class="field"><label for="cl-title">Titel</label><input class="input" id="cl-title" name="title" placeholder="Fx Nordlys 2025 – alle udvalgte"></div>
    <p style="margin:0"><button type="button" class="btn sm" id="cl-pick">Vælg et eksisterende link …</button></p>`, 'Brug linket', async (form) => {
    if (result) return;
    const url = val(form, 'url');
    if (!url) throw new Error('Indsæt en adresse, eller vælg et eksisterende link.');
    const l = await api<ArchiveLink & { existing: boolean }>('/archive-links', { method: 'POST', body: { url, title: val(form, 'title'), link_type: 'album' } });
    result = { uid: l.uid, title: l.title };
  }, {
    onOpen: (form) => {
      const url = $('#cl-url', form) as HTMLInputElement;
      url.addEventListener('input', () => void api<{ link: ArchiveLink | null }>('/archive-links/check', { query: { url: url.value } }).then((r) => {
        ($('#cl-found', form) as HTMLElement).innerHTML = r.link ? `Findes allerede: <b>${esc(r.link.title)}</b>. Det eksisterende link genbruges.` : '';
      }).catch(() => undefined));
      ($('#cl-pick', form) as HTMLElement).addEventListener('click', () => void pickEntity(['archive_link'], 'Vælg arkivlink').then((p) => {
        if (p?.uid) { result = { uid: p.uid, title: p.name }; form.requestSubmit(); }
      }));
    },
  });
  return ok ? result : null;
}

// ---------------------------------------------------------------- Ét billede

export async function editImage(uid: string): Promise<boolean> {
  const img = await api<Image>('/images/' + uid);
  const persons = new Map(img.persons.map((p) => [p.uid, p.name]));
  const bands = new Map(img.bands.map((b) => [b.uid, b.name]));
  const motifs = new Map((img.motifs ?? []).map((m) => [m.uid, m.name]));
  let link: { uid: string; title: string } | null = img.archive_link ? { uid: img.archive_link.uid, title: img.archive_link.title } : null;
  let linkUrl = img.archive_link?.url ?? '';
  let trashed = false;
  const chips = () => [...[...persons].map(([u, n]) => `<span class="chip">${esc(n)} <button type="button" data-rm-p="${esc(u)}" aria-label="Fjern ${esc(n)}">×</button></span>`), ...[...bands].map(([u, n]) => `<span class="chip"><b>${esc(n)}</b> <span class="muted">band</span> <button type="button" data-rm-b="${esc(u)}" aria-label="Fjern ${esc(n)}">×</button></span>`), ...[...motifs].map(([u, n]) => `<span class="chip motif">${esc(n)} <span class="muted">motiv</span> <button type="button" data-rm-m="${esc(u)}" aria-label="Fjern ${esc(n)}">×</button></span>`)].join('') + '<button type="button" class="chip add" data-add-tag>+ Markér</button>';
  const ok = await formDialog('Billede', `
    <div class="img-edit"><div class="ithumb big">${imgTag(img, 'mellem')}</div><div>
      <div class="muted" style="font-size:12px">${img.event ? `${esc(img.event.name)}${img.photoshoot ? ' · ' + esc(img.photoshoot.name) : ''}` : 'Uden begivenhed'} · ${img.width}×${img.height}</div>
      <div class="field"><label>Markeret</label><div class="chips" id="ie-chips">${chips()}</div></div>
      <div class="field"><label for="ie-cap">Billedtekst</label><input class="input" id="ie-cap" name="caption" value="${esc(img.caption ?? '')}"></div>
      ${dateInputs('date', img.date, 'Dato (tom = begivenhedens)')}
      <div class="field"><label>Synlighed</label>${visSelect('visibility', img.visibility)}${img.effective !== img.visibility ? ` <span class="muted" style="font-size:12px">Gælder: ${esc(VIS_LABEL[img.effective].toLowerCase())} (begivenheden er strengere)</span>` : ''}</div>
      <div class="field"><label for="ie-tags">Emneord (tags)</label><input class="input" id="ie-tags" name="tags" value="${esc(img.tags.join(', '))}" placeholder="Fx regn, efterår, bymidte – adskil med komma"></div>
      ${img.event ? '' : `<div class="field"><label for="ie-loc">Sted</label><input class="input" id="ie-loc" name="location" value="${esc(img.location ?? '')}" placeholder="Fx Axeltorv, Næstved"><div class="hint">Skriv “sted, by” eller kun byen.</div></div>`}
      <div class="field"><label for="ie-url">Link til originalen (fx i Jottacloud)</label>
        <div class="link-inline"><input class="input" id="ie-url" name="link_url" type="url" inputmode="url" autocomplete="off" value="${esc(img.archive_link?.url ?? '')}" placeholder="https://www.jottacloud.com/s/…">
          <a class="btn sm ghost" id="ie-open" href="${esc(img.archive_link?.url ?? '#')}" target="_blank" rel="noopener noreferrer" ${img.archive_link ? '' : 'hidden'}>Åbn ↗</a>
          <button type="button" class="btn sm" id="ie-link-pick">Vælg eksisterende …</button></div>
        <div class="hint" id="ie-link-hint">${img.archive_link ? `Arkivlink: <b>${esc(img.archive_link.title)}</b>. Indsætter du en anden adresse, får billedet sit eget link – andre billeder med samme link ændres ikke.` : 'Indsæt adressen på netop dette billede (eller albummet), fx et delingslink fra Jottacloud. Tom = intet link.'}</div></div>
      <div class="field"><label for="ie-notes">Interne noter</label><input class="input" id="ie-notes" name="notes_internal" value="${esc(img.notes_internal ?? '')}"></div>
      <p style="margin:0"><a class="btn sm ghost" href="${esc(abs(img.url.fuld))}" target="_blank" rel="noopener">Åbn i fuld størrelse</a> <button type="button" class="btn sm ghost" id="ie-trash">Læg i papirkurv</button></p>
    </div></div>`, 'Gem', async (form) => {
    if (trashed) return;
    // Link: uændret adresse beholder linket; en ny adresse giver billedet sit eget link (en kendt adresse genbruges).
    const url = val(form, 'link_url').trim();
    if (!url) link = null;
    else if (url !== linkUrl) {
      const l = await api<ArchiveLink & { existing: boolean }>('/archive-links', { method: 'POST', body: { url, title: val(form, 'caption') || `${img.event?.name ?? 'Billede'} – enkelt billede`, link_type: 'billede', visibility: val(form, 'visibility') } });
      link = { uid: l.uid, title: l.title };
    }
    await api('/images/' + uid, { method: 'PUT', body: { caption: val(form, 'caption'), date: readDate(form, 'date'), visibility: val(form, 'visibility'), tags: splitList(val(form, 'tags')), notes_internal: val(form, 'notes_internal'), persons: [...persons.keys()], bands: [...bands.keys()], motifs: [...motifs.keys()], archive_link: link?.uid ?? null, ...(img.event ? {} : { location: placeFromText(val(form, 'location')) }) } });
  }, {
    wide: true,
    onOpen: (form) => {
      bindMissing(form);
      const box = $('#ie-chips', form) as HTMLElement;
      box.addEventListener('click', (e) => {
        const t = e.target as HTMLElement;
        const rp = t.closest('[data-rm-p]') as HTMLElement | null;
        const rb = t.closest('[data-rm-b]') as HTMLElement | null;
        if (rp) persons.delete(rp.dataset.rmP!);
        if (rb) bands.delete(rb.dataset.rmB!);
        const rm = t.closest('[data-rm-m]') as HTMLElement | null;
        if (rm) motifs.delete(rm.dataset.rmM!);
        if (t.closest('[data-add-tag]')) {
          void pickEntity(['person', 'band', 'motif'], 'Markér på billedet', { exclude: [...persons.keys(), ...bands.keys(), ...motifs.keys()] }).then((p) => {
            if (p?.uid) { (p.type === 'band' ? bands : p.type === 'motif' ? motifs : persons).set(p.uid, p.name); box.innerHTML = chips(); }
          });
        }
        box.innerHTML = chips();
      });
      const urlIn = $('#ie-url', form) as HTMLInputElement;
      const open = $('#ie-open', form) as HTMLAnchorElement;
      const hint = $('#ie-link-hint', form) as HTMLElement;
      const syncOpen = () => { const ok = /^https?:\/\/\S+$/i.test(urlIn.value.trim()); open.hidden = !ok; if (ok) open.href = urlIn.value.trim(); };
      urlIn.addEventListener('input', () => {
        syncOpen();
        const v = urlIn.value.trim();
        if (!v) { hint.textContent = 'Billedet gemmes uden link.'; return; }
        if (v === linkUrl) return;
        void api<{ link: ArchiveLink | null }>('/archive-links/check', { query: { url: v } }).then((r) => {
          hint.innerHTML = r.link ? `Adressen findes allerede som <b>${esc(r.link.title)}</b> og genbruges.` : 'Der oprettes et nyt arkivlink til dette billede, når du gemmer.';
        }).catch(() => undefined);
      });
      ($('#ie-link-pick', form) as HTMLElement).addEventListener('click', () => void pickEntity(['archive_link'], 'Vælg arkivlink').then(async (p) => {
        if (!p?.uid) return;
        const l = await api<ArchiveLink>('/archive-links/' + p.uid);
        link = { uid: l.uid, title: l.title };
        linkUrl = l.url;
        urlIn.value = l.url;
        syncOpen();
        hint.innerHTML = `Arkivlink: <b>${esc(l.title)}</b>.`;
      }));
      ($('#ie-trash', form) as HTMLElement).addEventListener('click', () => void (async () => {
        if (!(await confirmDialog('Læg billedet i papirkurven?', 'Billedet fjernes fra alle profiler, men kan gendannes. Filen slettes ikke.', 'Læg i papirkurv', true))) return;
        await api('/images/' + uid, { method: 'DELETE' });
        trashed = true;
        form.requestSubmit();
      })());
    },
  });
  if (ok && trashed) toast('Billedet er lagt i papirkurven');
  return ok;
}

/** "Axeltorv, Næstved" → { name, city }; "Næstved" → { city }. Tom = intet sted. */
export function placeFromText(s: string): { name: string; city: string } | null {
  const t = s.trim();
  if (!t) return null;
  const i = t.lastIndexOf(',');
  return i > 0 ? { name: t.slice(0, i).trim(), city: t.slice(i + 1).trim() } : { name: '', city: t };
}

// ---------------------------------------------------------------- Begivenhedens billeder

/** Galleri til begivenhedssiden. */
export function eventGallery(e: EventDetail): string {
  if (e.images.length === 0) return '<p class="muted" style="margin:4px 0">Ingen billeder endnu. Tilføj herfra – upload eller hent fra mediebiblioteket – eller via en deltagers “Billeder / grænse”.</p>';
  return `<div class="gallery">${e.images.map((img) => `<button type="button" class="gitem" data-img="${esc(img.uid)}" title="${esc(img.caption ?? '')}">
      <span class="gthumb">${imgTag(img)}</span>
      <span class="gmeta">${esc([...img.bands, ...img.persons].map((x) => x.name).join(', ') || 'Ingen markeret')}</span>
      <span class="gvis">${visBadge(img.effective)}</span></button>`).join('')}</div>`;
}

/** Upload til begivenheden med valgte deltagere markeret på alle filerne. */
export async function eventUpload(e: EventDetail): Promise<number> {
  let done = 0;
  let libChoice: { picks: LibraryPick[]; deleteOriginal: boolean } | null = null;
  const people = [...e.bands.map((b) => ({ uid: b.band.uid, name: b.band.name, kind: 'band' as const, l: b.limit })), ...e.persons.map((p) => ({ uid: p.person.uid, name: p.person.name, kind: 'person' as const, l: p.limit }))];
  await formDialog(`Tilføj billeder til ${e.name}`, `
    <div class="field"><label>Markér på alle billederne</label>${people.length ? `<div class="checks">${people.map((x) => `<label class="check"><input type="checkbox" name="who" value="${x.kind}:${esc(x.uid)}"> ${x.kind === 'band' ? '<b>' + esc(x.name) + '</b>' : esc(x.name)} <span class="muted num">${esc(limitText(x.l))}</span></label>`).join('')}</div>` : '<p class="muted">Ingen deltagere endnu – billederne uploades uden markeringer.</p>'}</div>
    <div class="grid-2"><div class="field"><label>Synlighed</label>${visSelect('visibility', config.defaultVisibility)}</div>
      ${e.photoshoots.length ? `<div class="field"><label for="eu-shoot">Fotografering</label><select class="input" id="eu-shoot" name="photoshoot"><option value="">Ingen</option>${e.photoshoots.map((s) => `<option value="${esc(s.uid)}">${esc(s.name)}</option>`).join('')}</select></div>` : ''}</div>
    <div class="field"><label for="eu-files">Filer</label><input type="file" id="eu-files" name="files" accept="image/jpeg,image/png,image/webp" multiple></div>
    <div class="lib-row"><button type="button" class="btn" id="eu-lib">Vælg fra mediebiblioteket …</button><span class="muted" id="eu-lib-sum">Eller hent billeder, der allerede ligger i WordPress.</span></div>
    <div id="eu-log" class="upload-log" aria-live="polite"></div>`, 'Tilføj', async (form) => {
    const input = $('#eu-files', form) as HTMLInputElement;
    if (!input.files?.length && !libChoice?.picks.length) throw new Error('Vælg filer, eller vælg billeder fra mediebiblioteket.');
    const who = $$('input[name="who"]:checked', form).map((c) => (c as HTMLInputElement).value.split(':'));
    const data = { event: e.uid, photoshoot: val(form, 'photoshoot') || undefined, visibility: val(form, 'visibility'), persons: who.filter(([k]) => k === 'person').map(([, u]) => u), bands: who.filter(([k]) => k === 'band').map(([, u]) => u) };
    const log = $('#eu-log', form) as HTMLElement;
    const failed: string[] = [];
    for (const f of [...Array.from(input.files ?? []), ...(libChoice?.picks ?? [])]) {
      const li = document.createElement('div');
      li.innerHTML = `${esc(f.name)} <progress max="100" ${f instanceof File ? 'value="0"' : ''}></progress>`;
      log.appendChild(li);
      try {
        if (f instanceof File) {
          await uploadImage(f, data, (p) => { ($('progress', li) as HTMLProgressElement).value = p; });
          li.innerHTML = `${esc(f.name)} <span class="ok">uploadet</span>`;
        } else {
          const r = await importLibraryImage(f.id, data, libChoice?.deleteOriginal);
          li.innerHTML = `${esc(f.name)} <span class="ok">hentet fra mediebiblioteket${r.original_deleted ? ', originalen slettet' : ''}</span>${r.original_kept ? ` <span class="muted">Originalen blev ikke slettet: ${esc(r.original_kept)}</span>` : ''}`;
        }
        done++;
      } catch (err) {
        li.innerHTML = `${esc(f.name)} <span class="err">${esc((err as Error).message)}</span>`;
        failed.push(f.name);
      }
    }
    input.value = '';
    libChoice = null;
    ($('#eu-lib-sum', form) as HTMLElement).textContent = 'Eller hent billeder, der allerede ligger i WordPress.';
    if (failed.length) throw new Error(`${done} gemt, ${failed.length} afvist. Se listen.`);
  }, {
    wide: true,
    onOpen: (form) => {
      ($('#eu-lib', form) as HTMLElement).addEventListener('click', () => void pickFromLibrary().then((c) => {
        if (!c) return;
        libChoice = c;
        ($('#eu-lib-sum', form) as HTMLElement).textContent = `${c.picks.length} ${c.picks.length === 1 ? 'billede' : 'billeder'} valgt fra mediebiblioteket${c.deleteOriginal ? ' (originalerne slettes bagefter)' : ''}.`;
      }));
    },
  });
  return done;
}

// ---------------------------------------------------------------- Profilens "Begivenheder og billeder"

export function profileImages(ti: TargetImages, deleted: boolean): string {
  const groups = ti.groups;
  if (groups.length === 0) return `<div class="section" id="sec-images"><div class="section-h"><h2>Billeder</h2></div><p class="muted" style="margin:4px 0">Ingen billeder endnu. Tilføj profilen til en begivenhed for at uploade.</p></div>`;
  return `<div class="section" id="sec-images"><div class="section-h"><h2>Billeder pr. begivenhed</h2><span class="muted" style="font-size:12px">${ti.shown_per_event} vises på profilen, resten under “Vis alle”</span></div>
    ${groups.map((g, gi) => {
      const n = g.images.length;
      const l = g.limit;
      return `<div class="igroup" data-g="${gi}">
        <div class="igroup-h"><div><b>${esc(g.event?.name ?? 'Uden begivenhed')}</b> <span class="muted">${esc(g.event?.date_label ?? '')}</span> ${g.event && g.event.visibility !== 'offentlig' ? visBadge(g.event.visibility) : ''}</div>
          <div style="display:flex;gap:8px;align-items:center">${l ? `<span class="num ${l.over ? 'err' : 'muted'}" title="${esc(l.label)}">${esc(limitText(l))}${l.over ? ' · over grænsen' : ''}</span>` : ''}
          ${g.event && !deleted ? `<button class="btn sm" type="button" data-manage="${esc(g.event.uid)}" data-ename="${esc(g.event.name)}">Billeder …</button>` : ''}</div></div>
        ${n === 0 ? '<p class="muted" style="margin:2px 0 0;font-size:12.5px">Ingen billeder fra denne begivenhed.</p>' : `<div class="strip">${g.images.map((img, i) => `<button type="button" class="sthumb ${img.uid === ti.primary ? 'primary' : ''} ${i >= ti.shown_per_event ? 'extra' : ''}" data-img="${esc(img.uid)}" title="${esc((img.uid === ti.primary ? 'Primært billede. ' : '') + (img.caption ?? ''))}"><span class="gthumb">${imgTag(img)}</span>${img.effective !== 'offentlig' ? `<span class="lockdot" title="${esc(VIS_LABEL[img.effective])}"></span>` : ''}</button>`).join('')}
          ${n > ti.shown_per_event ? `<button type="button" class="btn sm ghost" data-showall>Vis alle (${n})</button>` : ''}</div>`}
      </div>`;
    }).join('')}</div>`;
}

export function bindProfileImages(box: HTMLElement, kind: Kind, target: { uid: string; name: string }, reload: () => Promise<void>): void {
  const sec = box.querySelector('#sec-images') as HTMLElement | null;
  if (!sec) return;
  bindMissing(sec);
  sec.addEventListener('click', (e) => {
    const t = e.target as HTMLElement;
    const m = t.closest('[data-manage]') as HTMLElement | null;
    if (m) void openImageManager(kind, target, { uid: m.dataset.manage!, name: m.dataset.ename ?? '' }).then((ch) => { if (ch) { toast('Billederne er gemt'); void reload(); } }).catch((err: Error) => toast(err.message, true));
    const im = t.closest('[data-img]') as HTMLElement | null;
    if (im) void editImage(im.dataset.img!).then((ok) => { if (ok) void reload(); }).catch((err: Error) => toast(err.message, true));
    const all = t.closest('[data-showall]') as HTMLElement | null;
    if (all) { all.closest('.strip')?.classList.add('all'); all.remove(); }
  });
}

/** Lille primærbillede i profilhovedet (eller initialer). */
export function avatar(ti: TargetImages, initials: string): string {
  const g = ti.groups.flatMap((x) => x.images).find((i) => i.uid === ti.primary);
  return g ? `<div class="av big photo ithumb" aria-hidden="true">${imgTag(g, 'lille')}</div>` : `<div class="av ini big" aria-hidden="true">${esc(initials)}</div>`;
}

// ---------------------------------------------------------------- Løse billeder og motiver (genrefotos)

/**
 * Upload uden begivenhed: genrefotos, steder, natur m.m. Fælles dato, sted, emneord og motiver for alle filerne.
 * Med `motif` er motivet valgt på forhånd.
 */
export async function looseUpload(motif: { uid: string; name: string } | null = null): Promise<number> {
  let done = 0;
  let libChoice: { picks: LibraryPick[]; deleteOriginal: boolean } | null = null;
  const motifs = new Map<string, string>(motif ? [[motif.uid, motif.name]] : []);
  const chips = () => [...motifs].map(([u, n]) => `<span class="chip motif">${esc(n)} <button type="button" data-rm-m="${esc(u)}" aria-label="Fjern ${esc(n)}">×</button></span>`).join('') + '<button type="button" class="chip add" data-add-m>+ Motiv</button>';
  await formDialog(motif ? `Tilføj billeder til ${motif.name}` : 'Upload løse billeder', `
    <p class="hint" style="margin-top:0">Billeder uden begivenhed – fx genrefotos, steder, natur og stemninger. Det, du skriver her, gælder alle filerne og kan rettes pr. billede bagefter.</p>
    <div class="field"><label>Motiver</label><div class="chips" id="lu-chips">${chips()}</div><div class="hint">Valgfrit. Uden motiv findes billedet med emneord, sted og dato under Billeder.</div></div>
    <div class="field"><label for="lu-tags">Emneord (tags)</label><input class="input" id="lu-tags" name="tags" placeholder="Fx regn, efterår, bymidte – adskil med komma"></div>
    <div class="grid-2"><div class="field"><label for="lu-loc">Sted</label><input class="input" id="lu-loc" name="location" placeholder="Fx Axeltorv, Næstved"></div>
      <div class="field"><label>Synlighed</label>${visSelect('visibility', config.defaultVisibility)}</div></div>
    ${dateInputs('date', null, 'Dato (valgfri)')}
    <div class="field"><label for="lu-cap">Billedtekst</label><input class="input" id="lu-cap" name="caption" placeholder="Valgfri – samme tekst på alle"></div>
    <div class="field"><label for="lu-files">Filer</label><input type="file" id="lu-files" name="files" accept="image/jpeg,image/png,image/webp" multiple></div>
    <div class="lib-row"><button type="button" class="btn" id="lu-lib">Vælg fra mediebiblioteket …</button><span class="muted" id="lu-lib-sum">Eller hent billeder, der allerede ligger i WordPress.</span></div>
    <div id="lu-log" class="upload-log" aria-live="polite"></div>`, 'Tilføj', async (form) => {
    const input = $('#lu-files', form) as HTMLInputElement;
    if (!input.files?.length && !libChoice?.picks.length) throw new Error('Vælg filer, eller vælg billeder fra mediebiblioteket.');
    const date = readDate(form, 'date');
    const data: Record<string, unknown> = { visibility: val(form, 'visibility'), motifs: [...motifs.keys()], tags: splitList(val(form, 'tags')), caption: val(form, 'caption') || undefined, location: placeFromText(val(form, 'location')) ?? undefined };
    if (date.year) data.date = date;
    const log = $('#lu-log', form) as HTMLElement;
    const failed: string[] = [];
    for (const f of [...Array.from(input.files ?? []), ...(libChoice?.picks ?? [])]) {
      const li = document.createElement('div');
      li.innerHTML = `${esc(f.name)} <progress max="100" ${f instanceof File ? 'value="0"' : ''}></progress>`;
      log.appendChild(li);
      try {
        if (f instanceof File) {
          await uploadImage(f, data, (p) => { ($('progress', li) as HTMLProgressElement).value = p; });
          li.innerHTML = `${esc(f.name)} <span class="ok">uploadet</span>`;
        } else {
          const r = await importLibraryImage(f.id, data, libChoice?.deleteOriginal);
          li.innerHTML = `${esc(f.name)} <span class="ok">hentet fra mediebiblioteket${r.original_deleted ? ', originalen slettet' : ''}</span>`;
        }
        done++;
      } catch (err) {
        li.innerHTML = `${esc(f.name)} <span class="err">${esc((err as Error).message)}</span>`;
        failed.push(f.name);
      }
    }
    input.value = '';
    libChoice = null;
    if (failed.length) throw new Error(`${done} gemt, ${failed.length} afvist. Se listen.`);
  }, {
    wide: true,
    onOpen: (form) => {
      const box = $('#lu-chips', form) as HTMLElement;
      box.addEventListener('click', (e) => {
        const t = e.target as HTMLElement;
        const rm = t.closest('[data-rm-m]') as HTMLElement | null;
        if (rm) { motifs.delete(rm.dataset.rmM!); box.innerHTML = chips(); }
        if (t.closest('[data-add-m]')) void pickEntity(['motif'], 'Vælg motiv', { exclude: [...motifs.keys()] }).then((p) => { if (p?.uid) { motifs.set(p.uid, p.name); box.innerHTML = chips(); } });
      });
      ($('#lu-lib', form) as HTMLElement).addEventListener('click', () => void pickFromLibrary().then((c) => {
        if (!c) return;
        libChoice = c;
        ($('#lu-lib-sum', form) as HTMLElement).textContent = `${c.picks.length} ${c.picks.length === 1 ? 'billede' : 'billeder'} valgt fra mediebiblioteket${c.deleteOriginal ? ' (originalerne slettes bagefter)' : ''}.`;
      }));
    },
  });
  return done;
}

/** Billedgitter (motivets billeder og billedarkivet). Klik retter billedet; ★ gør det til motivets forsidebillede. */
export function imageGrid(images: Image[], opts: { primary?: string | null; star?: boolean } = {}): string {
  if (images.length === 0) return '';
  return `<div class="gallery">${images.map((img) => `<div class="gcell"><button type="button" class="gitem${img.uid === opts.primary ? ' primary' : ''}" data-img="${esc(img.uid)}" title="${esc(img.caption ?? '')}">
      <span class="gthumb">${imgTag(img)}</span>
      <span class="gmeta">${esc([img.caption, img.location, img.sort_date?.slice(0, 4).replace(/^0000$/, '')].filter(Boolean).join(', ') || [...img.motifs, ...img.persons].map((x) => x.name).join(', ') || 'Uden billedtekst')}</span>
      <span class="gvis">${visBadge(img.effective)}${img.tags.length ? ` <span class="muted" style="font-size:11px">${esc(img.tags.slice(0, 3).join(', '))}</span>` : ''}</span></button>
      ${opts.star ? `<button type="button" class="gstar${img.uid === opts.primary ? ' on' : ''}" data-star="${esc(img.uid)}" data-need="billeder" title="${img.uid === opts.primary ? 'Forsidebillede' : 'Gør til forsidebillede'}" aria-label="Forsidebillede">★</button>` : ''}</div>`).join('')}</div>`;
}
