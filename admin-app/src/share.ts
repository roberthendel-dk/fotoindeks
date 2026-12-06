// "Delt med grupper" på detaljesiderne (person, band, organisation, begivenhed, arkivlink).
// Siderne sætter blot shareSlot(...) ind; knappen fyldes ud her, når den dukker op i DOM'en.
import { api, can } from './api.js';
import { $, esc } from './util.js';
import { toast } from './ui.js';
import { formDialog } from './rel.js';

export type ShareType = 'person' | 'band' | 'organization' | 'event' | 'archive_link' | 'motif';
interface GroupLite { uid: string; name: string }

const NOUN: Record<ShareType, string> = { person: 'personen', band: 'bandet', organization: 'organisationen', event: 'begivenheden', archive_link: 'linket', motif: 'motivet' };
let groupsCache: { at: number; list: GroupLite[] } | null = null;

async function groups(): Promise<GroupLite[]> {
  if (!groupsCache || Date.now() - groupsCache.at > 30000) groupsCache = { at: Date.now(), list: await api<GroupLite[]>('/groups') };
  return groupsCache.list;
}

/** Pladsholder til knappen. Vises kun, når der findes adgangsgrupper. */
export function shareSlot(type: ShareType, uid: string, visibility: string): string {
  return `<span class="share-slot" data-share-type="${type}" data-share-uid="${esc(uid)}" data-share-vis="${esc(visibility)}"></span>`;
}

async function hydrate(el: HTMLElement): Promise<void> {
  el.dataset.hydrated = '1';
  const type = el.dataset.shareType as ShareType;
  const uid = el.dataset.shareUid as string;
  const vis = el.dataset.shareVis as string;
  if (!can('deling')) return;
  try {
    const all = await groups();
    if (!all.length) return;
    const { groups: shared } = await api<{ groups: string[] }>(`/shares/${type}/${uid}`);
    const names = all.filter((g) => shared.includes(g.uid)).map((g) => g.name);
    const effective = vis === 'godkendte' && names.length;
    el.innerHTML = `<button class="btn sm ghost share-btn${effective ? ' on' : ''}" type="button" title="Del med adgangsgrupper">${names.length ? `Delt med ${esc(names.join(', '))}` : 'Del med gruppe …'}</button>`;
    ($('button', el) as HTMLButtonElement).addEventListener('click', () => void edit(el, type, uid, vis, all, shared));
  } catch {
    el.innerHTML = '';
  }
}

async function edit(el: HTMLElement, type: ShareType, uid: string, vis: string, all: GroupLite[], shared: string[]): Promise<void> {
  const hint = vis === 'ikke_offentlig'
    ? `<div class="note warn">${NOUN[type][0].toUpperCase() + NOUN[type].slice(1)} er <b>ikke-offentlig</b> og ses aldrig af grupper – heller ikke når den er delt. Skift til “Kun godkendte”, hvis gruppen skal se den.</div>`
    : vis === 'offentlig'
      ? `<div class="hint">${NOUN[type][0].toUpperCase() + NOUN[type].slice(1)} er offentlig, så alle kan allerede se den. Delingen får betydning, hvis du senere ændrer til “Kun godkendte”.</div>`
      : `<div class="hint">Gruppen ser ${NOUN[type]} og det “Kun godkendte”, der hører til (fx deltagelser og billeder). Andet “Kun godkendte” ses ikke, før det også er delt.</div>`;
  const ok = await formDialog(`Del ${NOUN[type]} med grupper`, `
    <fieldset class="field" style="border:0;padding:0;margin:0"><legend class="sr-only">Grupper</legend>
      ${all.map((g) => `<label class="check"><input type="checkbox" name="grp" value="${esc(g.uid)}" ${shared.includes(g.uid) ? 'checked' : ''}> ${esc(g.name)}</label>`).join('')}</fieldset>
    ${type === 'event' ? '<label class="check" style="margin-top:8px"><input type="checkbox" name="with_participants"> Del også deltagerne (personer og bands ved begivenheden)</label>' : ''}
    ${hint}`, 'Gem deling', async (f) => {
    const chosen = Array.from(f.querySelectorAll<HTMLInputElement>('input[name="grp"]:checked')).map((i) => i.value);
    const withP = !!(f.querySelector('input[name="with_participants"]') as HTMLInputElement | null)?.checked;
    await api(`/shares/${type}/${uid}`, { method: 'PUT', body: { groups: chosen, with_participants: withP } });
  });
  if (!ok) return;
  toast('Delingen er gemt');
  el.removeAttribute('data-hydrated');
  void hydrate(el);
}

/** Fylder alle nye pladsholdere ud – også dem, der kommer, når en side tegnes igen. */
export function watchShares(root: HTMLElement = document.body): void {
  const run = () => root.querySelectorAll<HTMLElement>('.share-slot:not([data-hydrated])').forEach((el) => void hydrate(el));
  new MutationObserver(run).observe(root, { childList: true, subtree: true });
  run();
}

/** Når grupper oprettes eller slettes. */
export function forgetGroups(): void {
  groupsCache = null;
}
