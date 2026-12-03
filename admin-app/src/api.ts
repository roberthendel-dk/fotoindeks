// REST-klient. Al kommunikation går til /wp-json/fotoindeks/v1/admin med WordPress' nonce.

export interface Config {
  restRoot: string;
  nonce: string;
  base: string;
  user: { name: string };
  logoutUrl: string;
  wpAdminUrl: string;
  systemName: string;
  version: string;
}

export const config: Config = JSON.parse(document.getElementById('fi-config')?.textContent ?? '{}');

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
  activity: { action: string; entity_type: string; entity_uid: string | null; summary: string; created_at: string; user_name: string | null }[];
}
