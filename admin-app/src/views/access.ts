// Brugere og adgang: offentlig del, adgangsmåder, fælles adgangskode, loginvarighed, indeksering,
// kontakt, invitationer og "Vis som preview".
import { api, config } from '../api.js';
import { $, esc, fmtDateTime, fmtNum } from '../util.js';
import { confirmDialog, toast } from '../ui.js';
import { checked, formDialog, seg, segValue, val, visSelect, bindSeg } from '../rel.js';

interface Invitation { uid: string; label: string; email: string | null; max_uses: number | null; use_count: number; expires_at: string | null; revoked_at: string | null; last_used_at: string | null; created_at: string; state: 'aktiv' | 'udløbet' | 'tilbagekaldt' | 'opbrugt'; sessions: number }
interface Overview {
  counts: Record<'offentlig' | 'godkendte' | 'ikke_offentlig', { persons: number; bands: number; events: number; images: number }>;
  password_set: boolean; password_changed: string | null; sessions: number;
  preview_users: { id: number; name: string; email: string }[]; admins: { id: number; name: string; email: string }[];
  invitations: Invitation[]; site: string;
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
  const o = await api<Overview>('/access');
  const s = o.settings;
  const days = [30, 7, 1].includes(s.preview_session_days) ? String(s.preview_session_days) : 'andet';
  const invRow = (i: Invitation) => `<tr data-uid="${esc(i.uid)}">
      <td><b>${esc(i.label)}</b>${i.email ? `<div class="muted" style="font-size:12px">${esc(i.email)}</div>` : ''}</td>
      <td>Link${i.max_uses ? `, maks. ${i.max_uses} besøg` : ''}</td>
      <td class="num">${i.expires_at ? esc(i.expires_at.slice(0, 10)) : '<span class="muted">Ingen</span>'}</td>
      <td class="num">${i.last_used_at ? esc(fmtDateTime(i.last_used_at)) : '<span class="muted">Aldrig</span>'}</td>
      <td class="r num">${i.use_count}${i.max_uses ? ' / ' + i.max_uses : ''}</td>
      <td><span class="badge ${i.state === 'aktiv' ? 'ok' : ''}">${STATE_LABEL[i.state]}</span></td>
      <td class="r" style="white-space:nowrap">${i.state === 'aktiv' ? `${asLink(o.site, 'inv:' + i.uid, 'Vis som', 'btn sm ghost')}<button class="btn sm ghost" type="button" data-inv="revoke">Tilbagekald</button>` : '<button class="btn sm ghost" type="button" data-inv="renew">Forny</button>'}</td></tr>`;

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
        <label class="check"><input type="checkbox" name="access_preview_role" ${s.access_preview_role ? 'checked' : ''}> WordPress-brugere med rollen Preview</label>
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

    <section class="panel" style="margin-bottom:16px"><div class="panel-h"><h3>Invitationer</h3><button class="btn sm primary" type="button" id="acc-new">+ Ny invitation</button></div>
      ${o.invitations.length ? `<div class="tbl-wrap"><table class="t" id="acc-inv"><thead><tr><th>Modtager</th><th>Type</th><th>Udløber</th><th>Senest brugt</th><th class="r">Besøg</th><th>Status</th><th></th></tr></thead><tbody>${o.invitations.map(invRow).join('')}</tbody></table></div>` : '<div class="panel-b muted">Ingen invitationer endnu.</div>'}
      <div class="panel-b hint">Når et Jottacloud-link er vist i preview, kan modtageren kopiere og dele det videre. Tilbagekalder du invitationen, lukkes adgangen til Fotoindeks, men delingen i Jottacloud lukkes ikke.</div></section>

    <div class="grid-2">
      <section class="panel"><div class="panel-h"><h3>Administratorer</h3></div><div class="panel-b">${o.admins.map((a) => `<div><b>${esc(a.name)}</b> <span class="muted">${esc(a.email)}</span></div>`).join('')}
        <div class="hint" style="margin-top:6px">Oprettes i WordPress (Brugere). Låses i 15 minutter efter 5 mislykkede loginforsøg. Adgangskoder gemmes kun som hash.</div></div></section>
      <section class="panel"><div class="panel-h"><h3>Preview-brugere</h3></div><div class="panel-b">${o.preview_users.length ? o.preview_users.map((a) => `<div><b>${esc(a.name)}</b> <span class="muted">${esc(a.email)}</span></div>`).join('') : '<span class="muted">Ingen WordPress-brugere med rollen Preview.</span>'}
        <div class="hint" style="margin-top:6px">Giv en WordPress-bruger rollen “Fotoindeks preview” for personligt login.</div></div></section>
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

  $('#acc-new', target)?.addEventListener('click', () => void newInvitation(target));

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

async function newInvitation(target: HTMLElement): Promise<void> {
  let created: { uid: string; url: string; email: string } | null = null;
  const ok = await formDialog('Ny invitation', `
    <div class="field"><label for="ni-label">Modtager *</label><input class="input" id="ni-label" name="label" required placeholder="Fx Billedredaktion, Dagbladet Syd"></div>
    <div class="field"><label for="ni-mail">E-mail (valgfri)</label><input class="input" id="ni-mail" name="email" type="email"></div>
    <div class="grid-2"><div class="field"><label for="ni-exp">Udløber</label><input class="input" id="ni-exp" name="expires" type="date" value="${new Date(Date.now() + 30 * 864e5).toISOString().slice(0, 10)}"></div>
      <div class="field"><label for="ni-max">Maks. antal besøg</label><input class="input" id="ni-max" name="max_uses" inputmode="numeric" placeholder="Ubegrænset"></div></div>
    <div class="hint">Linket vises kun én gang, lige efter oprettelsen. Kun et fingeraftryk (hash) gemmes.</div>`, 'Opret', async (f) => {
    const r = await api<{ uid: string; url: string }>('/invitations', { method: 'POST', body: { label: val(f, 'label'), email: val(f, 'email'), expires: val(f, 'expires'), max_uses: val(f, 'max_uses') } });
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
