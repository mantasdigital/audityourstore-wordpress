/*!
 * AuditYourStore funnel: draws your store's conversion funnel (steps, drop-offs, typical numbers) from the numbers
 * the AuditYourStore service sends for your own site. Readable source and build:
 * https://github.com/mantasdigital/audityourstore-wordpress (apps/web/lib, npm run build:funnel).
 * No network calls, no cookies; it only stores "prompt hidden" in localStorage.
 * License: GPLv2 or later.
 */
"use strict";
var AudityFunnel = (() => {
  var __defProp = Object.defineProperty;
  var __getOwnPropDesc = Object.getOwnPropertyDescriptor;
  var __getOwnPropNames = Object.getOwnPropertyNames;
  var __hasOwnProp = Object.prototype.hasOwnProperty;
  var __export = (target, all) => {
    for (var name in all)
      __defProp(target, name, { get: all[name], enumerable: true });
  };
  var __copyProps = (to, from, except, desc) => {
    if (from && typeof from === "object" || typeof from === "function") {
      for (let key of __getOwnPropNames(from))
        if (!__hasOwnProp.call(to, key) && key !== except)
          __defProp(to, key, { get: () => from[key], enumerable: !(desc = __getOwnPropDesc(from, key)) || desc.enumerable });
    }
    return to;
  };
  var __toCommonJS = (mod) => __copyProps(__defProp({}, "__esModule", { value: true }), mod);

  // apps/web/lib/report-funnel-widget.ts
  var report_funnel_widget_exports = {};
  __export(report_funnel_widget_exports, {
    WIDGET_CSS: () => WIDGET_CSS,
    askHtml: () => askHtml,
    esc: () => esc,
    historyHtml: () => historyHtml,
    render: () => render,
    widgetHtml: () => widgetHtml
  });

  // apps/web/lib/report-funnel.ts
  var STEP_LABEL = {
    visitors: "Visitors",
    product: "Viewed a product",
    cart: "Added to cart",
    checkout: "Started checkout",
    bought: "Bought"
  };
  var STEP_SHORT = {
    visitors: "first page",
    product: "product page",
    cart: "cart",
    checkout: "checkout",
    bought: "order"
  };
  var SOURCE_LABEL = {
    plugin: "Your store orders",
    ga4: "Google Analytics",
    hab: "Your A/B tests",
    clarity: "Clarity",
    hotjar: "Hotjar"
  };
  var fmtCount = (n) => Math.round(n).toLocaleString("en-US");
  function fmtPct(x) {
    const p = x * 100;
    if (p > 0 && p < 10)
      return `${(Math.round(p * 10) / 10).toFixed(1).replace(/\.0$/, "")}%`;
    return `${Math.round(p)}%`;
  }
  function fmtMoney(amount, currency) {
    try {
      return new Intl.NumberFormat("en-US", { style: "currency", currency, maximumFractionDigits: 0 }).format(Math.round(amount));
    } catch (e) {
      return `${Math.round(amount).toLocaleString("en-US")} ${currency}`;
    }
  }
  var unitWord = (m) => m.unit === "users" ? "people" : m.unit === "visits" ? "visits" : "visits";
  function moneyLine(m, l) {
    return l.lostValue !== null && m.money ? `+${fmtMoney(l.lostValue, m.money.currency)}/mo if 10% fewer leave` : null;
  }
  function moneyFootnote(m) {
    return m.money ? `Estimate: ${"the extra sales a month if 10% fewer people left at that step and they bought like the people who went on"}, at ${m.money.basis} (${fmtMoney(m.money.aov, m.money.currency)}).` : "";
  }
  function biggestLeakLine(m) {
    const l = m.leaks[m.biggest];
    if (!l)
      return "";
    const where = l.from === "visitors" && l.to === "bought" ? "between the visit and the order" : STEP_SHORT[l.from];
    return `Biggest leak: ${where}, ${fmtPct(l.dropRate)} leave`;
  }
  function leakSentence(m, l) {
    var _a, _b, _c, _d;
    const money = l.lostValue !== null && m.money ? ` 10% fewer leaving here: about ${fmtMoney(l.lostValue, m.money.currency)} more a month (estimate).` : "";
    const a = (_b = (_a = m.steps.find((s) => s.key === l.from)) == null ? void 0 : _a.label) != null ? _b : STEP_LABEL[l.from];
    const b = (_d = (_c = m.steps.find((s) => s.key === l.to)) == null ? void 0 : _c.label) != null ? _d : STEP_LABEL[l.to];
    return `${a} to ${b.toLowerCase()}: ${fmtPct(l.dropRate)} leave (${fmtCount(l.lost)} ${unitWord(m)}).${money}`;
  }
  function sourcesLine(m) {
    return m.sources.map((s) => `${SOURCE_LABEL[s.source]}, ${s.range.label}${s.source === "clarity" && m.collecting ? `, ${m.collecting}` : ""}`).join(" · ");
  }
  var DOT_COUNT = 200;
  function dotAllocation(m, total = DOT_COUNT) {
    const first = m.steps[0].count;
    const shares = [...m.leaks.map((l) => l.lost / first), m.steps[m.steps.length - 1].count / first];
    const raw = shares.map((s) => s * total);
    const out = raw.map((r) => Math.floor(r));
    let left = total - out.reduce((a, b) => a + b, 0);
    const order = raw.map((r, i) => ({ i, rem: r - Math.floor(r) })).sort((a, b) => b.rem - a.rem || a.i - b.i);
    for (let k = 0; left > 0 && k < order.length; k++, left--)
      out[order[k].i]++;
    for (let i = 0; i < out.length; i++) {
      if (out[i] === 0 && shares[i] > 0) {
        const big = out.indexOf(Math.max(...out));
        if (out[big] > 1) {
          out[big]--;
          out[i]++;
        }
      }
    }
    return { piles: out.slice(0, -1), bucket: out[out.length - 1] };
  }
  function dotFates(m, total = DOT_COUNT) {
    const { piles, bucket } = dotAllocation(m, total);
    const fates = [];
    piles.forEach((n, i) => {
      for (let k = 0; k < n; k++)
        fates.push(i);
    });
    for (let k = 0; k < bucket; k++)
      fates.push(-1);
    let s = 3107741;
    const rnd = () => {
      s = Math.imul(s, 1103515245) + 12345 >>> 0;
      return s / 4294967296;
    };
    for (let i = fates.length - 1; i > 0; i--) {
      const j = Math.floor(rnd() * (i + 1));
      [fates[i], fates[j]] = [fates[j], fates[i]];
    }
    return fates;
  }

  // apps/web/lib/report-funnel-compare-words.ts
  var VERDICT_WORDS = { better: "better than typical", same: "about typical", worse: "below typical" };
  function compareLine(c) {
    return `You ${fmtPct(c.youPct / 100)} · Typical for ${c.who} ${fmtPct(c.typicalPct / 100)}`;
  }
  var verdictWords = (c) => VERDICT_WORDS[c.verdict];

  // apps/web/lib/report-funnel-svg.ts
  var C = {
    pipe: "var(--color-border-light, #f1f5f9)",
    pipeEdge: "var(--color-border, #e2e8f0)",
    dot: "var(--color-primary, #1a1a2e)",
    leak: "#dc2626",
    leakSoft: "#fef2f2",
    leakEdge: "#fecaca",
    good: "var(--color-accent, #0E7B42)",
    goodSoft: "#f0fdf4",
    goodEdge: "#bbf7d0",
    muted: "var(--color-text-muted, #64748b)",
    end: "#f8fafc"
  };
  var H = { W: 1e3, H: 236, pipeY: 34, pipeH: 18, zoneTop: 74, zoneBottom: 226, r: 3.2, gap: 7.4 };
  var V = { W: 112, stage: 92, leak: 104, pipeX: 22, pipeW: 16, r: 2.3, gap: 5.2 };
  function heap(n, cx, bottom, maxW, r, gap, minTop) {
    const maxK = Math.max(1, Math.floor(maxW / gap));
    const rowH = gap * 0.88;
    const maxRows = Math.max(1, Math.floor((bottom - r - minTop) / rowH) + 1);
    const rowsFor = (base, floor2) => {
      let left2 = n, w2 = base, rows = 0;
      while (left2 > 0) {
        left2 -= w2;
        rows++;
        w2 = Math.max(floor2, w2 - 1);
      }
      return rows;
    };
    let k = Math.min(maxK, Math.max(1, Math.ceil((Math.sqrt(8 * n + 1) - 1) / 2)));
    let floor = Math.ceil(k / 2);
    while (rowsFor(k, floor) > maxRows && k < maxK) {
      k++;
      floor = Math.ceil(k / 2);
    }
    while (rowsFor(k, floor) > maxRows && floor < k)
      floor++;
    const out = [];
    let left = n, w = k, row = 0;
    while (left > 0) {
      const take = Math.min(w, left);
      const x0 = cx - (take - 1) * gap / 2;
      for (let i = 0; i < take; i++)
        out.push({ x: x0 + i * gap, y: bottom - r - row * rowH });
      left -= take;
      row++;
      w = Math.max(floor, w - 1);
    }
    return out;
  }
  function stack(n, x, w, bottom, r, gap) {
    const per = Math.max(1, Math.floor((w - 6) / gap));
    const out = [];
    for (let i = 0; i < n; i++) {
      const row = Math.floor(i / per), col = i % per;
      out.push({ x: x + 3 + r + col * gap + (w - 6 - per * gap) / 2, y: bottom - r - 2 - row * gap });
    }
    return out;
  }
  function geometry(m, orient) {
    const n = m.steps.length;
    const { piles, bucket } = dotAllocation(m);
    if (orient === "h") {
      const cw = H.W / n;
      const stages2 = m.steps.map((_, i) => ({ x: (i + 0.5) * cw, y: H.pipeY + H.pipeH / 2 }));
      const bw = Math.min(72, cw * 0.5);
      const bx = stages2[n - 1].x - bw / 2;
      const leaks2 = piles.map((count, i) => {
        const x = (i + 1) * cw;
        const zone = { x: x - cw / 2 + 8, y: H.zoneTop, w: cw - 16, h: H.zoneBottom - H.zoneTop };
        return { x, y: H.pipeY + H.pipeH, slots: heap(count, x, H.zoneBottom - 6, cw - 36, H.r, H.gap, H.zoneTop + 26), zone };
      });
      const b2 = { x: bx, y: 14, w: bw, h: H.zoneBottom - 14 };
      return { orient, width: H.W, height: H.H, stages: stages2, leaks: leaks2, bucket: { ...b2, slots: stack(bucket, b2.x, b2.w, b2.y + b2.h, H.r, H.gap) }, start: { x: 0, y: H.pipeY + H.pipeH / 2 } };
    }
    const rowY = (i) => i * (V.stage + V.leak);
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
  var f1 = (x) => (Math.round(x * 10) / 10).toString();
  function funnelSvg(m, orient, opts = {}) {
    const g = geometry(m, orient);
    const n = m.steps.length;
    const hasBucket = m.hasBought;
    const out = [];
    out.push(`<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${f1(g.width)} ${f1(g.height)}" width="100%" ${orient === "v" ? `height="${f1(g.height)}"` : ""} preserveAspectRatio="xMidYMid meet" aria-hidden="true" focusable="false" data-funnel-svg="${orient}" style="display:block;overflow:visible">`);
    for (const [i, l] of g.leaks.entries()) {
      const big = i === m.biggest;
      out.push(`<rect x="${f1(l.zone.x)}" y="${f1(l.zone.y)}" width="${f1(l.zone.w)}" height="${f1(l.zone.h)}" rx="10" fill="${C.leakSoft}" stroke="${big ? C.leak : C.leakEdge}" stroke-width="${big ? 1.5 : 1}" ${big ? 'stroke-dasharray="4 3"' : ""}/>`);
    }
    if (orient === "h" && g.leaks.length) {
      const z = g.leaks[0].zone;
      out.push(`<text x="${f1(z.x + 10)}" y="${f1(z.y + 17)}" font-size="11" font-weight="600" fill="${C.leak}" font-family="inherit">Left without buying</text>`);
    }
    if (orient === "h") {
      const end = hasBucket ? g.bucket.x + 4 : g.stages[n - 1].x;
      out.push(`<rect x="0" y="${H.pipeY}" width="${f1(end)}" height="${H.pipeH}" rx="${H.pipeH / 2}" fill="${C.pipe}" stroke="${C.pipeEdge}"/>`);
    } else {
      const end = hasBucket ? g.bucket.y + 4 : g.stages[n - 1].y;
      out.push(`<rect x="${V.pipeX - V.pipeW / 2}" y="0" width="${V.pipeW}" height="${f1(end)}" rx="${V.pipeW / 2}" fill="${C.pipe}" stroke="${C.pipeEdge}"/>`);
    }
    g.stages.forEach((s, i) => {
      if (hasBucket && i === n - 1)
        return;
      out.push(`<circle cx="${f1(s.x)}" cy="${f1(s.y)}" r="5" fill="#fff" stroke="${C.muted}" stroke-width="1.5"/>`);
    });
    for (const [i, l] of g.leaks.entries()) {
      const big = i === m.biggest;
      if (orient === "h") {
        out.push(`<ellipse cx="${f1(l.x)}" cy="${f1(l.y)}" rx="7" ry="3" fill="${C.leak}" opacity="${big ? 1 : 0.75}"/>`);
        out.push(`<line x1="${f1(l.x)}" y1="${f1(l.y + 4)}" x2="${f1(l.x)}" y2="${f1(l.zone.y)}" stroke="${C.leak}" stroke-width="1" stroke-dasharray="2 3" opacity="0.6"/>`);
        if (big)
          out.push(`<circle cx="${f1(l.x)}" cy="${f1(l.y - H.pipeH / 2)}" r="16" fill="none" stroke="${C.leak}" stroke-width="2" opacity="0.9" data-funnel-ring="1"/>`);
      } else {
        const hx = V.pipeX + V.pipeW / 2;
        out.push(`<ellipse cx="${f1(hx)}" cy="${f1(l.y)}" rx="3" ry="7" fill="${C.leak}" opacity="${big ? 1 : 0.75}"/>`);
        if (big)
          out.push(`<circle cx="${f1(V.pipeX)}" cy="${f1(l.y)}" r="14" fill="none" stroke="${C.leak}" stroke-width="2" opacity="0.9" data-funnel-ring="1"/>`);
      }
    }
    const b = g.bucket;
    if (hasBucket) {
      out.push(`<rect x="${f1(b.x)}" y="${f1(b.y)}" width="${f1(b.w)}" height="${f1(b.h)}" rx="10" fill="${C.goodSoft}" stroke="${C.good}" stroke-width="1.5"/>`);
      const orders = m.steps[n - 1].count.toLocaleString("en-US");
      const cx = b.x + b.w / 2, ty = orient === "h" ? b.y + 30 : b.y + 22;
      out.push(`<text x="${f1(cx)}" y="${f1(ty)}" text-anchor="middle" font-size="${orient === "h" ? 17 : 14}" font-weight="700" fill="${C.good}" font-family="inherit">${orders}</text>`);
      out.push(`<text x="${f1(cx)}" y="${f1(ty + (orient === "h" ? 15 : 13))}" text-anchor="middle" font-size="${orient === "h" ? 11 : 10}" fill="${C.good}" font-family="inherit">orders</text>`);
    } else if (orient === "h") {
      const s = g.stages[n - 1];
      out.push(`<circle cx="${f1(s.x)}" cy="${f1(s.y)}" r="9" fill="${C.end}" stroke="${C.muted}" stroke-width="1.5"/>`);
    } else {
      const s = g.stages[n - 1];
      out.push(`<circle cx="${f1(s.x)}" cy="${f1(s.y)}" r="9" fill="${C.end}" stroke="${C.muted}" stroke-width="1.5"/>`);
    }
    out.push(`<g data-funnel-piles="1">`);
    g.leaks.forEach((l, i) => l.slots.forEach((p, k) => out.push(`<circle data-p="${i}" data-k="${k}" cx="${f1(p.x)}" cy="${f1(p.y)}" r="${orient === "h" ? H.r : V.r}" fill="${C.leak}" opacity="0.85"/>`)));
    if (hasBucket)
      b.slots.forEach((p, k) => out.push(`<circle data-p="-1" data-k="${k}" cx="${f1(p.x)}" cy="${f1(p.y)}" r="${orient === "h" ? H.r : V.r}" fill="${C.good}"/>`));
    out.push(`</g><g data-funnel-flow="1"></g></svg>`);
    return out.join("");
  }
  function prefersReducedMotion() {
    try {
      return typeof window !== "undefined" && !!window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    } catch (e) {
      return true;
    }
  }
  function startFunnelAnimation(svg, m, orient) {
    if (prefersReducedMotion() || typeof requestAnimationFrame !== "function" || typeof IntersectionObserver !== "function")
      return () => {
      };
    const g = geometry(m, orient);
    const flow = svg.querySelector("[data-funnel-flow]");
    const finals = Array.from(svg.querySelectorAll("[data-funnel-piles] circle"));
    if (!flow)
      return () => {
      };
    const ns = "http://www.w3.org/2000/svg";
    const fates = dotFates(m);
    const nextSlot = /* @__PURE__ */ new Map();
    const slotFor = (fate) => {
      var _a;
      const k = (_a = nextSlot.get(fate)) != null ? _a : 0;
      nextSlot.set(fate, k + 1);
      return k;
    };
    const finalEl = (fate, k) => finals.find((c) => c.getAttribute("data-p") === String(fate) && c.getAttribute("data-k") === String(k));
    const speed = orient === "h" ? 0.32 : 0.16;
    const spawnEvery = 34;
    const r = orient === "h" ? H.r : V.r;
    let dots = [];
    let spawned = 0, ambientAt = 0, last = 0, acc = 0, raf = 0, running = false, started = false;
    const along = (fate) => {
      if (fate >= 0) {
        const l = g.leaks[fate];
        return orient === "h" ? l.x : l.y;
      }
      if (!m.hasBought)
        return orient === "h" ? g.stages[g.stages.length - 1].x : g.stages[g.stages.length - 1].y;
      return orient === "h" ? g.bucket.x + g.bucket.w / 2 : g.bucket.y + 6;
    };
    const spawn = (ambient, fate) => {
      const el = document.createElementNS(ns, "circle");
      el.setAttribute("r", String(r));
      el.setAttribute("fill", "var(--color-primary, #1a1a2e)");
      el.setAttribute("opacity", "0.8");
      flow.appendChild(el);
      let slot = -1, tx = 0, ty = 0;
      if (!ambient) {
        slot = slotFor(fate);
        const target = fate >= 0 ? g.leaks[fate].slots[slot] : g.bucket.slots[slot];
        if (target) {
          tx = target.x;
          ty = target.y;
        }
      } else {
        const slots = fate >= 0 ? g.leaks[fate].slots : g.bucket.slots;
        const t = slots[slots.length - 1] || (fate >= 0 ? { x: g.leaks[fate].x, y: g.leaks[fate].zone.y + g.leaks[fate].zone.h - 8 } : { x: g.bucket.x + g.bucket.w / 2, y: g.bucket.y + g.bucket.h - 8 });
        tx = t.x;
        ty = t.y;
      }
      const jitter = (spawned * 37 % 9 - 4) * 0.9;
      const d = { el, fate, slot, phase: "flow", x: orient === "h" ? 0 : g.start.x + jitter * 0.6, y: orient === "h" ? g.start.y + jitter : 0, vy: 0, tx, ty, ambient, colored: false };
      dots.push(d);
    };
    const land = (d) => {
      d.el.remove();
      if (!d.ambient && d.slot >= 0) {
        const f = finalEl(d.fate, d.slot);
        if (f)
          f.style.opacity = "";
      }
    };
    const tick = (now) => {
      if (!running)
        return;
      const dt = Math.min(48, last ? now - last : 16);
      last = now;
      acc += dt;
      if (spawned < fates.length) {
        while (acc >= spawnEvery && spawned < fates.length) {
          acc -= spawnEvery;
          spawn(false, fates[spawned]);
          spawned++;
        }
      } else if (now - ambientAt > 650) {
        ambientAt = now;
        spawn(true, fates[Math.floor(now / 650 % fates.length)]);
      }
      const keep = [];
      for (const d of dots) {
        if (d.phase === "flow") {
          const stop = along(d.fate);
          if (orient === "h") {
            d.x += speed * dt;
            if (d.x >= stop) {
              d.x = stop;
              d.phase = "fall";
            }
          } else {
            d.y += speed * dt;
            if (d.y >= stop) {
              d.y = stop;
              d.phase = "fall";
            }
          }
          if (d.phase === "fall" && d.fate < 0 && !m.hasBought) {
            d.el.remove();
            continue;
          }
        } else {
          if (!d.colored) {
            d.colored = true;
            d.el.setAttribute("fill", d.fate >= 0 ? "#dc2626" : "var(--color-accent, #0E7B42)");
          }
          d.vy += 16e-4 * dt;
          const k = Math.min(1, 0.012 * dt);
          if (orient === "h") {
            d.x += (d.tx - d.x) * k * 1.6;
            d.y += d.vy * dt;
            if (d.y >= d.ty) {
              land(d);
              continue;
            }
          } else {
            d.x += Math.max(0.05 * dt, (d.tx - d.x) * k * 1.4);
            d.y += (d.ty - d.y) * k * 1.2 + d.vy * dt * 0.3;
            if (d.x >= d.tx - 0.5 && Math.abs(d.y - d.ty) < 2.5) {
              land(d);
              continue;
            }
            if (d.x > d.tx)
              d.x = d.tx;
            if (d.y > d.ty)
              d.y = d.ty;
          }
        }
        d.el.setAttribute("cx", d.x.toFixed(1));
        d.el.setAttribute("cy", d.y.toFixed(1));
        keep.push(d);
      }
      dots = keep;
      raf = requestAnimationFrame(tick);
    };
    const play = () => {
      if (running)
        return;
      if (!started) {
        started = true;
        for (const c of finals)
          c.style.opacity = "0";
      }
      running = true;
      last = 0;
      raf = requestAnimationFrame(tick);
    };
    const pause = () => {
      running = false;
      if (raf)
        cancelAnimationFrame(raf);
      raf = 0;
    };
    const io = new IntersectionObserver((entries) => {
      for (const e of entries)
        (e.isIntersecting ? play : pause)();
    }, { threshold: 0.25 });
    io.observe(svg);
    return () => {
      io.disconnect();
      pause();
      for (const d of dots)
        d.el.remove();
      dots = [];
      for (const c of finals)
        c.style.opacity = "";
    };
  }

  // apps/web/lib/report-funnel-widget.ts
  function esc(v) {
    return String(v != null ? v : "").replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;").replace(/'/g, "&#39;");
  }
  var safeUrl = (u) => /^https:\/\//.test(u) ? esc(u) : "#";
  var WIDGET_CSS = `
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
  function stepsHtml(d) {
    const m = d.model, n = m.steps.length;
    const unitNote = m.unit === "visits" ? "page visits" : m.unit === "users" ? "people" : "visits (sessions)";
    const top = m.steps.map((s, i) => {
      const c = d.compare[i];
      return `<div class="aysf-step"><div class="aysf-label">${esc(s.label)}</div><div class="aysf-num${s.key === "bought" ? " aysf-good" : ""}">${esc(fmtCount(s.count))}</div><div class="aysf-small">${esc(i === 0 ? unitNote : `${fmtPct(s.ofFirst)} of ${m.steps[0].label.toLowerCase()}`)}</div><div class="aysf-src">${esc(SOURCE_LABEL[s.source])}</div>` + (c ? `<div class="aysf-cmp${i === d.gap ? " aysf-worse" : ""}">${esc(c.what)}: ${esc(compareLine(c))}<br><b>${esc(verdictWords(c))}</b></div>` : "") + (s.behavior ? `<div class="aysf-cmp${s.behavior.level === "warn" ? " aysf-worse" : ""}">${esc(SOURCE_LABEL[s.behavior.source])}: ${esc(s.behavior.text)}</div>` : "") + "</div>";
    }).join("");
    const leak = (i) => {
      const l = m.leaks[i];
      return `<div class="aysf-drop">${esc(fmtPct(l.dropRate))} leave</div><div class="aysf-small">${esc(fmtCount(l.lost))} ${esc(unitWord(m))}</div>` + (moneyLine(m, l) ? `<div class="aysf-small"><b style="color:#1a1a2e">${esc(moneyLine(m, l))}</b>*</div>` : "");
    };
    const leaks = m.leaks.map((_, i) => `<div class="aysf-leak" style="grid-column:${2 * i + 2} / span 2">${leak(i)}</div>`).join("");
    const rows = m.steps.map((s, i) => {
      const c = d.compare[i];
      const stage = `<div class="aysf-row" style="height:${V.stage}px"><div class="aysf-small"><b>${esc(s.label)}</b> · ${esc(SOURCE_LABEL[s.source])}</div><div class="aysf-num${s.key === "bought" ? " aysf-good" : ""}" style="font-size:20px">${esc(fmtCount(s.count))} <span class="aysf-small">${esc(i === 0 ? unitNote : fmtPct(s.ofFirst))}</span></div>` + (c ? `<div class="aysf-cmp${i === d.gap ? " aysf-worse" : ""}" style="margin-top:0">${esc(compareLine(c))}</div>` : s.behavior ? `<div class="aysf-cmp aysf-worse" style="margin-top:0">${esc(s.behavior.text)}</div>` : "") + "</div>";
      return stage + (i < n - 1 ? `<div class="aysf-row" style="height:${V.leak}px">${leak(i)}</div>` : "");
    }).join("");
    return `<div class="aysf-h" aria-hidden="true" style="margin-top:18px"><div class="aysf-grid" style="grid-template-columns:repeat(${n},minmax(0,1fr))">${top}</div><div data-aysf-svg="h" style="margin-top:8px">${funnelSvg(m, "h")}</div><div class="aysf-grid" style="grid-template-columns:repeat(${2 * n},minmax(0,1fr));margin-top:4px">${leaks}</div></div><div class="aysf-v" aria-hidden="true" style="margin-top:14px"><div data-aysf-svg="v" style="width:${V.W}px;flex-shrink:0">${funnelSvg(m, "v")}</div><div style="flex:1;min-width:0;padding-left:8px">${rows}</div></div>`;
  }
  function tableHtml(d) {
    const m = d.model;
    return `<div class="aysf-sr"><table><caption>${esc(`Your conversion funnel, ${d.asOf}. ${biggestLeakLine(m)}.`)}</caption><tr><th scope="col">Step</th><th scope="col">Count</th><th scope="col">Share</th><th scope="col">Source</th><th scope="col">Compared with typical</th><th scope="col">Leak after this step</th></tr>` + m.steps.map((s, i) => `<tr><th scope="row">${esc(s.label)}</th><td>${esc(fmtCount(s.count))}</td><td>${esc(fmtPct(s.ofFirst))}</td><td>${esc(`${SOURCE_LABEL[s.source]}, ${s.range.label}`)}</td><td>${esc(d.compare[i] ? `${d.compare[i].what}: ${compareLine(d.compare[i])}, ${verdictWords(d.compare[i])}` : "No published figure")}</td><td>${esc(m.leaks[i] ? leakSentence(m, m.leaks[i]) + (i === m.biggest ? " Biggest leak." : "") : "End of the funnel")}</td></tr>`).join("") + "</table></div>";
  }
  function footHtml(d) {
    const m = d.model;
    let h = `<div class="aysf-foot"><div>${esc(`Your real numbers: ${sourcesLine(m)}.`)}</div>`;
    if (m.money && m.leaks.some((l) => l.lostValue !== null))
      h += `<div>${esc(`* ${moneyFootnote(m)} Not a promise.`)}</div>`;
    if (d.benchmarks.length) {
      h += '<details><summary>How we compare</summary><ul style="margin:4px 0;padding-left:16px">' + d.benchmarks.map((b) => `<li>${esc(`${b.metric === "add_to_cart_rate" ? "Add to cart" : b.metric === "checkout_completion" ? "Finish checkout" : "Buy"} ${fmtPct(b.valuePct / 100)}: ${b.source}, ${b.date}, ${b.sample}.`)} <a href="${safeUrl(b.url)}" target="_blank" rel="noopener noreferrer">Source</a></li>`).join("") + "</ul>Typical = the middle store (median), per visit. A step with no published figure has no comparison.</details>";
    }
    return h + "</div>";
  }
  function askHtml(data, dismissed) {
    const a = data.ask;
    if (dismissed || !a.ga4 && !a.behavior && !a.missingEvents.length)
      return "";
    let h = '<div class="aysf-ask" data-aysf-ask="1"><button type="button" class="aysf-x" data-aysf-dismiss="1" aria-label="Hide this">&times;</button>';
    if (a.ga4)
      h += `<p><b>${esc(a.ga4.reason)}</b></p><a class="aysf-btn aysf-primary" data-aysf-ask-ga4="1" href="${safeUrl(data.links.ga4)}" target="_blank" rel="noopener noreferrer">${esc(a.ga4.button)}</a>`;
    if (a.missingEvents.length)
      h += `<p>${esc(`Some steps are missing: your Google Analytics does not record ${a.missingEvents.join(", ")}. Turn on its ecommerce events to see them.`)}</p>`;
    if (a.behavior)
      h += `<p style="margin-top:6px">${esc(a.behavior.text)}</p><a class="aysf-btn aysf-secondary" data-aysf-ask-clarity="1" href="${safeUrl(data.links.clarity)}" target="_blank" rel="noopener noreferrer">${esc(a.behavior.clarityButton)}</a><a class="aysf-btn aysf-secondary" href="${safeUrl(data.links.hotjar)}" target="_blank" rel="noopener noreferrer">${esc(a.behavior.hotjarButton)}</a>`;
    return h + "</div>";
  }
  function historyHtml(data) {
    const h = data.history;
    if (!h || !h.clarity && !h.hotjar && !data.funnel)
      return "";
    const lines = [h.clarity, h.hotjar].filter(Boolean).map((x) => esc(x)).join(" · ");
    return `<div class="aysf-foot" data-aysf-history="1">${lines ? `<div>${lines}</div>` : ""}<a href="${safeUrl(h.addOlder)}" target="_blank" rel="noopener noreferrer">Add older Clarity data</a></div>`;
  }
  function widgetHtml(data, o = {}) {
    const d = data.funnel;
    let h = `<style>${WIDGET_CSS}</style><div class="aysf" data-aysf="1">`;
    if (d) {
      const big = d.model.leaks[d.model.biggest];
      const gap = d.gap >= 0 ? d.compare[d.gap] : null;
      h += '<div class="aysf-top">' + (big ? `<span class="aysf-pill aysf-red">${esc(biggestLeakLine(d.model))}</span>` : "") + (gap ? `<span class="aysf-pill aysf-orange">${esc(`Furthest below typical: ${gap.what.toLowerCase()} (${fmtPct(gap.youPct / 100)} vs ${fmtPct(gap.typicalPct / 100)})`)}</span>` : "") + `<span class="aysf-asof">${esc(d.asOf)}</span></div>` + stepsHtml(d) + tableHtml(d) + footHtml(d);
    } else {
      h += `<p style="margin:0"><b>${esc(data.empty || "")}</b></p>`;
    }
    return h + historyHtml(data) + askHtml(data, !!o.dismissed) + "</div>";
  }
  function render(el, data, opts = {}) {
    const key = opts.storageKey || "aysf_ask_dismissed";
    let dismissed = false;
    try {
      dismissed = localStorage.getItem(key) === "1";
    } catch (e) {
      dismissed = false;
    }
    el.innerHTML = widgetHtml(data, { dismissed });
    const stops = [];
    if (data.funnel) {
      for (const o of ["h", "v"]) {
        const svg = el.querySelector(`[data-aysf-svg="${o}"] svg`);
        if (svg)
          stops.push(startFunnelAnimation(svg, data.funnel.model, o));
      }
    }
    const x = el.querySelector("[data-aysf-dismiss]");
    if (x)
      x.addEventListener("click", () => {
        var _a;
        try {
          localStorage.setItem(key, "1");
        } catch (e) {
        }
        (_a = el.querySelector("[data-aysf-ask]")) == null ? void 0 : _a.remove();
      });
    return () => stops.forEach((s) => s());
  }
  return __toCommonJS(report_funnel_widget_exports);
})();
