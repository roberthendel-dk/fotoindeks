// Værktøjer: import, eksport og backup, dubletter, statistik, papirkurv og datakvalitet.
import { api, can, downloadHref } from '../api.js';
import { $, esc, fmtDateTime, fmtNum } from '../util.js';
import { confirmDialog, toast, visBadge } from '../ui.js';
import { formDialog, pickEntity, val } from '../rel.js';
import { navigate, store } from '../main.js';
import { readSheet, type Sheet } from '../sheet.js';
import type { Visibility } from '../api.js';

/** Faner, der kræver et område for overhovedet at give mening. */
const TAB_NEED: Record<string, string> = { import: 'import', eksport: 'eksport', system: 'adgang' };
const tabAllowed = (k: string): boolean => !TAB_NEED[k] || can(TAB_NEED[k] as string);
const TABS: [string, string][] = [['import', 'Import'], ['eksport', 'Eksport og backup'], ['dubletter', 'Dubletter'], ['statistik', 'Statistik'], ['papirkurv', 'Papirkurv'], ['kvalitet', 'Datakvalitet'], ['system', 'Systemtjek']];
const TYPE_LABEL: Record<string, string> = { persons: 'Personer', bands: 'Bands', organizations: 'Organisationer', events: 'Begivenheder', images: 'Billeder' };
const DETAIL: Record<string, string> = { person: 'personer', band: 'bands', organization: 'organisationer', event: 'begivenheder', archive_link: 'arkivlinks', persons: 'personer', bands: 'bands', organizations: 'organisationer', events: 'begivenheder' };

export async function renderTools(target: HTMLElement, tab: string): Promise<void> {
  const active = TABS.some(([k]) => k === tab && tabAllowed(k)) ? tab : (TABS.find(([k]) => tabAllowed(k)) as [string, string])[0];
  target.innerHTML = `<main class="col main"><div class="page tools">
    <div class="page-head"><div><h1>Værktøjer</h1><p>Import, eksport, backup, oprydning og statistik.</p></div></div>
    <nav class="seg tool-tabs" aria-label="Værktøjer">${TABS.filter(([k]) => tabAllowed(k)).map(([k, l]) => `<a href="vaerktoejer/${k}" data-link="vaerktoejer/${k}" class="${k === active ? 'on' : ''}" ${k === active ? 'aria-current="page"' : ''}>${esc(l)}</a>`).join('')}</nav>
    <div class="tool-body"><p class="muted">Indlæser …</p></div></div></main>`;
  const body = $('.tool-body', target) as HTMLElement;
  const fn = { import: importTab, eksport: exportTab, dubletter: duplicatesTab, statistik: statsTab, papirkurv: trashTab, kvalitet: qualityTab, system: systemTab }[active as 'import'];
  await fn(body);
}

// ======================================================================== Import

interface ImportField { key: string; label: string; aliases: string[]; list: boolean }
interface ImportMeta { types: { type: string; label: string; fields: ImportField[] }[]; chunk: number; history: ImportHistory[] }
interface ImportHistory { uid: string; filename: string; type: string; status: string; total: number; created: number; updated: number; skipped: number; errors: { row: number; message: string }[]; created_at: string; finished_at: string | null }
interface PreviewRow { row: number; name: string; action: 'ny' | 'match' | 'dublet_i_fil' | 'fejl'; error?: string; warnings: string[]; match?: { uid: string; name: string; via: string }; fill?: string[]; conflicts?: { field: string; current: string; file: string }[]; similar?: string[] }

const fold = (s: string) => s.toLowerCase().normalize('NFKD').replace(/[̀-ͯ]/g, '').replace(/æ/g, 'ae').replace(/ø/g, 'oe').replace(/å/g, 'aa').replace(/[^a-z0-9]+/g, ' ').trim();

async function importTab(box: HTMLElement): Promise<void> {
  const meta = await api<ImportMeta>('/import/meta');
  let type = 'persons';
  let sheet: Sheet | null = null;
  let filename = '';
  let preview: PreviewRow[] = [];
  const choices = new Map<number, string>();

  const fieldsOf = () => meta.types.find((t) => t.type === type)?.fields ?? [];
  const autoMap = (): Record<string, number> => {
    const map: Record<string, number> = {};
    if (!sheet) return map;
    const heads = sheet.headers.map(fold);
    for (const f of fieldsOf()) {
      const i = heads.findIndex((h) => [f.label, f.key, ...f.aliases].map(fold).includes(h));
      if (i >= 0 && !Object.values(map).includes(i)) map[f.key] = i;
    }
    return map;
  };
  let map: Record<string, number> = {};

  const draw = () => {
    box.innerHTML = `<div class="tool-grid">
      <section class="panel"><div class="panel-h"><h3>1. Vælg fil</h3></div><div class="panel-b">
        <div class="seg" role="radiogroup" aria-label="Hvad importeres">${meta.types.map((t) => `<button type="button" data-itype="${t.type}" class="${t.type === type ? 'on' : ''}" aria-pressed="${t.type === type}">${esc(t.label)}</button>`).join('')}</div>
        <label class="drop import-drop"><input type="file" accept=".csv,.txt,.xlsx" data-file><b>${sheet ? esc(filename) : 'Vælg en CSV- eller Excel-fil'}</b><span class="muted">${sheet ? `${fmtNum(sheet.rows.length)} rækker, ${sheet.headers.length} kolonner` : 'Første række skal være kolonneoverskrifter. Filen læses i browseren.'}</span></label>
        <p class="muted">Intet overskrives automatisk: rækker, der matcher en eksisterende post, springes over, medmindre du vælger andet for netop dem.
          <a href="${esc(downloadHref({ kind: 'template', type }))}" download>Hent skabelon</a></p>
      </div></section>
      ${sheet ? `<section class="panel"><div class="panel-h"><h3>2. Match kolonner</h3></div><div class="panel-b">
        <table class="t map-t"><thead><tr><th>Felt i Fotoindeks</th><th>Kolonne i filen</th><th>Eksempel</th></tr></thead><tbody>
        ${fieldsOf().map((f) => `<tr><td>${esc(f.label)}${f.list ? ' <span class="muted">(liste)</span>' : ''}</td><td><select class="input" data-map="${esc(f.key)}" aria-label="Kolonne til ${esc(f.label)}"><option value="">Ikke med</option>${sheet!.headers.map((h, i) => `<option value="${i}" ${map[f.key] === i ? 'selected' : ''}>${esc(h)}</option>`).join('')}</select></td><td class="muted ex">${esc(map[f.key] !== undefined ? (sheet!.rows.find((r) => r[map[f.key]])?.[map[f.key]] ?? '') : '')}</td></tr>`).join('')}
        </tbody></table>
        <p class="muted">Lister (kategorier, tags, aliaser, nationaliteter) adskilles med komma. Kategorier skrives som navn eller "Forælder / Underkategori". Ukendte kategorier springes over.</p>
        <button type="button" class="btn primary" data-a="check">Gennemgå ${fmtNum(sheet.rows.length)} rækker</button>
      </div></section>` : ''}
    </div>
    <div class="import-preview"></div>
    <section class="panel" style="margin-top:16px"><div class="panel-h"><h3>Importhistorik</h3></div>
      ${meta.history.length ? `<table class="t"><thead><tr><th>Fil</th><th>Type</th><th>Status</th><th class="r">Oprettet</th><th class="r">Opdateret</th><th class="r">Sprunget over</th><th>Tidspunkt</th></tr></thead><tbody>${meta.history.map((h) => `<tr><td>${esc(h.filename)}${h.errors.length ? `<details><summary class="muted">${h.errors.length} fejl</summary>${h.errors.slice(0, 30).map((e) => `<div class="muted">Række ${e.row + 2}: ${esc(e.message)}</div>`).join('')}</details>` : ''}</td><td>${esc(TYPE_LABEL[h.type] ?? h.type)}</td><td>${esc({ faerdig: 'Færdig', i_gang: 'I gang', annulleret: 'Afbrudt', fejlet: 'Fejlet', forhaandsvisning: 'Forhåndsvisning' }[h.status] ?? h.status)}</td><td class="r num">${fmtNum(h.created)}</td><td class="r num">${fmtNum(h.updated)}</td><td class="r num">${fmtNum(h.skipped)}</td><td class="num muted">${esc(fmtDateTime(h.created_at))}</td></tr>`).join('')}</tbody></table>` : '<div class="panel-b muted">Ingen importer endnu.</div>'}
    </section>`;
    if (preview.length) drawPreview();
  };

  const drawPreview = () => {
    const el = $('.import-preview', box) as HTMLElement;
    const n = (a: string) => preview.filter((r) => r.action === a).length;
    const choiceOf = (r: PreviewRow) => choices.get(r.row) ?? (r.action === 'ny' ? 'opret' : 'spring');
    const willCreate = preview.filter((r) => r.action !== 'fejl' && r.action !== 'match' && choiceOf(r) === 'opret').length;
    const willUpdate = preview.filter((r) => r.action === 'match' && choiceOf(r) !== 'spring').length;
    const badge = (r: PreviewRow) => ({ ny: '<span class="badge ok">Ny</span>', match: `<span class="badge">Findes${r.match?.via === 'uid' ? ' (uid)' : r.match?.via === 'alias' ? ' (alias)' : ''}</span>`, dublet_i_fil: '<span class="badge warn">Dublet i filen</span>', fejl: '<span class="badge err">Fejl</span>' }[r.action]);
    const select = (r: PreviewRow) => {
      if (r.action === 'fejl') return '<span class="muted">Springes over</span>';
      const opts: [string, string][] = r.action === 'match' ? [['spring', 'Spring over'], ['udfyld', 'Udfyld tomme felter'], ['overskriv', 'Overskriv med filens værdier']] : [['opret', 'Opret'], ['spring', 'Spring over']];
      return `<select class="input" data-choice="${r.row}" aria-label="Valg for række ${r.row + 2}">${opts.map(([v, l]) => `<option value="${v}" ${choiceOf(r) === v ? 'selected' : ''}>${l}</option>`).join('')}</select>`;
    };
    el.innerHTML = `<section class="panel" style="margin-top:16px"><div class="panel-h"><h3>3. Gennemse og vælg</h3>
      <span class="muted">${n('ny')} nye · ${n('match')} findes · ${n('dublet_i_fil')} dubletter i filen · ${n('fejl')} fejl</span></div>
      <div class="panel-b import-actions">
        ${n('match') ? `<span>Alle fundne:</span><button type="button" class="btn sm" data-all="spring">Spring over</button><button type="button" class="btn sm" data-all="udfyld">Udfyld tomme felter</button>` : ''}
        <span style="margin-left:auto"><b>${fmtNum(willCreate)}</b> oprettes, <b>${fmtNum(willUpdate)}</b> opdateres</span>
        <button type="button" class="btn primary" data-a="run" ${willCreate + willUpdate ? '' : 'disabled'}>Importér</button></div>
      <div class="tbl-wrap" style="max-height:60vh"><table class="t import-t"><thead><tr><th class="r">Række</th><th>Navn</th><th>Resultat</th><th>Detaljer</th><th>Valg</th></tr></thead><tbody>
      ${preview.map((r) => `<tr class="${r.action}"><td class="r num muted">${r.row + 2}</td><td><b>${esc(r.name || '—')}</b>${r.match && r.match.name !== r.name ? `<div class="muted">→ ${esc(r.match.name)}</div>` : ''}</td><td>${badge(r)}</td><td class="details">
        ${r.error ? `<div class="err-t">${esc(r.error)}</div>` : ''}
        ${r.warnings.map((w) => `<div class="warn-t">${esc(w)}</div>`).join('')}
        ${r.similar?.length ? `<div class="muted">Ligner: ${esc(r.similar.join(', '))}</div>` : ''}
        ${r.fill?.length ? `<div class="muted">Kan udfylde: ${esc(r.fill.join(', '))}</div>` : ''}
        ${r.conflicts?.length ? r.conflicts.map((c) => `<div class="conflict"><b>${esc(c.field)}:</b> "${esc(c.current)}" i Fotoindeks, "${esc(c.file)}" i filen</div>`).join('') : ''}
      </td><td>${select(r)}</td></tr>`).join('')}
      </tbody></table></div></section>`;
  };

  box.addEventListener('change', async (e) => {
    const el = e.target as HTMLInputElement;
    if (el.matches('[data-file]') && el.files?.[0]) {
      try {
        sheet = await readSheet(el.files[0]);
        filename = el.files[0].name;
        if (!sheet.rows.length) throw new Error('Filen har ingen rækker under overskrifterne.');
        map = autoMap();
        preview = [];
        choices.clear();
      } catch (err) { sheet = null; toast((err as Error).message, true); }
      draw();
    } else if (el.dataset.map !== undefined) {
      if (el.value === '') delete map[el.dataset.map]; else map[el.dataset.map] = Number(el.value);
      const ex = el.closest('tr')?.querySelector('.ex');
      if (ex && sheet) ex.textContent = el.value === '' ? '' : sheet.rows.find((r) => r[Number(el.value)])?.[Number(el.value)] ?? '';
      preview = [];
      ($('.import-preview', box) as HTMLElement).innerHTML = '';
    } else if (el.dataset.choice !== undefined) {
      choices.set(Number(el.dataset.choice), el.value);
      drawPreview();
    }
  });
  box.addEventListener('click', async (e) => {
    const t = e.target as HTMLElement;
    const it = t.closest('[data-itype]')?.getAttribute('data-itype');
    if (it) { type = it; map = autoMap(); preview = []; choices.clear(); draw(); return; }
    const all = t.closest('[data-all]')?.getAttribute('data-all');
    if (all) { preview.filter((r) => r.action === 'match').forEach((r) => choices.set(r.row, all)); drawPreview(); return; }
    const a = t.closest('[data-a]')?.getAttribute('data-a');
    if (a === 'check' && sheet) {
      const btn = t as HTMLButtonElement;
      btn.disabled = true;
      try {
        preview = [];
        for (let i = 0; i < sheet.rows.length; i += meta.chunk) {
          btn.textContent = `Gennemgår ${fmtNum(Math.min(i + meta.chunk, sheet.rows.length))} af ${fmtNum(sheet.rows.length)} …`;
          const r = await api<{ rows: PreviewRow[] }>('/import/preview', { method: 'POST', body: { type, map, rows: sheet.rows.slice(i, i + meta.chunk), offset: i } });
          preview.push(...r.rows);
        }
        // Dubletter i filen på tværs af bidder.
        const seen = new Map<string, number>();
        for (const r of preview) {
          if (r.action !== 'ny') continue;
          const k = fold(r.name);
          if (seen.has(k)) { r.action = 'dublet_i_fil'; r.warnings.push(`Samme navn står også i række ${(seen.get(k) as number) + 2}.`); } else seen.set(k, r.row);
        }
        drawPreview();
        $('.import-preview', box)?.scrollIntoView({ block: 'start', behavior: 'smooth' });
      } catch (err) { toast((err as Error).message, true); }
      btn.disabled = false;
      btn.textContent = `Gennemgå ${fmtNum(sheet.rows.length)} rækker`;
    } else if (a === 'run' && sheet) {
      if (!(await confirmDialog('Importér', 'Importen gemmer rækkerne i bidder á ' + meta.chunk + '. Den kan ikke fortrydes samlet, men alle ændringer logges.', 'Importér'))) return;
      const decisions: Record<number, string> = {};
      for (const r of preview) decisions[r.row] = choices.get(r.row) ?? (r.action === 'ny' ? 'opret' : 'spring');
      const btn = t as HTMLButtonElement;
      btn.disabled = true;
      const { uid } = await api<{ uid: string }>('/import', { method: 'POST', body: { type, filename, rows_total: sheet.rows.length, map } });
      const sum = { created: 0, updated: 0, skipped: 0, errors: [] as { row: number; message: string }[] };
      try {
        for (let i = 0; i < sheet.rows.length; i += meta.chunk) {
          btn.textContent = `Importerer ${fmtNum(Math.min(i + meta.chunk, sheet.rows.length))} af ${fmtNum(sheet.rows.length)} …`;
          const r = await api<typeof sum>(`/import/${uid}/rows`, { method: 'POST', body: { type, map, rows: sheet.rows.slice(i, i + meta.chunk), offset: i, decisions } });
          sum.created += r.created; sum.updated += r.updated; sum.skipped += r.skipped; sum.errors.push(...r.errors);
        }
        await api(`/import/${uid}/finish`, { method: 'POST', body: {} });
        toast(`Import færdig: ${sum.created} oprettet, ${sum.updated} opdateret, ${sum.skipped} sprunget over`);
      } catch (err) {
        await api(`/import/${uid}/finish`, { method: 'POST', body: { cancelled: true } }).catch(() => undefined);
        toast('Importen stoppede: ' + (err as Error).message + ' Det, der nåede at blive gemt, står i historikken.', true);
      }
      const fresh = await api<ImportMeta>('/import/meta');
      meta.history = fresh.history;
      sheet = null; preview = []; choices.clear();
      draw();
    }
  });
  draw();
}

// ======================================================================== Eksport og backup

interface Inspect { created_at: string; plugin_version: string; site: string; tables: { table: string; backup: number; now: number }[]; unknown_tables: string[]; images_missing: number }

async function exportTab(box: HTMLElement): Promise<void> {
  const m = await api<{ last: { at: string; result: Record<string, number> } | null; next: number | null }>('/maintenance');
  const fmts: [string, string][] = [['xlsx', 'Excel'], ['csv', 'CSV'], ['json', 'JSON']];
  box.innerHTML = `<div class="tool-grid">
    <section class="panel"><div class="panel-h"><h3>Eksport</h3></div><div class="panel-b">
      <p class="muted" style="margin-top:0">Hele registret pr. type. Vil du kun eksportere et udsnit, så filtrér under <a href="oversigter" data-link="oversigter">Oversigter</a> og eksportér derfra.</p>
      <table class="t"><tbody>${Object.entries(TYPE_LABEL).map(([t, l]) => `<tr><td>${esc(l)}</td><td class="r">${fmts.map(([f, fl]) => `<a class="btn sm" href="${esc(downloadHref({ kind: 'export', type: t, format: f, all: '1' }))}" download>${fl}</a>`).join(' ')}</td></tr>`).join('')}</tbody></table>
      <p class="muted">CSV bruger semikolon og UTF-8, så filen åbner korrekt i dansk Excel. Celler, der ligner formler, gøres ufarlige.</p>
    </div></section>
    <section class="panel"><div class="panel-h"><h3>Backup</h3></div><div class="panel-b">
      <p style="margin-top:0">Fuld backup af alle registreringer, relationer, kategorier, tags, links og indstillinger med stabile uid'er.</p>
      <p><a class="btn primary" href="${esc(downloadHref({ kind: 'backup' }))}" download>Hent backup (JSON)</a>
         <a class="btn" href="${esc(downloadHref({ kind: 'backup-zip' }))}" download>Hent backup med billeder (ZIP)</a></p>
      <p class="muted">Adgangskode, aktive sessioner og invitationslinks er ikke med og kan ikke genaktiveres fra en backup. ZIP-filen indeholder også de udvalgte billeder i fuld størrelse (uden EXIF og GPS).</p>
      <h4>Gendan fra backup</h4>
      <label class="drop"><input type="file" accept=".json,application/json" data-restore><b>Vælg en backup-fil (.json)</b><span class="muted">Du ser indholdet, før noget ændres.</span></label>
      <div class="restore-info"></div>
    </div></section>
    <section class="panel"><div class="panel-h"><h3>Automatisk oprydning</h3></div><div class="panel-b">
      <p style="margin-top:0">Kører dagligt: sletter revisionslog ældre end 24 måneder, udløbne preview-sessioner, loginforsøg ældre end 30 dage og afbryder importer, der aldrig blev afsluttet.</p>
      <p class="muted">Seneste kørsel: ${m.last ? `${esc(fmtDateTime(m.last.at))} (${Object.entries(m.last.result).map(([k, v]) => `${esc(k)}: ${v}`).join(', ')})` : 'endnu ikke kørt'}.
        ${m.next ? `Næste: ${esc(new Date(m.next * 1000).toLocaleString('da-DK'))}.` : ''}</p>
      <button type="button" class="btn" data-a="maintain">Kør oprydning nu</button>
    </div></section></div>`;

  let data: unknown = null;
  box.onchange = async (e) => {
    const el = e.target as HTMLInputElement;
    if (!el.matches('[data-restore]') || !el.files?.[0]) return;
    const info = $('.restore-info', box) as HTMLElement;
    try {
      data = JSON.parse(await el.files[0].text());
      const r = await api<Inspect>('/backup/inspect', { method: 'POST', body: { data } });
      const changed = r.tables.filter((t) => t.backup || t.now);
      info.innerHTML = `<div class="note warn"><b>Gendannelse erstatter alle nuværende data.</b> Backuppen er lavet ${esc(fmtDateTime(r.created_at?.replace('T', ' ').slice(0, 19)))} med version ${esc(r.plugin_version)}. Der gemmes automatisk en sikkerhedskopi af de nuværende data først.</div>
        <table class="t"><thead><tr><th>Tabel</th><th class="r">Nu</th><th class="r">I backup</th></tr></thead><tbody>${changed.map((t) => `<tr><td>${esc(t.table)}</td><td class="r num">${fmtNum(t.now)}</td><td class="r num">${fmtNum(t.backup)}</td></tr>`).join('')}</tbody></table>
        ${r.images_missing ? `<p class="warn-t">${fmtNum(r.images_missing)} billeder i backuppen har ingen fil på denne server. De skal lægges tilbage fra ZIP-backuppen (se vejledningen).</p>` : ''}
        <label class="field"><span>Skriv GENDAN for at bekræfte</span><input class="input" name="confirm" autocomplete="off"></label>
        <button type="button" class="btn danger" data-a="restore">Gendan</button>`;
    } catch (err) {
      data = null;
      info.innerHTML = `<p class="err-t">${esc(err instanceof SyntaxError ? 'Filen er ikke gyldig JSON.' : (err as Error).message)}</p>`;
    }
  };
  box.onclick = async (e) => {
    const a = (e.target as HTMLElement).closest('[data-a]')?.getAttribute('data-a');
    if (a === 'maintain') {
      const r = await api<Record<string, number>>('/maintenance', { method: 'POST' });
      toast('Oprydning kørt: ' + Object.entries(r).map(([k, v]) => `${k} ${v}`).join(', '));
      void exportTab(box);
    } else if (a === 'restore' && data) {
      const btn = e.target as HTMLButtonElement;
      btn.disabled = true;
      btn.textContent = 'Gendanner …';
      try {
        const r = await api<{ safety_copy: string; images_missing: number }>('/backup/restore', { method: 'POST', body: { data, confirm: val(box, 'confirm') } });
        toast('Data er gendannet. Sikkerhedskopi: ' + r.safety_copy);
        navigate('');
      } catch (err) { toast((err as Error).message, true); btn.disabled = false; btn.textContent = 'Gendan'; }
    }
  };
}

// ======================================================================== Dubletter

interface DupSide { uid: string; name: string; sub: string | null; events: number; images: number; memberships: number; visibility: Visibility; created_at: string }
interface MergeResult { target: { name: string }; source: { name: string }; moved: Record<string, number>; conflicts: { field: string; kept: string; dropped: string }[] }
const MOVED: Record<string, string> = { felter: 'tomme felter udfyldt', aliaser: 'aliaser', person_categories: 'kategorier', band_categories: 'kategorier', person_tags: 'tags', band_tags: 'tags', person_nationalities: 'nationaliteter', person_external_links: 'eksterne links', band_memberships: 'medlemskaber', organization_memberships: 'tilknytninger', event_persons: 'begivenheder', event_bands: 'begivenheder', photoshoot_persons: 'fotograferinger', photoshoot_bands: 'fotograferinger', image_persons: 'billeder', image_bands: 'billeder', arkivlinks: 'arkivlinks' };
const FIELD: Record<string, string> = { first_name: 'Fornavn', middle_name: 'Mellemnavn', last_name: 'Efternavn', artist_name: 'Kunstnernavn', profession: 'Profession', birth_year: 'Fødselsår', birth_month: 'Fødselsmåned', birth_day: 'Fødselsdag', death_year: 'Dødsår', description_public: 'Beskrivelse', status_override: 'Manuel status', visibility: 'Synlighed', genre: 'Genre', country_code: 'Land', founded_year: 'Dannet', dissolved_year: 'Opløst' };

async function duplicatesTab(box: HTMLElement, type: 'persons' | 'bands' = 'persons'): Promise<void> {
  const r = await api<{ pairs: { a: DupSide; b: DupSide; score: number }[]; total: number; ignored: number }>(`/duplicates/${type}`);
  const side = (s: DupSide, other: DupSide) => `<div class="dup-side"><a href="${DETAIL[type]}/${esc(s.uid)}" data-link="${DETAIL[type]}/${esc(s.uid)}"><b>${esc(s.name)}</b></a>${s.sub ? `<div class="muted">${esc(s.sub)}</div>` : ''}
    <div class="muted num">${fmtNum(s.events)} beg. · ${fmtNum(s.images)} billeder · ${fmtNum(s.memberships)} medlemskaber</div><div>${visBadge(s.visibility)} <span class="muted">oprettet ${esc(fmtDateTime(s.created_at))}</span></div>
    <button type="button" class="btn sm" data-keep="${esc(s.uid)}" data-drop="${esc(other.uid)}">Behold denne</button></div>`;
  box.innerHTML = `<div class="seg" role="radiogroup" aria-label="Type">${(['persons', 'bands'] as const).map((t) => `<button type="button" data-dtype="${t}" class="${t === type ? 'on' : ''}" aria-pressed="${t === type}">${TYPE_LABEL[t]}</button>`).join('')}</div>
    <p class="muted">${fmtNum(r.total)} mulige dubletter (navne eller aliaser, der ligner hinanden mindst 85 %). ${r.ignored ? `${fmtNum(r.ignored)} par er markeret som forskellige.` : ''} Når du lægger sammen, flyttes alt til den post, du beholder; den anden lægges i papirkurven, og dens navn bliver et alias.</p>
    ${r.pairs.length ? r.pairs.map((p) => `<section class="panel dup-pair"><div class="dup-score">${p.score} %</div>${side(p.a, p.b)}${side(p.b, p.a)}<div class="dup-x"><button type="button" class="btn sm" data-ignore="${esc(p.a.uid)}|${esc(p.b.uid)}">Ikke dubletter</button></div></section>`).join('') : '<div class="empty-inline">Ingen mulige dubletter fundet.</div>'}`;
  box.onclick = async (e) => {
    const t = e.target as HTMLElement;
    const dt = t.closest('[data-dtype]')?.getAttribute('data-dtype');
    if (dt) { void duplicatesTab(box, dt as 'persons' | 'bands'); return; }
    const ign = t.closest('[data-ignore]')?.getAttribute('data-ignore');
    if (ign) {
      const [a, b] = ign.split('|');
      await api(`/duplicates/${type}/ignore`, { method: 'POST', body: { a, b } });
      toast('Markeret som forskellige');
      void duplicatesTab(box, type);
      return;
    }
    const keep = t.closest('[data-keep]') as HTMLElement | null;
    if (keep) {
      const body = { target: keep.dataset.keep, source: keep.dataset.drop };
      const pv = await api<MergeResult>(`/merge/${type}/preview`, { method: 'POST', body });
      const moved = Object.entries(pv.moved).filter(([, n]) => n > 0).map(([k, n]) => `<li>${fmtNum(n)} ${esc(MOVED[k] ?? k)}</li>`).join('');
      const ok = await formDialog(`Læg "${pv.source.name}" ind i "${pv.target.name}"`, `<p style="margin-top:0">"${esc(pv.target.name)}" beholdes. "${esc(pv.source.name)}" lægges i papirkurven og kan findes der.</p>
        ${moved ? `<h4>Flyttes</h4><ul>${moved}</ul>` : '<p class="muted">Der er intet at flytte.</p>'}
        ${pv.conflicts.length ? `<h4>Forskelle – værdien fra "${esc(pv.target.name)}" beholdes</h4><ul>${pv.conflicts.map((c) => `<li><b>${esc(FIELD[c.field] ?? c.field)}:</b> ${esc(c.kept)} <span class="muted">(ikke ${esc(c.dropped)})</span></li>`).join('')}</ul>` : ''}`, 'Læg sammen', async () => {
        await api(`/merge/${type}`, { method: 'POST', body });
      });
      if (ok) { toast('Lagt sammen'); void duplicatesTab(box, type); }
    }
  };
}

// ======================================================================== Statistik

interface Stats {
  computed_at: string; event_filtered: boolean; labels: Record<string, string>; filters: Record<string, string | null>;
  totals: Record<string, number> & { persons_status: Record<string, number> };
  years: { year: string; events: number; photoshoots: number; images: number; participations: number; persons: number; persons_new: number; bands: number }[];
  categories: { name: string; registered: number; photographed: number }[]; event_types: { name: string; count: number }[];
  top_persons: { uid: string; name: string; events: number }[]; top_bands: { uid: string; name: string; events: number }[]; top_series: { uid: string; name: string; events: number }[];
}

async function statsTab(box: HTMLElement, filters: Record<string, string> = {}): Promise<void> {
  const s = await api<Stats>('/stats', { query: filters });
  const t = s.totals;
  const max = Math.max(1, ...s.categories.map((c) => c.registered));
  const yrs = s.years.filter((y) => y.year !== 'ukendt');
  const ymax = Math.max(1, ...yrs.map((y) => Math.max(y.events, y.persons_new)));
  const flat = store.categories.flatMap((c) => [{ uid: c.uid, name: c.name }, ...(c.children ?? []).map((x) => ({ uid: x.uid, name: `${c.name} / ${x.name}` }))]);
  const now = new Date().getFullYear();
  const top = (list: { uid: string; name: string; events: number }[], path: string) => list.length ? `<table class="t"><tbody>${list.map((p, i) => `<tr><td class="num muted" style="width:24px">${i + 1}</td><td>${path ? `<a href="${path}/${esc(p.uid)}" data-link="${path}/${esc(p.uid)}">${esc(p.name)}</a>` : esc(p.name)}</td><td class="r num">${fmtNum(p.events)} beg.</td></tr>`).join('')}</tbody></table>` : '<div class="panel-b muted">Ingen endnu.</div>';
  const chip = (k: string, label: string) => s.labels[k] ? `<span class="chip on">${label}: ${esc(s.labels[k])} <button type="button" class="x" data-unstat="${k}" aria-label="Fjern">×</button></span>` : '';
  box.innerHTML = `<form class="stats-bar" data-stats>
      <label>Fra år <input class="input" name="from" inputmode="numeric" size="5" value="${esc(filters.from ?? '')}" placeholder="${now - 10}"></label>
      <label>Til år <input class="input" name="to" inputmode="numeric" size="5" value="${esc(filters.to ?? '')}" placeholder="${now}"></label>
      <label>Kategori <select class="input" name="category"><option value="">Alle</option>${flat.map((c) => `<option value="${esc(c.uid)}" ${filters.category === c.uid ? 'selected' : ''}>${esc(c.name)}</option>`).join('')}</select></label>
      <button type="submit" class="btn">Opdatér</button>
      <button type="button" class="btn" data-a="pick">Begræns til band eller person …</button>
      <span class="chips">${chip('band', 'Band')}${chip('person', 'Person')}${chip('series', 'Serie')}</span>
      <span class="muted" style="margin-left:auto">Beregnet ${esc(fmtDateTime(s.computed_at))}</span></form>
    ${s.event_filtered ? '<p class="note">Filtreret på begivenheder: personer tælles ud fra deres deltagelse i de valgte begivenheder.</p>' : ''}
    <div class="kpis stats-kpis">
      <div><b>${fmtNum(t.persons_registered)}</b><span>Registrerede personer</span><small>alle statusser</small></div>
      <div><b>${fmtNum(t.persons_unique)}</b><span>Unikke personer ved begivenheder</span><small>også ikke bekræftede</small></div>
      <div><b>${fmtNum(t.persons_photographed)}</b><span>Faktisk fotograferede</span><small>individuelt eller i gruppe</small></div>
      <div><b>${fmtNum(t.persons_individual)}</b><span>Individuelt fotograferede</span></div>
      <div><b>${fmtNum(t.bands_photographed)}</b><span>Fotograferede bands</span><small>af ${fmtNum(t.bands_registered)} registrerede</small></div>
    </div>
    <div class="kpis kpis-2 stats-kpis">
      <div><b>${fmtNum(t.events)}</b><span>Begivenheder</span>${t.events_unknown_year ? `<small>${fmtNum(t.events_unknown_year)} uden år</small>` : ''}</div>
      <div><b>${fmtNum(t.photoshoots)}</b><span>Fotograferinger</span></div>
      <div><b>${fmtNum(t.participations)}</b><span>Deltagelser</span><small>person × begivenhed</small></div>
      <div><b>${fmtNum(t.public_persons + t.public_bands + t.public_events)}</b><span>Offentligt synlige</span><small>${fmtNum(t.public_persons)} pers., ${fmtNum(t.public_bands)} bands, ${fmtNum(t.public_events)} beg.</small></div>
    </div>
    <div class="grid3 stats-grid">
      <section class="panel" style="grid-column: span 2"><div class="panel-h"><h3>Pr. år</h3><span><span class="key"><i style="background:var(--ink-2)"></i>Begivenheder</span><span class="key"><i style="background:var(--ph-3)"></i>Nye fotograferede personer</span></span></div>
        <div class="panel-b">${yrs.length ? `<div class="ycols" role="img" aria-label="Begivenheder og nye fotograferede personer pr. år">${yrs.slice(0, 24).reverse().map((y) => `<div title="${esc(y.year)}: ${y.events} begivenheder, ${y.persons_new} nye personer"><span class="pair"><i style="height:${(y.events / ymax) * 100}%"></i><i class="b" style="height:${(y.persons_new / ymax) * 100}%"></i></span><em>${esc(y.year.slice(2))}</em></div>`).join('')}</div>` : '<p class="muted">Ingen begivenheder med kendt år.</p>'}
        <table class="t" style="margin-top:12px"><thead><tr><th>År</th><th class="r">Begivenheder</th><th class="r">Fotograferinger</th><th class="r">Billeder</th><th class="r">Deltagelser</th><th class="r">Unikke personer</th><th class="r">Nye personer</th><th class="r">Bands</th></tr></thead><tbody>
        ${s.years.map((y) => `<tr><td class="num">${y.year === 'ukendt' ? 'Ukendt år' : esc(y.year)}</td><td class="r num">${fmtNum(y.events)}</td><td class="r num">${fmtNum(y.photoshoots)}</td><td class="r num">${fmtNum(y.images)}</td><td class="r num">${fmtNum(y.participations)}</td><td class="r num">${fmtNum(y.persons)}</td><td class="r num">${fmtNum(y.persons_new)}</td><td class="r num">${fmtNum(y.bands)}</td></tr>`).join('') || '<tr><td colspan="8" class="muted">Ingen data.</td></tr>'}
        </tbody></table><p class="muted">Unikke personer tælles én gang pr. år; deltagelser tæller hver person ved hver begivenhed.</p></div></section>
      <section class="panel"><div class="panel-h"><h3>Fotograferede pr. kategori</h3></div><div class="panel-b hbars">
        ${s.categories.map((c) => `<div class="lbl"><span>${esc(c.name)}</span><span class="bar"><i style="width:${(c.registered / max) * 100}%"></i><i class="ph" style="width:${(c.photographed / max) * 100}%"></i></span></div><span class="num">${fmtNum(c.photographed)} <span class="muted">/ ${fmtNum(c.registered)}</span></span>`).join('') || '<span class="muted">Ingen kategorier.</span>'}
      </div><div class="panel-b muted">Fotograferede / registrerede. En person med flere kategorier tælles i hver, men kun én gang i totalen.</div></section>
      <section class="panel"><div class="panel-h"><h3>Mest fotograferede personer</h3></div>${top(s.top_persons, 'personer')}</section>
      <section class="panel"><div class="panel-h"><h3>Mest fotograferede bands</h3></div>${top(s.top_bands, 'bands')}</section>
      <section class="panel"><div class="panel-h"><h3>Største serier</h3></div>${top(s.top_series, '')}</section>
      <section class="panel"><div class="panel-h"><h3>Billeder og links</h3></div><table class="t"><tbody>
        <tr><td>Personer med udvalgte billeder</td><td class="r num">${fmtNum(t.persons_with_images)}</td></tr>
        <tr><td>Personer uden billeder</td><td class="r num">${fmtNum(t.persons_without_images)}</td></tr>
        <tr><td>Personer med arkivlinks</td><td class="r num">${fmtNum(t.persons_with_links)}</td></tr>
        <tr><td>Personer uden arkivlinks</td><td class="r num">${fmtNum(t.persons_without_links)}</td></tr>
        <tr><td>Udvalgte billeder</td><td class="r num">${fmtNum(t.images)}</td></tr>
        <tr><td>Arkivlinks</td><td class="r num">${fmtNum(t.archive_links)}</td></tr>
      </tbody></table></section>
      <section class="panel"><div class="panel-h"><h3>Begivenhedstyper</h3></div><table class="t"><tbody>${s.event_types.map((x) => `<tr><td>${esc(x.name)}</td><td class="r num">${fmtNum(x.count)}</td></tr>`).join('')}</tbody></table></section>
    </div>`;
  const form = $('[data-stats]', box) as HTMLFormElement;
  form.onsubmit = (e) => {
    e.preventDefault();
    const f: Record<string, string> = { ...filters };
    for (const k of ['from', 'to', 'category']) { const v = val(form, k); if (v) f[k] = v; else delete f[k]; }
    void statsTab(box, f);
  };
  box.onclick = async (e) => {
    const t2 = e.target as HTMLElement;
    const un = t2.closest('[data-unstat]')?.getAttribute('data-unstat');
    if (un) { const f = { ...filters }; delete f[un]; void statsTab(box, f); return; }
    if (t2.closest('[data-a="pick"]')) {
      const picked = await pickEntity(['band', 'person'], 'Begræns statistikken', { hint: 'Kun begivenheder, hvor bandet eller personen deltog.' });
      if (picked?.uid) void statsTab(box, { ...filters, [picked.type]: picked.uid });
    }
  };
}

// ======================================================================== Papirkurv

interface TrashItem { type: string; kind: string; label: string; uid: string; name: string; deleted_at: string; blocked: string | null; merged_into?: { uid: string; name: string }; thumb?: string }

async function trashTab(box: HTMLElement): Promise<void> {
  const r = await api<{ items: TrashItem[]; total: number }>('/trash');
  box.innerHTML = `<div class="trash-head"><p class="muted" style="margin:0">${fmtNum(r.total)} ${r.total === 1 ? 'post' : 'poster'} i papirkurven. Endelig sletning fjerner kun posten selv og dens egne koblinger – aldrig begivenheder, billeder eller links, som andre bruger.</p>
    ${r.total ? '<button type="button" class="btn danger" data-a="empty">Tøm papirkurven</button>' : ''}</div>
    ${r.total ? `<table class="t"><thead><tr><th>Type</th><th>Navn</th><th>Lagt i papirkurven</th><th></th></tr></thead><tbody>${r.items.map((i) => `<tr>
      <td>${esc(i.label)}</td><td>${i.thumb ? `<img class="lists-thumb" src="${esc(i.thumb)}" alt="" width="40" height="30" loading="lazy"> ` : ''}<b>${esc(i.name)}</b>${i.merged_into ? `<div class="muted">Lagt sammen med <a href="${DETAIL[i.type]}/${esc(i.merged_into.uid)}" data-link="${DETAIL[i.type]}/${esc(i.merged_into.uid)}">${esc(i.merged_into.name)}</a></div>` : ''}${i.blocked ? `<div class="warn-t">${esc(i.blocked)}</div>` : ''}</td>
      <td class="num muted">${esc(fmtDateTime(i.deleted_at))}</td>
      <td class="r" style="white-space:nowrap"><button type="button" class="btn sm" data-restore="${esc(i.type)}/${esc(i.uid)}">Gendan</button> <button type="button" class="btn sm danger" data-purge="${esc(i.type)}/${esc(i.uid)}" data-name="${esc(i.name)}" ${i.blocked ? 'disabled' : ''}>Slet endeligt</button></td></tr>`).join('')}</tbody></table>` : '<div class="empty-inline">Papirkurven er tom.</div>'}`;
  box.onclick = async (e) => {
    const t = e.target as HTMLElement;
    const rs = t.closest('[data-restore]')?.getAttribute('data-restore');
    if (rs) {
      try { await api(`/trash/${rs}/restore`, { method: 'POST' }); toast('Gendannet'); } catch (err) { toast((err as Error).message, true); }
      void trashTab(box);
      return;
    }
    const pg = t.closest('[data-purge]') as HTMLElement | null;
    if (pg) {
      if (!(await confirmDialog('Slet endeligt', `"${pg.dataset.name}" slettes endeligt og kan ikke gendannes.`, 'Slet endeligt', true))) return;
      try { await api(`/trash/${pg.dataset.purge}`, { method: 'DELETE' }); toast('Slettet endeligt'); } catch (err) { toast((err as Error).message, true); }
      void trashTab(box);
      return;
    }
    if (t.closest('[data-a="empty"]')) {
      if (!(await confirmDialog('Tøm papirkurven', `Alle ${r.total} poster slettes endeligt. Poster, der ikke kan slettes endnu (fx begivenheder med billeder), bliver liggende.`, 'Tøm papirkurven', true))) return;
      const res = await api<{ deleted: number; skipped: { name: string; reason: string }[] }>('/trash/empty', { method: 'POST', body: {} });
      toast(`${res.deleted} slettet endeligt${res.skipped.length ? `, ${res.skipped.length} blev liggende` : ''}`);
      void trashTab(box);
    }
  };
}

// ======================================================================== Datakvalitet

interface QualityCheck { key: string; kind: string; title: string; help: string; level: 'warn' | 'info'; count: number; items: { uid: string; name: string }[]; type?: string }

async function qualityTab(box: HTMLElement): Promise<void> {
  const r = await api<{ checks: QualityCheck[]; problems: number }>('/quality');
  const link = (c: QualityCheck, i: { uid: string; name: string }) => {
    if (c.kind === 'image') return `<span>${esc(i.name)}</span>`;
    const path = DETAIL[c.kind];
    return `<a href="${path}/${esc(i.uid)}" data-link="${path}/${esc(i.uid)}">${esc(i.name)}</a>`;
  };
  const sorted = [...r.checks].sort((a, b) => (Number(b.count > 0) - Number(a.count > 0)) || (a.level === b.level ? 0 : a.level === 'warn' ? -1 : 1));
  box.innerHTML = `<p class="muted" style="margin-top:0">${r.problems ? `${fmtNum(r.problems)} forhold bør ses efter.` : 'Ingen alvorlige mangler.'} Manglende valgfrie oplysninger er ikke fejl – listen er en hjælp til oprydning.</p>
    <div class="quality">${sorted.map((c) => `<details class="panel q-${c.level}${c.count ? '' : ' q-zero'}" ${c.count && c.level === 'warn' ? 'open' : ''}>
      <summary class="panel-h"><h3>${esc(c.title)}</h3><span class="badge ${c.count ? (c.level === 'warn' ? 'warn' : '') : 'ok'}">${fmtNum(c.count)}</span></summary>
      <div class="panel-b">${c.help ? `<p class="muted" style="margin-top:0">${esc(c.help)}</p>` : ''}
        ${c.kind === 'duplicates' ? `<a class="btn sm" href="vaerktoejer/dubletter" data-link="vaerktoejer/dubletter">Se dubletter</a>` : c.items.length ? `<div class="q-items">${c.items.map((i) => link(c, i)).join('')}${c.count > c.items.length ? `<span class="muted">og ${fmtNum(c.count - c.items.length)} til</span>` : ''}</div>` : '<span class="muted">Intet at rette.</span>'}
      </div></details>`).join('')}</div>`;
}

// ======================================================================== Systemtjek

interface SysCheck { group: string; label: string; status: 'ok' | 'advarsel' | 'fejl' | 'info'; value: string; advice: string }

async function systemTab(box: HTMLElement): Promise<void> {
  const r = await api<{ checks: SysCheck[]; summary: Record<string, number>; checked_at: string }>('/system');
  const groups = [...new Set(r.checks.map((c) => c.group))];
  const badge = (s: SysCheck['status']) => `<span class="badge ${s === 'ok' ? 'ok' : s === 'fejl' ? 'err' : s === 'advarsel' ? 'warn' : ''}">${{ ok: 'OK', advarsel: 'Advarsel', fejl: 'Fejl', info: 'Info' }[s]}</span>`;
  box.innerHTML = `<div class="trash-head"><p style="margin:0">${r.summary.fejl ? `<b class="err-t">${r.summary.fejl} fejl</b> skal rettes. ` : ''}${r.summary.advarsel ? `<b class="warn-t">${r.summary.advarsel} advarsler</b> bør ses efter. ` : ''}${!r.summary.fejl && !r.summary.advarsel ? '<b>Alt ser fint ud.</b> ' : ''}<span class="muted">Tjekket ${esc(fmtDateTime(r.checked_at))}. Kør tjekket efter installation og opdateringer på Simply.com.</span></p>
    <button type="button" class="btn" data-a="recheck">Tjek igen</button></div>
    ${groups.map((g) => `<section class="panel" style="margin-bottom:14px"><div class="panel-h"><h3>${esc(g)}</h3></div><table class="t sys-t"><tbody>${r.checks.filter((c) => c.group === g).map((c) => `<tr class="s-${c.status}"><td style="width:92px">${badge(c.status)}</td><td><b>${esc(c.label)}</b>${c.status === 'fejl' || c.status === 'advarsel' ? `<div class="muted">${esc(c.advice)}</div>` : ''}</td><td class="r num muted">${esc(c.value)}</td></tr>`).join('')}</tbody></table></section>`).join('')}`;
  box.onclick = (e) => { if ((e.target as HTMLElement).closest('[data-a="recheck"]')) void systemTab(box); };
}
