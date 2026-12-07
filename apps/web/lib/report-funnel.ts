/**
 * The conversion funnel model: from a store's raw step counts (visitors, product views, carts, checkouts, orders, each
 * with its source and dates) to the steps, drop-offs, the biggest leak and the words shown with them. Pure and
 * framework-free. A step a source did not really track is dropped, never drawn as zero; periods are never mixed.
 */

export const FUNNEL_PERIOD_DAYS = 30;
export const MIN_FUNNEL_VISITORS = 100;
/** Clarity's Data Export shares at most the last 3 days (a pull without history covers these). */
export const CLARITY_DAYS = 3;
/** The Clarity / Hotjar history the funnel reads at most (6 Dec 2026 b). */
export const HISTORY_DAYS = 30;
/** A page type's behaviour is shown only from this many sessions on it. */
export const MIN_BEHAVIOR_SESSIONS = 30;
/** The money line is what 10% fewer people leaving a step would bring (honest, labelled "estimate"): never
 *  "everyone who left would have bought", which reads larger than the store's whole revenue. */
export const RECOVER_SHARE = 0.1;
/** The paid report's A/B test: A = today's report, B = the funnel when the data exists. */
export const REPORT_FUNNEL_TEST = 'paid_report_funnel';

export type FunnelStepKey = 'visitors' | 'product' | 'cart' | 'checkout' | 'bought';
export const STEP_ORDER: readonly FunnelStepKey[] = ['visitors', 'product', 'cart', 'checkout', 'bought'];
export const STEP_LABEL: Record<FunnelStepKey, string> = {
  visitors: 'Visitors',
  product: 'Viewed a product',
  cart: 'Added to cart',
  checkout: 'Started checkout',
  bought: 'Bought',
};
/** Page-visit wording for the page-based sources (Clarity, Hotjar count visits to a page, not events). */
export const PAGE_STEP_LABEL: Record<FunnelStepKey, string> = {
  visitors: 'Visitors',
  product: 'Product pages',
  cart: 'Cart page',
  checkout: 'Checkout',
  bought: 'Bought',
};
/** The short stage name used in sentences ("Biggest leak: checkout, 61% leave"). */
export const STEP_SHORT: Record<FunnelStepKey, string> = {
  visitors: 'first page', product: 'product page', cart: 'cart', checkout: 'checkout', bought: 'order',
};

export type PageType = 'home' | 'product' | 'cart' | 'checkout';
export interface PageSig { sessions: number; rage: number; dead: number; quickbackPct: number | null; scrollDepth: number | null }

/** One behaviour source as stored. from / days / since are absent in snapshots written before 6 Dec 2026 b. */
export interface BehaviourRaw { capturedDate: string; types: Partial<Record<PageType, PageSig>>; from?: string; days?: number; since?: string | null }

/** The raw numbers, as stored (both collectors write exactly this). */
export interface FunnelRaw {
  v: 1;
  periodDays: number;
  collectedAt: string;
  /** The last full day of the period (UTC, YYYY-MM-DD): GA4, orders and A/B tests end here. */
  endDate: string;
  ga4: null | {
    unit: 'sessions' | 'users';
    steps: { session_start: number; view_item: number; add_to_cart: number; begin_checkout: number; purchase: number };
    transactions: number;
    revenue: number;          // property currency, whole units
    currency: string | null;  // the property's currency, null when unknown
  };
  /** Plugin orders per day (UTC) for the period, main currency only. */
  orders: null | { currency: string; platforms: string[]; days: Array<{ d: string; n: number; c: number }> };
  /** The biggest whole-site hosted A/B test of the period. */
  hab: null | { visitors: number; orders: number; revenueCents: number; currency: string | null; testName: string };
  /** Clarity by page type: the history (from..capturedDate, `days` of them with data; `since` = the daily pull's first
   *  day) or, without history, the latest stored pull (3 days ending capturedDate). */
  clarity: null | BehaviourRaw;
  /** Hotjar by page type: dated uploads (from..capturedDate) or the latest undated import (its upload date is shown). */
  hotjar: null | BehaviourRaw;
  /** Why a source gave nothing (admin preview / guard; never shown to a customer). */
  notes?: string[];
}

export const SOURCE_LABEL = {
  plugin: 'Your store orders',
  ga4: 'Google Analytics',
  hab: 'Your A/B tests',
  clarity: 'Clarity',
  hotjar: 'Hotjar',
} as const;
export type FunnelSource = keyof typeof SOURCE_LABEL;
/** Source priority for the visitor steps (plugin orders only ever give Bought). */
export const STEP_SOURCE_PRIORITY: readonly FunnelSource[] = ['ga4', 'hab', 'clarity', 'hotjar'];

export interface FunnelRange { from: string; to: string; label: string }

export interface FunnelStep {
  key: FunnelStepKey;
  label: string;
  count: number;
  /** count ÷ the first step, 0..1 */
  ofFirst: number;
  source: FunnelSource;
  range: FunnelRange;
  /** One behaviour line for this page type (Clarity / Hotjar), when there is enough of it. */
  behavior: null | { text: string; source: 'clarity' | 'hotjar'; level: 'warn' | 'info' };
}

export interface FunnelLeak {
  from: FunnelStepKey;
  to: FunnelStepKey;
  lost: number;
  /** 1 − to ÷ from, 0..1 */
  dropRate: number;
  /** The money at stake here (estimate, whole currency units a month): the extra sales if RECOVER_SHARE (10%) fewer
   *  people left at this step and bought like the people who went on (lost × 10% × orders ÷ next step × order value).
   *  null without an order value or a Bought step, and on the first leak from Visitors (most arrivals are browsing). */
  lostValue: number | null;
  /** Which report findings fix this leak (report categories, by page type). */
  findingCategories: readonly string[];
}

export interface FunnelMoney { aov: number; currency: string; basis: string; source: FunnelSource }

export interface FunnelModel {
  /** sessions (GA4), people (GA4 by users, A/B visitors) or page visits (Clarity / Hotjar) */
  unit: 'sessions' | 'users' | 'visits';
  /** The source of the visitor steps. */
  primary: FunnelSource;
  steps: FunnelStep[];
  leaks: FunnelLeak[];
  /** Index into leaks: the biggest leak (−1 none). */
  biggest: number;
  money: FunnelMoney | null;
  /** Each source used, with its dates, for the footnote. */
  sources: Array<{ source: FunnelSource; range: FunnelRange }>;
  hasBought: boolean;
  /** "collecting since 3 Dec: 12 of 30 days" while the Clarity history is filling up (null otherwise). */
  collecting: string | null;
}

/** Which findings fix the leak AFTER a step (report categories by page type, best first). */
export const LEAK_FINDINGS: Record<FunnelStepKey, readonly string[]> = {
  visitors: ['homepage', 'category_page', 'navigation', 'speed'],   // arrivals who never open a product
  product: ['product_page'],                                          // product views that never add to cart
  cart: ['cart'],                                                     // carts that never reach checkout
  checkout: ['checkout', 'trust'],                                    // checkouts that never finish
  bought: [],
};
const STEP_PAGE: Partial<Record<FunnelStepKey, PageType>> = { visitors: 'home', product: 'product', cart: 'cart', checkout: 'checkout' };

const whole = (v: unknown): number => {
  const n = Number(v);
  return Number.isFinite(n) && n > 0 ? Math.floor(n) : 0;
};
const isDay = (s: unknown): s is string => typeof s === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(s);

/** YYYY-MM-DD minus n days (UTC). */
export function dayMinus(day: string, n: number): string {
  const t = Date.parse(`${day}T00:00:00Z`) - n * 86400000;
  return new Date(t).toISOString().slice(0, 10);
}
const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
export function fmtDay(day: string): string {
  const [y, m, d] = day.split('-').map(Number);
  return `${d} ${MONTHS[m - 1]} ${y}`;
}
function rangeOf(from: string, to: string): FunnelRange {
  const [fy, fm, fd] = from.split('-').map(Number);
  const [ty, tm] = to.split('-').map(Number);
  const head = fy === ty ? (fm === tm ? `${fd}` : `${fd} ${MONTHS[fm - 1]}`) : fmtDay(from);
  return { from, to, label: `${head}–${fmtDay(to)}` };
}
/** Days from..to inclusive. */
const spanDays = (from: string, to: string) => Math.round((Date.parse(`${to}T00:00:00Z`) - Date.parse(`${from}T00:00:00Z`)) / 86400000) + 1;
/** A history range: its dates, and how many of its days have data when some are missing (never hidden). */
function historyRange(b: BehaviourRaw): FunnelRange {
  const r = rangeOf(b.from!, b.capturedDate);
  const span = spanDays(b.from!, b.capturedDate);
  return b.days && b.days < span ? { ...r, label: `${r.label} (${b.days} of ${span} days with data)` } : r;
}
const hasHistory = (b: BehaviourRaw | null | undefined): boolean => !!b && isDay(b.from) && isDay(b.capturedDate) && b.from <= b.capturedDate;
/** How many days a behaviour source covers (history: its days with data; a plain pull: Clarity's 3). */
export function behaviourDays(b: BehaviourRaw): number {
  return hasHistory(b) ? Math.max(1, Math.floor(Number(b.days) || spanDays(b.from!, b.capturedDate))) : CLARITY_DAYS;
}
/** Does a history range have missing days? */
const hasGaps = (b: BehaviourRaw | null | undefined) => !!b && hasHistory(b) && !!b.days && b.days < spanDays(b.from!, b.capturedDate);

/** The date range each source covers. */
export function sourceRange(raw: FunnelRaw, s: FunnelSource): FunnelRange {
  if (s === 'clarity' && raw.clarity) return hasHistory(raw.clarity) ? historyRange(raw.clarity) : rangeOf(dayMinus(raw.clarity.capturedDate, CLARITY_DAYS - 1), raw.clarity.capturedDate);
  if (s === 'hotjar' && raw.hotjar) return hasHistory(raw.hotjar) ? historyRange(raw.hotjar) : { from: raw.hotjar.capturedDate, to: raw.hotjar.capturedDate, label: `export uploaded ${fmtDay(raw.hotjar.capturedDate)}` };
  return rangeOf(dayMinus(raw.endDate, raw.periodDays - 1), raw.endDate);
}

/** "collecting since 3 Dec: 12 of 30 days" while the daily Clarity history has fewer than HISTORY_DAYS days. */
export function collectingLine(raw: FunnelRaw): string | null {
  const c = raw.clarity;
  if (!c || !isDay(c.since ?? undefined)) return null;
  const days = behaviourDays(c);
  if (days >= HISTORY_DAYS) return null;
  const [, m, d] = c.since!.split('-').map(Number);
  return `collecting since ${d} ${MONTHS[m - 1]}: ${Math.min(days, HISTORY_DAYS)} of ${HISTORY_DAYS} days`;
}

/**
 * Keep only the steps a source really tracks: a step with no count is dropped (not tracked, or truly none: we cannot
 * tell, so we do not draw it); an earlier middle step smaller than a later one is dropped (that event is not sent on
 * every page); a step bigger than the first is dropped (not the same unit). The first given step is the base.
 */
export function trackedSteps(counts: Partial<Record<FunnelStepKey, number>>): Array<{ key: FunnelStepKey; count: number }> {
  const keys = STEP_ORDER.filter((k) => whole(counts[k]) > 0);
  if (!keys.length) return [];
  const kept: Array<{ key: FunnelStepKey; count: number }> = [{ key: keys[0], count: whole(counts[keys[0]]) }];
  for (const key of keys.slice(1)) {
    const count = whole(counts[key]);
    while (kept.length > 1 && kept[kept.length - 1].count < count) kept.pop();
    if (count > kept[0].count) continue;
    kept.push({ key, count });
  }
  return kept;
}

/** Plugin orders (count + cents) between two days inclusive. */
export function ordersBetween(raw: FunnelRaw, from: string, to: string): { n: number; c: number } {
  let n = 0, c = 0;
  for (const d of raw.orders?.days ?? []) {
    if (isDay(d.d) && d.d >= from && d.d <= to) { n += whole(d.n); c += whole(d.c); }
  }
  return { n, c };
}
/** Do the plugin's order days cover this whole range? (orders are counted since the plugin was connected) */
function ordersCover(raw: FunnelRaw, from: string, to: string): boolean {
  if (!raw.orders) return false;
  const periodStart = dayMinus(raw.endDate, raw.periodDays - 1);
  return from >= periodStart && to <= raw.endDate;
}

function pageCounts(types: Partial<Record<PageType, PageSig>>): Partial<Record<FunnelStepKey, number>> {
  return { product: whole(types.product?.sessions), cart: whole(types.cart?.sessions), checkout: whole(types.checkout?.sessions) };
}

/** The strongest behaviour on one page type, in plain words (or null under MIN_BEHAVIOR_SESSIONS). */
export function behaviorLine(sig: PageSig | undefined): null | { text: string; level: 'warn' | 'info' } {
  if (!sig || whole(sig.sessions) < MIN_BEHAVIOR_SESSIONS) return null;
  const s = whole(sig.sessions);
  const rage = whole(sig.rage) / s, dead = whole(sig.dead) / s;
  const qb = sig.quickbackPct === null ? null : Number(sig.quickbackPct);
  const sc = sig.scrollDepth === null ? null : Number(sig.scrollDepth);
  const pct = (x: number) => fmtPct(Math.min(1, x));
  if (rage >= 0.03) return { text: `${pct(rage)} rage-click here`, level: 'warn' };
  if (qb !== null && Number.isFinite(qb) && qb >= 20) return { text: `${Math.round(Math.min(100, qb))}% go straight back`, level: 'warn' };
  if (dead >= 0.1) return { text: `${pct(dead)} click things that do nothing`, level: 'warn' };
  if (sc !== null && Number.isFinite(sc) && sc > 0 && sc < 40) return { text: `people see ${Math.round(sc)}% of the page`, level: 'warn' };
  return null; // calm numbers are not shown (one line per step, only when it says something)
}

function moneyOf(raw: FunnelRaw): FunnelMoney | null {
  const o = raw.orders;
  if (o?.currency) {
    const all = ordersBetween(raw, dayMinus(raw.endDate, raw.periodDays - 1), raw.endDate);
    if (all.n > 0 && all.c > 0) {
      const names = o.platforms.map((p) => (p === 'woocommerce' ? 'WooCommerce' : p === 'shopify' ? 'Shopify' : p.charAt(0).toUpperCase() + p.slice(1)));
      return { aov: all.c / 100 / all.n, currency: o.currency, source: 'plugin', basis: `the average of your ${fmtCount(all.n)} ${names.length ? names.join(' / ') + ' ' : ''}orders` };
    }
  }
  const g = raw.ga4;
  if (g && g.transactions > 0 && g.revenue > 0 && g.currency) {
    return { aov: g.revenue / g.transactions, currency: g.currency, source: 'ga4', basis: `the average of your ${fmtCount(g.transactions)} orders in Google Analytics` };
  }
  const h = raw.hab;
  if (h && h.orders > 0 && h.revenueCents > 0 && h.currency) {
    return { aov: h.revenueCents / 100 / h.orders, currency: h.currency, source: 'hab', basis: `the average of the ${fmtCount(h.orders)} orders in your A/B test` };
  }
  return null;
}

type Candidate = { source: FunnelSource; unit: FunnelModel['unit']; steps: Array<{ key: FunnelStepKey; count: number; source: FunnelSource }> };

/** The visitor steps from one source (before the orders override), or null when it has none worth drawing. */
function candidate(raw: FunnelRaw, src: FunnelSource): Candidate | null {
  if (src === 'ga4' && raw.ga4) {
    const g = raw.ga4.steps;
    const steps = trackedSteps({ visitors: g.session_start, product: g.view_item, cart: g.add_to_cart, checkout: g.begin_checkout, bought: g.purchase });
    return { source: 'ga4', unit: raw.ga4.unit === 'users' ? 'users' : 'sessions', steps: steps.map((s) => ({ ...s, source: 'ga4' as const })) };
  }
  if (src === 'hab' && raw.hab) {
    const steps = trackedSteps({ visitors: raw.hab.visitors, bought: raw.hab.orders });
    return { source: 'hab', unit: 'users', steps: steps.map((s) => ({ ...s, source: 'hab' as const })) };
  }
  if ((src === 'clarity' || src === 'hotjar') && raw[src]) {
    const steps = trackedSteps(pageCounts(raw[src]!.types));
    return { source: src, unit: 'visits', steps: steps.map((s) => ({ ...s, source: src })) };
  }
  return null;
}

/** Bought from the plugin's real orders when they cover the same days as the visitor steps (priority 1). */
function withOrders(raw: FunnelRaw, c: Candidate): Candidate {
  if (c.source === 'hab' || c.source === 'hotjar') return c; // A/B visitors are a sample; a Hotjar export has no dates
  if (c.source === 'clarity' && hasGaps(raw.clarity)) return c; // missing days: orders of the whole range would not match
  const r = sourceRange(raw, c.source);
  if (!ordersCover(raw, r.from, r.to)) return c;
  const n = ordersBetween(raw, r.from, r.to).n;
  const body = c.steps.filter((s) => s.key !== 'bought');
  const last = body[body.length - 1];
  if (!last || n <= 0 || n > last.count) return c; // more orders than the step before: not comparable, keep the source's own
  return { ...c, steps: [...body, { key: 'bought', count: n, source: 'plugin' }] };
}

/** The model to draw, or null (no data / below the minimum). Pure. */
export function buildFunnel(raw: FunnelRaw | null | undefined): FunnelModel | null {
  if (!raw || raw.v !== 1 || !isDay(raw.endDate) || !(raw.periodDays > 0)) return null;
  let chosen: Candidate | null = null;
  for (const src of STEP_SOURCE_PRIORITY) {
    const c0 = candidate(raw, src);
    if (!c0) continue;
    const c = withOrders(raw, c0);
    if (c.steps.length >= 2 && c.steps[0].count >= MIN_FUNNEL_VISITORS) { chosen = c; break; }
  }
  if (!chosen) return null;

  const first = chosen.steps[0].count;
  const money = moneyOf(raw);
  const lastStep = chosen.steps[chosen.steps.length - 1];
  const boughtCount = lastStep.key === 'bought' ? lastStep.count : null;
  const leaks: FunnelLeak[] = [];
  for (let i = 0; i < chosen.steps.length - 1; i++) {
    const a = chosen.steps[i], b = chosen.steps[i + 1];
    const lost = a.count - b.count;
    // 10% fewer leaving here, buying like the people who went on (orders × order value): a sober, honest figure.
    const downstream = boughtCount !== null && b.count > 0 ? boughtCount / b.count : null;
    const days = sourceRange(raw, chosen.source);
    const periodDays = chosen.source === 'clarity' && raw.clarity ? behaviourDays(raw.clarity) : raw.periodDays;
    const lostValue = money && downstream !== null && a.key !== 'visitors' && chosen.source !== 'hotjar'
      ? Math.round(lost * RECOVER_SHARE * downstream * money.aov * (30 / periodDays))
      : null;
    void days;
    leaks.push({ from: a.key, to: b.key, lost, dropRate: a.count > 0 ? lost / a.count : 0, lostValue, findingCategories: LEAK_FINDINGS[a.key] });
  }
  const pageBased = chosen.source === 'clarity' || chosen.source === 'hotjar';
  // Behaviour on each page type: Clarity first, else Hotjar.
  const behaviorOf = (k: FunnelStepKey): FunnelStep['behavior'] => {
    const pt = STEP_PAGE[k];
    if (!pt) return null;
    for (const s of ['clarity', 'hotjar'] as const) {
      const line = behaviorLine(raw[s]?.types?.[pt]);
      if (line) return { ...line, source: s };
    }
    return null;
  };
  const steps: FunnelStep[] = chosen.steps.map((s) => ({
    key: s.key,
    label: pageBased ? PAGE_STEP_LABEL[s.key] : STEP_LABEL[s.key],
    count: s.count,
    ofFirst: s.count / first,
    source: s.source,
    range: sourceRange(raw, s.source === 'plugin' ? chosen!.source : s.source),
    behavior: behaviorOf(s.key),
  }));
  const used: FunnelSource[] = [];
  for (const s of steps) if (!used.includes(s.source)) used.push(s.source);
  if (money && !used.includes(money.source)) used.push(money.source);
  for (const s of steps) if (s.behavior && !used.includes(s.behavior.source)) used.push(s.behavior.source);
  return {
    unit: chosen.unit,
    primary: chosen.source,
    steps,
    leaks,
    biggest: biggestLeak(leaks),
    money,
    sources: used.map((source) => ({ source, range: source === 'plugin' ? sourceRange(raw, money?.source === 'plugin' && !steps.some((x) => x.source === 'plugin') ? 'ga4' : chosen!.source) : sourceRange(raw, source) })),
    hasBought: boughtCount !== null,
    collecting: used.includes('clarity') ? collectingLine(raw) : null,
  };
}

/** The biggest leak: by the money walking out when every candidate has it, else by the share that leaves. The leak
 *  from Visitors is a candidate only when it is the only leak (most arrivals are browsing). */
export function biggestLeak(leaks: FunnelLeak[]): number {
  if (!leaks.length) return -1;
  const cands = leaks.map((l, i) => ({ l, i })).filter(({ l }) => leaks.length === 1 || l.from !== 'visitors');
  const byMoney = cands.every(({ l }) => l.lostValue !== null);
  let best = cands[0];
  for (const c of cands) {
    const v = byMoney ? c.l.lostValue! : c.l.dropRate;
    const bv = byMoney ? best.l.lostValue! : best.l.dropRate;
    if (v > bv) best = c;
  }
  return best.i;
}

// ---------------------------------------------------------------------------------------------------------------
// Words and numbers
// ---------------------------------------------------------------------------------------------------------------

export const fmtCount = (n: number) => Math.round(n).toLocaleString('en-US');
/** A share as a percent: one decimal under 10%, whole above. */
export function fmtPct(x: number): string {
  const p = x * 100;
  if (p > 0 && p < 10) return `${(Math.round(p * 10) / 10).toFixed(1).replace(/\.0$/, '')}%`;
  return `${Math.round(p)}%`;
}
export function fmtMoney(amount: number, currency: string): string {
  try {
    return new Intl.NumberFormat('en-US', { style: 'currency', currency, maximumFractionDigits: 0 }).format(Math.round(amount));
  } catch {
    return `${Math.round(amount).toLocaleString('en-US')} ${currency}`;
  }
}
export const unitWord = (m: Pick<FunnelModel, 'unit'>) => (m.unit === 'users' ? 'people' : m.unit === 'visits' ? 'visits' : 'visits');

/** The money line under a leak: "+$8,839/mo if 10% fewer leave". */
export function moneyLine(m: Pick<FunnelModel, 'money'>, l: Pick<FunnelLeak, 'lostValue'>): string | null {
  return l.lostValue !== null && m.money ? `+${fmtMoney(l.lostValue, m.money.currency)}/mo if 10% fewer leave` : null;
}
/** The footnote under the money lines. */
export function moneyFootnote(m: Pick<FunnelModel, 'money'>): string {
  return m.money ? `Estimate: ${'the extra sales a month if 10% fewer people left at that step and they bought like the people who went on'}, at ${m.money.basis} (${fmtMoney(m.money.aov, m.money.currency)}).` : '';
}

/** "Biggest leak: checkout, 61% leave". */
export function biggestLeakLine(m: FunnelModel): string {
  const l = m.leaks[m.biggest];
  if (!l) return '';
  // Visitors straight to Bought (an A/B test's visitors): the leak is the whole visit, not one page
  const where = l.from === 'visitors' && l.to === 'bought' ? 'between the visit and the order' : STEP_SHORT[l.from];
  return `Biggest leak: ${where}, ${fmtPct(l.dropRate)} leave`;
}

/** One plain sentence per leak, for the screen-reader table and the PDF. */
export function leakSentence(m: FunnelModel, l: FunnelLeak): string {
  const money = l.lostValue !== null && m.money ? ` 10% fewer leaving here: about ${fmtMoney(l.lostValue, m.money.currency)} more a month (estimate).` : '';
  const a = m.steps.find((s) => s.key === l.from)?.label ?? STEP_LABEL[l.from];
  const b = m.steps.find((s) => s.key === l.to)?.label ?? STEP_LABEL[l.to];
  return `${a} to ${b.toLowerCase()}: ${fmtPct(l.dropRate)} leave (${fmtCount(l.lost)} ${unitWord(m)}).${money}`;
}

/** The sources footnote: "Google Analytics, 3 Nov–2 Dec 2026 · Your store orders, …". */
export function sourcesLine(m: FunnelModel): string {
  return m.sources.map((s) => `${SOURCE_LABEL[s.source]}, ${s.range.label}${s.source === 'clarity' && m.collecting ? `, ${m.collecting}` : ''}`).join(' · ');
}

// ---------------------------------------------------------------------------------------------------------------
// "Fix this leak": the report's findings for the page type of each leak
// ---------------------------------------------------------------------------------------------------------------

export interface LeakFindingRef { id: string; title: string; severity: string }
const SEV: Record<string, number> = { critical: 0, high: 1, medium: 2, low: 3 };

/** The findings that fix each leak, worst first (at most `max`). A category listed first wins. */
export function findingsForLeaks(m: Pick<FunnelModel, 'leaks'>, findings: Array<{ id?: unknown; title?: unknown; category?: unknown; severity?: unknown }>, max = 3): LeakFindingRef[][] {
  return m.leaks.map((l) => {
    const cats = l.findingCategories;
    return findings
      .filter((f) => typeof f.id === 'string' && f.id && cats.includes(String(f.category)))
      .map((f) => ({ id: String(f.id), title: String(f.title ?? ''), severity: String(f.severity ?? 'medium'), rank: cats.indexOf(String(f.category)) }))
      .sort((a, b) => a.rank - b.rank || (SEV[a.severity] ?? 4) - (SEV[b.severity] ?? 4))
      .slice(0, max)
      .map(({ id, title, severity }) => ({ id, title, severity }));
  });
}

// ---------------------------------------------------------------------------------------------------------------
// The animation's dots: each dot stands for the same number of visitors; its fate (which leak, or the end) is decided
// up front so the piles end EXACTLY proportional to the drop-offs. Deterministic (seeded), pure.
// ---------------------------------------------------------------------------------------------------------------

export const DOT_COUNT = 200;

/** How many dots end in each leak's pile and at the end (largest remainder, sums to total). A leak with people lost
 *  always shows at least one dot, as does a non-empty end. */
export function dotAllocation(m: Pick<FunnelModel, 'steps' | 'leaks'>, total = DOT_COUNT): { piles: number[]; bucket: number } {
  const first = m.steps[0].count;
  const shares = [...m.leaks.map((l) => l.lost / first), m.steps[m.steps.length - 1].count / first];
  const raw = shares.map((s) => s * total);
  const out = raw.map((r) => Math.floor(r));
  let left = total - out.reduce((a, b) => a + b, 0);
  const order = raw.map((r, i) => ({ i, rem: r - Math.floor(r) })).sort((a, b) => b.rem - a.rem || a.i - b.i);
  for (let k = 0; left > 0 && k < order.length; k++, left--) out[order[k].i]++;
  for (let i = 0; i < out.length; i++) {
    if (out[i] === 0 && shares[i] > 0) {
      const big = out.indexOf(Math.max(...out));
      if (out[big] > 1) { out[big]--; out[i]++; }
    }
  }
  return { piles: out.slice(0, -1), bucket: out[out.length - 1] };
}

/** The dots' fates in a fixed shuffled order: a leak index, or −1 = reached the end. */
export function dotFates(m: Pick<FunnelModel, 'steps' | 'leaks'>, total = DOT_COUNT): number[] {
  const { piles, bucket } = dotAllocation(m, total);
  const fates: number[] = [];
  piles.forEach((n, i) => { for (let k = 0; k < n; k++) fates.push(i); });
  for (let k = 0; k < bucket; k++) fates.push(-1);
  let s = 0x2f6b9d;
  const rnd = () => { s = (Math.imul(s, 1103515245) + 12345) >>> 0; return s / 4294967296; };
  for (let i = fates.length - 1; i > 0; i--) { const j = Math.floor(rnd() * (i + 1)); [fates[i], fates[j]] = [fates[j], fates[i]]; }
  return fates;
}
