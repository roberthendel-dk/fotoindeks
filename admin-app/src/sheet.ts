// Læser CSV- og Excel-filer (.xlsx) i browseren – uden eksterne biblioteker.
// XLSX er en ZIP med XML; ZIP-indholdet pakkes ud med browserens egen DecompressionStream('deflate-raw').

export interface Sheet { headers: string[]; rows: string[][] }

export async function readSheet(file: File): Promise<Sheet> {
  const name = file.name.toLowerCase();
  if (name.endsWith('.xlsx')) return readXlsx(await file.arrayBuffer());
  if (name.endsWith('.xls')) throw new Error('Det gamle Excel-format (.xls) kan ikke læses. Gem filen som .xlsx eller CSV.');
  return parseCsv(decodeText(await file.arrayBuffer()));
}

function decodeText(buf: ArrayBuffer): string {
  const bytes = new Uint8Array(buf);
  try {
    return new TextDecoder('utf-8', { fatal: true }).decode(bytes).replace(/^﻿/, '');
  } catch {
    return new TextDecoder('windows-1252').decode(bytes); // ældre danske Excel-eksporter
  }
}

/** CSV med automatisk valg af skilletegn (; , eller tabulator) og anførselstegn efter RFC 4180. */
export function parseCsv(text: string): Sheet {
  const firstLine = text.split(/\r?\n/, 1)[0] ?? '';
  const count = (ch: string) => firstLine.split(ch).length - 1;
  const delim = [';', '\t', ','].reduce((best, ch) => (count(ch) > count(best) ? ch : best), ';');
  const rows: string[][] = [];
  let row: string[] = [];
  let cell = '';
  let quoted = false;
  for (let i = 0; i < text.length; i++) {
    const c = text[i];
    if (quoted) {
      if (c === '"') {
        if (text[i + 1] === '"') { cell += '"'; i++; } else quoted = false;
      } else cell += c;
    } else if (c === '"' && cell === '') quoted = true;
    else if (c === delim) { row.push(cell); cell = ''; }
    else if (c === '\n' || c === '\r') {
      if (c === '\r' && text[i + 1] === '\n') i++;
      row.push(cell); rows.push(row); row = []; cell = '';
    } else cell += c;
  }
  if (cell !== '' || row.length) { row.push(cell); rows.push(row); }
  return toSheet(rows);
}

function toSheet(all: string[][]): Sheet {
  const rows = all.map((r) => r.map((c) => c.trim())).filter((r) => r.some((c) => c !== ''));
  const headers = (rows.shift() ?? []).map((h, i) => h || `Kolonne ${i + 1}`);
  const width = Math.max(headers.length, ...rows.map((r) => r.length));
  while (headers.length < width) headers.push(`Kolonne ${headers.length + 1}`);
  return { headers, rows: rows.map((r) => Array.from({ length: width }, (_, i) => r[i] ?? '')) };
}

// ---- ZIP

interface Entry { name: string; method: number; size: number; offset: number }

function zipEntries(buf: ArrayBuffer): Map<string, Entry> {
  const v = new DataView(buf);
  let eocd = -1;
  for (let i = buf.byteLength - 22; i >= Math.max(0, buf.byteLength - 65557); i--) {
    if (v.getUint32(i, true) === 0x06054b50) { eocd = i; break; }
  }
  if (eocd < 0) throw new Error('Filen er ikke en gyldig Excel-fil.');
  const n = v.getUint16(eocd + 10, true);
  let p = v.getUint32(eocd + 16, true);
  const out = new Map<string, Entry>();
  const dec = new TextDecoder();
  for (let i = 0; i < n; i++) {
    if (v.getUint32(p, true) !== 0x02014b50) throw new Error('Excel-filen er beskadiget.');
    const method = v.getUint16(p + 10, true);
    const size = v.getUint32(p + 20, true);
    const nameLen = v.getUint16(p + 28, true);
    const extra = v.getUint16(p + 30, true);
    const comment = v.getUint16(p + 32, true);
    const local = v.getUint32(p + 42, true);
    const name = dec.decode(new Uint8Array(buf, p + 46, nameLen));
    const dataStart = local + 30 + v.getUint16(local + 26, true) + v.getUint16(local + 28, true);
    out.set(name, { name, method, size, offset: dataStart });
    p += 46 + nameLen + extra + comment;
  }
  return out;
}

async function unzip(buf: ArrayBuffer, e: Entry): Promise<string> {
  const data = new Uint8Array(buf, e.offset, e.size);
  if (e.method === 0) return new TextDecoder().decode(data);
  if (e.method !== 8) throw new Error('Excel-filen bruger en komprimering, der ikke understøttes.');
  if (typeof DecompressionStream === 'undefined') throw new Error('Browseren kan ikke læse Excel-filer. Gem filen som CSV, eller brug en nyere browser.');
  const stream = new Blob([data]).stream().pipeThrough(new DecompressionStream('deflate-raw'));
  return new Response(stream).text();
}

// ---- XLSX

async function readXlsx(buf: ArrayBuffer): Promise<Sheet> {
  const entries = zipEntries(buf);
  const get = async (name: string) => { const e = entries.get(name); return e ? unzip(buf, e) : null; };
  const xml = (s: string) => new DOMParser().parseFromString(s, 'application/xml');
  const shared: string[] = [];
  const ss = await get('xl/sharedStrings.xml');
  if (ss) for (const si of Array.from(xml(ss).getElementsByTagName('si'))) shared.push(Array.from(si.getElementsByTagName('t')).map((t) => t.textContent ?? '').join(''));
  // Første ark i projektmappen.
  let sheetPath = 'xl/worksheets/sheet1.xml';
  const wb = await get('xl/workbook.xml');
  const rels = await get('xl/_rels/workbook.xml.rels');
  if (wb && rels) {
    const first = xml(wb).getElementsByTagName('sheet')[0];
    const rid = first?.getAttribute('r:id') ?? first?.getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'id');
    const rel = Array.from(xml(rels).getElementsByTagName('Relationship')).find((r) => r.getAttribute('Id') === rid);
    const target = rel?.getAttribute('Target');
    if (target) sheetPath = target.startsWith('/') ? target.slice(1) : 'xl/' + target.replace(/^\.\//, '');
  }
  const sheet = await get(sheetPath);
  if (!sheet) throw new Error('Excel-filen har intet regneark.');
  const dateStyles = await dateStyleIndexes(await get('xl/styles.xml'));
  const rows: string[][] = [];
  for (const r of Array.from(xml(sheet).getElementsByTagName('row'))) {
    const row: string[] = [];
    for (const c of Array.from(r.getElementsByTagName('c'))) {
      const ref = c.getAttribute('r') ?? '';
      const col = colIndex(ref.replace(/\d+/g, '')) ?? row.length;
      const t = c.getAttribute('t');
      const v = c.getElementsByTagName('v')[0]?.textContent ?? '';
      let value = '';
      if (t === 's') value = shared[Number(v)] ?? '';
      else if (t === 'inlineStr') value = Array.from(c.getElementsByTagName('t')).map((x) => x.textContent ?? '').join('');
      else if (t === 'b') value = v === '1' ? 'ja' : 'nej';
      else if (v !== '' && dateStyles.has(Number(c.getAttribute('s') ?? -1))) value = excelDate(Number(v));
      else value = v;
      row[col] = value;
    }
    rows.push(Array.from(row, (x) => x ?? ''));
  }
  return toSheet(rows);
}

function colIndex(letters: string): number | null {
  if (!letters) return null;
  let n = 0;
  for (const ch of letters.toUpperCase()) n = n * 26 + (ch.charCodeAt(0) - 64);
  return n - 1;
}

/** Excel gemmer datoer som tal; cellens format afgør, om tallet er en dato. */
async function dateStyleIndexes(styles: string | null): Promise<Set<number>> {
  const out = new Set<number>();
  if (!styles) return out;
  const doc = new DOMParser().parseFromString(styles, 'application/xml');
  const custom = new Map<number, string>();
  for (const f of Array.from(doc.getElementsByTagName('numFmt'))) custom.set(Number(f.getAttribute('numFmtId')), f.getAttribute('formatCode') ?? '');
  const xfs = doc.getElementsByTagName('cellXfs')[0];
  Array.from(xfs?.getElementsByTagName('xf') ?? []).forEach((xf, i) => {
    const id = Number(xf.getAttribute('numFmtId') ?? 0);
    const code = custom.get(id) ?? '';
    if ((id >= 14 && id <= 22) || (id >= 45 && id <= 47) || /[dy]/i.test(code.replace(/"[^"]*"|\[[^\]]*\]/g, ''))) out.add(i);
  });
  return out;
}

function excelDate(serial: number): string {
  const d = new Date(Math.round((serial - 25569) * 86400000));
  return d.toISOString().slice(0, 10);
}
