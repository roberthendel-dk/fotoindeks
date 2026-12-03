// Overblik: nøgletal, opmærksomhedspunkter og seneste aktivitet.
import { api, type Overview } from '../api.js';
import { esc, fmtDateTime, fmtNum } from '../util.js';
import { statusDot, visBadge } from '../ui.js';
import { fmtSortDate } from '../util.js';

export async function renderOverview(target: HTMLElement): Promise<void> {
  target.innerHTML = `<main class="col main"><div class="page"><div class="page-head"><div><h1>Overblik</h1><p>Indlæser …</p></div></div></div></main>`;
  const o = await api<Overview>('/overview');
  const r = o.relations;
  const pct = (n: number) => (o.persons ? Math.round((n / o.persons) * 100) : 0);
  const recent = (rows: Overview['recent_created']) => rows.length
    ? rows.map((r) => `<tr><td style="width:18px">${statusDot(r.status)}</td><td><a href="personer/${esc(r.uid)}" data-link="personer/${esc(r.uid)}"><b>${esc(r.display_name)}</b></a>${r.profession ? `<div class="muted">${esc(r.profession)}</div>` : ''}</td><td class="r num muted">${esc(fmtDateTime(r.at))}</td></tr>`).join('')
    : `<tr><td class="muted">Ingen endnu.</td></tr>`;

  target.innerHTML = `<main class="col main"><div class="page">
    <div class="page-head"><div><h1>Overblik</h1><p>Tal uden dobbelttælling: hver person tælles én gang.</p></div>
      <div style="display:flex;gap:8px"><a class="btn" href="begivenheder?ny=1" data-link="begivenheder?ny=1">+ Ny begivenhed</a><a class="btn primary" href="personer?ny=1" data-link="personer?ny=1">+ Ny person</a></div></div>
    <div class="kpis">
      <div><b>${fmtNum(o.persons)}</b><span>Registrerede personer</span></div>
      <div><b>${fmtNum(o.by_status.individuel)}</b><span>Individuelt fotograferet</span><small>${pct(o.by_status.individuel)} %</small></div>
      <div><b>${fmtNum(o.by_status.gruppe)}</b><span>Kun som del af gruppe</span><small>${pct(o.by_status.gruppe)} %</small></div>
      <div><b>${fmtNum(o.by_status.relateret)}</b><span>Ikke bekræftet fotograferet</span><small>${pct(o.by_status.relateret)} %</small></div>
      <div><b>${fmtNum(o.by_status.ukendt_begivenhed)}</b><span>Fotograferet, begivenhed ukendt</span><small>${pct(o.by_status.ukendt_begivenhed)} %</small></div>
    </div>
    <div class="kpis kpis-2">
      <div><a href="bands" data-link="bands"><b>${fmtNum(r.bands)}</b></a><span>Bands</span></div>
      <div><a href="organisationer" data-link="organisationer"><b>${fmtNum(r.organizations)}</b></a><span>Organisationer</span></div>
      <div><a href="begivenheder" data-link="begivenheder"><b>${fmtNum(r.events)}</b></a><span>Begivenheder</span></div>
      <div><b>${fmtNum(r.photoshoots)}</b><span>Fotograferinger</span></div>
    </div>
    <div class="grid3" style="grid-template-columns:1.2fr 1fr 1fr">
      <section class="panel"><div class="panel-h"><h3>Senest redigeret</h3><a class="muted" href="personer?sort=aendret&order=desc" data-link="personer?sort=aendret&order=desc">Alle</a></div><table class="t"><tbody>${recent(o.recent_updated)}</tbody></table></section>
      <section class="panel"><div class="panel-h"><h3>Kræver opmærksomhed</h3></div><table class="t"><tbody>
        <tr><td>Personer uden kategori</td><td class="r"><a class="btn sm" href="personer?uden_kategori=1" data-link="personer?uden_kategori=1">${fmtNum(o.uncategorized)}</a></td></tr>
        <tr><td>I papirkurven</td><td class="r"><a class="btn sm" href="personer?papirkurv=1" data-link="personer?papirkurv=1">${fmtNum(o.trash)}</a></td></tr>
        <tr><td>Begivenheder uden deltagere</td><td class="r"><span class="btn sm" aria-disabled="true">${fmtNum(r.events_without_participants)}</span></td></tr>
        <tr><td>Begivenheder uden dato</td><td class="r"><a class="btn sm" href="begivenheder?aar=0" data-link="begivenheder?aar=0">${fmtNum(r.events_without_date)}</a></td></tr>
        <tr><td>Kategorier</td><td class="r"><a class="btn sm" href="kategorier" data-link="kategorier">${fmtNum(o.categories)}</a></td></tr>
      </tbody></table><div class="panel-b muted" style="font-size:12px">Manglende valgfrie oplysninger regnes ikke som fejl.</div></section>
      <section class="panel"><div class="panel-h"><h3>Senest oprettet</h3></div><table class="t"><tbody>${recent(o.recent_created)}</tbody></table></section>
    </div>
    <section class="panel" style="margin-top:16px"><div class="panel-h"><h3>Seneste begivenheder</h3><a class="muted" href="begivenheder" data-link="begivenheder">Alle</a></div><table class="t"><tbody>
      ${r.recent_events.length ? r.recent_events.map((e) => `<tr><td class="num muted" style="width:110px">${esc(fmtSortDate(e.sort_date))}</td><td><a href="begivenheder/${esc(e.uid)}" data-link="begivenheder/${esc(e.uid)}"><b>${esc(e.name)}</b></a></td><td class="r">${visBadge(e.visibility)}</td></tr>`).join('') : '<tr><td class="muted">Ingen begivenheder endnu.</td></tr>'}
    </tbody></table></section>
    <section class="panel" style="margin-top:16px"><div class="panel-h"><h3>Aktivitet</h3></div><table class="t"><tbody>
      ${o.activity.length ? o.activity.map((a) => `<tr><td>${esc(a.summary)}</td><td class="muted">${esc(a.user_name ?? '')}</td><td class="r num muted">${esc(fmtDateTime(a.created_at))}</td></tr>`).join('') : '<tr><td class="muted">Ingen aktivitet endnu.</td></tr>'}
    </tbody></table></section>
  </div></main>`;
}
