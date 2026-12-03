// Fotoindeks admin – app-skal, menu og navigation.
import { api, config, type CategoryNode, type Meta } from './api.js';
import { esc } from './util.js';
import { toast } from './ui.js';
import { renderOverview } from './views/overview.js';
import { renderPersons, personsKey } from './views/persons.js';
import { renderCategories } from './views/categories.js';

export const store: { meta: Meta | null; categories: CategoryNode[] } = { meta: null, categories: [] };

export async function loadCategories(): Promise<CategoryNode[]> {
  store.categories = await api<CategoryNode[]>('/categories');
  return store.categories;
}

const ICONS: Record<string, string> = {
  overblik: '<path d="M3 3h7v7H3zM14 3h7v4h-7zM14 11h7v10h-7zM3 14h7v7H3z"/>',
  personer: '<circle cx="12" cy="8" r="4"/><path d="M4 21c1.5-4 4.5-6 8-6s6.5 2 8 6"/>',
  kategorier: '<path d="M4 6h16M4 12h10M4 18h6"/>',
};
const MENU: [string, string, string][] = [
  ['overblik', 'Overblik', ''],
  ['personer', 'Personer', 'personer'],
  ['kategorier', 'Kategorier', 'kategorier'],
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
  return `<aside class="side" aria-label="Hovedmenu">
      <div class="brand"><b>${esc(config.systemName || 'Fotoindeks')}</b><span>Admin</span></div>
      <nav class="nav">${MENU.map(([key, label, path]) => `<a href="${esc(config.base + path)}" data-link="${esc(path)}" class="${key === active ? 'on' : ''}" ${key === active ? 'aria-current="page"' : ''}><svg viewBox="0 0 24 24" aria-hidden="true">${ICONS[key]}</svg><span class="l">${esc(label)}</span></a>`).join('')}</nav>
      <div class="side-foot"><span class="who"><span>${esc(config.user.name)}</span><a href="${esc(config.logoutUrl)}">Log ud</a></span><button type="button" data-theme-toggle>Lys/mørk</button></div>
    </aside><div id="view" style="display:contents"></div>`;
}

async function route(): Promise<void> {
  const path = currentPath();
  const [section = ''] = path.split('/');
  const active = section === '' ? 'overblik' : section;
  const view = section === 'personer' ? 'personer' : section === 'kategorier' ? 'kategorier' : section === '' ? 'overblik' : 'ukendt';
  const mountKey = view === 'personer' ? 'personer:' + personsKey() : view;

  if (mountedView !== active) {
    app.className = 'app' + (view === 'personer' ? '' : ' two');
    app.innerHTML = shell(active);
  }
  app.removeAttribute('aria-busy');
  const target = document.getElementById('view') as HTMLElement;
  try {
    if (view === 'overblik') await renderOverview(target);
    else if (view === 'personer') await renderPersons(target, path.split('/').slice(1), mountedView === active);
    else if (view === 'kategorier') await renderCategories(target);
    else target.innerHTML = `<main class="col main"><div class="detail-empty"><div><b>Siden findes ikke</b><a href="${esc(config.base)}" data-link="">Til overblikket</a></div></div></main>`;
  } catch (e) {
    toast((e as Error).message, true);
  }
  mountedView = active;
  void mountKey;
}

function applyTheme(theme: string): void {
  document.documentElement.setAttribute('data-theme', theme);
}

async function boot(): Promise<void> {
  let theme: string | null = null;
  try { theme = localStorage.getItem('fi-theme'); } catch { /* ingen lokal lagring */ }
  applyTheme(theme ?? (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'));

  document.addEventListener('click', (e) => {
    const t = e.target as HTMLElement;
    const link = t.closest('a[data-link]') as HTMLAnchorElement | null;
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

void boot();
