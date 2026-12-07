/* Design "night" (owner, 2026-12-05), from the owner's reference page: scroll progress bar, count-up numbers, the year
   ribbon's arrows, sort buttons on a one-page Act list, a pointer spotlight on cards, the background "constellation",
   the hero's "orbit" (one dot per [data-dot] element: Act rows, States, decades) and the pointer's star trail. Everything here is
   decoration: the pages work the same without it and nothing moves under prefers-reduced-motion. */
(function () {
  'use strict';
  var w = window, d = document;
  var $ = function (s, r) { return (r || d).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || d).querySelectorAll(s)); };
  var STILL = w.matchMedia && w.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var FINE = w.matchMedia && w.matchMedia('(hover: hover) and (pointer: fine)').matches;

  function rgba(hex, a) {
    var n = parseInt(hex.replace('#', ''), 16);
    return 'rgba(' + (n >> 16 & 255) + ',' + (n >> 8 & 255) + ',' + (n & 255) + ',' + a + ')';
  }

  /* ---------- header shade and progress bar ---------- */
  var header = $('.site-header'), progress = $('#tn-progress');
  function onScroll() {
    var max = d.documentElement.scrollHeight - w.innerHeight;
    if (progress) progress.style.transform = 'scaleX(' + (max > 0 ? Math.min(1, w.scrollY / max) : 0) + ')';
    if (header) header.classList.toggle('scrolled', w.scrollY > 10);
  }
  w.addEventListener('scroll', onScroll, { passive: true }); onScroll();

  /* ---------- count-up numbers ---------- */
  if (!STILL) $$('[data-count]').forEach(function (el) {
    var end = +el.getAttribute('data-count'), t0 = 0;
    function tick(t) {
      if (!t0) t0 = t;
      var p = Math.min(1, (t - t0) / 1400), e = 1 - Math.pow(1 - p, 3);
      el.textContent = Math.round(end * e).toLocaleString('en-IN');
      if (p < 1) w.requestAnimationFrame(tick);
    }
    w.requestAnimationFrame(tick);
  });

  /* ---------- year ribbon: arrows, and the current year in view ---------- */
  var ribbon = $('#tn-ribbon');
  if (ribbon) {
    $$('[data-ribbon]').forEach(function (b) {
      b.addEventListener('click', function () {
        ribbon.scrollBy({ left: +b.getAttribute('data-ribbon') * ribbon.clientWidth * 0.8, behavior: STILL ? 'auto' : 'smooth' });
      });
    });
    var cur = $('[aria-current]', ribbon);
    if (cur) ribbon.scrollLeft = Math.max(0, cur.offsetLeft - ribbon.offsetLeft - ribbon.clientWidth / 2 + cur.offsetWidth / 2);
  }

  /* ---------- cards: spotlight under the pointer; each Act row keeps its colour when the list is sorted ---------- */
  var rows = $$('.act-table tbody tr');
  rows.forEach(function (tr) { tr.style.setProperty('--c', w.getComputedStyle(tr).getPropertyValue('--c').trim() || '#d8b768'); });
  if (FINE && !STILL) $$('.act-table tbody tr, .link-card, .home-stats > div').forEach(function (el) {
    el.addEventListener('pointermove', function (e) {
      var r = el.getBoundingClientRect();
      el.style.setProperty('--mx', ((e.clientX - r.left) / r.width * 100) + '%');
      el.style.setProperty('--my', ((e.clientY - r.top) / r.height * 100) + '%');
    });
  });

  /* ---------- Act list on one page: sort its cards (Act No., sections, A to Z) ---------- */
  (function sort() {
    var box = $('.sort'), body = $('.act-table tbody'); if (!box || !body) return;
    var K = rows.map(function (tr, i) {
      var no = $('.no', tr), a = $('a', tr);
      return { tr: tr, i: i, no: no ? parseInt(no.textContent, 10) || 0 : 0, sec: +tr.getAttribute('data-sec') || 0,
        az: (a ? a.textContent : '').replace(/^The\s+/i, '').toLowerCase() };
    });
    var SORTS = {
      no: function (a, b) { return a.i - b.i; },                                   /* the page's own order */
      sec: function (a, b) { return b.sec - a.sec || b.no - a.no; },
      az: function (a, b) { return a.az < b.az ? -1 : a.az > b.az ? 1 : 0; }
    };
    box.hidden = false;
    $$('button', box).forEach(function (btn) {
      btn.addEventListener('click', function () {
        $$('button', box).forEach(function (b) { b.setAttribute('aria-pressed', b === btn ? 'true' : 'false'); });
        var before = rows.map(function (tr) { return tr.getBoundingClientRect(); });
        K.slice().sort(SORTS[btn.getAttribute('data-sort')]).forEach(function (k) { body.appendChild(k.tr); });
        if (STILL || !body.animate) return;
        rows.forEach(function (tr, i) {                        /* slide each card from its old place */
          var a = before[i], b = tr.getBoundingClientRect(), dx = a.left - b.left, dy = a.top - b.top;
          if (dx || dy) tr.animate([{ transform: 'translate(' + dx + 'px,' + dy + 'px)' }, { transform: 'none' }], { duration: 520, easing: 'cubic-bezier(.2,.7,.2,1)' });
        });
      });
    });
  })();

  /* ---------- background canvas: drifting constellation that links to the pointer ---------- */
  (function sky() {
    var cv = $('#tn-sky'), c = cv && cv.getContext && cv.getContext('2d'); if (!c) return;
    var COL = ['216,183,104', '95,176,255', '169,139,255', '61,219,196', '255,127,174'];
    var W = 0, H = 0, R = 1, N = [], mx = -9999, my = -9999, raf = 0, last = 0, shot = null, nextShot = 4;
    function mk() {
      return { x: Math.random() * W, y: Math.random() * H, vx: (Math.random() - 0.5) * 16, vy: (Math.random() - 0.5) * 16,
        r: 0.7 + Math.random() * 1.7, k: COL[Math.random() < 0.45 ? 0 : 1 + (Math.random() * 4 | 0)], p: Math.random() * 6.28 };
    }
    function size() {
      R = Math.min(2, w.devicePixelRatio || 1); W = w.innerWidth; H = w.innerHeight;
      cv.width = W * R; cv.height = H * R; c.setTransform(R, 0, 0, R, 0, 0);
      var n = Math.max(30, Math.min(90, Math.round(W * H / 18000)));
      while (N.length < n) N.push(mk());
      N.length = n;
      if (STILL) draw(0, 0);
    }
    function draw(dt, t) {
      c.clearRect(0, 0, W, H);
      var i, j, a, b, dx, dy, dd, al, LINK = 130, NEAR = 190;
      for (i = 0; i < N.length; i++) {
        a = N[i]; a.x += a.vx * dt; a.y += a.vy * dt;
        if (a.x < -20) a.x = W + 20; else if (a.x > W + 20) a.x = -20;
        if (a.y < -20) a.y = H + 20; else if (a.y > H + 20) a.y = -20;
        dx = a.x - mx; dy = a.y - my; dd = Math.sqrt(dx * dx + dy * dy);
        if (dd < NEAR) {
          al = (1 - dd / NEAR);
          c.strokeStyle = 'rgba(246,227,168,' + (al * 0.4) + ')'; c.lineWidth = 1;
          c.beginPath(); c.moveTo(a.x, a.y); c.lineTo(mx, my); c.stroke();
          if (dd > 1) { a.x += dx / dd * al * 26 * dt; a.y += dy / dd * al * 26 * dt; }
        }
      }
      c.lineWidth = 1;
      for (i = 0; i < N.length; i++) for (j = i + 1; j < N.length; j++) {
        a = N[i]; b = N[j]; dx = a.x - b.x; dy = a.y - b.y; dd = dx * dx + dy * dy;
        if (dd < LINK * LINK) {
          c.strokeStyle = 'rgba(140,170,255,' + ((1 - Math.sqrt(dd) / LINK) * 0.16) + ')';
          c.beginPath(); c.moveTo(a.x, a.y); c.lineTo(b.x, b.y); c.stroke();
        }
      }
      for (i = 0; i < N.length; i++) {
        a = N[i]; al = 0.5 + 0.4 * Math.sin(t * 1.4 + a.p);
        c.fillStyle = 'rgba(' + a.k + ',' + (al * 0.16) + ')'; c.beginPath(); c.arc(a.x, a.y, a.r * 3.6, 0, 6.2832); c.fill();
        c.fillStyle = 'rgba(' + a.k + ',' + al + ')'; c.beginPath(); c.arc(a.x, a.y, a.r, 0, 6.2832); c.fill();
      }
      if (shot) {
        shot.x += shot.vx * dt; shot.y += shot.vy * dt; shot.l -= dt;
        var g = c.createLinearGradient(shot.x, shot.y, shot.x - shot.vx * 0.22, shot.y - shot.vy * 0.22);
        g.addColorStop(0, 'rgba(255,255,255,' + Math.max(0, shot.l) + ')'); g.addColorStop(1, 'rgba(216,183,104,0)');
        c.strokeStyle = g; c.lineWidth = 1.6; c.beginPath(); c.moveTo(shot.x, shot.y);
        c.lineTo(shot.x - shot.vx * 0.22, shot.y - shot.vy * 0.22); c.stroke();
        if (shot.l <= 0) shot = null;
      }
    }
    function frame(ts) {
      raf = 0;
      var t = ts / 1000, dt = Math.min(0.05, last ? t - last : 0.016); last = t;
      nextShot -= dt;
      if (nextShot <= 0 && !shot) {
        shot = { x: Math.random() * W * 0.7, y: Math.random() * H * 0.35, vx: 520 + Math.random() * 260, vy: 170 + Math.random() * 130, l: 1 };
        nextShot = 6 + Math.random() * 8;
      }
      draw(dt, t); loop();
    }
    function loop() { if (!raf && !d.hidden && !STILL) raf = w.requestAnimationFrame(frame); }
    w.addEventListener('pointermove', function (e) { if (e.pointerType === 'mouse') { mx = e.clientX; my = e.clientY; } }, { passive: true });
    d.documentElement.addEventListener('pointerleave', function () { mx = my = -9999; });
    d.addEventListener('visibilitychange', function () { last = 0; loop(); });
    w.addEventListener('resize', size);
    size(); loop();
  })();

  /* ---------- hero orbit: one dot per [data-dot] element, area in proportion to its number ---------- */
  (function orbit() {
    var dots = $$('[data-dot]');
    var cv = $('#tn-orbit'), c = cv && cv.getContext && cv.getContext('2d'); if (!c || !dots.length) return;
    var P = dots.map(function (el) {
      return { tr: el, label: el.getAttribute('data-dot-label') || '', sec: +el.getAttribute('data-dot') || 0,
        col: w.getComputedStyle(el).getPropertyValue('--c').trim() || '#d8b768', x: 0, y: 0, r: 0 };
    }).sort(function (a, b) { return b.sec - a.sec; });
    P.forEach(function (p) { if (p.col.charAt(0) !== '#') p.col = '#d8b768'; });
    var maxSec = Math.max(1, P[0].sec), n = P.length;
    var cut = [Math.round(n * 0.38), Math.round(n * 0.7)];               /* biggest on the outer ring */
    var SPEED = [0.2, -0.13, 0.085], RING = [0.42, 0.68, 0.93], per = [0, 0, 0];
    P.forEach(function (p, i) { p.ring = i < cut[0] ? 2 : i < cut[1] ? 1 : 0; p.k = per[p.ring]++; });
    P.forEach(function (p) { p.a0 = p.k / per[p.ring] * 6.2832 + p.ring * 0.7; });
    var S = 0, R = 1, raf = 0, hot = null, seen = true, px = 0, py = 0, tx = 0, ty = 0, clock = 0, last = 0;
    function size() {
      R = Math.min(2, w.devicePixelRatio || 1); S = cv.clientWidth || 400;
      cv.width = S * R; cv.height = S * R; c.setTransform(R, 0, 0, R, 0, 0);
      if (STILL) draw();
    }
    function draw() {
      var cx = S / 2 + px, cy = S / 2 + py, RM = S / 2 - 24, k = Math.max(0.7, S / 460), i, p, ang, g;
      c.clearRect(0, 0, S, S);
      g = c.createRadialGradient(cx, cy, 0, cx, cy, RM * 0.34);
      g.addColorStop(0, 'rgba(216,183,104,.42)'); g.addColorStop(1, 'rgba(216,183,104,0)');
      c.fillStyle = g; c.beginPath(); c.arc(cx, cy, RM * 0.34, 0, 6.2832); c.fill();
      c.setLineDash([2, 7]); c.lineWidth = 1;
      for (i = 0; i < 3; i++) {
        c.strokeStyle = 'rgba(216,183,104,' + (0.3 - i * 0.06) + ')';
        c.lineDashOffset = -clock * (i % 2 ? 9 : -9);
        c.beginPath(); c.arc(cx, cy, RM * RING[i], 0, 6.2832); c.stroke();
      }
      c.setLineDash([]);
      for (i = 0; i < n; i++) {
        p = P[i]; ang = p.a0 + clock * SPEED[p.ring];
        p.r = (3 + 15 * Math.sqrt(p.sec / maxSec)) * k;
        p.x = cx + Math.cos(ang) * RM * RING[p.ring]; p.y = cy + Math.sin(ang) * RM * RING[p.ring];
        for (var s = 1; s <= 6; s++) {                                      /* fading tail */
          var ta = ang - Math.sign(SPEED[p.ring]) * s * 0.045;
          c.fillStyle = rgba(p.col, 0.22 * (1 - s / 7));
          c.beginPath(); c.arc(cx + Math.cos(ta) * RM * RING[p.ring], cy + Math.sin(ta) * RM * RING[p.ring], p.r * (1 - s / 9), 0, 6.2832); c.fill();
        }
        g = c.createRadialGradient(p.x, p.y, 0, p.x, p.y, p.r * 3);
        g.addColorStop(0, rgba(p.col, p === hot ? 0.7 : 0.4)); g.addColorStop(1, rgba(p.col, 0));
        c.fillStyle = g; c.beginPath(); c.arc(p.x, p.y, p.r * 3, 0, 6.2832); c.fill();
        g = c.createRadialGradient(p.x - p.r * 0.35, p.y - p.r * 0.35, p.r * 0.1, p.x, p.y, p.r);
        g.addColorStop(0, '#fff'); g.addColorStop(0.35, p.col); g.addColorStop(1, rgba(p.col, 0.75));
        c.fillStyle = g; c.beginPath(); c.arc(p.x, p.y, p.r, 0, 6.2832); c.fill();
      }
      if (hot) {                                                            /* the Act under the pointer */
        p = hot;
        c.strokeStyle = rgba(p.col, 0.45); c.lineWidth = 1; c.beginPath(); c.moveTo(cx, cy); c.lineTo(p.x, p.y); c.stroke();
        c.strokeStyle = p.col; c.lineWidth = 1.5; c.beginPath(); c.arc(p.x, p.y, p.r + 5 + Math.sin(clock * 5) * 1.5, 0, 6.2832); c.stroke();
        var txt = p.label || String(p.sec);
        c.font = '700 12px Manrope, system-ui, sans-serif';
        var tw = c.measureText(txt).width + 18, lx = Math.max(4, Math.min(S - tw - 4, p.x - tw / 2)), ly = p.y - p.r - 34;
        if (ly < 4) ly = p.y + p.r + 12;
        c.fillStyle = 'rgba(6,11,28,.92)'; c.strokeStyle = p.col; c.lineWidth = 1; c.beginPath();
        if (c.roundRect) c.roundRect(lx, ly, tw, 24, 12); else c.rect(lx, ly, tw, 24);
        c.fill(); c.stroke();
        c.fillStyle = '#eef2fb'; c.textBaseline = 'middle'; c.fillText(txt, lx + 9, ly + 12.5);
      }
    }
    function frame(ts) {
      raf = 0;
      var t = ts / 1000, dt = Math.min(0.05, last ? t - last : 0.016); last = t;
      clock += dt * (hot ? 0.25 : 1);                                       /* slow down while one is picked */
      px += (tx - px) * 0.06; py += (ty - py) * 0.06;
      draw(); loop();
    }
    function loop() { if (!raf && !d.hidden && seen && !STILL) raf = w.requestAnimationFrame(frame); }
    function setHot(p, fromCanvas) {
      if (hot === p) return;
      if (hot) hot.tr.classList.remove('is-lit');
      hot = p;
      if (p && fromCanvas) p.tr.classList.add('is-lit');
      if (STILL) draw();
    }
    function pick(e) {
      var r = cv.getBoundingClientRect(), x = e.clientX - r.left, y = e.clientY - r.top, best = null, bd = 1e9;
      P.forEach(function (p) { var dd = Math.hypot(p.x - x, p.y - y) - p.r; if (dd < 12 && dd < bd) { bd = dd; best = p; } });
      return best;
    }
    cv.addEventListener('pointermove', function (e) { var p = pick(e); setHot(p, true); cv.style.cursor = p ? 'pointer' : ''; });
    cv.addEventListener('pointerleave', function () { setHot(null); cv.style.cursor = ''; });
    cv.addEventListener('click', function (e) {
      var p = pick(e); if (!p) return;
      var a = p.tr.tagName === 'A' ? p.tr : $('a', p.tr);
      if (a) a.click(); else p.tr.scrollIntoView({ behavior: STILL ? 'auto' : 'smooth', block: 'start' });
    });
    P.forEach(function (p) {
      p.tr.addEventListener('pointerenter', function () { setHot(p); });
      p.tr.addEventListener('pointerleave', function () { setHot(null); });
      p.tr.addEventListener('focusin', function () { setHot(p); });
      p.tr.addEventListener('focusout', function () { setHot(null); });
    });
    w.addEventListener('pointermove', function (e) {
      if (e.pointerType !== 'mouse') return;
      tx = (e.clientX / w.innerWidth - 0.5) * 14; ty = (e.clientY / w.innerHeight - 0.5) * 14;
    }, { passive: true });
    if (w.IntersectionObserver) new IntersectionObserver(function (en) { seen = en[0].isIntersecting; last = 0; loop(); }).observe(cv);
    d.addEventListener('visibilitychange', function () { last = 0; loop(); });
    w.addEventListener('resize', size);
    size(); loop();
  })();

  /* ---------- pointer star trail: small glowing 4-point stars fall behind the mouse and fade ----------
     Mouse only, no work while the mouse is still, never blocks clicks. */
  (function starTrail() {
    var cv = d.createElement('canvas');
    if (STILL || !FINE || !cv.getContext || !w.requestAnimationFrame) return;
    var HUES = [45, 210, 262, 172, 337], MAX = 80, MIN_MOVE = 6;
    cv.setAttribute('aria-hidden', 'true');
    cv.style.cssText = 'position:fixed;inset:0;pointer-events:none;z-index:70';
    d.body.appendChild(cv);
    var c = cv.getContext('2d'), W = 0, H = 0, R = 1, S = [], mx = -999, my = -999, last = 0, raf = 0;
    function size() {
      R = Math.min(2, w.devicePixelRatio || 1); W = w.innerWidth; H = w.innerHeight;
      cv.width = W * R; cv.height = H * R; cv.style.width = W + 'px'; cv.style.height = H + 'px';
      c.setTransform(R, 0, 0, R, 0, 0);
    }
    function star(x, y, r, a, hue, rot) {
      c.save(); c.translate(x, y); c.rotate(rot); c.globalAlpha = a;
      c.fillStyle = 'hsl(' + hue + ',95%,' + (62 + 22 * a) + '%)';
      c.shadowColor = 'hsla(' + hue + ',100%,65%,.95)'; c.shadowBlur = r * 3.2;
      c.beginPath();
      for (var i = 0; i < 8; i++) { var q = i * Math.PI / 4, l = i % 2 ? r * 0.32 : r; c.lineTo(Math.cos(q) * l, Math.sin(q) * l); }
      c.closePath(); c.fill(); c.restore();
    }
    function frame(t) {
      raf = 0;
      var dt = Math.min(0.05, last ? (t - last) / 1000 : 0.016); last = t;
      c.clearRect(0, 0, W, H);
      for (var k = S.length - 1; k >= 0; k--) {
        var s = S[k]; s.l -= dt;
        if (s.l <= 0) { S.splice(k, 1); continue; }
        s.x += s.vx * dt; s.y += s.vy * dt; s.vy += 40 * dt; s.q += s.w * dt;
        var life = s.l / s.m;
        star(s.x, s.y, s.r * (0.4 + 0.6 * life), life, s.h, s.q);
      }
      if (S.length) loop(); else last = 0;
    }
    function loop() { if (!raf && !d.hidden) raf = w.requestAnimationFrame(frame); }
    w.addEventListener('pointermove', function (ev) {
      var ox = mx, oy = my; mx = ev.clientX; my = ev.clientY;
      if (ev.pointerType !== 'mouse' || S.length > MAX) return;
      var moved = Math.abs(mx - ox) + Math.abs(my - oy);
      if (moved < MIN_MOVE) return;
      for (var n = moved > 40 ? 2 : 1; n > 0; n--) {
        var m = 0.55 + Math.random() * 0.5;
        S.push({ x: mx + (Math.random() - 0.5) * 8, y: my + (Math.random() - 0.5) * 8,
          vx: (Math.random() - 0.5) * 50, vy: (Math.random() - 0.7) * 40,
          r: 3 + Math.random() * 5, l: m, m: m, h: HUES[(Math.random() * HUES.length) | 0],
          q: Math.random() * 1.57, w: (Math.random() - 0.5) * 3 });
      }
      loop();
    }, { passive: true });
    d.addEventListener('visibilitychange', function () { last = 0; if (S.length) loop(); });
    w.addEventListener('resize', size);
    w.addEventListener('beforeprint', function () { cv.style.display = 'none'; });
    w.addEventListener('afterprint', function () { cv.style.display = ''; });
    size();
  })();
})();
