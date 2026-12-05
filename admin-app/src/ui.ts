// Fælles brugerflade-elementer: besked, bekræftelse, status- og synlighedsmærker.
import { esc } from './util.js';
import type { StatusValue, Visibility } from './api.js';

let toastTimer: number | undefined;
export function toast(message: string, isError = false): void {
  document.querySelector('.toast')?.remove();
  const el = document.createElement('div');
  el.className = 'toast' + (isError ? ' err' : '');
  el.setAttribute('role', isError ? 'alert' : 'status');
  el.textContent = message;
  document.body.appendChild(el);
  window.clearTimeout(toastTimer);
  toastTimer = window.setTimeout(() => el.remove(), isError ? 6000 : 2800);
}

/** Bekræftelsesdialog. Returnerer true, hvis brugeren bekræfter. */
export function confirmDialog(title: string, body: string, confirmLabel: string, danger = false): Promise<boolean> {
  return new Promise((resolve) => {
    const d = document.createElement('dialog');
    d.className = 'fi-dialog';
    d.innerHTML = `<div class="d-h">${esc(title)}</div><div class="d-b">${esc(body)}</div>
      <div class="d-f"><button type="button" class="btn" data-a="no">Annullér</button><button type="button" class="btn ${danger ? 'danger' : 'primary'}" data-a="yes">${esc(confirmLabel)}</button></div>`;
    document.body.appendChild(d);
    const done = (v: boolean) => { d.close(); d.remove(); resolve(v); };
    d.addEventListener('click', (e) => {
      const a = (e.target as HTMLElement).closest('[data-a]')?.getAttribute('data-a');
      if (a) done(a === 'yes');
    });
    d.addEventListener('cancel', (e) => { e.preventDefault(); done(false); });
    d.showModal();
    (d.querySelector('[data-a="yes"]') as HTMLButtonElement).focus();
  });
}

/** Dialog med et valg fra en liste. Returnerer den valgte værdi eller null. */
export function chooseDialog(title: string, body: string, options: { value: string; label: string }[], confirmLabel: string): Promise<string | null> {
  return new Promise((resolve) => {
    const d = document.createElement('dialog');
    d.className = 'fi-dialog';
    d.innerHTML = `<div class="d-h">${esc(title)}</div><div class="d-b"><p style="margin-top:0">${esc(body)}</p>
      <select class="input" aria-label="${esc(title)}">${options.map((o) => `<option value="${esc(o.value)}">${esc(o.label)}</option>`).join('')}</select></div>
      <div class="d-f"><button type="button" class="btn" data-a="no">Annullér</button><button type="button" class="btn primary" data-a="yes">${esc(confirmLabel)}</button></div>`;
    document.body.appendChild(d);
    const sel = d.querySelector('select') as HTMLSelectElement;
    const done = (v: string | null) => { d.close(); d.remove(); resolve(v); };
    d.addEventListener('click', (e) => {
      const a = (e.target as HTMLElement).closest('[data-a]')?.getAttribute('data-a');
      if (a) done(a === 'yes' ? sel.value : null);
    });
    d.addEventListener('cancel', (e) => { e.preventDefault(); done(null); });
    d.showModal();
    sel.focus();
  });
}

export const STATUS_LABEL: Record<StatusValue, string> = {
  individuel: 'Individuelt fotograferet',
  gruppe: 'Fotograferet i gruppe',
  relateret: 'Ikke bekræftet fotograferet',
  ukendt_begivenhed: 'Fotograferet, begivenhed ukendt',
};
const STATUS_CLASS: Record<StatusValue, string> = { individuel: 'ind', gruppe: 'grp', relateret: 'rel', ukendt_begivenhed: 'unk' };

export function statusDot(s: StatusValue): string {
  return `<span class="st ${STATUS_CLASS[s]}" title="${esc(STATUS_LABEL[s])}"></span><span class="sr-only">${esc(STATUS_LABEL[s])}</span>`;
}

export const VIS_LABEL: Record<Visibility, string> = { ikke_offentlig: 'Ikke-offentlig', godkendte: 'Kun godkendte', offentlig: 'Offentlig' };
export function visBadge(v: Visibility): string {
  const cls = v === 'offentlig' ? 'synlig' : v === 'godkendte' ? 'begraenset' : '';
  return `<span class="vis ${cls}">${esc(VIS_LABEL[v])}</span>`;
}

export function legend(): string {
  return `<div class="legend"><span><i class="st ind"></i>Individuelt</span><span><i class="st grp"></i>I gruppe</span><span><i class="st rel"></i>Ikke bekræftet</span><span><i class="st unk"></i>Beg. ukendt</span></div>`;
}
