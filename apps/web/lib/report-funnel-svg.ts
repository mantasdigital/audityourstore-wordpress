/**
 * The leaking pipe drawing. funnelSvg(model, 'h' | 'v') gives the final state as an SVG string (what a reader without
 * motion sees, same numbers); startFunnelAnimation(svg) lets dots flow and drop through the leaks, only while on screen
 * and never under prefers-reduced-motion. Framework-free.
 */
import { dotAllocation, dotFates, DOT_COUNT, type FunnelModel } from './report-funnel';

export type Orientation = 'h' | 'v';

const C = {
  pipe: 'var(--color-border-light, #f1f5f9)',
  pipeEdge: 'var(--color-border, #e2e8f0)',
  dot: 'var(--color-primary, #1a1a2e)',
  leak: '#dc2626',
  leakSoft: '#fef2f2',
  leakEdge: '#fecaca',
  good: 'var(--color-accent, #0E7B42)',
  goodSoft: '#f0fdf4',
  goodEdge: '#bbf7d0',
  muted: 'var(--color-text-muted, #64748b)',
  end: '#f8fafc',
};

/** Horizontal: one column per step (the HTML stats above / below use the same columns). */
export const H = { W: 1000, H: 236, pipeY: 34, pipeH: 18, zoneTop: 74, zoneBottom: 226, r: 3.2, gap: 7.4 };
/** Vertical (phones): rows of fixed height so the HTML rows beside it line up: a stage row, then a leak row. */
export const V = { W: 112, stage: 92, leak: 104, pipeX: 22, pipeW: 16, r: 2.3, gap: 5.2 };

export interface Geometry {
  orient: Orientation;
  width: number;
  height: number;
  /** where each stage sits on the pipe */
  stages: Array<{ x: number; y: number }>;
  /** each leak hole and its pile slots (final positions) */
  leaks: Array<{ x: number; y: number; slots: Array<{ x: number; y: number }>; zone: { x: number; y: number; w: number; h: number } }>;
  bucket: { x: number; y: number; w: number; h: number; slots: Array<{ x: number; y: number }> };
  start: { x: number; y: number };
}

/** Heap slots: rows bottom-up, each row narrower (down to a floor), centred on cx; capped at maxW per row. When the
 *  heap would rise above minTop, the base widens and the rows shrink more slowly (a flatter heap), never taller. */
function heap(n: number, cx: number, bottom: number, maxW: number, r: number, gap: number, minTop: number): Array<{ x: number; y: number }> {
  const maxK = Math.max(1, Math.floor(maxW / gap));
  const rowH = gap * 0.88;
  const maxRows = Math.max(1, Math.floor((bottom - r - minTop) / rowH) + 1);
  const rowsFor = (base: number, floor: number) => { let left = n, w = base, rows = 0; while (left > 0) { left -= w; rows++; w = Math.max(floor, w - 1); } return rows; };
  let k = Math.min(maxK, Math.max(1, Math.ceil((Math.sqrt(8 * n + 1) - 1) / 2)));
  let floor = Math.ceil(k / 2);
  while (rowsFor(k, floor) > maxRows && k < maxK) { k++; floor = Math.ceil(k / 2); }
  while (rowsFor(k, floor) > maxRows && floor < k) floor++;
  const out: Array<{ x: number; y: number }> = [];
  let left = n, w = k, row = 0;
  while (left > 0) {
    const take = Math.min(w, left);
    const x0 = cx - ((take - 1) * gap) / 2;
    for (let i = 0; i < take; i++) out.push({ x: x0 + i * gap, y: bottom - r - row * rowH });
    left -= take; row++; w = Math.max(floor, w - 1);
  }
  return out;
}

/** Bucket slots: rows of `per` from the bottom. */
function stack(n: number, x: number, w: number, bottom: number, r: number, gap: number): Array<{ x: number; y: number }> {
  const per = Math.max(1, Math.floor((w - 6) / gap));
  const out: Array<{ x: number; y: number }> = [];
  for (let i = 0; i < n; i++) {
    const row = Math.floor(i / per), col = i % per;
    out.push({ x: x + 3 + r + col * gap + (w - 6 - per * gap) / 2, y: bottom - r - 2 - row * gap });
  }
  return out;
}

export function geometry(m: FunnelModel, orient: Orientation): Geometry {
  const n = m.steps.length;
  const { piles, bucket } = dotAllocation(m);
  if (orient === 'h') {
    const cw = H.W / n;
    const stages = m.steps.map((_, i) => ({ x: (i + 0.5) * cw, y: H.pipeY + H.pipeH / 2 }));
    const bw = Math.min(72, cw * 0.5);
    const bx = stages[n - 1].x - bw / 2;
    const leaks = piles.map((count, i) => {
      const x = (i + 1) * cw;
      const zone = { x: x - cw / 2 + 8, y: H.zoneTop, w: cw - 16, h: H.zoneBottom - H.zoneTop };
      return { x, y: H.pipeY + H.pipeH, slots: heap(count, x, H.zoneBottom - 6, cw - 36, H.r, H.gap, H.zoneTop + 26), zone };
    });
    const b = { x: bx, y: 14, w: bw, h: H.zoneBottom - 14 };  // the label sits at the top, the dots fill from the bottom
    return { orient, width: H.W, height: H.H, stages, leaks, bucket: { ...b, slots: stack(bucket, b.x, b.w, b.y + b.h, H.r, H.gap) }, start: { x: 0, y: H.pipeY + H.pipeH / 2 } };
  }
  const rowY = (i: number) => i * (V.stage + V.leak);
  const stages = m.steps.map((_, i) => ({ x: V.pipeX, y: rowY(i) + V.stage / 2 }));
  const leaks = piles.map((count, i) => {
    const top = rowY(i) + V.stage, x = V.pipeX + V.pipeW / 2;
    const zone = { x: x + 4, y: top + 4, w: V.W - x - 6, h: V.leak - 8 };
    return { x, y: top + V.leak * 0.25, slots: heap(count, zone.x + zone.w / 2 + 2, top + V.leak - 8, zone.w - 10, V.r, V.gap, top + 14), zone };
  });
  const last = rowY(n - 1);
  const b = { x: V.pipeX - 16, y: last + 6, w: 64, h: V.stage - 10 };
  const height = rowY(n - 1) + V.stage;
  return { orient, width: V.W, height, stages, leaks, bucket: { ...b, slots: stack(bucket, b.x, b.w, b.y + b.h, V.r, V.gap) }, start: { x: V.pipeX, y: 0 } };
}

const f1 = (x: number) => (Math.round(x * 10) / 10).toString();

/** The final-state SVG (static). `title` is for assistive tech; the HTML table next to it carries the numbers. */
export function funnelSvg(m: FunnelModel, orient: Orientation, opts: { idPrefix?: string } = {}): string {
  const g = geometry(m, orient);
  const n = m.steps.length;
  const hasBucket = m.hasBought;
  const out: string[] = [];
  out.push(`<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${f1(g.width)} ${f1(g.height)}" width="100%" ${orient === 'v' ? `height="${f1(g.height)}"` : ''} preserveAspectRatio="xMidYMid meet" aria-hidden="true" focusable="false" data-funnel-svg="${orient}" style="display:block;overflow:visible">`);
  // leak zones
  for (const [i, l] of g.leaks.entries()) {
    const big = i === m.biggest;
    out.push(`<rect x="${f1(l.zone.x)}" y="${f1(l.zone.y)}" width="${f1(l.zone.w)}" height="${f1(l.zone.h)}" rx="10" fill="${C.leakSoft}" stroke="${big ? C.leak : C.leakEdge}" stroke-width="${big ? 1.5 : 1}" ${big ? 'stroke-dasharray="4 3"' : ''}/>`);
  }
  if (orient === 'h' && g.leaks.length) {
    const z = g.leaks[0].zone;
    out.push(`<text x="${f1(z.x + 10)}" y="${f1(z.y + 17)}" font-size="11" font-weight="600" fill="${C.leak}" font-family="inherit">Left without buying</text>`);
  }
  // pipe
  if (orient === 'h') {
    const end = hasBucket ? g.bucket.x + 4 : g.stages[n - 1].x;
    out.push(`<rect x="0" y="${H.pipeY}" width="${f1(end)}" height="${H.pipeH}" rx="${H.pipeH / 2}" fill="${C.pipe}" stroke="${C.pipeEdge}"/>`);
  } else {
    const end = hasBucket ? g.bucket.y + 4 : g.stages[n - 1].y;
    out.push(`<rect x="${V.pipeX - V.pipeW / 2}" y="0" width="${V.pipeW}" height="${f1(end)}" rx="${V.pipeW / 2}" fill="${C.pipe}" stroke="${C.pipeEdge}"/>`);
  }
  // stage nodes (not the last when it is the bucket)
  g.stages.forEach((s, i) => {
    if (hasBucket && i === n - 1) return;
    out.push(`<circle cx="${f1(s.x)}" cy="${f1(s.y)}" r="5" fill="#fff" stroke="${C.muted}" stroke-width="1.5"/>`);
  });
  // leak holes + drip guides
  for (const [i, l] of g.leaks.entries()) {
    const big = i === m.biggest;
    if (orient === 'h') {
      out.push(`<ellipse cx="${f1(l.x)}" cy="${f1(l.y)}" rx="7" ry="3" fill="${C.leak}" opacity="${big ? 1 : 0.75}"/>`);
      out.push(`<line x1="${f1(l.x)}" y1="${f1(l.y + 4)}" x2="${f1(l.x)}" y2="${f1(l.zone.y)}" stroke="${C.leak}" stroke-width="1" stroke-dasharray="2 3" opacity="0.6"/>`);
      if (big) out.push(`<circle cx="${f1(l.x)}" cy="${f1(l.y - H.pipeH / 2)}" r="16" fill="none" stroke="${C.leak}" stroke-width="2" opacity="0.9" data-funnel-ring="1"/>`);
    } else {
      const hx = V.pipeX + V.pipeW / 2;
      out.push(`<ellipse cx="${f1(hx)}" cy="${f1(l.y)}" rx="3" ry="7" fill="${C.leak}" opacity="${big ? 1 : 0.75}"/>`);
      if (big) out.push(`<circle cx="${f1(V.pipeX)}" cy="${f1(l.y)}" r="14" fill="none" stroke="${C.leak}" stroke-width="2" opacity="0.9" data-funnel-ring="1"/>`);
    }
  }
  // bucket (orders) or a plain end cap when purchases are not measured
  const b = g.bucket;
  if (hasBucket) {
    out.push(`<rect x="${f1(b.x)}" y="${f1(b.y)}" width="${f1(b.w)}" height="${f1(b.h)}" rx="10" fill="${C.goodSoft}" stroke="${C.good}" stroke-width="1.5"/>`);
    const orders = m.steps[n - 1].count.toLocaleString('en-US');
    const cx = b.x + b.w / 2, ty = orient === 'h' ? b.y + 30 : b.y + 22;
    out.push(`<text x="${f1(cx)}" y="${f1(ty)}" text-anchor="middle" font-size="${orient === 'h' ? 17 : 14}" font-weight="700" fill="${C.good}" font-family="inherit">${orders}</text>`);
    out.push(`<text x="${f1(cx)}" y="${f1(ty + (orient === 'h' ? 15 : 13))}" text-anchor="middle" font-size="${orient === 'h' ? 11 : 10}" fill="${C.good}" font-family="inherit">orders</text>`);
  } else if (orient === 'h') {
    const s = g.stages[n - 1];
    out.push(`<circle cx="${f1(s.x)}" cy="${f1(s.y)}" r="9" fill="${C.end}" stroke="${C.muted}" stroke-width="1.5"/>`);
  } else {
    const s = g.stages[n - 1];
    out.push(`<circle cx="${f1(s.x)}" cy="${f1(s.y)}" r="9" fill="${C.end}" stroke="${C.muted}" stroke-width="1.5"/>`);
  }
  // final dots: piles + bucket (data-slot = the order the animation fills them)
  out.push(`<g data-funnel-piles="1">`);
  g.leaks.forEach((l, i) => l.slots.forEach((p, k) => out.push(`<circle data-p="${i}" data-k="${k}" cx="${f1(p.x)}" cy="${f1(p.y)}" r="${orient === 'h' ? H.r : V.r}" fill="${C.leak}" opacity="0.85"/>`)));
  if (hasBucket) b.slots.forEach((p, k) => out.push(`<circle data-p="-1" data-k="${k}" cx="${f1(p.x)}" cy="${f1(p.y)}" r="${orient === 'h' ? H.r : V.r}" fill="${C.good}"/>`));
  out.push(`</g><g data-funnel-flow="1"></g></svg>`);
  void opts;
  return out.join('');
}

// ---------------------------------------------------------------------------------------------------------------
// Motion (browser only)
// ---------------------------------------------------------------------------------------------------------------

export function prefersReducedMotion(): boolean {
  try { return typeof window !== 'undefined' && !!window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches; } catch { return true; }
}

type Dot = { el: SVGCircleElement; fate: number; slot: number; phase: 'flow' | 'fall'; x: number; y: number; vy: number; tx: number; ty: number; ambient: boolean; colored: boolean };

/**
 * Animate an SVG made by funnelSvg. The piles start empty and fill as dots land; afterwards a calm trickle keeps the
 * pipe alive (those dots fade as they land; the piles stay exact). Under reduced motion, or without
 * requestAnimationFrame / IntersectionObserver, nothing happens: the final state stays. Returns stop().
 */
export function startFunnelAnimation(svg: SVGSVGElement, m: FunnelModel, orient: Orientation): () => void {
  if (prefersReducedMotion() || typeof requestAnimationFrame !== 'function' || typeof IntersectionObserver !== 'function') return () => {};
  const g = geometry(m, orient);
  const flow = svg.querySelector('[data-funnel-flow]');
  const finals = Array.from(svg.querySelectorAll<SVGCircleElement>('[data-funnel-piles] circle'));
  if (!flow) return () => {};
  const ns = 'http://www.w3.org/2000/svg';
  const fates = dotFates(m);
  const nextSlot = new Map<number, number>();
  const slotFor = (fate: number) => { const k = nextSlot.get(fate) ?? 0; nextSlot.set(fate, k + 1); return k; };
  const finalEl = (fate: number, k: number) => finals.find((c) => c.getAttribute('data-p') === String(fate) && c.getAttribute('data-k') === String(k));
  const speed = orient === 'h' ? 0.32 : 0.16;   // px per ms along the pipe
  const spawnEvery = 34;                         // ms between dots while filling (200 dots: about 7 s)
  const r = orient === 'h' ? H.r : V.r;
  let dots: Dot[] = [];
  let spawned = 0, ambientAt = 0, last = 0, acc = 0, raf = 0, running = false, started = false;

  const along = (fate: number) => {
    if (fate >= 0) { const l = g.leaks[fate]; return orient === 'h' ? l.x : l.y; }
    if (!m.hasBought) return orient === 'h' ? g.stages[g.stages.length - 1].x : g.stages[g.stages.length - 1].y;
    return orient === 'h' ? g.bucket.x + g.bucket.w / 2 : g.bucket.y + 6;
  };
  const spawn = (ambient: boolean, fate: number) => {
    const el = document.createElementNS(ns, 'circle') as SVGCircleElement;
    el.setAttribute('r', String(r));
    el.setAttribute('fill', 'var(--color-primary, #1a1a2e)');
    el.setAttribute('opacity', '0.8');
    flow.appendChild(el);
    let slot = -1, tx = 0, ty = 0;
    if (!ambient) {
      slot = slotFor(fate);
      const target = fate >= 0 ? g.leaks[fate].slots[slot] : g.bucket.slots[slot];
      if (target) { tx = target.x; ty = target.y; }
    } else {
      const slots = fate >= 0 ? g.leaks[fate].slots : g.bucket.slots;
      const t = slots[slots.length - 1] || (fate >= 0 ? { x: g.leaks[fate].x, y: g.leaks[fate].zone.y + g.leaks[fate].zone.h - 8 } : { x: g.bucket.x + g.bucket.w / 2, y: g.bucket.y + g.bucket.h - 8 });
      tx = t.x; ty = t.y;
    }
    // a little jitter across the pipe
    const jitter = ((spawned * 37) % 9 - 4) * 0.9;
    const d: Dot = { el, fate, slot, phase: 'flow', x: orient === 'h' ? 0 : g.start.x + jitter * 0.6, y: orient === 'h' ? g.start.y + jitter : 0, vy: 0, tx, ty, ambient, colored: false };
    dots.push(d);
  };
  const land = (d: Dot) => {
    d.el.remove();
    if (!d.ambient && d.slot >= 0) { const f = finalEl(d.fate, d.slot); if (f) f.style.opacity = ''; }
  };
  const tick = (now: number) => {
    if (!running) return;
    const dt = Math.min(48, last ? now - last : 16);
    last = now;
    acc += dt;
    if (spawned < fates.length) {
      while (acc >= spawnEvery && spawned < fates.length) { acc -= spawnEvery; spawn(false, fates[spawned]); spawned++; }
    } else if (now - ambientAt > 650) {
      ambientAt = now; spawn(true, fates[Math.floor((now / 650) % fates.length)]);
    }
    const keep: Dot[] = [];
    for (const d of dots) {
      if (d.phase === 'flow') {
        const stop = along(d.fate);
        if (orient === 'h') { d.x += speed * dt; if (d.x >= stop) { d.x = stop; d.phase = 'fall'; } }
        else { d.y += speed * dt; if (d.y >= stop) { d.y = stop; d.phase = 'fall'; } }
        // no Bought step: the people who reach the last step simply end there (no bucket to fall into)
        if (d.phase === 'fall' && d.fate < 0 && !m.hasBought) { d.el.remove(); continue; }
      } else {
        if (!d.colored) { d.colored = true; d.el.setAttribute('fill', d.fate >= 0 ? '#dc2626' : 'var(--color-accent, #0E7B42)'); }
        d.vy += 0.0016 * dt;
        const k = Math.min(1, 0.012 * dt);
        if (orient === 'h') { d.x += (d.tx - d.x) * k * 1.6; d.y += d.vy * dt; if (d.y >= d.ty) { land(d); continue; } }
        else { d.x += Math.max(0.05 * dt, (d.tx - d.x) * k * 1.4); d.y += (d.ty - d.y) * k * 1.2 + d.vy * dt * 0.3; if (d.x >= d.tx - 0.5 && Math.abs(d.y - d.ty) < 2.5) { land(d); continue; } if (d.x > d.tx) d.x = d.tx; if (d.y > d.ty) d.y = d.ty; }
      }
      d.el.setAttribute('cx', d.x.toFixed(1));
      d.el.setAttribute('cy', d.y.toFixed(1));
      keep.push(d);
    }
    dots = keep;
    raf = requestAnimationFrame(tick);
  };
  const play = () => {
    if (running) return;
    if (!started) { started = true; for (const c of finals) c.style.opacity = '0'; }
    running = true; last = 0; raf = requestAnimationFrame(tick);
  };
  const pause = () => { running = false; if (raf) cancelAnimationFrame(raf); raf = 0; };
  const io = new IntersectionObserver((entries) => { for (const e of entries) (e.isIntersecting ? play : pause)(); }, { threshold: 0.25 });
  io.observe(svg);
  return () => {
    io.disconnect(); pause();
    for (const d of dots) d.el.remove();
    dots = [];
    for (const c of finals) c.style.opacity = '';
  };
}

export { DOT_COUNT };
