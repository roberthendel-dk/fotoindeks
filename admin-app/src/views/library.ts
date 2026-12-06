// Vælg eksisterende billeder fra WordPress' mediebibliotek. Billederne kopieres ind i Fotoindeks' beskyttede mappe;
// originalen bliver i mediebiblioteket (og er dér offentligt tilgængelig), medmindre brugeren vælger at slette den.
import { api, type LibraryItem } from '../api.js';
import { $, $$, esc, fmtNum } from '../util.js';
import { formDialog } from '../rel.js';

export interface LibraryPick { id: number; name: string; thumb: string | null }
export interface LibraryChoice { picks: LibraryPick[]; deleteOriginal: boolean }

export async function pickFromLibrary(): Promise<LibraryChoice | null> {
  const chosen = new Map<number, LibraryPick>();
  let page = 1;
  let q = '';
  let result: LibraryChoice | null = null;
  await formDialog('Vælg fra mediebiblioteket', `
    <input class="input" type="search" placeholder="Søg på titel eller filnavn" aria-label="Søg i mediebiblioteket" data-lib-q>
    <p class="muted lib-sum" aria-live="polite">Henter …</p>
    <div class="lib-grid" role="list"></div>
    <div class="lib-more"></div>
    <div class="note">Billedet <b>kopieres</b> ind i Fotoindeks: GPS og EXIF fjernes, og det får den synlighed og de markeringer, du vælger. Originalen i mediebiblioteket er stadig offentligt tilgængelig for alle, der kender adressen.</div>
    <label class="check" style="margin-top:8px"><input type="checkbox" name="delete_original"> Slet originalerne fra mediebiblioteket bagefter <span class="muted">(kun dem, der ikke bruges i indlæg eller sider)</span></label>`, 'Tilføj valgte', async (form) => {
    if (!chosen.size) throw new Error('Vælg mindst ét billede.');
    result = { picks: [...chosen.values()], deleteOriginal: ($('input[name="delete_original"]', form) as HTMLInputElement).checked };
  }, {
    wide: true,
    onOpen: (form) => {
      const grid = $('.lib-grid', form) as HTMLElement;
      const seen = new Map<number, LibraryItem>();
      const more = $('.lib-more', form) as HTMLElement;
      const sum = $('.lib-sum', form) as HTMLElement;
      const submit = $('button[type="submit"]', form) as HTMLButtonElement;
      const label = () => { submit.textContent = chosen.size ? `Tilføj ${fmtNum(chosen.size)} ${chosen.size === 1 ? 'billede' : 'billeder'}` : 'Tilføj valgte'; };
      const load = async (append: boolean) => {
        const r = await api<{ items: LibraryItem[]; total: number; page: number; pages: number }>('/media-library', { query: { q, page: String(page) } });
        const html = r.items.map((it) => `<label class="lib-item" role="listitem"><input type="checkbox" value="${it.id}" ${chosen.has(it.id) ? 'checked' : ''} aria-label="Vælg ${esc(it.title || it.filename)}">
          <span class="lib-thumb">${it.thumb ? `<img src="${esc(it.thumb)}" alt="" loading="lazy">` : ''}</span>
          <span class="lib-name">${esc(it.title || it.filename)}</span>
          <span class="muted lib-meta">${it.width ? `${it.width} × ${it.height}` : ''}${it.imported ? ' · <b>hentet ind før</b>' : ''}</span></label>`).join('');
        grid.innerHTML = append ? grid.innerHTML + html : html;
        r.items.forEach((it) => seen.set(it.id, it));
        sum.textContent = r.total ? `${fmtNum(r.total)} ${r.total === 1 ? 'billede' : 'billeder'} i mediebiblioteket${q ? ' matcher' : ''}.` : (q ? 'Ingen billeder matcher søgningen.' : 'Mediebiblioteket har ingen JPEG-, PNG- eller WebP-billeder.');
        more.innerHTML = r.page < r.pages ? '<button type="button" class="btn">Vis flere</button>' : '';
      };
      grid.addEventListener('change', (e) => {
        const cb = e.target as HTMLInputElement;
        const id = Number(cb.value);
        const it = seen.get(id);
        if (cb.checked && it) chosen.set(id, { id, name: it.title || it.filename, thumb: it.thumb }); else chosen.delete(id);
        cb.closest('.lib-item')?.classList.toggle('on', cb.checked);
        label();
      });
      more.addEventListener('click', () => { page++; void load(true); });
      let t: number | undefined;
      ($('[data-lib-q]', form) as HTMLInputElement).addEventListener('input', (e) => {
        window.clearTimeout(t);
        t = window.setTimeout(() => { q = (e.target as HTMLInputElement).value.trim(); page = 1; void load(false); }, 300);
      });
      void load(false).then(() => $$('.lib-item input:checked', grid).forEach((c) => c.closest('.lib-item')?.classList.add('on')));
    },
  });
  return result;
}
