// Brugere og adgang: offentlig del, adgangsmåder, fælles adgangskode, loginvarighed, indeksering,
// kontakt, adgangsgrupper, brugere med egen kode, invitationer og "Vis som preview".
import { can, api, config } from '../api.js';
import { $, esc, fmtDateTime, fmtNum } from '../util.js';
import { confirmDialog, toast } from '../ui.js';
import { forgetGroups } from '../share.js';
import { checked, formDialog, seg, segValue, val, visSelect, bindSeg } from '../rel.js';

interface Invitation { uid: string; label: string; email: string | null; max_uses: number | null; use_count: number; expires_at: string | null; revoked_at: string | null; last_used_at: string | null; created_at: string; state: 'aktiv' | 'udløbet' | 'tilbagekaldt' | 'opbrugt'; sessions: number; group: string | null; group_name: string | null }
export interface Group { uid: string; name: string; description: string | null; has_password: boolean; email_domains: string[]; shared: Partial<Record<'person' | 'band' | 'organization' | 'event' | 'archive_link' | 'motif', number>>; users: number; sessions: number }
type AccessLevel = 'preview' | 'laeser' | 'redaktoer' | 'tilpasset';
interface User { id: number; name: string; email: string; login: string; access: AccessLevel; rights: string[]; login_method: 'kode' | 'mail'; group: string | null; group_name: string | null; last_login: string | null }
interface Rights { areas: Record<string, string>; presets: Record<string, string[]> }
const ACCESS_LABEL: Record<AccessLevel, string> = { preview: 'Kun se siden (preview)', laeser: 'Læser i administrationen', redaktoer: 'Redaktør', tilpasset: 'Tilpasset' };
interface Overview {
  counts: Record<'offentlig' | 'godkendte' | 'ikke_offentlig', { persons: number; bands: number; events: number; images: number }>;
  password_set: boolean; password_changed: string | null; sessions: number;
  preview_users: { id: number; name: string; email: string }[]; admins: { id: number; name: string; email: string }[];
  invitations: Invitation[]; groups: Group[]; users: User[]; site: string; areas: Record<string, string>; presets: Record<string, string[]>;
  settings: {
    system_name: string; public_part_enabled: boolean; access_password: boolean; access_invitations: boolean; access_preview_role: boolean;
    preview_session_days: number; public_indexing: boolean; preview_intro: string; default_visibility: 'ikke_offentlig' | 'godkendte' | 'offentlig'; images_default_limit: number | null; images_shown_per_event: number;
    contact: { name: string; email: string; phone: string; web: string; visibility: 'ikke_offentlig' | 'godkendte' | 'offentlig' };
  };
}

const STATE_LABEL: Record<Invitation['state'], string> = { aktiv: 'Aktiv', udløbet: 'Udløbet', tilbagekaldt: 'Tilbagekaldt', opbrugt: 'Opbrugt' };

function asLink(site: string, as: string, label: string, cls = 'btn sm'): string {
  return `<a class="${cls}" href="${esc(site + '?fi_som=' + encodeURIComponent(as))}" target="_blank" rel="noopener">${esc(label)}</a>`;
}

function counts(c: Overview['counts'][keyof Overview['counts']]): string {
  return `${fmtNum(c.persons)} personer, ${fmtNum(c.bands)} bands, ${fmtNum(c.events)} begivenheder og ${fmtNum(c.images)} billeder`;
}

export async function renderAccess(target: HTMLElement): Promise<void> {
  forgetGroups();
  if (!can('adgang')) {
    target.innerHTML = '<main class="col main"><div class="detail-empty"><div><b>Ingen adgang</b><span class="muted">Du har ikke rettighed til brugere og adgang. Spørg administratoren.</span></div></div></main>';
    return;
  }
  const o = await api<Overview>('/access');
  const s = o.settings;
  const days = [30, 7, 1].includes(s.preview_session_days) ? String(s.preview_session_days) : 'andet';
  const invRow = (i: Invitation) => `<tr data-uid="${esc(i.uid)}">
      <td><b>${esc(i.label)}</b>${i.email ? `<div class="muted" style="font-size:12px">${esc(i.email)}</div>` : ''}</td>
      <td>${i.group_name ? `Gruppe: ${esc(i.group_name)}` : 'Alle godkendte'}${i.max_uses ? `, maks. ${i.max_uses} besøg` : ''}</td>
      <td class="num">${i.expires_at ? esc(i.expires_at.slice(0, 10)) : '<span class="muted">Ingen</span>'}</td>
      <td class="num">${i.last_used_at ? esc(fmtDateTime(i.last_used_at)) : '<span class="muted">Aldrig</span>'}</td>
      <td class="r num">${i.use_count}${i.max_uses ? ' / ' + i.max_uses : ''}</td>
      <td><span class="badge ${i.state === 'aktiv' ? 'ok' : ''}">${STATE_LABEL[i.state]}</span></td>
      <td class="r" style="white-space:nowrap">${i.state === 'aktiv' ? `${asLink(o.site, 'inv:' + i.uid, 'Vis som', 'btn sm ghost')}<button class="btn sm ghost" type="button" data-inv="revoke">Tilbagekald</button>` : '<button class="btn sm ghost" type="button" data-inv="renew">Forny</button>'}</td></tr>`;

  const shared = (g: Group) => {
    const n = (k: keyof Group['shared'], one: string, many: string) => { const v = g.shared[k] ?? 0; return v ? `${v} ${v === 1 ? one : many}` : ''; };
    return [n('event', 'begivenhed', 'begivenheder'), n('person', 'person', 'personer'), n('band', 'band', 'bands'), n('organization', 'organisation', 'organisationer'), n('motif', 'motiv', 'motiver'), n('archive_link', 'link', 'links')].filter(Boolean).join(', ') || '<span class="muted">Intet endnu</span>';
  };
  const grpRow = (g: Group) => `<tr data-uid="${esc(g.uid)}">
      <td><b>${esc(g.name)}</b>${g.description ? `<div class="muted" style="font-size:12px">${esc(g.description)}</div>` : ''}</td>
      <td>${[g.has_password ? 'Kode' : '', g.email_domains.length ? g.email_domains.map((d) => '@' + esc(d)).join(', ') : ''].filter(Boolean).join(' · ') || '<span class="muted">Kun brugere og invitationer</span>'}</td>
      <td>${shared(g)}</td><td class="r num">${g.users}</td><td class="r num">${g.sessions}</td>
      <td class="r" style="white-space:nowrap">${asLink(o.site, 'grp:' + g.uid, 'Vis som', 'btn sm ghost')}<button class="btn sm ghost" type="button" data-grp="shares">Se delt</button><button class="btn sm ghost" type="button" data-grp="edit">Ret</button><button class="btn sm ghost" type="button" data-grp="delete">Slet</button></td></tr>`;
  const userRow = (u: User) => `<tr data-id="${u.id}">
      <td><b>${esc(u.name)}</b><div class="muted" style="font-size:12px">${esc(u.email)}</div></td>
      <td>${u.access === 'preview' ? (u.group_name ? `Preview, gruppe: ${esc(u.group_name)}` : 'Preview, alle godkendte') : `<b>${esc(ACCESS_LABEL[u.access])}</b><div class="muted" style="font-size:12px">${u.rights.length ? esc(u.rights.map((r) => shortArea(r)).join(', ')) : 'Kan se alt, men ikke rette'}</div>`}</td>
      <td>${u.login_method === 'mail' ? 'Login-link til mail' : 'Kode'}</td>
      <td class="num">${u.last_login ? esc(fmtDateTime(u.last_login)) : '<span class="muted">Aldrig</span>'}</td>
      <td class="r" style="white-space:nowrap"><button class="btn sm ghost" type="button" data-usr="edit">Ret</button><button class="btn sm ghost" type="button" data-usr="delete">Slet</button></td></tr>`;

  target.innerHTML = `<main class="col main"><div class="page" style="max-width:1040px">
    <div class="page-head"><div><h1>Brugere og adgang</h1><p>Siden ligger på <span class="num">${esc(o.site)}</span>. ${s.public_part_enabled ? 'Den offentlige del er slået til.' : 'Hele siden kræver login.'}</p></div>
      <div style="display:flex;gap:6px">${asLink(o.site, 'pub', 'Vis som offentlig')}${asLink(o.site, 'gk', 'Vis som godkendt')}</div></div>

    <form id="acc-form" novalidate>
    <section class="panel" style="margin-bottom:16px"><div class="panel-h"><h3>Hvem kan se hvad</h3></div><div class="panel-b form">
      <div class="field"><label>Offentlig del</label>${seg('public_part_enabled', [['1', 'Til'], ['0', 'Fra']], s.public_part_enabled ? '1' : '0')}
        <div class="hint">Alt, der er markeret <b>Offentlig</b>, kan ses af alle uden login. Lige nu ${counts(o.counts.offentlig)}. Slået fra lukker hele siden bag login.</div></div>
      <div class="field"><label>Indhold kun for godkendte kræver</label>
        <label class="check"><input type="checkbox" name="access_password" ${s.access_password ? 'checked' : ''}> Fælles adgangskode <span class="muted">${o.password_set ? `(sat${o.password_changed ? ', ændret ' + esc(o.password_changed.slice(0, 10)) : ''})` : '(ikke sat endnu)'}</span></label>
        <label class="check"><input type="checkbox" name="access_invitations" ${s.access_invitations ? 'checked' : ''}> Personlige invitationslinks med udløb og tilbagekaldelse</label>
        <label class="check"><input type="checkbox" name="access_preview_role" ${s.access_preview_role ? 'checked' : ''}> Brugere med egen kode (WordPress-brugere med rollen Preview)</label>
        <div class="hint">Lige nu ${counts(o.counts.godkendte)} kun for godkendte. Ikke-offentlige registreringer (${counts(o.counts.ikke_offentlig)}) ses ikke af nogen udefra, kun her.</div>
        <p style="margin:8px 0 0"><button class="btn sm" type="button" id="acc-pw">${o.password_set ? 'Skift fælles adgangskode' : 'Sæt fælles adgangskode'}</button> <button class="btn sm ghost" type="button" id="acc-close">Log alle ud (${o.sessions})</button></p></div>
      <div class="field"><label>Login varer</label>${seg('preview_session_days', [['30', '30 dage'], ['7', '7 dage'], ['1', '1 dag'], ['andet', 'Andet']], days)}
        <input class="input" name="session_days_custom" inputmode="numeric" style="max-width:100px;margin-top:6px" value="${days === 'andet' ? s.preview_session_days : ''}" ${days === 'andet' ? '' : 'hidden'} aria-label="Antal dage"></div>
      <div class="field"><label>Offentlige sider i søgemaskiner</label>${seg('public_indexing', [['1', 'Tilladt'], ['0', 'Skjult (noindex)']], s.public_indexing ? '1' : '0')}
        <div class="hint">Sider kun for godkendte skjules altid for søgemaskiner.</div></div>
    </div></section>

    <section class="panel" style="margin-bottom:16px"><div class="panel-h"><h3>Preview og kontakt</h3></div><div class="panel-b form">
      <div class="grid-2"><div class="field"><label for="a-sys">Systemets navn</label><input class="input" id="a-sys" name="system_name" value="${esc(s.system_name)}"></div>
        <div class="field"><label>Kontaktoplysningernes synlighed</label>${visSelect('contact_visibility', s.contact.visibility)}</div></div>
      <div class="field"><label for="a-intro">Introtekst på forsiden</label><textarea class="input" id="a-intro" name="preview_intro" rows="2">${esc(s.preview_intro)}</textarea></div>
      <div class="grid-2">
        <div class="field"><label for="a-cn">Navn</label><input class="input" id="a-cn" name="contact_name" value="${esc(s.contact.name)}"></div>
        <div class="field"><label for="a-ce">E-mail</label><input class="input" id="a-ce" name="contact_email" type="email" value="${esc(s.contact.email)}"></div>
        <div class="field"><label for="a-cp">Telefon</label><input class="input" id="a-cp" name="contact_phone" value="${esc(s.contact.phone)}"></div>
        <div class="field"><label for="a-cw">Web</label><input class="input" id="a-cw" name="contact_web" value="${esc(s.contact.web)}" placeholder="https://"></div>
      </div>
      <div class="field"><label>Synlighed for nye registreringer</label>${seg('default_visibility', [['ikke_offentlig', 'Ikke-offentlig'], ['godkendte', 'Kun godkendte'], ['offentlig', 'Offentlig']], s.default_visibility ?? 'godkendte')}
        <div class="hint">Bruges, når du opretter personer, bands, organisationer, begivenheder, deltagelser, billeder og links uden at vælge synlighed. Du kan altid ændre den på den enkelte registrering.</div></div>
      <div class="grid-2">
        <div class="field"><label for="a-lim">Standard-billedgrænse pr. begivenhed</label><input class="input" id="a-lim" name="images_default_limit" inputmode="numeric" value="${s.images_default_limit ?? ''}" placeholder="Tom = ingen grænse"></div>
        <div class="field"><label for="a-shown">Billeder vist pr. begivenhed på profiler</label><input class="input" id="a-shown" name="images_shown_per_event" inputmode="numeric" value="${s.images_shown_per_event}"></div>
      </div>
    </div></section>
    <div class="form-bar" style="position:static;margin-bottom:22px"><span class="inline-msg" id="acc-err" role="alert"></span><button class="btn primary" type="submit">Gem indstillinger</button></div>
    </form>

    <section class="panel" style="margin-bottom:16px"><div class="panel-h"><h3>Adgangsgrupper</h3><button class="btn sm primary" type="button" id="acc-gnew">+ Ny gruppe</button></div>
      ${o.groups.length ? `<div class="tbl-wrap"><table class="t" id="acc-grp"><thead><tr><th>Gruppe</th><th>Login</th><th>Delt med gruppen</th><th class="r">Brugere</th><th class="r">Logget ind</th><th></th></tr></thead><tbody>${o.groups.map(grpRow).join('')}</tbody></table></div>` : '<div class="panel-b muted">Ingen grupper endnu. Opret fx “Kollegaer”, og del udvalgte begivenheder, personer og albums med dem.</div>'}
      <div class="panel-b hint">En gruppe ser alt <b>Offentligt</b> plus det <b>Kun godkendte</b>, du deler med den på personens, bandets, organisationens, begivenhedens eller linkets side. <b>Ikke-offentligt</b> ses aldrig af en gruppe. Medlemmer logger ind med gruppens kode, med deres egen bruger, med et login-link til en mail på gruppens domæne eller med en invitation til gruppen.</div></section>

    <section class="panel" style="margin-bottom:16px"><div class="panel-h"><h3>Brugere</h3><button class="btn sm primary" type="button" id="acc-unew">+ Ny bruger</button></div>
      ${o.users.length ? `<div class="tbl-wrap"><table class="t" id="acc-usr"><thead><tr><th>Navn</th><th>Rettighed</th><th>Login</th><th>Senest logget ind</th><th></th></tr></thead><tbody>${o.users.map(userRow).join('')}</tbody></table></div>` : '<div class="panel-b muted">Ingen brugere endnu.</div>'}
      <div class="panel-b hint"><b>Kun se siden</b>: ser preview (en gruppe eller alt “Kun godkendte”) og logger ind på login-siden – med en kode, du laver, eller med et login-link til sin mail. <b>Læser</b>, <b>Redaktør</b> og <b>Tilpasset</b> kommer ind i administrationen på <span class="num">/admin</span> med mail og kode, ser alt (også ikke-offentligt) og kan kun rette i de områder, der er krydset af. Der sendes aldrig mail, når du opretter en bruger – giv selv koden videre. Koden gemmes kun som hash.${s.access_preview_role ? '' : ' <b>Bemærk:</b> “Brugere med egen kode” er slået fra ovenfor, så preview-brugere kan ikke logge ind lige nu.'}</div></section>

    <section class="panel" style="margin-bottom:16px"><div class="panel-h"><h3>Invitationer</h3><button class="btn sm primary" type="button" id="acc-new">+ Ny invitation</button></div>
      ${o.invitations.length ? `<div class="tbl-wrap"><table class="t" id="acc-inv"><thead><tr><th>Modtager</th><th>Ser</th><th>Udløber</th><th>Senest brugt</th><th class="r">Besøg</th><th>Status</th><th></th></tr></thead><tbody>${o.invitations.map(invRow).join('')}</tbody></table></div>` : '<div class="panel-b muted">Ingen invitationer endnu.</div>'}
      <div class="panel-b hint">Når et Jottacloud-link er vist i preview, kan modtageren kopiere og dele det videre. Tilbagekalder du invitationen, lukkes adgangen til Fotoindeks, men delingen i Jottacloud lukkes ikke.</div></section>

    <div class="grid-2">
      <section class="panel"><div class="panel-h"><h3>Administratorer</h3></div><div class="panel-b">${o.admins.map((a) => `<div><b>${esc(a.name)}</b> <span class="muted">${esc(a.email)}</span></div>`).join('')}
        <div class="hint" style="margin-top:6px">Oprettes i WordPress (Brugere). Låses i 15 minutter efter 5 mislykkede loginforsøg. Adgangskoder gemmes kun som hash.</div></div></section>
      <section class="panel"><div class="panel-h"><h3>Login-links til mail</h3></div><div class="panel-b">${o.groups.some((g) => g.email_domains.length) ? o.groups.filter((g) => g.email_domains.length).map((g) => `<div><b>${esc(g.name)}</b> <span class="muted num">${g.email_domains.map((d) => '@' + esc(d)).join(', ')}</span></div>`).join('') : '<span class="muted">Ingen grupper har maildomæner.</span>'}
        <div class="hint" style="margin-top:6px">Skriver man en mail på et af domænerne på login-siden, får man et link, der virker én gang i 30 minutter. Siden svarer det samme, uanset om domænet giver adgang.</div></div></section>
    </div>
  </div></main>`;

  const form = $('#acc-form', target) as HTMLFormElement;
  bindSeg(form, (name, v) => {
    if (name === 'preview_session_days') ($('[name="session_days_custom"]', form) as HTMLInputElement).hidden = v !== 'andet';
  });
  form.addEventListener('submit', (e) => {
    e.preventDefault();
    const err = $('#acc-err', target) as HTMLElement;
    err.textContent = '';
    const d = segValue(form, 'preview_session_days');
    void api('/settings', { method: 'PUT', body: {
      public_part_enabled: segValue(form, 'public_part_enabled') === '1', public_indexing: segValue(form, 'public_indexing') === '1',
      access_password: checked(form, 'access_password'), access_invitations: checked(form, 'access_invitations'), access_preview_role: checked(form, 'access_preview_role'),
      preview_session_days: d === 'andet' ? val(form, 'session_days_custom') : d,
      system_name: val(form, 'system_name'), preview_intro: val(form, 'preview_intro'),
      default_visibility: segValue(form, 'default_visibility'),
      images_default_limit: val(form, 'images_default_limit'), images_shown_per_event: val(form, 'images_shown_per_event'),
      contact: { name: val(form, 'contact_name'), email: val(form, 'contact_email'), phone: val(form, 'contact_phone'), web: val(form, 'contact_web'), visibility: val(form, 'contact_visibility') },
    } }).then(() => { config.defaultVisibility = (segValue(form, 'default_visibility') || 'godkendte') as typeof config.defaultVisibility; toast('Indstillingerne er gemt'); void renderAccess(target); }).catch((x: Error) => { err.textContent = x.message; });
  });

  $('#acc-pw', target)?.addEventListener('click', () => void formDialog('Fælles adgangskode', `
    <div class="field"><label for="pw1">Ny adgangskode</label><input class="input" id="pw1" name="pw1" type="password" autocomplete="new-password" minlength="8" required></div>
    <div class="field"><label for="pw2">Gentag</label><input class="input" id="pw2" name="pw2" type="password" autocomplete="new-password" required></div>
    <div class="hint">Mindst 8 tegn. Alle, der er logget ind med den gamle adgangskode, bliver logget ud. Adgangskoden gemmes kun som hash og kan ikke vises igen.</div>`, 'Gem adgangskode', async (f) => {
    if (val(f, 'pw1') !== val(f, 'pw2')) throw new Error('De to adgangskoder er ikke ens.');
    await api('/access/password', { method: 'POST', body: { password: val(f, 'pw1') } });
  }).then((ok) => { if (ok) { toast('Adgangskoden er skiftet – alle med den gamle er logget ud'); void renderAccess(target); } }));

  $('#acc-close', target)?.addEventListener('click', () => void (async () => {
    if (!(await confirmDialog('Log alle ud?', 'Alle, der er logget ind med adgangskode eller invitation, skal logge ind igen. Invitationslinks virker stadig.', 'Log alle ud', true))) return;
    await api('/access/close-sessions', { method: 'POST' });
    toast('Alle er logget ud');
    void renderAccess(target);
  })());

  $('#acc-new', target)?.addEventListener('click', () => void newInvitation(target, o.groups));
  $('#acc-gnew', target)?.addEventListener('click', () => void editGroup(target, null));
  $('#acc-unew', target)?.addEventListener('click', () => void editUser(target, null, o.groups, o));
  $('#acc-grp', target)?.addEventListener('click', (e) => {
    const b = (e.target as HTMLElement).closest('[data-grp]') as HTMLElement | null;
    if (!b) return;
    const g = o.groups.find((x) => x.uid === (b.closest('tr') as HTMLElement).dataset.uid) as Group;
    void (async () => {
      try {
        if (b.dataset.grp === 'edit') await editGroup(target, g);
        if (b.dataset.grp === 'shares') await showShares(g);
        if (b.dataset.grp === 'delete') {
          if (!(await confirmDialog(`Slet gruppen ${g.name}?`, 'Alle i gruppen bliver logget ud, delingerne fjernes, og invitationer til gruppen holder op med at virke. Brugere i gruppen kan ikke se noget, før de får en ny gruppe. Selve registreringerne berøres ikke.', 'Slet gruppen', true))) return;
          await api(`/groups/${g.uid}`, { method: 'DELETE' });
          toast('Gruppen er slettet');
          void renderAccess(target);
        }
      } catch (x) { toast((x as Error).message, true); }
    })();
  });
  $('#acc-usr', target)?.addEventListener('click', (e) => {
    const b = (e.target as HTMLElement).closest('[data-usr]') as HTMLElement | null;
    if (!b) return;
    const u = o.users.find((x) => String(x.id) === (b.closest('tr') as HTMLElement).dataset.id) as User;
    void (async () => {
      try {
        if (b.dataset.usr === 'edit') await editUser(target, u, o.groups, o);
        if (b.dataset.usr === 'delete') {
          if (!(await confirmDialog(`Slet ${u.name}?`, 'Brugeren bliver logget ud og kan ikke logge ind igen.', 'Slet brugeren', true))) return;
          await api(`/users/${u.id}`, { method: 'DELETE' });
          toast('Brugeren er slettet');
          void renderAccess(target);
        }
      } catch (x) { toast((x as Error).message, true); }
    })();
  });

  $('#acc-inv', target)?.addEventListener('click', (e) => {
    const b = (e.target as HTMLElement).closest('[data-inv]') as HTMLElement | null;
    if (!b) return;
    const uid = (b.closest('tr') as HTMLElement).dataset.uid as string;
    void (async () => {
      try {
        if (b.dataset.inv === 'revoke') {
          if (!(await confirmDialog('Tilbagekald invitationen?', 'Linket holder op med at virke, og modtageren bliver logget ud med det samme.', 'Tilbagekald', true))) return;
          await api(`/invitations/${uid}/revoke`, { method: 'POST' });
          toast('Invitationen er tilbagekaldt');
        }
        if (b.dataset.inv === 'renew') {
          const ok = await formDialog('Forny invitationen', `<div class="field"><label for="rn-exp">Ny udløbsdato</label><input class="input" id="rn-exp" name="expires" type="date" value="${new Date(Date.now() + 30 * 864e5).toISOString().slice(0, 10)}"></div>
            <div class="field"><label for="rn-max">Maks. antal besøg (tom = ubegrænset)</label><input class="input" id="rn-max" name="max_uses" inputmode="numeric"></div>
            <div class="hint">Samme link virker igen. Har du ikke længere linket, så opret en ny invitation.</div>`, 'Forny', async (f) => {
            await api(`/invitations/${uid}/renew`, { method: 'POST', body: { expires: val(f, 'expires'), max_uses: val(f, 'max_uses') } });
          });
          if (!ok) return;
          toast('Invitationen er fornyet');
        }
        void renderAccess(target);
      } catch (x) {
        toast((x as Error).message, true);
      }
    })();
  });
}

function groupSelect(name: string, groups: Group[], value: string | null, allLabel = 'Alle godkendte (alt “Kun godkendte”)'): string {
  return `<select class="input" id="${name}" name="${name}"><option value="">${esc(allLabel)}</option>${groups.map((g) => `<option value="${esc(g.uid)}" ${g.uid === value ? 'selected' : ''}>Gruppen ${esc(g.name)}</option>`).join('')}</select>`;
}

async function editGroup(target: HTMLElement, g: Group | null): Promise<void> {
  const ok = await formDialog(g ? `Ret gruppen ${g.name}` : 'Ny adgangsgruppe', `
    <div class="field"><label for="g-name">Navn *</label><input class="input" id="g-name" name="name" required value="${esc(g?.name ?? '')}" placeholder="Fx Kollegaer"></div>
    <div class="field"><label for="g-desc">Beskrivelse</label><input class="input" id="g-desc" name="description" value="${esc(g?.description ?? '')}" placeholder="Kun til dig selv"></div>
    <div class="field"><label for="g-pw">${g?.has_password ? 'Ny fælles kode for gruppen' : 'Fælles kode for gruppen'}</label><input class="input" id="g-pw" name="password" type="password" autocomplete="new-password" minlength="8" placeholder="${g?.has_password ? 'Tom = behold den nuværende' : 'Tom = ingen kode'}">
      <div class="hint">Mindst 8 tegn og forskellig fra den fælles adgangskode og andre gruppers koder. Ny kode logger alle ud, der er logget ind med den gamle.</div>
      ${g?.has_password ? '<label class="check"><input type="checkbox" name="remove_password"> Fjern koden (login med kode slås fra for gruppen)</label>' : ''}</div>
    <div class="field"><label for="g-dom">Maildomæner til login-link</label><input class="input num" id="g-dom" name="email_domains" value="${esc((g?.email_domains ?? []).join(', '))}" placeholder="fx avisen.dk, redaktion.dk">
      <div class="hint">Alle med en mail på domænet kan få et login-link. Offentlige mailtjenester (gmail.com, hotmail.com …) kan ikke bruges.</div></div>`, g ? 'Gem' : 'Opret gruppe', async (f) => {
    const body: Record<string, unknown> = { name: val(f, 'name'), description: val(f, 'description'), email_domains: val(f, 'email_domains') };
    if (val(f, 'password')) body.password = val(f, 'password');
    if (checked(f, 'remove_password')) body.password = '';
    await api(g ? `/groups/${g.uid}` : '/groups', { method: g ? 'PUT' : 'POST', body });
  });
  if (!ok) return;
  toast(g ? 'Gruppen er gemt' : 'Gruppen er oprettet – del nu indhold med den på de enkelte sider');
  void renderAccess(target);
}

const TYPE_LABEL: Record<string, string> = { event: 'Begivenheder', person: 'Personer', band: 'Bands', organization: 'Organisationer', motif: 'Motiver', archive_link: 'Links' };
const VIS_LABEL: Record<string, string> = { offentlig: 'Offentlig', godkendte: 'Kun godkendte', ikke_offentlig: 'Ikke-offentlig – ses ikke' };

async function showShares(g: Group): Promise<void> {
  const s = await api<Record<string, { uid: string; name: string; visibility: string }[]>>(`/groups/${g.uid}/shares`);
  const body = Object.keys(TYPE_LABEL).filter((k) => (s[k] ?? []).length).map((k) => `<h4 style="margin:12px 0 4px">${TYPE_LABEL[k]}</h4><ul style="margin:0;padding-left:18px">${(s[k] ?? []).map((x) => `<li>${esc(x.name)} <span class="muted">${esc(VIS_LABEL[x.visibility] ?? '')}</span></li>`).join('')}</ul>`).join('');
  await formDialog(`Delt med ${g.name}`, body || '<p class="muted" style="margin:0">Intet er delt med gruppen endnu. Del fra siden for en person, et band, en organisation, en begivenhed eller et link.</p>', 'Luk', async () => undefined);
}

function shortArea(a: string): string {
  return ({ registrere: 'registrere', billeder: 'billeder', arkivlinks: 'arkivlinks', kategorier: 'kategorier', masseredigering: 'masseredigering', dubletter: 'dubletter', import: 'import', eksport: 'eksport/backup', papirkurv: 'slette endeligt', deling: 'deling', adgang: 'adgang' } as Record<string, string>)[a] ?? a;
}

/** En kode, der er nem at læse op og skrive af (ingen 0/O og 1/l). */
function makeCode(): string {
  const abc = 'abcdefghjkmnpqrstuvwxyz23456789';
  const r = crypto.getRandomValues(new Uint32Array(12));
  const c = Array.from(r, (n) => abc[n % abc.length]).join('');
  return `${c.slice(0, 4)}-${c.slice(4, 8)}-${c.slice(8)}`;
}

async function editUser(target: HTMLElement, u: User | null, groups: Group[], r: Rights): Promise<void> {
  const level: AccessLevel = u?.access ?? 'preview';
  const rights = new Set(u?.rights ?? []);
  const ok = await formDialog(u ? `Ret ${u.name}` : 'Ny bruger', `
    <div class="grid-2"><div class="field"><label for="u-name">Navn *</label><input class="input" id="u-name" name="name" required value="${esc(u?.name ?? '')}"></div>
      <div class="field"><label for="u-mail">E-mail *</label><input class="input" id="u-mail" name="email" type="email" required value="${esc(u?.email ?? '')}"></div></div>
    <div class="field"><label for="u-access">Rettighed</label><select class="input" id="u-access" name="access">
      ${(Object.keys(ACCESS_LABEL) as AccessLevel[]).map((k) => `<option value="${k}" ${k === level ? 'selected' : ''}>${esc(ACCESS_LABEL[k])}</option>`).join('')}</select></div>
    <div class="field" data-for="preview"><label for="u-group">Ser i preview</label>${groupSelect('group', groups, u?.group ?? null)}</div>
    <fieldset class="field" data-for="staff" style="border:0;padding:0;margin:0"><legend style="font-weight:600;margin-bottom:4px">Må rette i</legend>
      <div class="hint" style="margin-bottom:4px">Brugeren kan altid se alt i administrationen. Kryds af, hvad brugeren også må ændre. Ændrer du krydserne, bliver rettigheden “Tilpasset”.</div>
      ${Object.entries(r.areas).map(([k, label]) => `<label class="check"><input type="checkbox" name="right" value="${esc(k)}" ${rights.has(k) ? 'checked' : ''}> ${esc(label)}</label>`).join('')}
      <div class="note warn" data-warn="adgang" hidden>Med “Brugere, adgang …” kan brugeren også give sig selv og andre flere rettigheder.</div></fieldset>
    <div class="field" data-for="preview"><span style="font-weight:600">Login</span>
      <label class="check"><input type="radio" name="login" value="kode" ${u?.login_method !== 'mail' ? 'checked' : ''}> Med en kode, som jeg laver og giver videre (der sendes ingen mail)</label>
      <label class="check"><input type="radio" name="login" value="mail" ${u?.login_method === 'mail' ? 'checked' : ''}> Med login-link: brugeren skriver sin mail på login-siden og får et link (ingen kode)</label></div>
    <div class="field" data-for="code"><label for="u-pw">${u && u.login_method !== 'mail' ? 'Ny kode' : 'Kode *'}</label>
      <div style="display:flex;gap:6px"><input class="input" id="u-pw" name="password" type="text" autocomplete="off" spellcheck="false" minlength="8" style="flex:1" ${u && u.login_method !== 'mail' ? 'placeholder="Tom = behold den nuværende"' : ''}><button class="btn" type="button" data-a="code">Lav en kode</button></div>
      <div class="hint">Mindst 8 tegn. Der sendes ingen mail – giv selv koden til brugeren. Den kan ikke vises igen, når du har gemt.</div></div>`, u ? 'Gem' : 'Opret bruger', async (f) => {
    const access = val(f, 'access') as AccessLevel;
    const staff = access !== 'preview';
    const body: Record<string, unknown> = { name: val(f, 'name'), email: val(f, 'email'), access, password: val(f, 'password') };
    if (staff) body.rights = Array.from(f.querySelectorAll<HTMLInputElement>('input[name="right"]:checked')).map((i) => i.value);
    else { body.group = val(f, 'group'); body.login = (f.querySelector('input[name="login"]:checked') as HTMLInputElement | null)?.value ?? 'kode'; }
    await api(u ? `/users/${u.id}` : '/users', { method: u ? 'PUT' : 'POST', body });
  }, { onOpen: (f) => {
    const sel = f.querySelector('#u-access') as HTMLSelectElement;
    const boxes = Array.from(f.querySelectorAll<HTMLInputElement>('input[name="right"]'));
    const sync = () => {
      const staff = sel.value !== 'preview';
      const mail = !staff && (f.querySelector('input[name="login"]:checked') as HTMLInputElement | null)?.value === 'mail';
      f.querySelectorAll<HTMLElement>('[data-for="preview"]').forEach((el) => { el.hidden = staff; });
      f.querySelectorAll<HTMLElement>('[data-for="staff"]').forEach((el) => { el.hidden = !staff; });
      (f.querySelector('[data-for="code"]') as HTMLElement).hidden = mail;
      (f.querySelector('[data-warn="adgang"]') as HTMLElement).hidden = !boxes.some((b) => b.value === 'adgang' && b.checked);
    };
    sel.addEventListener('change', () => {
      const preset = r.presets[sel.value];
      if (preset) boxes.forEach((b) => { b.checked = preset.includes(b.value); });
      sync();
    });
    boxes.forEach((b) => b.addEventListener('change', () => {
      const chosen = boxes.filter((x) => x.checked).map((x) => x.value).sort().join(',');
      const match = Object.entries(r.presets).find(([, set]) => [...set].sort().join(',') === chosen);
      sel.value = match ? match[0] : 'tilpasset';
      sync();
    }));
    f.querySelectorAll('input[name="login"]').forEach((el) => el.addEventListener('change', sync));
    (f.querySelector('[data-a="code"]') as HTMLButtonElement).addEventListener('click', () => { (f.querySelector('#u-pw') as HTMLInputElement).value = makeCode(); });
    sync();
  } });
  if (!ok) return;
  toast(u ? 'Brugeren er gemt' : 'Brugeren er oprettet – der er ikke sendt nogen mail');
  void renderAccess(target);
}

async function newInvitation(target: HTMLElement, groups: Group[]): Promise<void> {
  let created: { uid: string; url: string; email: string } | null = null;
  const ok = await formDialog('Ny invitation', `
    <div class="field"><label for="ni-label">Modtager *</label><input class="input" id="ni-label" name="label" required placeholder="Fx Billedredaktion, Dagbladet Syd"></div>
    <div class="field"><label for="ni-mail">E-mail (valgfri)</label><input class="input" id="ni-mail" name="email" type="email"></div>
    <div class="grid-2"><div class="field"><label for="ni-exp">Udløber</label><input class="input" id="ni-exp" name="expires" type="date" value="${new Date(Date.now() + 30 * 864e5).toISOString().slice(0, 10)}"></div>
      <div class="field"><label for="ni-max">Maks. antal besøg</label><input class="input" id="ni-max" name="max_uses" inputmode="numeric" placeholder="Ubegrænset"></div></div>
    ${groups.length ? `<div class="field"><label for="group">Ser</label>${groupSelect('group', groups, null)}</div>` : ''}
    <div class="hint">Linket vises kun én gang, lige efter oprettelsen. Kun et fingeraftryk (hash) gemmes.</div>`, 'Opret', async (f) => {
    const r = await api<{ uid: string; url: string }>('/invitations', { method: 'POST', body: { label: val(f, 'label'), email: val(f, 'email'), expires: val(f, 'expires'), max_uses: val(f, 'max_uses'), group: val(f, 'group') } });
    created = { ...r, email: val(f, 'email') };
  });
  if (!ok || !created) return;
  const c = created as { uid: string; url: string; email: string };
  await formDialog('Kopiér linket nu', `
    <p style="margin-top:0">Nyoprettet invitation. Linket vises kun denne ene gang.</p>
    <div style="display:flex;gap:6px"><input class="input num" id="ni-url" readonly value="${esc(c.url)}" aria-label="Invitationslink"><button class="btn" type="button" id="ni-copy">Kopiér</button></div>
    <div class="field" style="margin-top:12px"><label for="ni-to">Send som mail til</label><input class="input" id="ni-to" name="to" type="email" value="${esc(c.email)}"></div>`, 'Send som mail', async (f) => {
    await api(`/invitations/${c.uid}/send`, { method: 'POST', body: { url: c.url, email: val(f, 'to') } });
    toast('Invitationen er sendt');
  }, {
    onOpen: (f) => {
      ($('#ni-copy', f) as HTMLElement).addEventListener('click', () => {
        const input = $('#ni-url', f) as HTMLInputElement;
        input.select();
        void navigator.clipboard?.writeText(input.value).then(() => toast('Linket er kopieret')).catch(() => document.execCommand('copy'));
      });
    },
  });
  void renderAccess(target);
}
