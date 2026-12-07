/**
 * The comparison's words only (no figures imported), so the plugins' widget (lib/report-funnel-widget.ts) carries no
 * copy of the benchmark list: the numbers arrive with each answer. lib/report-funnel-compare.ts re-exports these.
 */
import { fmtPct } from './report-funnel';

export type Verdict = 'better' | 'same' | 'worse';
export const VERDICT_WORDS: Record<Verdict, string> = { better: 'better than typical', same: 'about typical', worse: 'below typical' };

/** "You 3.1% · Typical for skincare stores 4.0%" */
export function compareLine(c: { youPct: number; typicalPct: number; who: string }): string {
  return `You ${fmtPct(c.youPct / 100)} · Typical for ${c.who} ${fmtPct(c.typicalPct / 100)}`;
}
export const verdictWords = (c: { verdict: Verdict }) => VERDICT_WORDS[c.verdict];
