// Fotoindeks admin – app-skal, menu og navigation.
import { api, applyRightsClasses, can, config, type CategoryNode, type Meta } from './api.js';
import { esc } from './util.js';
import { toast } from './ui.js';
import { renderOverview } from './views/overview.js';
import { renderPersons } from './views/persons.js';
import { renderCategories } from './views/categories.js';
import { renderBands } from './views/bands.js';
import { renderOrganizations } from './views/organizations.js';
import { renderEvents } from './views/events.js';
import { renderLinks } from './views/links.js';
import { renderMotifs } from './views/motifs.js';
import { renderPhotos } from './views/photos.js';
import { renderAccess } from './views/access.js';
import { renderLists } from './views/lists.js';
import { renderTools } from './views/tools.js';
import { watchShares } from './share.js';

export const store: { meta: Meta | null; categories: CategoryNode[] } = { meta: null, categories: [] };

export async function loadCategories(): Promise<CategoryNode[]> {
  store.categories = await api<CategoryNode[]>('/categories');
  return store.categories;
}

const ICONS: Record<string, string> = {
  overblik: '<path d="M3 3h7v7H3zM14 3h7v4h-7zM14 11h7v10h-7zM3 14h7v7H3z"/>',
  personer: '<circle cx="12" cy="8" r="4"/><path d="M4 21c1.5-4 4.5-6 8-6s6.5 2 8 6"/>',
  kategorier: '<path d="M4 6h16M4 12h10M4 18h6"/>',
  bands: '<circle cx="8" cy="9" r="3"/><circle cx="16" cy="9" r="3"/><path d="M2 20c.8-3 3-5 6-5s5.2 2 6 5M12 18c.9-2 2.4-3 4-3 3 0 5.2 2 6 5"/>',
  organisationer: '<path d="M4 21V5l8-3 8 3v16M9 21v-5h6v5M8 9h2M14 9h2M8 13h2M14 13h2"/>',
  begivenheder: '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
  oversigter: '<path d="M4 5h16M4 10h16M4 15h10M4 20h6"/><path d="M17 14l3 3-3 3"/>',
  vaerktoejer: '<path d="M14.7 6.3a4 4 0 0 0-5.4 5.4L3 18l3 3 6.3-6.3a4 4 0 0 0 5.4-5.4l-2.5 2.5-2.4-.6-.6-2.4z"/>',
  adgang: '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>',
  motiver: '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 16l5-5 4 4 3-3 6 6"/><circle cx="16" cy="9" r="1.6"/>',
  billeder: '<rect x="3" y="3" width="8" height="8" rx="1"/><rect x="13" y="3" width="8" height="8" rx="1"/><rect x="3" y="13" width="8" height="8" rx="1"/><rect x="13" y="13" width="8" height="8" rx="1"/>',
  arkivlinks: '<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/>',
};
const MENU: [string, string, string][] = [
  ['overblik', 'Overblik', ''],
  ['personer', 'Personer', 'personer'],
  ['bands', 'Bands', 'bands'],
  ['organisationer', 'Organisationer', 'organisationer'],
  ['begivenheder', 'Begivenheder', 'begivenheder'],
  ['motiver', 'Motiver', 'motiver'],
  ['billeder', 'Billeder', 'billeder'],
  ['arkivlinks', 'Arkivlinks', 'arkivlinks'],
  ['oversigter', 'Oversigter', 'oversigter'],
  ['kategorier', 'Kategorier', 'kategorier'],
  ['vaerktoejer', 'Værktøjer', 'vaerktoejer'],
  ['adgang', 'Brugere og adgang', 'adgang'],
];

export function navigate(path: string, replace = false): void {
  const url = config.base.replace(/\/$/, '') + '/' + path.replace(/^\//, '');
  if (replace) history.replaceState(null, '', url);
  else history.pushState(null, '', url);
  void route();
}

function currentPath(): string {
  const base = config.base.replace(/\/$/, '');
  return decodeURIComponent(location.pathname.startsWith(base) ? location.pathname.slice(base.length) : location.pathname).replace(/^\/+|\/+$/g, '');
}

const app = document.getElementById('app') as HTMLElement;
let mountedView = '';

function shell(active: string): string {
  return `<aside class="side" id="fi-side" aria-label="Hovedmenu">
      <div class="brand"><b>${esc(config.systemName || 'Fotoindeks')}</b><span>Admin</span></div>
      <nav class="nav">${MENU.filter(([key]) => key !== 'adgang' || can('adgang')).map(([key, label, path]) => `<a href="${esc(config.base + path)}" data-link="${esc(path)}" class="${key === active ? 'on' : ''}" ${key === active ? 'aria-current="page"' : ''}><svg viewBox="0 0 24 24" aria-hidden="true">${ICONS[key]}</svg><span class="l">${esc(label)}</span></a>`).join('')}</nav>
      <div class="side-foot"><span class="who"><span>${esc(config.user.name)}</span><a href="${esc(config.logoutUrl)}">Log ud</a></span><button type="button" data-theme-toggle>Lys/mørk</button></div>
    </aside><div class="side-scrim" data-menu-close hidden></div>
    <header class="mtop"><button type="button" class="mtop-btn" data-menu aria-label="Åbn menuen" aria-expanded="false" aria-controls="fi-side"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg></button><b>${esc(MENU.find(([k]) => k === active)?.[1] ?? 'Fotoindeks')}</b><span class="mtop-brand">${esc(config.systemName || 'Fotoindeks')}</span></header>
    <div id="view" style="display:contents"></div>`;
}

async function route(): Promise<void> {
  const path = currentPath();
  const [section = ''] = path.split('/');
  const active = section === '' ? 'overblik' : section;
  const known = ['oversigter', 'vaerktoejer', 'personer', 'kategorier', 'bands', 'organisationer', 'begivenheder', 'motiver', 'billeder', 'arkivlinks', 'adgang'];
  const view = section === '' ? 'overblik' : known.includes(section) ? section : 'ukendt';
  const threeCol = ['personer', 'bands', 'organisationer', 'begivenheder', 'motiver', 'arkivlinks'].includes(view);

  if (mountedView !== active) {
    app.className = 'app' + (threeCol ? '' : ' two');
    app.innerHTML = shell(active);
  }
  app.removeAttribute('aria-busy');
  const target = document.getElementById('view') as HTMLElement;
  try {
    if (view === 'overblik') await renderOverview(target);
    else if (view === 'personer') await renderPersons(target, path.split('/').slice(1), mountedView === active);
    else if (view === 'kategorier') await renderCategories(target);
    else if (view === 'bands') await renderBands(target, path.split('/').slice(1));
    else if (view === 'organisationer') await renderOrganizations(target, path.split('/').slice(1));
    else if (view === 'begivenheder') await renderEvents(target, path.split('/').slice(1));
    else if (view === 'motiver') await renderMotifs(target, path.split('/').slice(1));
    else if (view === 'billeder') await renderPhotos(target);
    else if (view === 'arkivlinks') await renderLinks(target, path.split('/').slice(1));
    else if (view === 'adgang') await renderAccess(target);
    else if (view === 'oversigter') await renderLists(target);
    else if (view === 'vaerktoejer') await renderTools(target, path.split('/')[1] ?? '');
    else target.innerHTML = `<main class="col main"><div class="detail-empty"><div><b>Siden findes ikke</b><a href="${esc(config.base)}" data-link="">Til overblikket</a></div></div></main>`;
  } catch (e) {
    toast((e as Error).message, true);
  }
  mountedView = active;
}

/** Mobilmenu: sidemenuen glider ind fra venstre. */
function setMenu(open: boolean): void {
  app.classList.toggle('menu-open', open);
  const btn = app.querySelector('[data-menu]') as HTMLButtonElement | null;
  btn?.setAttribute('aria-expanded', String(open));
  const scrim = app.querySelector('.side-scrim') as HTMLElement | null;
  if (scrim) scrim.hidden = !open;
  if (open) (app.querySelector('.side .nav a.on, .side .nav a') as HTMLElement | null)?.focus();
  else if (btn && app.contains(document.activeElement) && document.activeElement?.closest('.side')) btn.focus();
}
document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && app.classList.contains('menu-open')) setMenu(false); });

function applyTheme(theme: string): void {
  document.documentElement.setAttribute('data-theme', theme);
}

async function boot(): Promise<void> {
  let theme: string | null = null;
  try { theme = localStorage.getItem('fi-theme'); } catch { /* ingen lokal lagring */ }
  applyTheme(theme ?? (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'));

  document.addEventListener('click', (e) => {
    const t = e.target as HTMLElement;
    if (t.closest('[data-menu]')) { setMenu(!app.classList.contains('menu-open')); return; }
    if (t.closest('[data-menu-close]')) { setMenu(false); return; }
    const link = t.closest('a[data-link]') as HTMLAnchorElement | null;
    if (link && link.closest('.side')) setMenu(false);
    if (link && !e.metaKey && !e.ctrlKey && !e.shiftKey && e.button === 0) {
      e.preventDefault();
      navigate(link.getAttribute('data-link') ?? '');
      return;
    }
    if (t.closest('[data-theme-toggle]')) {
      const next = document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
      applyTheme(next);
      try { localStorage.setItem('fi-theme', next); } catch { /* ingen lokal lagring */ }
    }
  });
  window.addEventListener('popstate', () => void route());

  try {
    store.meta = await api<Meta>('/meta');
    await loadCategories();
  } catch (e) {
    app.removeAttribute('aria-busy');
    app.innerHTML = `<div class="detail-empty"><div><b>Fotoindeks kunne ikke starte</b>${esc((e as Error).message)}</div></div>`;
    return;
  }
  await route();
}

applyRightsClasses();
watchShares();
void boot();
