/**
 * The shape of the data the funnel draws: GET /api/v1/plugin/funnel on the AuditYourStore service, which builds it
 * from the store's own numbers. Only the shape is needed here; the build removes types, so funnel.js does not change.
 */
import type { FunnelModel } from './report-funnel';

export interface FunnelView {
  model: FunnelModel;
  // eslint-disable-next-line @typescript-eslint/no-explicit-any
  [field: string]: any;
}
export interface PluginHistory { clarity: string | null; hotjar: string | null; addOlder: string }
export interface PluginFunnel {
  funnel: FunnelView | null;
  // eslint-disable-next-line @typescript-eslint/no-explicit-any
  ask: any;
  links: { ga4: string; clarity: string; hotjar: string };
  empty: string | null;
  history?: PluginHistory;
}
