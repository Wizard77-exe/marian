/* ==========================================================================
   SAS CMS — Ambient environment
   A restrained particle field with parallax, cursor light and luminous dust.
   Density is declared per page with <body data-ambient="cinematic|calm|off">.
   ========================================================================== */
(function () {
  'use strict';

  var canvas = document.getElementById('ambient');
  if (!canvas) return;

  var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var mode = document.body.getAttribute('data-ambient') || 'cinematic';
  if (mode === 'off') { canvas.style.display = 'none'; return; }

  var ctx = canvas.getContext('2d');
  var dpr = 1, W = 0, H = 0;
  var particles = [];
  var pointer = { x: -9999, y: -9999 };
  var scrollY = window.scrollY || 0;
  var running = true;
  var palette = { a: [120, 230, 255], b: [160, 120, 255], c: [255, 140, 200] };

  function readPalette() {
    var cs = getComputedStyle(document.documentElement);
    function rgb(name, fallback) {
      var v = cs.getPropertyValue(name).trim();
      if (!v) return fallback;
      var parts = v.split(',').map(function (n) { return parseInt(n, 10); });
      return parts.length >= 3 ? parts.slice(0, 3) : fallback;
    }
    palette.a = rgb('--accent-rgb', palette.a);
    palette.b = rgb('--accent-2-rgb', palette.b);
    palette.c = rgb('--accent-3-rgb', palette.c);
  }

  function build() {
    var base = mode === 'cinematic' ? 110 : 44;
    var count = Math.max(24, Math.min(base, Math.round((W * H) / 15000)));
    particles = [];
    for (var i = 0; i < count; i++) {
      particles.push({
        x: Math.random() * W,
        y: Math.random() * H,
        z: 0.25 + Math.random() * 0.75,
        r: 0.4 + Math.random() * 1.5,
        vx: (Math.random() - 0.5) * 0.16,
        vy: -(0.05 + Math.random() * 0.2),
        tw: Math.random() * Math.PI * 2,
        tws: 0.4 + Math.random() * 1.4,
        c: Math.random() > 0.72 ? 'b' : (Math.random() > 0.9 ? 'c' : 'a')
      });
    }
  }

  function resize() {
    dpr = Math.min(window.devicePixelRatio || 1, 2);
    W = window.innerWidth;
    H = window.innerHeight;
    canvas.width = Math.floor(W * dpr);
    canvas.height = Math.floor(H * dpr);
    canvas.style.width = W + 'px';
    canvas.style.height = H + 'px';
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    build();
    if (reduce) draw(0);
  }

  function line(a, b) {
    var dx = a.x - b.x, dy = a.y - b.y;
    return Math.sqrt(dx * dx + dy * dy);
  }

  function draw(t) {
    ctx.clearRect(0, 0, W, H);
    var px = pointer.x, py = pointer.y;
    var scrollDrift = (scrollY * 0.04) % H;

    for (var i = 0; i < particles.length; i++) {
      var p = particles[i];
      if (!reduce) {
        p.x += p.vx + Math.sin((t * 0.0002) + p.tw) * 0.06;
        p.y += p.vy;
        p.tw += 0.012 * p.tws;
        if (p.y < -20) { p.y = H + 20; p.x = Math.random() * W; }
        if (p.x < -20) p.x = W + 20;
        if (p.x > W + 20) p.x = -20;
      }
      var drawY = p.y - scrollDrift * p.z;
      if (drawY < -30) drawY += H;

      // Cursor parallax
      var dxp = px - p.x, dyp = py - p.y;
      var dist = Math.sqrt(dxp * dxp + dyp * dyp);
      var mx = 0, my = 0;
      if (dist < 240 && dist > 0) {
        var force = (1 - dist / 240) * 18 * p.z;
        mx = (dxp / dist) * force;
        my = (dyp / dist) * force;
      }

      var twinkle = 0.45 + Math.sin(p.tw) * 0.32;
      var col = palette[p.c] || palette.a;
      var alpha = twinkle * (0.28 + p.z * 0.5);
      var radius = p.r * (0.8 + p.z * 0.7);

      ctx.beginPath();
      ctx.fillStyle = 'rgba(' + col[0] + ',' + col[1] + ',' + col[2] + ',' + alpha.toFixed(3) + ')';
      ctx.shadowColor = 'rgba(' + col[0] + ',' + col[1] + ',' + col[2] + ',0.55)';
      ctx.shadowBlur = 8 * p.z;
      ctx.arc(p.x + mx, drawY + my, radius, 0, Math.PI * 2);
      ctx.fill();

      p._dx = p.x + mx;
      p._dy = drawY + my;
    }
    ctx.shadowBlur = 0;

    // Constellation threads
    if (mode === 'cinematic') {
      for (var j = 0; j < particles.length; j++) {
        for (var k = j + 1; k < particles.length; k++) {
          var a = particles[j], b = particles[k];
          if (a._dy === undefined || b._dy === undefined) continue;
          var d = line({ x: a._dx, y: a._dy }, { x: b._dx, y: b._dy });
          if (d < 104) {
            var al = (1 - d / 104) * 0.10 * Math.min(a.z, b.z);
            ctx.strokeStyle = 'rgba(' + palette.a[0] + ',' + palette.a[1] + ',' + palette.a[2] + ',' + al.toFixed(3) + ')';
            ctx.lineWidth = 0.6;
            ctx.beginPath();
            ctx.moveTo(a._dx, a._dy);
            ctx.lineTo(b._dx, b._dy);
            ctx.stroke();
          }
        }
      }
    }

    // Soft pointer halo
    if (px > -100) {
      var g = ctx.createRadialGradient(px, py, 0, px, py, 210);
      g.addColorStop(0, 'rgba(' + palette.a[0] + ',' + palette.a[1] + ',' + palette.a[2] + ',0.055)');
      g.addColorStop(1, 'rgba(' + palette.a[0] + ',' + palette.a[1] + ',' + palette.a[2] + ',0)');
      ctx.fillStyle = g;
      ctx.beginPath();
      ctx.arc(px, py, 210, 0, Math.PI * 2);
      ctx.fill();
    }
  }

  function loop(t) {
    if (!running) return;
    draw(t);
    requestAnimationFrame(loop);
  }

  var resizeTimer;
  window.addEventListener('resize', function () {
    clearTimeout(resizeTimer);
    resizeTimer = setTimeout(resize, 160);
  }, { passive: true });

  window.addEventListener('scroll', function () { scrollY = window.scrollY || 0; }, { passive: true });

  window.addEventListener('pointermove', function (e) {
    if (e.pointerType === 'touch') return;
    pointer.x = e.clientX;
    pointer.y = e.clientY;
  }, { passive: true });

  document.addEventListener('mouseleave', function () { pointer.x = -9999; pointer.y = -9999; });
  document.addEventListener('sas:theme', readPalette);

  document.addEventListener('visibilitychange', function () {
    if (document.hidden) { running = false; }
    else if (!reduce) { running = true; requestAnimationFrame(loop); }
  });

  readPalette();
  resize();
  if (!reduce) requestAnimationFrame(loop); else draw(0);
})();
