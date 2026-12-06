// Billeder: hele billedarkivet med søgning i billedtekst, emneord, sted og motiv – også løse billeder
// (genrefotos uden person, band, motiv eller begivenhed).
import { api, type Image } from '../api.js';
import { $, debounce, esc, fmtNum } from '../util.js';
import { toast } from '../ui.js';
import { bindMissing, editImage, imageGrid, looseUpload } from './images.js';

interface ImageList { items: Image[]; total: number; page: number; per_page: number }

const SHOW: [string, string][] = [['', 'Alle billeder'], ['loose', 'Løse billeder (uden tilknytning)'], ['unassigned', 'Uden begivenhed']];

export async function renderPhotos(target: HTMLElement): Promise<void> {
  const url = new URL(window.location.href);
  const f: Record<string, string> = { q: url.searchParams.get('q') ?? '', vis: url.searchParams.get('vis') ?? '', aar: url.searchParams.get('aar') ?? '', synlighed: url.searchParams.get('synlighed') ?? '' };
  let page = 1;
  let items: Image[] = [];
  let seq = 0;
  target.innerHTML = `<main class="col main"><div class="page">
    <div class="page-head"><div><h1>Billeder</h1><p>Hele billedarkivet. Søg i billedtekst, emneord, sted og motiv. Løse billeder er genrefotos og lignende uden person, band, motiv eller begivenhed.</p></div>
      <button class="btn primary" type="button" id="ph-upload" data-act="upload">+ Upload løse billeder</button></div>
    <div class="ph-filters">
      <label class="search"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/></svg><input type="search" id="ph-q" aria-label="Søg i billeder" placeholder="Fx regn, Axeltorv, politibil …" value="${esc(f.q)}"></label>
      <select class="input" id="ph-vis" aria-label="Vis">${SHOW.map(([k, l]) => `<option value="${k}" ${k === f.vis ? 'selected' : ''}>${esc(l)}</option>`).join('')}</select>
      <input class="input num" id="ph-aar" inputmode="numeric" aria-label="År" placeholder="År" value="${esc(f.aar)}" style="width:90px">
      <select class="input" id="ph-syn" aria-label="Synlighed"><option value="">Al synlighed</option>${[['offentlig', 'Offentlig'], ['godkendte', 'Kun godkendte'], ['ikke_offentlig', 'Ikke-offentlig']].map(([k, l]) => `<option value="${k}" ${k === f.synlighed ? 'selected' : ''}>${l}</option>`).join('')}</select>
    </div>
    <p class="muted" id="ph-count" style="margin:10px 0 0"></p>
    <div id="ph-grid"></div>
    <p><button class="btn" type="button" id="ph-more" hidden>Vis flere</button></p>
  </div></main>`;
  const grid = $('#ph-grid', target) as HTMLElement;
  const more = $('#ph-more', target) as HTMLButtonElement;
  const count = $('#ph-count', target) as HTMLElement;
  const load = async (append = false) => {
    const query: Record<string, string> = { page: String(page), per_page: '60' };
    if (f.q) query.q = f.q;
    if (f.vis === 'loose') query.loose = '1';
    if (f.vis === 'unassigned') query.unassigned = '1';
    if (/^\d{4}$/.test(f.aar)) query.year = f.aar;
    if (f.synlighed) query.visibility = f.synlighed;
    const my = ++seq;
    const r = await api<ImageList>('/images', { query });
    if (my !== seq) return; // et nyere kald er på vej
    items = append ? [...items, ...r.items] : r.items;
    count.textContent = `${fmtNum(r.total)} ${r.total === 1 ? 'billede' : 'billeder'}`;
    grid.innerHTML = items.length ? imageGrid(items) : '<p class="muted">Ingen billeder fundet.</p>';
    bindMissing(grid);
    more.hidden = items.length >= r.total;
  };
  const apply = () => {
    const u = new URL(window.location.href);
    for (const [k, v] of Object.entries(f)) { if (v) u.searchParams.set(k, v); else u.searchParams.delete(k); }
    history.replaceState(history.state, '', u);
    page = 1;
    void load().catch((e: Error) => toast(e.message, true));
  };
  const q = $('#ph-q', target) as HTMLInputElement;
  q.addEventListener('input', debounce(() => { f.q = q.value.trim(); apply(); }, 250));
  ($('#ph-vis', target) as HTMLSelectElement).addEventListener('change', (e) => { f.vis = (e.target as HTMLSelectElement).value; apply(); });
  ($('#ph-syn', target) as HTMLSelectElement).addEventListener('change', (e) => { f.synlighed = (e.target as HTMLSelectElement).value; apply(); });
  const aar = $('#ph-aar', target) as HTMLInputElement;
  aar.addEventListener('input', debounce(() => { f.aar = aar.value.trim(); if (!f.aar || /^\d{4}$/.test(f.aar)) apply(); }, 300));
  more.addEventListener('click', () => { page++; void load(true).catch((e: Error) => toast(e.message, true)); });
  grid.addEventListener('click', (e) => {
    const im = (e.target as HTMLElement).closest('[data-img]') as HTMLElement | null;
    if (im) void editImage(im.dataset.img!).then((ok) => { if (ok) void load(); }).catch((err: Error) => toast(err.message, true));
  });
  ($('#ph-upload', target) as HTMLElement).addEventListener('click', () => void looseUpload(null).then((n) => { if (n) { toast(`${n} ${n === 1 ? 'billede' : 'billeder'} uploadet`); void load(); } }));
  await load();
}
