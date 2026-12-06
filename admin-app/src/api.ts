// REST-klient. Al kommunikation går til /wp-json/fotoindeks/v1/admin med WordPress' nonce.

export interface Config {
  restRoot: string;
  nonce: string;
  base: string;
  user: { name: string; admin: boolean };
  /** Områder, brugeren må rette i (Capabilities::AREAS). Serveren håndhæver dem; appen skjuler blot knapperne. */
  rights: string[];
  logoutUrl: string;
  wpAdminUrl: string;
  systemName: string;
  version: string;
  downloadUrl: string;
  /** Synlighed for nye registreringer (indstilling, standard: Kun godkendte). */
  defaultVisibility: Visibility;
  downloadNonce: string;
}

/** Adresse til en fil-download (eksport, skabelon, backup) via admin-post.php. */
export function downloadHref(params: Record<string, string>, extra = ''): string {
  const q = new URLSearchParams({ action: 'fotoindeks_download', _wpnonce: config.downloadNonce, ...params });
  return config.downloadUrl + '?' + q.toString() + (extra ? '&' + extra : '');
}

export const config: Config = JSON.parse(document.getElementById('fi-config')?.textContent ?? '{}');

/** Må brugeren rette i området? */
export function can(area: string): boolean {
  return (config.rights ?? []).includes(area);
}

const AREAS = ['registrere', 'billeder', 'arkivlinks', 'kategorier', 'masseredigering', 'dubletter', 'import', 'eksport', 'papirkurv', 'deling', 'adgang'];
/** Klasser på <body> for de områder, brugeren ikke har (no-billeder …), så knapperne kan skjules med CSS. */
export function applyRightsClasses(): void {
  for (const a of AREAS) document.body.classList.toggle('no-' + a, !can(a));
  document.body.classList.toggle('fi-readonly', !AREAS.some((a) => can(a)));
}

export class ApiError extends Error {
  constructor(message: string, public status: number, public fields: Record<string, string> = {}) {
    super(message);
  }
}

export async function api<T>(path: string, options: { method?: string; body?: unknown; query?: Record<string, unknown> } = {}): Promise<T> {
  const url = new URL(config.restRoot.replace(/\/$/, '') + path, window.location.origin);
  for (const [k, v] of Object.entries(options.query ?? {})) {
    if (v !== undefined && v !== null && v !== '' && v !== false) url.searchParams.set(k, String(v));
  }
  let res: Response;
  try {
    res = await fetch(url.toString(), {
      method: options.method ?? 'GET',
      credentials: 'same-origin',
      headers: { 'X-WP-Nonce': config.nonce, ...(options.body !== undefined ? { 'Content-Type': 'application/json' } : {}) },
      body: options.body !== undefined ? JSON.stringify(options.body) : undefined,
    });
  } catch {
    throw new ApiError('Ingen forbindelse til serveren. Tjek netværket, og prøv igen.', 0);
  }
  const text = await res.text();
  let data: unknown = null;
  try {
    data = text ? JSON.parse(text) : null;
  } catch {
    data = null;
  }
  if (!res.ok) {
    const err = (data ?? {}) as { message?: string; code?: string; data?: { fields?: Record<string, string> } };
    if (res.status === 401 || err.code === 'rest_cookie_invalid_nonce') {
      throw new ApiError('Du er blevet logget ud. Genindlæs siden, og log ind igen.', 401);
    }
    throw new ApiError(err.message ?? `Fejl ${res.status}`, res.status, err.data?.fields ?? {});
  }
  return data as T;
}

// ---- Typer fra serveren

export type StatusValue = 'individuel' | 'gruppe' | 'relateret' | 'ukendt_begivenhed';
export type Visibility = 'ikke_offentlig' | 'godkendte' | 'offentlig';

export interface CategoryNode {
  uid: string;
  name: string;
  parent_uid: string | null;
  sort_order: number;
  is_active: boolean;
  person_count: number;
  band_count: number;
  organization_count: number;
  children?: CategoryNode[];
}

export interface PersonListItem {
  uid: string;
  display_name: string;
  artist_name: string | null;
  profession: string | null;
  status: StatusValue;
  status_manual: boolean;
  last_photo_date: string | null;
  event_count: number;
  image_count: number;
  visibility: Visibility;
  letter: string;
  categories: { uid: string; name: string }[];
  match?: string;
  primary_image?: string | null;
}

export interface PersonList {
  items: PersonListItem[];
  total: number;
  page: number;
  per_page: number;
  letters: Record<string, number>;
  sort: string;
  order: string;
}

export interface Person {
  uid: string;
  slug: string;
  display_name: string;
  first_name: string | null;
  middle_name: string | null;
  last_name: string | null;
  artist_name: string | null;
  profession: string | null;
  birth: { year: number | null; month: number | null; day: number | null };
  death_year: number | null;
  nationalities: string[];
  aliases: { alias: string; type: string }[];
  categories: { uid: string; name: string }[];
  tags: string[];
  external_links: { label: string | null; url: string; visibility: Visibility }[];
  description_public: string | null;
  description_visible: boolean;
  notes_internal: string | null;
  status: { value: StatusValue; override: StatusValue | null; computed: StatusValue };
  visibility: Visibility;
  basic_only: boolean;
  counts: { events: number; images: number; first_photo: string | null; last_photo: string | null };
  perspectives: { gk: Perspective; pub: Perspective };
  images: TargetImages;
  archive_links: ArchiveLink[];
  image_limit: ImageLimit;
  bands: Membership[];
  organizations: Membership[];
  events: EventLink[];
  deleted: boolean;
  created_at: string;
  updated_at: string;
}

export interface Duplicate {
  uid: string;
  display_name: string;
  profession: string | null;
  categories: string[];
  score: number;
  exact: boolean;
  via: string;
}

export interface Meta {
  statuses: Record<StatusValue, string>;
  visibility: Record<Visibility, string>;
  alias_types: Record<string, string>;
  sorts: Record<string, string>;
  event_types: { id: number; name: string }[];
  organization_types: { id: number; name: string }[];
  motif_types: { id: string; name: string }[];
  participation: Record<Participation, string>;
  shoot_types: Record<string, string>;
  link_types: Record<string, string>;
  providers: { id: number; name: string; is_default: boolean }[];
  settings: Record<string, unknown>;
}

export interface Overview {
  persons: number;
  by_status: Record<StatusValue, number>;
  trash: number;
  uncategorized: number;
  categories: number;
  recent_created: { uid: string; display_name: string; profession: string | null; status: StatusValue; at: string }[];
  recent_updated: { uid: string; display_name: string; profession: string | null; status: StatusValue; at: string }[];
  relations: { bands: number; organizations: number; events: number; photoshoots: number; events_without_participants: number; events_without_date: number; recent_events: { uid: string; name: string; sort_date: string | null; visibility: Visibility }[] };
  activity: { action: string; entity_type: string; entity_uid: string | null; summary: string; created_at: string; user_name: string | null }[];
}

// ---- Fase 3: relationer

export type Participation = 'individuel' | 'gruppe' | 'relateret';
export interface DateParts { year: number | null; month: number | null; day: number | null }
export interface ImageLimit { mode: 'arv' | 'tal' | 'ubegraenset'; value: number | null; default?: number }
export interface Ref { uid: string; name: string; visibility?: Visibility; deleted?: boolean }

export interface Membership {
  id: number;
  kind: 'band' | 'organization';
  role: string | null;
  detail: string | null;
  start: DateParts;
  end: DateParts;
  is_current: boolean;
  notes: string | null;
  visibility: Visibility;
  person?: { uid: string; name: string; status: StatusValue; visibility: Visibility; images: number; deleted: boolean };
  group?: Ref;
}

export interface EventLink {
  event: { uid: string; name: string; sort_date: string | null; date_label: string | null; visibility: Visibility; deleted: boolean };
  visibility: Visibility;
  effective: Visibility;
  participation?: Participation;
  image_limit?: ImageLimit;
  photoshoots?: string[];
  via_shoot_only?: boolean;
  location?: string | null;
  individual_members?: string[];
}

export interface Perspective { status?: StatusValue | null; events: number; images: number; first_photo: string | null; last_photo: string | null }

export interface BandListItem {
  uid: string; name: string; genre: string | null; country: string | null; founded_year: number | null; dissolved_year: number | null;
  members_current: number; members_former: number; event_count: number; image_count: number; last_photo_date: string | null;
  visibility: Visibility; letter: string; match?: string;
}

export interface Band {
  uid: string; slug: string; name: string; genre: string | null; country: string | null; founded_year: number | null; dissolved_year: number | null;
  aliases: { alias: string; type: string }[]; categories: { uid: string; name: string }[]; tags: string[];
  description_public: string | null; description_visible: boolean; notes_internal: string | null;
  image_limit: ImageLimit; visibility: Visibility; basic_only: boolean;
  members: Membership[]; events: EventLink[];
  images: TargetImages; archive_links: ArchiveLink[];
  counts: { admin: Perspective; gk: Perspective; pub: Perspective };
  deleted: boolean; created_at: string; updated_at: string;
}

export interface MotifListItem {
  uid: string; name: string; type: string; type_name: string; place: string | null; image_count: number; visibility: Visibility; letter: string; match?: string;
}

export interface Motif {
  uid: string; slug: string; name: string; type: string; type_name: string; place: string | null; aliases: string[]; tags: string[];
  description_public: string | null; description_visible: boolean; notes_internal: string | null; visibility: Visibility;
  images: { items: Image[]; primary: string | null }; archive_links: ArchiveLink[];
  deleted: boolean; created_at: string; updated_at: string;
}

export interface OrgListItem {
  uid: string; name: string; type: string | null; country: string | null; city: string | null;
  members_current: number; event_count: number; visibility: Visibility; letter: string; match?: string;
}

export interface Organization {
  uid: string; slug: string; name: string; type: { id: number; name: string } | null; country: string | null; city: string | null;
  aliases: string[]; categories: { uid: string; name: string }[]; tags: string[];
  description_public: string | null; description_visible: boolean; notes_internal: string | null;
  visibility: Visibility; basic_only: boolean; members: Membership[]; events: EventLink[]; archive_links: ArchiveLink[];
  deleted: boolean; created_at: string; updated_at: string;
}

export interface EventListItem {
  uid: string; name: string; sort_date: string | null; date_label: string | null; year: number | null;
  type: string | null; location: string | null; series: string | null; persons: number; bands: number; visibility: Visibility; match?: string;
}

export interface EventPerson {
  person: { uid: string; name: string; status: StatusValue; visibility: Visibility; deleted: boolean };
  participation: Participation; visibility: Visibility; effective: Visibility; image_limit: ImageLimit; images: number; notes: string | null;
  limit: LimitStatus;
}
export interface EventBand {
  band: Ref; visibility: Visibility; effective: Visibility; image_limit: ImageLimit; images: number; limit: LimitStatus;
  members: { uid: string; name: string; role: string | null; is_current: boolean; participation: Participation | null }[];
}
export interface Photoshoot {
  uid: string; name: string; shoot_type: string | null; date: DateParts; notes_internal: string | null; visibility: Visibility;
  persons: { uid: string; name: string; participation: Participation; visibility: Visibility }[];
  bands: { uid: string; name: string; visibility: Visibility }[];
  organizations: { uid: string; name: string; visibility: Visibility }[];
}

export interface EventDetail {
  uid: string; slug: string; name: string; type: { id: number; name: string } | null; series: { uid: string; name: string } | null;
  start: DateParts; end: DateParts; sort_date: string | null; date_label: string | null;
  location: { uid: string; name: string; city: string | null; country: string | null; label: string } | null;
  organizer: string | null; tags: string[]; description_public: string | null; description_visible: boolean; notes_internal: string | null;
  image_limit: ImageLimit; visibility: Visibility;
  persons: EventPerson[]; bands: EventBand[]; organizations: { organization: Ref; visibility: Visibility; effective: Visibility }[];
  photoshoots: Photoshoot[];
  images: Image[];
  archive_links: ArchiveLink[];
  summary: { individuel: number; gruppe: number; relateret: number; bands: number; organizations: number; images: number };
  series_events: { uid: string; name: string; year: number | null; participants: number; visibility: Visibility }[];
  deleted: boolean; created_at: string; updated_at: string;
}

export interface LookupHit { uid: string; name: string; sub: string | null; type: 'person' | 'band' | 'organization' | 'event' | 'archive_link' | 'motif'; exact: boolean }

// ---- Fase 4: billeder og arkivlinks

export interface LimitStatus {
  limit: number | null; source: 'ved_begivenhed' | 'person' | 'band' | 'begivenhed' | 'standard'; label: string;
  count: number; over: boolean; full: boolean;
  levels: { level: string; mode: 'arv' | 'tal' | 'ubegraenset'; value: number | null }[];
}

export interface Image {
  uid: string;
  url: { lille: string; mellem: string; stor: string; fuld: string };
  width: number; height: number; caption: string | null;
  date: DateParts; sort_date: string | null; location: string | null; location_inherited: boolean;
  event: { uid: string; name: string; visibility: Visibility } | null;
  photoshoot: { uid: string; name: string } | null;
  archive_link: { uid: string; title: string; url: string } | null;
  persons: { uid: string; name: string }[]; bands: { uid: string; name: string }[]; motifs: { uid: string; name: string }[]; tags: string[];
  notes_internal: string | null; visibility: Visibility; effective: Visibility; deleted: boolean; created_at: string;
}

export interface ImageGroup {
  event: { uid: string; name: string; sort_date: string | null; visibility: Visibility; date_label: string | null } | null;
  limit: LimitStatus | null;
  images: Image[];
}

export interface TargetImages { groups: ImageGroup[]; primary: string | null; shown_per_event: number }

export interface ArchiveLink {
  uid: string; title: string; url: string; host: string; provider: string | null; link_type: string;
  date: DateParts; visibility: Visibility; effective?: Visibility; profiles?: number;
}

export interface ArchiveLinkDetail extends ArchiveLink {
  name: string; provider_id: number | null; event: { uid: string; name: string } | null; notes_internal: string | null;
  targets: { type: 'person' | 'band' | 'organization' | 'event' | 'photoshoot'; uid: string; name: string; visibility: Visibility; deleted: boolean; position: number }[];
  images: number; deleted: boolean; created_at: string; updated_at: string;
}

/** Upload af én fil med fremdrift (fetch kan ikke vise fremdrift for upload). */
export function uploadImage(file: File, data: Record<string, unknown>, onProgress?: (pct: number) => void): Promise<Image> {
  return new Promise((resolve, reject) => {
    const xhr = new XMLHttpRequest();
    xhr.open('POST', config.restRoot.replace(/\/$/, '') + '/images');
    xhr.setRequestHeader('X-WP-Nonce', config.nonce);
    xhr.withCredentials = true;
    xhr.upload.onprogress = (e) => { if (e.lengthComputable) onProgress?.(Math.round((e.loaded / e.total) * 100)); };
    xhr.onerror = () => reject(new ApiError('Ingen forbindelse til serveren. Tjek netværket, og prøv igen.', 0));
    xhr.onload = () => {
      let body: { message?: string; data?: { fields?: Record<string, string> } } & Partial<Image> = {};
      try { body = JSON.parse(xhr.responseText); } catch { /* tomt svar */ }
      if (xhr.status >= 200 && xhr.status < 300) resolve(body as Image);
      else if (xhr.status === 413) reject(new ApiError('Filen er for stor til webhotellets uploadgrænse.', 413));
      else reject(new ApiError(body.message ?? `Fejl ${xhr.status}`, xhr.status, body.data?.fields ?? {}));
    };
    const fd = new FormData();
    fd.append('file', file);
    fd.append('data', JSON.stringify(data));
    xhr.send(fd);
  });
}

/** Et billede fra WordPress' mediebibliotek, der kan hentes ind i Fotoindeks. */
export interface LibraryItem { id: number; title: string; filename: string; thumb: string | null; width: number; height: number; date: string; imported: number }

/** Kopierer et billede fra mediebiblioteket ind som Fotoindeks-billede (samme data som en upload). */
export async function importLibraryImage(id: number, data: Record<string, unknown>, deleteOriginal = false): Promise<{ image: Image; original_deleted: boolean; original_kept: string | null }> {
  return api('/media-library/import', { method: 'POST', body: { attachment: id, data, delete_original: deleteOriginal } });
}

// ---- Fase 6: oversigter og værktøjer

export type OverviewType = 'persons' | 'bands' | 'organizations' | 'events' | 'images';
export interface OverviewDim { key: string; label: string; kind: string; group: boolean }
export interface OverviewMeta { types: { type: OverviewType; label: string; dims: OverviewDim[] }[]; views: SavedView[] }
export interface SavedView { uid: string; name: string; type: OverviewType; query: string }
export interface OverviewItem {
  id: number; uid: string; name: string; sub?: string | null; group?: string | null; also?: string[];
  categories?: string[]; bands?: string[]; status?: StatusValue; status_manual?: boolean; events?: number; images?: number; last?: string | null;
  members?: number; date?: string | null; participants?: number; thumb?: string; location?: string | null; event?: string | null; event_uid?: string | null;
  persons?: string[]; tags?: string[]; visibility: Visibility;
}
export interface OverviewResult {
  type: OverviewType; total: number; entries: number; page: number; per_page: number; pages: number;
  groups: { key: string; label: string; count: number; collapsed: boolean }[]; items: OverviewItem[];
  applied: { q: string; f: Record<string, string>; g: string; sort: string[] };
}
export interface FilterValue { key: string; label: string; count: number }
export interface BulkEffect { kind: 'warn' | 'info'; text: string; count: number; names: string[] }
export interface BulkResult { type: OverviewType; selected: number; changed: number; unchanged: number; operations: string[]; effects: BulkEffect[] }
