// Små hjælpere uden afhængigheder.

/** Escaper tekst til brug i HTML (indhold og attributter). Al data fra serveren går gennem denne. */
export function esc(value: unknown): string {
  return String(value ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');
}

export function debounce<A extends unknown[]>(fn: (...args: A) => void, ms: number): (...args: A) => void {
  let t: number | undefined;
  return (...args: A) => {
    window.clearTimeout(t);
    t = window.setTimeout(() => fn(...args), ms);
  };
}

export function $(sel: string, root: ParentNode = document): HTMLElement | null {
  return root.querySelector(sel);
}

export function $$(sel: string, root: ParentNode = document): HTMLElement[] {
  return Array.from(root.querySelectorAll(sel));
}

const MONTHS = ['jan', 'feb', 'mar', 'apr', 'maj', 'jun', 'jul', 'aug', 'sep', 'okt', 'nov', 'dec'];

/** "2025-07-04" → "4. jul 2025", "2025-07-00" → "jul 2025", "2025-00-00" → "2025". */
export function fmtSortDate(d: string | null | undefined): string {
  if (!d) return '—';
  const [y, m, day] = d.split('-').map((n) => parseInt(n, 10));
  if (!m) return String(y);
  if (!day) return `${MONTHS[m - 1]} ${y}`;
  return `${day}. ${MONTHS[m - 1]} ${y}`;
}

export function fmtDateTime(utc: string | null | undefined): string {
  if (!utc) return '';
  const dt = new Date(utc.replace(' ', 'T') + 'Z');
  const today = new Date();
  const sameDay = dt.toDateString() === today.toDateString();
  return sameDay
    ? 'i dag ' + dt.toLocaleTimeString('da-DK', { hour: '2-digit', minute: '2-digit' })
    : dt.toLocaleDateString('da-DK', { day: 'numeric', month: 'short', year: dt.getFullYear() === today.getFullYear() ? undefined : 'numeric' });
}

export function fmtNum(n: number): string {
  return n.toLocaleString('da-DK');
}

let regionNames: Intl.DisplayNames | null = null;
export function countryName(code: string): string {
  try {
    regionNames ??= new Intl.DisplayNames(['da'], { type: 'region' });
    return regionNames.of(code) ?? code;
  } catch {
    return code;
  }
}

export const COMMON_COUNTRIES = ['DK', 'SE', 'NO', 'IS', 'FI', 'FO', 'GL', 'DE', 'NL', 'BE', 'FR', 'GB', 'IE', 'ES', 'PT', 'IT', 'CH', 'AT', 'PL', 'CZ', 'HU', 'EE', 'LV', 'LT', 'UA', 'RU', 'GR', 'TR', 'US', 'CA', 'MX', 'BR', 'AR', 'AU', 'NZ', 'JP', 'KR', 'CN', 'IN', 'IR', 'IQ', 'SY', 'PK', 'NG', 'GH', 'SN', 'ZA', 'KE', 'ET', 'SO', 'MA', 'EG', 'JM'];

export function initials(name: string): string {
  const parts = name.trim().split(/\s+/).filter(Boolean);
  if (parts.length === 0) return '?';
  const first = parts[0]?.[0] ?? '';
  const last = parts.length > 1 ? parts[parts.length - 1]?.[0] ?? '' : '';
  return (first + last).toUpperCase();
}

export const LETTERS = 'ABCDEFGHIJKLMNOPQRSTUVWXYZÆØÅ#'.split('');
