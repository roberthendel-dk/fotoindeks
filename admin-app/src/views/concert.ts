// "Registrér koncert": band, begivenhed, medlemmer og synlighed i ét panel – gemmes som én transaktion.
// Trin 3 (fælles arkivlink) og 4 (billeder) udføres lige efter, at koncerten er gemt.
import { api, config, importLibraryImage, uploadImage, type ArchiveLink, type Band } from '../api.js';
import { pickFromLibrary, type LibraryChoice } from './library.js';
import { $, $$, debounce, esc } from '../util.js';
import { toast } from '../ui.js';
import { navigate } from '../main.js';
import { bindSeg, dateInputs, formDialog, pickEntity, readDate, seg, segValue, val } from '../rel.js';
import { memberChooserHtml, readMemberChoices } from './events.js';

interface Preset { band?: { uid: string; name: string }; event?: { uid: string; name: string } }

export async function openConcert(preset: Preset): Promise<void> {
  const state: { band: { uid?: string; name: string } | null; event: { uid?: string; name: string } | null } = { band: preset.band ?? null, event: preset.event ?? null };
  let libChoice: LibraryChoice | null = null;

  const body = `
    <ol class="steps">
      <li><h3>1. Band og begivenhed</h3>
        <div class="grid-2">
          <div class="field"><label>Band</label><div class="pickbox" id="cc-band"></div></div>
          <div class="field"><label>Begivenhed</label><div class="pickbox" id="cc-event"></div></div>
        </div>
        <div id="cc-newevent" hidden>
          <div class="field"><label for="cc-ename">Navn på begivenheden *</label><input class="input" id="cc-ename" name="ev_name" placeholder="Fx Nordlys Festival 2026"><div id="cc-sug"></div></div>
          ${dateInputs('ev_start', null, 'Dato')}
          <div class="grid-2"><div class="field"><label for="cc-loc">Sted</label><input class="input" id="cc-loc" name="ev_loc"></div><div class="field"><label for="cc-city">By</label><input class="input" id="cc-city" name="ev_city"></div></div>
        </div>
      </li>
      <li><h3>2. Medlemmer</h3><div id="cc-members"><p class="muted">Vælg bandet først.</p></div>
        <div data-rep-box="cc-new"></div>
        <button type="button" class="btn sm" id="cc-add-member">+ Nyt medlem</button></li>
      <li><h3>3. Fælles link (valgfrit)</h3>
        <div class="grid-2"><div class="field"><label for="cc-url">Adresse i Jottacloud</label><input class="input" id="cc-url" name="cc_url" autocomplete="off" placeholder="https://www.jottacloud.com/s/…"><div id="cc-found" class="hint"></div></div>
          <div class="field"><label for="cc-ltitle">Titel</label><input class="input" id="cc-ltitle" name="cc_ltitle" placeholder="Fx Lavvande, Strandscenen"></div></div>
        <div class="hint">Linket gemmes én gang og knyttes til begivenheden og bandet. Findes adressen allerede, genbruges linket.</div></li>
      <li><h3>4. Billeder (valgfrit)</h3>
        <input type="file" id="cc-files" name="cc_files" accept="image/jpeg,image/png,image/webp" multiple aria-label="Billeder af bandet">
        <div class="lib-row"><button type="button" class="btn sm" id="cc-lib">Vælg fra mediebiblioteket …</button><span class="muted" id="cc-lib-sum"></span></div>
        <div class="hint">Billederne markeres med bandet og uploades, når koncerten er gemt. Billedgrænsen gælder. Medlemmer markeres bagefter på begivenheden.</div>
        <div id="cc-log" class="upload-log" aria-live="polite"></div></li>
      <li><h3>5. Synlighed</h3>${seg('cc_vis', [['ikke_offentlig', 'Ikke-offentlig'], ['godkendte', 'Kun godkendte'], ['offentlig', 'Offentlig']], config.defaultVisibility)}
        <div class="hint">Gælder det, der oprettes nu: nyt band, ny begivenhed, nye personer og al deltagelse. Eksisterende profiler ændres ikke.</div></li>
    </ol>`;

  let createdEvent = '';
  const ok = await formDialog('Registrér koncert', body, 'Gem koncerten', async (form) => {
    if (!state.band) throw new Error('Vælg eller opret bandet.');
    const eventIn = state.event?.uid ? { uid: state.event.uid } : {
      name: val(form, 'ev_name'), start: readDate(form, 'ev_start'),
      location: val(form, 'ev_loc') || val(form, 'ev_city') ? { name: val(form, 'ev_loc'), city: val(form, 'ev_city') } : null,
      series: ($('input[name="cc_series"]', form) as HTMLInputElement | null)?.checked ? val(form, 'cc_series_uid') : null,
    };
    if (!state.event?.uid && !(eventIn as { name: string }).name) throw new Error('Vælg en begivenhed, eller skriv navnet på en ny.');
    const members = [
      ...readMemberChoices($('#cc-members', form) as HTMLElement),
      ...$$('[data-rep="ccm"]', form).map((r) => ({ name: ($('input[name="m_name"]', r) as HTMLInputElement).value.trim(), role: ($('input[name="m_role"]', r) as HTMLInputElement).value.trim(), participation: segValue(r, 'ccn') || 'individuel' })).filter((m) => m.name),
    ];
    const res = await api<{ event: string; band: string; created: Record<string, number> }>('/concerts', { method: 'POST', body: { band: state.band.uid ? { uid: state.band.uid } : { name: state.band.name }, event: eventIn, members, visibility: segValue(form, 'cc_vis') || 'ikke_offentlig' } });
    createdEvent = res.event;
    const c = res.created;
    const parts = [c.bands ? 'nyt band' : '', c.events ? 'ny begivenhed' : '', c.persons ? `${c.persons} ${c.persons === 1 ? 'ny person' : 'nye personer'}` : ''].filter(Boolean);
    const vis = segValue(form, 'cc_vis') || config.defaultVisibility;
    // Trin 3: fælles link.
    const url = val(form, 'cc_url');
    if (url) {
      try {
        await api<ArchiveLink>('/archive-links', { method: 'POST', body: { url, title: val(form, 'cc_ltitle'), link_type: 'album', visibility: vis, targets: [{ type: 'event', uid: res.event }, { type: 'band', uid: res.band }] } });
        parts.push('link');
      } catch (e) {
        parts.push(`linket blev ikke gemt: ${(e as Error).message}`);
      }
    }
    // Trin 4: billeder af bandet.
    const files = ($('#cc-files', form) as HTMLInputElement).files;
    if (files?.length || libChoice?.picks.length) {
      const log = $('#cc-log', form) as HTMLElement;
      let ok = 0;
      const failed: string[] = [];
      for (const f of [...Array.from(files ?? []), ...(libChoice?.picks ?? [])]) {
        const li = document.createElement('div');
        li.innerHTML = `${esc(f.name)} <progress max="100" ${f instanceof File ? 'value="0"' : ''}></progress>`;
        log.appendChild(li);
        try {
          const data = { event: res.event, bands: [res.band], visibility: vis };
          if (f instanceof File) await uploadImage(f, data, (p) => { ($('progress', li) as HTMLProgressElement).value = p; });
          else await importLibraryImage(f.id, data, libChoice?.deleteOriginal);
          li.innerHTML = `${esc(f.name)} <span class="ok">uploadet</span>`;
          ok++;
        } catch (e) {
          li.innerHTML = `${esc(f.name)} <span class="err">${esc((e as Error).message)}</span>`;
          failed.push(f.name);
        }
      }
      parts.push(`${ok} ${ok === 1 ? 'billede' : 'billeder'}${failed.length ? `, ${failed.length} afvist` : ''}`);
    }
    toast('Koncerten er registreret' + (parts.length ? ` (${parts.join(', ')})` : ''));
  }, {
    wide: true,
    onOpen: (form) => {
      bindSeg(form);
      ($('#cc-lib', form) as HTMLElement).addEventListener('click', () => void pickFromLibrary().then((c) => {
        if (!c) return;
        libChoice = c;
        ($('#cc-lib-sum', form) as HTMLElement).textContent = `${c.picks.length} ${c.picks.length === 1 ? 'billede' : 'billeder'} valgt`;
      }));
      const renderBand = () => {
        const box = $('#cc-band', form) as HTMLElement;
        box.innerHTML = state.band ? `<b>${esc(state.band.name)}</b>${state.band.uid ? '' : ' <span class="tag">nyt</span>'} <button type="button" class="btn sm ghost" data-pick="band">Skift</button>` : '<button type="button" class="btn sm" data-pick="band">Vælg eller opret band …</button>';
      };
      const renderEvent = () => {
        const box = $('#cc-event', form) as HTMLElement;
        box.innerHTML = state.event?.uid ? `<b>${esc(state.event.name)}</b> <button type="button" class="btn sm ghost" data-pick="event">Skift</button>` : '<button type="button" class="btn sm" data-pick="event">Vælg eksisterende …</button> <span class="muted">eller opret ny herunder</span>';
        ($('#cc-newevent', form) as HTMLElement).hidden = !!state.event?.uid;
      };
      const loadMembers = async () => {
        const box = $('#cc-members', form) as HTMLElement;
        if (!state.band?.uid) { box.innerHTML = state.band ? '<p class="muted">Nyt band – tilføj medlemmerne herunder.</p>' : '<p class="muted">Vælg bandet først.</p>'; return; }
        const band = await api<Band>('/bands/' + state.band.uid);
        const seen = new Set<string>();
        box.innerHTML = memberChooserHtml(band.members.filter((m) => !m.person!.deleted && !seen.has(m.person!.uid) && seen.add(m.person!.uid)).map((m) => ({ uid: m.person!.uid, name: m.person!.name, role: m.detail || m.role, is_current: m.is_current, current: m.is_current ? 'gruppe' : 'ikke_med' })));
      };
      renderBand();
      renderEvent();
      void loadMembers();
      form.addEventListener('click', (e) => {
        const b = (e.target as HTMLElement).closest('[data-pick]') as HTMLElement | null;
        if (b?.dataset.pick === 'band') {
          void pickEntity(['band'], 'Vælg band', { create: true }).then((p) => { if (p) { state.band = { uid: p.uid, name: p.name }; renderBand(); void loadMembers(); } });
        }
        if (b?.dataset.pick === 'event') {
          void pickEntity(['event'], 'Vælg begivenhed', { create: false }).then((p) => { if (p) { state.event = { uid: p.uid, name: p.name }; renderEvent(); } });
        }
        if ((e.target as HTMLElement).closest('[data-remove]')) (e.target as HTMLElement).closest('[data-rep]')?.remove();
      });
      ($('#cc-add-member', form) as HTMLElement).addEventListener('click', () => {
        $('[data-rep-box="cc-new"]', form)?.insertAdjacentHTML('beforeend', `<div class="rep-row" data-rep="ccm" style="grid-template-columns:1fr 1fr auto auto"><input class="input" name="m_name" placeholder="Navn" aria-label="Navn"><input class="input" name="m_role" placeholder="Instrument" aria-label="Instrument">${seg('ccn', [['individuel', 'Individuelt'], ['gruppe', 'I gruppe'], ['relateret', 'Ikke bekr.']], 'individuel')}<button type="button" class="btn sm ghost" data-remove>Fjern</button></div>`);
        ($('[data-rep="ccm"]:last-child input', form) as HTMLInputElement | null)?.focus();
      });
      const curl = $('#cc-url', form) as HTMLInputElement;
      curl.addEventListener('input', debounce(async () => {
        try {
          const r = await api<{ link: ArchiveLink | null }>('/archive-links/check', { query: { url: curl.value } });
          ($('#cc-found', form) as HTMLElement).innerHTML = r.link ? `Findes allerede: <b>${esc(r.link.title)}</b> – genbruges.` : '';
        } catch { /* intet */ }
      }, 250));
      // Serie foreslås ud fra navnet på en ny begivenhed.
      const ename = $('#cc-ename', form) as HTMLInputElement;
      ename.addEventListener('input', debounce(async () => {
        const sug = $('#cc-sug', form) as HTMLElement;
        if (ename.value.trim().length < 3) { sug.innerHTML = ''; return; }
        try {
          const r = await api<{ duplicates: { uid: string; name: string; exact: boolean }[]; series: { uid: string; name: string } | null }>('/events/suggest', { query: { name: ename.value, year: val(form, 'ev_start_year') } });
          sug.innerHTML = (r.series ? `<label class="check"><input type="checkbox" name="cc_series" checked> Del af serien <b>${esc(r.series.name)}</b><input type="hidden" name="cc_series_uid" value="${esc(r.series.uid)}"></label>` : '')
            + r.duplicates.map((d) => `<div class="note warn" style="font-size:12.5px;margin-top:6px">${d.exact ? 'Findes allerede' : 'Ligner'}: <b>${esc(d.name)}</b> <button type="button" class="btn sm" data-use="${esc(d.uid)}" data-name="${esc(d.name)}">Brug den</button></div>`).join('');
          for (const b of $$('button[data-use]', sug)) b.addEventListener('click', () => { state.event = { uid: b.dataset.use, name: b.dataset.name ?? '' }; renderEvent(); });
        } catch { /* intet forslag */ }
      }, 300));
    },
  });
  if (ok && createdEvent) navigate('begivenheder/' + createdEvent);
}
