/**
 * The funnel widget for the plugins (WordPress all-in-one + A/B Testing, both Shopify apps). Framework-free; bundled
 * INTO each plugin (scripts/build-funnel-widget.mjs writes plugins/wordpress/core/assets/funnel.js and
 * apps/web/public/shopify-app/funnel.js: WordPress.org allows no remote code). The same drawing
 * (lib/report-funnel-svg.ts), numbers and words as the paid report; reduced motion = the static diagram; a table
 * for screen readers; one line per step on phones. Every text goes through esc(): data never becomes markup.
 *
 *   window.AudityFunnel.render(element, data)   data = GET /api/v1/plugin/funnel (lib/report-funnel-plugin.ts)
 */
import {
  biggestLeakLine, fmtCount, fmtPct, leakSentence, moneyFootnote, moneyLine, SOURCE_LABEL, sourcesLine, unitWord, type FunnelModel,
} from './report-funnel';
import { compareLine, verdictWords } from './report-funnel-compare-words';
import { funnelSvg, startFunnelAnimation, V } from './report-funnel-svg';
import type { PluginFunnel } from './report-funnel-plugin';

export function esc(v: unknown): string {
  return String(v ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
}
const safeUrl = (u: string) => (/^https:\/\//.test(u) ? esc(u) : '#');

export const WIDGET_CSS = `
.aysf{font:14px/1.45 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Inter,sans-serif;color:#1a1a2e;background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:16px}
.aysf *{box-sizing:border-box}
.aysf-top{display:flex;flex-wrap:wrap;gap:8px;align-items:center}
.aysf-pill{display:inline-flex;align-items:center;gap:6px;border-radius:999px;padding:4px 12px;font-weight:600;font-size:13px}
.aysf-red{background:#fef2f2;color:#b91c1c;box-shadow:inset 0 0 0 1px #fecaca}
.aysf-orange{background:#fff7ed;color:#c2410c;box-shadow:inset 0 0 0 1px #fed7aa;font-size:12px}
.aysf-asof{margin-left:auto;font-size:12px;color:#64748b}
.aysf-grid{display:grid}
.aysf-step{text-align:center;padding:0 6px}
.aysf-label{font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:.04em;color:#64748b}
.aysf-num{font-size:24px;font-weight:700;font-variant-numeric:tabular-nums}
.aysf-small{font-size:11px;color:#64748b}
.aysf-src{display:inline-block;margin-top:4px;padding:1px 6px;border-radius:4px;background:#f8fafc;box-shadow:inset 0 0 0 1px #e2e8f0;font-size:10px;color:#64748b}
.aysf-cmp{margin-top:6px;font-size:11px;color:#64748b}
.aysf-cmp b{font-weight:600}
.aysf-worse{color:#c2410c}
.aysf-leak{text-align:center;padding:0 4px}
.aysf-drop{font-weight:700;color:#dc2626;font-size:14px}
.aysf-good{color:#0E7B42}
.aysf-v{display:none}
.aysf-row{display:flex;flex-direction:column;justify-content:center;overflow:hidden}
.aysf-sr{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}
.aysf-foot{margin-top:16px;padding-top:10px;border-top:1px solid #f1f5f9;font-size:11px;color:#64748b}
.aysf-foot summary{cursor:pointer;font-weight:600;color:#0E7B42}
.aysf-ask{margin-top:14px;border:1px solid #e2e8f0;border-radius:10px;padding:12px;background:#f8fafc;position:relative}
.aysf-ask p{margin:0 0 8px}
.aysf-btn{display:inline-block;border-radius:8px;padding:7px 12px;font-weight:600;font-size:13px;text-decoration:none;margin:0 8px 8px 0}
.aysf-primary{background:#0E7B42;color:#fff}
.aysf-secondary{background:#fff;color:#0E7B42;box-shadow:inset 0 0 0 1px #0E7B42}
.aysf-x{position:absolute;top:6px;right:8px;border:0;background:none;font-size:18px;line-height:1;color:#64748b;cursor:pointer}
@media (max-width:640px){.aysf-h{display:none}.aysf-v{display:flex}}
`;

function stepsHtml(d: NonNullable<PluginFunnel['funnel']>): string {
  const m = d.model, n = m.steps.length;
  const unitNote = m.unit === 'visits' ? 'page visits' : m.unit === 'users' ? 'people' : 'visits (sessions)';
  const top = m.steps.map((s, i) => {
    const c = d.compare[i];
    return `<div class="aysf-step"><div class="aysf-label">${esc(s.label)}</div><div class="aysf-num${s.key === 'bought' ? ' aysf-good' : ''}">${esc(fmtCount(s.count))}</div>`
      + `<div class="aysf-small">${esc(i === 0 ? unitNote : `${fmtPct(s.ofFirst)} of ${m.steps[0].label.toLowerCase()}`)}</div><div class="aysf-src">${esc(SOURCE_LABEL[s.source])}</div>`
      + (c ? `<div class="aysf-cmp${i === d.gap ? ' aysf-worse' : ''}">${esc(c.what)}: ${esc(compareLine(c))}<br><b>${esc(verdictWords(c))}</b></div>` : '')
      + (s.behavior ? `<div class="aysf-cmp${s.behavior.level === 'warn' ? ' aysf-worse' : ''}">${esc(SOURCE_LABEL[s.behavior.source])}: ${esc(s.behavior.text)}</div>` : '')
      + '</div>';
  }).join('');
  const leak = (i: number) => {
    const l = m.leaks[i];
    return `<div class="aysf-drop">${esc(fmtPct(l.dropRate))} leave</div><div class="aysf-small">${esc(fmtCount(l.lost))} ${esc(unitWord(m))}</div>`
      + (moneyLine(m, l) ? `<div class="aysf-small"><b style="color:#1a1a2e">${esc(moneyLine(m, l))}</b>*</div>` : '');
  };
  const leaks = m.leaks.map((_, i) => `<div class="aysf-leak" style="grid-column:${2 * i + 2} / span 2">${leak(i)}</div>`).join('');
  const rows = m.steps.map((s, i) => {
    const c = d.compare[i];
    const stage = `<div class="aysf-row" style="height:${V.stage}px"><div class="aysf-small"><b>${esc(s.label)}</b> · ${esc(SOURCE_LABEL[s.source])}</div>`
      + `<div class="aysf-num${s.key === 'bought' ? ' aysf-good' : ''}" style="font-size:20px">${esc(fmtCount(s.count))} <span class="aysf-small">${esc(i === 0 ? unitNote : fmtPct(s.ofFirst))}</span></div>`
      + (c ? `<div class="aysf-cmp${i === d.gap ? ' aysf-worse' : ''}" style="margin-top:0">${esc(compareLine(c))}</div>` : s.behavior ? `<div class="aysf-cmp aysf-worse" style="margin-top:0">${esc(s.behavior.text)}</div>` : '')
      + '</div>';
    return stage + (i < n - 1 ? `<div class="aysf-row" style="height:${V.leak}px">${leak(i)}</div>` : '');
  }).join('');
  return `<div class="aysf-h" aria-hidden="true" style="margin-top:18px"><div class="aysf-grid" style="grid-template-columns:repeat(${n},minmax(0,1fr))">${top}</div>`
    + `<div data-aysf-svg="h" style="margin-top:8px">${funnelSvg(m, 'h')}</div>`
    + `<div class="aysf-grid" style="grid-template-columns:repeat(${2 * n},minmax(0,1fr));margin-top:4px">${leaks}</div></div>`
    + `<div class="aysf-v" aria-hidden="true" style="margin-top:14px"><div data-aysf-svg="v" style="width:${V.W}px;flex-shrink:0">${funnelSvg(m, 'v')}</div><div style="flex:1;min-width:0;padding-left:8px">${rows}</div></div>`;
}

function tableHtml(d: NonNullable<PluginFunnel['funnel']>): string {
  const m = d.model;
  return `<div class="aysf-sr"><table><caption>${esc(`Your conversion funnel, ${d.asOf}. ${biggestLeakLine(m)}.`)}</caption>`
    + '<tr><th scope="col">Step</th><th scope="col">Count</th><th scope="col">Share</th><th scope="col">Source</th><th scope="col">Compared with typical</th><th scope="col">Leak after this step</th></tr>'
    + m.steps.map((s, i) => `<tr><th scope="row">${esc(s.label)}</th><td>${esc(fmtCount(s.count))}</td><td>${esc(fmtPct(s.ofFirst))}</td><td>${esc(`${SOURCE_LABEL[s.source]}, ${s.range.label}`)}</td>`
      + `<td>${esc(d.compare[i] ? `${d.compare[i]!.what}: ${compareLine(d.compare[i]!)}, ${verdictWords(d.compare[i]!)}` : 'No published figure')}</td>`
      + `<td>${esc(m.leaks[i] ? leakSentence(m, m.leaks[i]) + (i === m.biggest ? ' Biggest leak.' : '') : 'End of the funnel')}</td></tr>`).join('')
    + '</table></div>';
}

function footHtml(d: NonNullable<PluginFunnel['funnel']>): string {
  const m: FunnelModel = d.model;
  let h = `<div class="aysf-foot"><div>${esc(`Your real numbers: ${sourcesLine(m)}.`)}</div>`;
  if (m.money && m.leaks.some((l) => l.lostValue !== null)) h += `<div>${esc(`* ${moneyFootnote(m)} Not a promise.`)}</div>`;
  if (d.benchmarks.length) {
    h += '<details><summary>How we compare</summary><ul style="margin:4px 0;padding-left:16px">'
      + d.benchmarks.map((b) => `<li>${esc(`${b.metric === 'add_to_cart_rate' ? 'Add to cart' : b.metric === 'checkout_completion' ? 'Finish checkout' : 'Buy'} ${fmtPct(b.valuePct / 100)}: ${b.source}, ${b.date}, ${b.sample}.`)} <a href="${safeUrl(b.url)}" target="_blank" rel="noopener noreferrer">Source</a></li>`).join('')
      + '</ul>Typical = the middle store (median), per visit. A step with no published figure has no comparison.</details>';
  }
  return h + '</div>';
}

export function askHtml(data: PluginFunnel, dismissed: boolean): string {
  const a = data.ask;
  if (dismissed || (!a.ga4 && !a.behavior && !a.missingEvents.length)) return '';
  let h = '<div class="aysf-ask" data-aysf-ask="1"><button type="button" class="aysf-x" data-aysf-dismiss="1" aria-label="Hide this">&times;</button>';
  if (a.ga4) h += `<p><b>${esc(a.ga4.reason)}</b></p><a class="aysf-btn aysf-primary" data-aysf-ask-ga4="1" href="${safeUrl(data.links.ga4)}" target="_blank" rel="noopener noreferrer">${esc(a.ga4.button)}</a>`;
  if (a.missingEvents.length) h += `<p>${esc(`Some steps are missing: your Google Analytics does not record ${a.missingEvents.join(', ')}. Turn on its ecommerce events to see them.`)}</p>`;
  if (a.behavior) h += `<p style="margin-top:6px">${esc(a.behavior.text)}</p><a class="aysf-btn aysf-secondary" data-aysf-ask-clarity="1" href="${safeUrl(data.links.clarity)}" target="_blank" rel="noopener noreferrer">${esc(a.behavior.clarityButton)}</a><a class="aysf-btn aysf-secondary" href="${safeUrl(data.links.hotjar)}" target="_blank" rel="noopener noreferrer">${esc(a.behavior.hotjarButton)}</a>`;
  return h + '</div>';
}

/** The Clarity / Hotjar history line + "Add older Clarity data" (6 Dec 2026 b). */
export function historyHtml(data: PluginFunnel): string {
  const h = data.history;
  if (!h || (!h.clarity && !h.hotjar && !data.funnel)) return '';
  const lines = [h.clarity, h.hotjar].filter(Boolean).map((x) => esc(x)).join(' · ');
  return `<div class="aysf-foot" data-aysf-history="1">${lines ? `<div>${lines}</div>` : ''}<a href="${safeUrl(h.addOlder)}" target="_blank" rel="noopener noreferrer">Add older Clarity data</a></div>`;
}

/** The whole widget as HTML (static: the final state). */
export function widgetHtml(data: PluginFunnel, o: { dismissed?: boolean } = {}): string {
  const d = data.funnel;
  let h = `<style>${WIDGET_CSS}</style><div class="aysf" data-aysf="1">`;
  if (d) {
    const big = d.model.leaks[d.model.biggest];
    const gap = d.gap >= 0 ? d.compare[d.gap] : null;
    h += '<div class="aysf-top">'
      + (big ? `<span class="aysf-pill aysf-red">${esc(biggestLeakLine(d.model))}</span>` : '')
      + (gap ? `<span class="aysf-pill aysf-orange">${esc(`Furthest below typical: ${gap.what.toLowerCase()} (${fmtPct(gap.youPct / 100)} vs ${fmtPct(gap.typicalPct / 100)})`)}</span>` : '')
      + `<span class="aysf-asof">${esc(d.asOf)}</span></div>`
      + stepsHtml(d) + tableHtml(d) + footHtml(d);
  } else {
    h += `<p style="margin:0"><b>${esc(data.empty || '')}</b></p>`;
  }
  return h + historyHtml(data) + askHtml(data, !!o.dismissed) + '</div>';
}

/** Render into an element and start the motion (only on screen; never under reduced motion). */
export function render(el: HTMLElement, data: PluginFunnel, opts: { storageKey?: string } = {}): () => void {
  const key = opts.storageKey || 'aysf_ask_dismissed';
  let dismissed = false;
  try { dismissed = localStorage.getItem(key) === '1'; } catch { dismissed = false; }
  el.innerHTML = widgetHtml(data, { dismissed });
  const stops: Array<() => void> = [];
  if (data.funnel) {
    for (const o of ['h', 'v'] as const) {
      const svg = el.querySelector(`[data-aysf-svg="${o}"] svg`) as SVGSVGElement | null;
      if (svg) stops.push(startFunnelAnimation(svg, data.funnel.model, o));
    }
  }
  const x = el.querySelector('[data-aysf-dismiss]');
  if (x) x.addEventListener('click', () => { try { localStorage.setItem(key, '1'); } catch { /* fine */ } el.querySelector('[data-aysf-ask]')?.remove(); });
  return () => stops.forEach((s) => s());
}
