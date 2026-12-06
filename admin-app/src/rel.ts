// Fælles byggesten til relationer: datoer, perioder, synlighed, vælgere og dialoger.
import { api, config, type DateParts, type ImageLimit, type LookupHit, type Membership, type Participation, type Visibility } from './api.js';
import { $, $$, debounce, esc } from './util.js';
import { VIS_LABEL, visBadge } from './ui.js';
import { store } from './main.js';

const MONTHS = ['januar', 'februar', 'marts', 'april', 'maj', 'juni', 'juli', 'august', 'september', 'oktober', 'november', 'december'];

/** {2025, 7, 4} → "4. jul 2025", {2025, 7} → "jul 2025", {2025} → "2025". */
export function fmtParts(p: DateParts | null | undefined): string {
  if (!p || p.year === null) return '';
  if (p.month === null) return String(p.year);
  return `${p.day !== null ? p.day + '. ' : ''}${MONTHS[p.month - 1].slice(0, 3)} ${p.year}`;
}

/** Periode for et medlemskab: "2016 – 2018", "2019 –", "ukendt periode". */
export function fmtPeriod(start: DateParts, end: DateParts, current: boolean): string {
  const a = fmtParts(start);
  const b = fmtParts(end);
  if (!a && !b) return current ? 'nuværende' : 'tidligere';
  return `${a || '?'} – ${b || (current ? '' : '?')}`.trim();
}

/** Felter til en dato med usikker præcision (år, måned, dag). */
export function dateInputs(name: string, p: DateParts | null, label: string): string {
  return `<div class="field"><label>${esc(label)}</label><div class="grid-date">
    <input class="input" name="${name}_year" inputmode="numeric" placeholder="År" value="${esc(p?.year ?? '')}" aria-label="${esc(label)}: år">
    <select class="input" name="${name}_month" aria-label="${esc(label)}: måned"><option value="">–</option>${MONTHS.map((m, i) => `<option value="${i + 1}" ${p?.month === i + 1 ? 'selected' : ''}>${m.slice(0, 3)}</option>`).join('')}</select>
    <input class="input" name="${name}_day" inputmode="numeric" placeholder="Dag" value="${esc(p?.day ?? '')}" aria-label="${esc(label)}: dag"></div></div>`;
}

export function readDate(form: HTMLElement, name: string): { year: string | null; month: string | null; day: string | null } {
  const v = (n: string) => (($(`[name="${name}_${n}"]`, form) as HTMLInputElement | null)?.value ?? '').trim() || null;
  return { year: v('year'), month: v('month'), day: v('day') };
}

export function val(form: HTMLElement, name: string): string {
  return (($(`[name="${name}"]`, form) as HTMLInputElement | null)?.value ?? '').trim();
}

export function checked(form: HTMLElement, name: string): boolean {
  return !!($(`[name="${name}"]`, form) as HTMLInputElement | null)?.checked;
}

export function visSelect(name: string, value: Visibility, label = 'Synlighed'): string {
  return `<select class="input" name="${esc(name)}" aria-label="${esc(label)}">${(Object.keys(VIS_LABEL) as Visibility[]).map((v) => `<option value="${v}" ${v === value ? 'selected' : ''}>${esc(VIS_LABEL[v])}</option>`).join('')}</select>`;
}

/** Synlighed på en relation, og – hvis den effektive er strengere – hvorfor. */
export function visCell(own: Visibility, effective: Visibility): string {
  return own === effective ? visBadge(own) : `${visBadge(effective)} <span class="muted" style="font-size:11px" title="Den mest begrænsende af begivenheden, relationen og profilen gælder">(sat: ${esc(VIS_LABEL[own].toLowerCase())})</span>`;
}

export function seg(name: string, options: [string, string][], value: string): string {
  return `<div class="seg" role="radiogroup" aria-label="${esc(name)}">${options.map(([v, l]) => `<button type="button" role="radio" data-seg="${esc(name)}" data-v="${esc(v)}" class="${v === value ? 'on' : ''}" aria-checked="${v === value}">${esc(l)}</button>`).join('')}</div>`;
}

export function segValue(root: HTMLElement, name: string): string {
  return ($(`button[data-seg="${name}"].on`, root) as HTMLElement | null)?.dataset.v ?? '';
}

/** Gør alle seg-kontroller i en rod klikbare. */
export function bindSeg(root: HTMLElement, onChange?: (name: string, value: string) => void): void {
  root.addEventListener('click', (e) => {
    const b = (e.target as HTMLElement).closest('button[data-seg]') as HTMLButtonElement | null;
    if (!b || !root.contains(b)) return;
    const name = b.dataset.seg ?? '';
    for (const x of $$(`button[data-seg="${name}"]`, b.parentElement as HTMLElement)) { x.classList.toggle('on', x === b); x.setAttribute('aria-checked', String(x === b)); }
    onChange?.(name, b.dataset.v ?? '');
  });
}

export const PART_OPTIONS: [Participation, string][] = [['individuel', 'Individuelt'], ['gruppe', 'I gruppe'], ['relateret', 'Ikke bekr.']];

export function limitLabel(l: ImageLimit | undefined, inheritLabel = 'arv'): string {
  if (!l || l.mode === 'arv') return inheritLabel;
  if (l.mode === 'ubegraenset') return 'ingen grænse';
  return String(l.value ?? 0);
}

export function limitInputs(l: ImageLimit | undefined, hint: string): string {
  const mode = l?.mode ?? 'arv';
  return `<div class="field"><label>Billedgrænse</label><div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
    ${seg('image_limit_mode', [['arv', 'Arv'], ['tal', 'Tal'], ['ubegraenset', 'Ingen grænse']], mode)}
    <input class="input" name="image_limit" inputmode="numeric" style="max-width:90px" value="${esc(l?.value ?? '')}" aria-label="Antal billeder" ${mode === 'tal' ? '' : 'hidden'}></div>
    <div class="hint">${esc(hint)}</div></div>`;
}

export function readLimit(form: HTMLElement): { image_limit_mode: string; image_limit: string | null } {
  return { image_limit_mode: segValue(form, 'image_limit_mode') || 'arv', image_limit: val(form, 'image_limit') || null };
}

/** Viser talfeltet, når "Tal" er valgt. */
export function bindLimit(form: HTMLElement): void {
  bindSeg(form, (name, v) => {
    if (name !== 'image_limit_mode') return;
    const input = $('[name="image_limit"]', form) as HTMLInputElement;
    input.hidden = v !== 'tal';
    if (v === 'tal') input.focus();
  });
}

// ---------------------------------------------------------------- Dialoger

/**
 * Dialog med en formular. onSubmit kaster en fejl for at holde dialogen åben (fejlen vises i bunden).
 * Returnerer true, når den er gemt.
 */
export function formDialog(title: string, body: string, confirmLabel: string, onSubmit: (form: HTMLFormElement) => Promise<void>, opts: { wide?: boolean; onOpen?: (form: HTMLFormElement) => void } = {}): Promise<boolean> {
  return new Promise((resolve) => {
    const d = document.createElement('dialog');
    d.className = 'fi-dialog' + (opts.wide ? ' wide' : '');
    d.innerHTML = `<form method="dialog" novalidate><div class="d-h">${esc(title)}</div><div class="d-b">${body}</div>
      <div class="d-f"><span class="inline-msg" role="alert" style="margin-right:auto"></span><button type="button" class="btn" data-a="no">Annullér</button><button type="submit" class="btn primary">${esc(confirmLabel)}</button></div></form>`;
    document.body.appendChild(d);
    const form = $('form', d) as HTMLFormElement;
    const msg = $('.inline-msg', d) as HTMLElement;
    const done = (v: boolean) => { d.close(); d.remove(); resolve(v); };
    d.addEventListener('click', (e) => { if ((e.target as HTMLElement).closest('[data-a="no"]')) done(false); });
    d.addEventListener('cancel', (e) => { e.preventDefault(); done(false); });
    form.addEventListener('keydown', (e) => { if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') { e.preventDefault(); form.requestSubmit(); } });
    form.addEventListener('submit', (e) => {
      e.preventDefault();
      const btn = $('button[type="submit"]', form) as HTMLButtonElement;
      btn.disabled = true;
      msg.textContent = '';
      onSubmit(form).then(() => done(true)).catch((err: Error) => { msg.textContent = err.message; }).finally(() => { btn.disabled = false; });
    });
    d.showModal();
    opts.onOpen?.(form);
    ($('input:not([type=hidden]):not([hidden]), select, textarea', form) as HTMLElement | null)?.focus();
  });
}

const TYPE_LABEL: Record<LookupHit['type'], string> = { person: 'person', band: 'band', organization: 'organisation', event: 'begivenhed', archive_link: 'arkivlink', motif: 'motiv' };

export interface Picked { uid?: string; name: string; type: LookupHit['type'] }

/**
 * Vælg en eksisterende person, et band, en organisation eller en begivenhed – eller opret en ny ud fra det skrevne navn.
 * Søger i alle de angivne typer på én gang.
 */
export function pickEntity(types: LookupHit['type'][], title: string, opts: { create?: boolean; exclude?: string[]; hint?: string; initial?: string } = {}): Promise<Picked | null> {
  return new Promise((resolve) => {
    const d = document.createElement('dialog');
    d.className = 'fi-dialog picker';
    d.innerHTML = `<div class="d-h">${esc(title)}</div><div class="d-b">
      <label class="search"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/></svg><input type="search" autocomplete="off" aria-label="Søg" placeholder="Skriv et navn …" value="${esc(opts.initial ?? '')}"></label>
      ${opts.hint ? `<div class="hint" style="margin-top:6px">${esc(opts.hint)}</div>` : ''}
      <ul class="pick-list" role="listbox" aria-label="Resultater"></ul></div>
      <div class="d-f"><button type="button" class="btn" data-a="no">Annullér</button></div>`;
    document.body.appendChild(d);
    const input = $('input', d) as HTMLInputElement;
    const list = $('.pick-list', d) as HTMLElement;
    let hits: LookupHit[] = [];
    let seq = 0;
    const done = (v: Picked | null) => { d.close(); d.remove(); resolve(v); };
    const render = () => {
      const q = input.value.trim();
      const shown = hits.filter((h) => !(opts.exclude ?? []).includes(h.uid));
      const exact = shown.some((h) => h.exact);
      list.innerHTML = shown.map((h, i) => `<li><button type="button" class="pick" data-i="${i}" role="option"><b>${esc(h.name)}</b>${types.length > 1 ? ` <span class="tag">${esc(TYPE_LABEL[h.type])}</span>` : ''}${h.sub ? ` <span class="muted">${esc(h.sub)}</span>` : ''}</button></li>`).join('')
        + (opts.create && q.length >= 2 ? types.filter((t) => t !== 'event' && t !== 'archive_link').map((t) => `<li><button type="button" class="pick create" data-new="${t}">Opret “${esc(q)}” som ny ${esc(TYPE_LABEL[t])}${exact ? ' <span class="muted">(et navn som dette findes allerede)</span>' : ''}</button></li>`).join('') : '')
        + (q.length >= 2 && shown.length === 0 && !opts.create ? '<li class="muted" style="padding:8px 2px">Ingen fundet.</li>' : '');
      for (const b of $$('button[data-i]', list)) b.addEventListener('click', () => { const h = shown[Number(b.dataset.i)]; done({ uid: h.uid, name: h.name, type: h.type }); });
      for (const b of $$('button[data-new]', list)) b.addEventListener('click', () => done({ name: q, type: b.dataset.new as LookupHit['type'] }));
    };
    const search = debounce(async () => {
      const q = input.value.trim();
      const my = ++seq;
      if (q.length < 1) { hits = []; render(); return; }
      try {
        const res = await Promise.all(types.map((t) => api<LookupHit[]>('/lookup', { query: { type: t, q, limit: 8 } })));
        if (my !== seq || !d.isConnected) return;
        hits = res.flat().sort((a, b) => Number(b.exact) - Number(a.exact));
        render();
      } catch { /* vis intet */ }
    }, 160);
    input.addEventListener('input', search);
    input.addEventListener('keydown', (e) => {
      if (e.key === 'ArrowDown') { e.preventDefault(); ($('button.pick', list) as HTMLElement | null)?.focus(); }
      if (e.key === 'Enter') { e.preventDefault(); ($('button.pick', list) as HTMLButtonElement | null)?.click(); }
    });
    list.addEventListener('keydown', (e) => {
      const btns = $$('button.pick', list);
      const i = btns.indexOf(document.activeElement as HTMLElement);
      if (e.key === 'ArrowDown') { e.preventDefault(); btns[Math.min(btns.length - 1, i + 1)]?.focus(); }
      if (e.key === 'ArrowUp') { e.preventDefault(); if (i <= 0) input.focus(); else btns[i - 1]?.focus(); }
    });
    d.addEventListener('click', (e) => { if ((e.target as HTMLElement).closest('[data-a="no"]')) done(null); });
    d.addEventListener('cancel', (e) => { e.preventDefault(); done(null); });
    d.showModal();
    input.focus();
    if (input.value) search();
  });
}

/** Formularfelter til et medlemskab (band) eller en tilknytning (organisation). */
export function membershipFields(kind: 'band' | 'organization', m: Partial<Membership> | null): string {
  const detailLabel = kind === 'band' ? 'Instrument' : 'Titel';
  return `<div class="grid-2">
      <div class="field"><label for="m-role">Rolle</label><input class="input" id="m-role" name="role" value="${esc(m?.role ?? '')}" placeholder="${kind === 'band' ? 'Fx forsanger' : 'Fx spiller, træner, formand'}"></div>
      <div class="field"><label for="m-detail">${detailLabel}</label><input class="input" id="m-detail" name="detail" value="${esc(m?.detail ?? '')}" placeholder="${kind === 'band' ? 'Fx guitar' : 'Fx anfører'}"></div>
    </div>
    <div class="grid-2">${dateInputs('start', m?.start ?? null, 'Fra')}${dateInputs('end', m?.end ?? null, 'Til')}</div>
    <label class="check"><input type="checkbox" name="is_current" ${m?.is_current ?? true ? 'checked' : ''}> Nuværende ${kind === 'band' ? 'medlem' : 'tilknytning'} <span class="muted">(fjernes automatisk, når der er en slutdato)</span></label>
    <div class="grid-2" style="margin-top:10px"><div class="field"><label>Synlighed</label>${visSelect('visibility', m?.visibility ?? config.defaultVisibility)}</div>
      <div class="field"><label for="m-notes">Noter</label><input class="input" id="m-notes" name="notes" value="${esc(m?.notes ?? '')}"></div></div>
    <div class="hint">Skifter personen rolle, så afslut det gamle medlemskab og opret et nyt. Så bevares historikken.</div>`;
}

export function readMembership(form: HTMLElement): Record<string, unknown> {
  return { role: val(form, 'role'), detail: val(form, 'detail'), start: readDate(form, 'start'), end: readDate(form, 'end'), is_current: checked(form, 'is_current'), visibility: val(form, 'visibility'), notes: val(form, 'notes') };
}

/** Rediger, afslut eller fjern et medlemskab. Returnerer true, hvis noget blev ændret. */
export async function editMembership(m: Membership, title: string): Promise<boolean> {
  return formDialog(title, membershipFields(m.kind, m), 'Gem', async (form) => {
    await api(`/memberships/${m.kind}/${m.id}`, { method: 'PUT', body: readMembership(form) });
  });
}

export async function endMembership(m: Membership, name: string): Promise<boolean> {
  const now = new Date();
  return formDialog(`Afslut ${m.kind === 'band' ? 'medlemskab' : 'tilknytning'}: ${name}`, `<p style="margin-top:0">Medlemskabet bevares i historikken med en slutdato.</p>${dateInputs('end', { year: now.getFullYear(), month: null, day: null }, 'Til')}`, 'Afslut', async (form) => {
    await api(`/memberships/${m.kind}/${m.id}`, { method: 'PUT', body: { end: readDate(form, 'end'), is_current: false } });
  });
}

export function categoryChecks(selected: string[]): string {
  const box = (c: { uid: string; name: string; is_active: boolean }) => `<label><input type="checkbox" name="cat" value="${esc(c.uid)}" ${selected.includes(c.uid) ? 'checked' : ''}> ${esc(c.name)}${c.is_active ? '' : ' <span class="muted">(deaktiveret)</span>'}</label>`;
  return `<div class="cat-picker" role="group" aria-label="Kategorier">${store.categories.map((t) => `<div class="grp">${box(t)}<div class="sub">${(t.children ?? []).map(box).join('')}</div></div>`).join('')}</div>`;
}

export function readCategories(form: HTMLElement): string[] {
  return $$('input[name="cat"]:checked', form).map((c) => (c as HTMLInputElement).value);
}

export function splitList(v: string): string[] {
  return v.split(',').map((s) => s.trim()).filter(Boolean);
}
