// Kategorier: opret, omdøb, flyt, sammenlæg, deaktivér og slet.
import { api, config, type CategoryNode } from '../api.js';
import { esc, fmtNum } from '../util.js';
import { chooseDialog, confirmDialog, toast } from '../ui.js';
import { loadCategories, store } from '../main.js';

function flat(tree: CategoryNode[]): CategoryNode[] {
  return tree.flatMap((t) => [t, ...(t.children ?? [])]);
}

export async function renderCategories(target: HTMLElement): Promise<void> {
  await loadCategories();
  const tree = store.categories;
  const rowHtml = (c: CategoryNode, child: boolean) => `<div class="cat-row ${child ? 'child' : ''} ${c.is_active ? '' : 'inactive'}" data-uid="${esc(c.uid)}">
      <div><span class="nm">${esc(c.name)}</span>${c.is_active ? '' : ' <span class="badge">deaktiveret</span>'}</div>
      <a class="num muted" href="${esc(config.base + 'personer?kategori=' + c.uid)}" data-link="personer?kategori=${esc(c.uid)}" title="Vis personerne">${fmtNum(c.person_count)} pers.</a>
      <div class="acts" data-need="kategorier">
        <button class="btn sm ghost" type="button" data-act="rename">Omdøb</button>
        <button class="btn sm ghost" type="button" data-act="move">Flyt</button>
        <button class="btn sm ghost" type="button" data-act="merge">Sammenlæg</button>
        <button class="btn sm ghost" type="button" data-act="toggle">${c.is_active ? 'Deaktivér' : 'Aktivér'}</button>
        <button class="btn sm ghost danger" type="button" data-act="delete">Slet</button>
      </div></div>`;

  target.innerHTML = `<main class="col main"><div class="page" style="max-width:980px">
    <div class="page-head"><div><h1>Kategorier</h1><p>To niveauer: kategori og underkategori. En person kan have flere kategorier.</p></div></div>
    <form class="panel" id="c-new" style="margin-bottom:18px"><div class="panel-b" style="display:grid;grid-template-columns:1fr 260px auto;gap:10px;align-items:end">
      <div class="field" style="margin:0"><label for="c-name">Ny kategori</label><input class="input" id="c-name" placeholder="Fx Skuespillere" required></div>
      <div class="field" style="margin:0"><label for="c-parent">Placering</label><select class="input" id="c-parent"><option value="">Hovedkategori</option>${tree.map((t) => `<option value="${esc(t.uid)}">Under ${esc(t.name)}</option>`).join('')}</select></div>
      <button class="btn primary" type="submit">Opret</button></div></form>
    <section class="panel" id="c-list">${tree.length ? tree.map((t) => rowHtml(t, false) + (t.children ?? []).map((c) => rowHtml(c, true)).join('')).join('') : '<div class="empty-state"><b>Ingen kategorier</b>Opret den første ovenfor.</div>'}</section>
    <p class="muted" style="font-size:12px;margin-top:12px">En kategori, der er i brug, kan ikke slettes. Læg den sammen med en anden, eller deaktivér den. Deaktiverede kategorier bevares på personerne, men foreslås ikke ved nye registreringer.</p>
  </div></main>`;

  const run = async (fn: () => Promise<unknown>, ok: string) => {
    try {
      await fn();
      toast(ok);
      await renderCategories(target);
    } catch (e) {
      toast((e as Error).message, true);
    }
  };

  target.querySelector('#c-new')?.addEventListener('submit', (e) => {
    e.preventDefault();
    const name = (target.querySelector('#c-name') as HTMLInputElement).value;
    const parent = (target.querySelector('#c-parent') as HTMLSelectElement).value;
    void run(() => api('/categories', { method: 'POST', body: { name, parent_uid: parent || null } }), 'Kategorien er oprettet');
  });

  target.querySelector('#c-list')?.addEventListener('click', (e) => {
    const btn = (e.target as HTMLElement).closest('button[data-act]') as HTMLButtonElement | null;
    if (!btn) return;
    const uid = btn.closest('[data-uid]')?.getAttribute('data-uid') ?? '';
    const cat = flat(tree).find((c) => c.uid === uid);
    if (!cat) return;
    const act = btn.dataset.act;
    void (async () => {
      if (act === 'rename') {
        const row = btn.closest('.cat-row') as HTMLElement;
        const nm = row.querySelector('.nm') as HTMLElement;
        nm.innerHTML = `<input class="input" value="${esc(cat.name)}" aria-label="Nyt navn" style="height:28px;max-width:320px">`;
        const input = nm.querySelector('input') as HTMLInputElement;
        input.focus();
        input.select();
        const commit = () => void run(() => api('/categories/' + uid, { method: 'PUT', body: { name: input.value } }), 'Kategorien er omdøbt');
        input.addEventListener('keydown', (ev) => {
          if (ev.key === 'Enter') commit();
          if (ev.key === 'Escape') void renderCategories(target);
        });
        input.addEventListener('blur', () => { if (input.value.trim() !== cat.name) commit(); else void renderCategories(target); });
      } else if (act === 'move') {
        const options = [{ value: '', label: 'Gør til hovedkategori' }, ...tree.filter((t) => t.uid !== uid).map((t) => ({ value: t.uid, label: 'Under ' + t.name }))];
        const to = await chooseDialog(`Flyt "${cat.name}"`, 'Vælg den nye placering.', options, 'Flyt');
        if (to !== null) void run(() => api('/categories/' + uid, { method: 'PUT', body: { parent_uid: to || null } }), 'Kategorien er flyttet');
      } else if (act === 'merge') {
        const options = flat(tree).filter((c) => c.uid !== uid).map((c) => ({ value: c.uid, label: (c.parent_uid ? '— ' : '') + c.name }));
        const to = await chooseDialog(`Sammenlæg "${cat.name}"`, `Alle ${cat.person_count} personer flyttes til den valgte kategori, og "${cat.name}" slettes. Intet andet går tabt.`, options, 'Sammenlæg');
        if (to) void run(() => api('/categories/' + uid + '/merge', { method: 'POST', body: { target: to } }), 'Kategorierne er lagt sammen');
      } else if (act === 'toggle') {
        void run(() => api('/categories/' + uid, { method: 'PUT', body: { is_active: !cat.is_active } }), cat.is_active ? 'Kategorien er deaktiveret' : 'Kategorien er aktiveret');
      } else if (act === 'delete') {
        if (await confirmDialog(`Slet "${cat.name}"?`, 'Kategorien slettes permanent. Det kan kun lade sig gøre, når den ikke er i brug.', 'Slet kategori', true)) {
          void run(() => api('/categories/' + uid, { method: 'DELETE' }), 'Kategorien er slettet');
        }
      }
    })();
  });
}
