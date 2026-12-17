/* ==========================================================================
   SAS CMS — Chart renderer
   Hand-drawn SVG area charts, donut distributions, sparklines and bars.
   No chart library: every pixel is ours, and every entrance is animated.
   ========================================================================== */
(function () {
  'use strict';

  var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  function css(name, fallback) {
    var v = getComputedStyle(document.documentElement).getPropertyValue(name).trim();
    return v || fallback;
  }

  /* Resolve theme variables like var(--ok) so SVG presentation attributes work. */
  function paint(value, fallback) {
    if (typeof value !== 'string') return fallback;
    var match = value.match(/^var\((--[\w-]+)\)$/);
    if (!match) return value || fallback;
    return css(match[1], fallback);
  }

  function parse(el) {
    try { return JSON.parse(el.dataset.series || '{}'); } catch (e) { return {}; }
  }

  function smoothPath(pts) {
    if (!pts.length) return '';
    if (pts.length === 1) return 'M' + pts[0][0] + ',' + pts[0][1];
    var d = 'M' + pts[0][0] + ',' + pts[0][1];
    for (var i = 0; i < pts.length - 1; i++) {
      var p0 = pts[i - 1] || pts[i];
      var p1 = pts[i];
      var p2 = pts[i + 1];
      var p3 = pts[i + 2] || p2;
      var c1x = p1[0] + (p2[0] - p0[0]) / 6;
      var c1y = p1[1] + (p2[1] - p0[1]) / 6;
      var c2x = p2[0] - (p3[0] - p1[0]) / 6;
      var c2y = p2[1] - (p3[1] - p1[1]) / 6;
      d += ' C' + c1x.toFixed(1) + ',' + c1y.toFixed(1) + ' ' + c2x.toFixed(1) + ',' +
        c2y.toFixed(1) + ' ' + p2[0].toFixed(1) + ',' + p2[1].toFixed(1);
    }
    return d;
  }

  /* --------------------------------------------------------------- Area */
  function renderArea(el) {
    var data = parse(el);
    var values = (data.values || []).map(Number);
    var labels = data.labels || [];
    if (!values.length) {
      el.innerHTML = '<div class="chart-empty">No activity recorded yet</div>';
      return;
    }

    var W = Math.max(280, el.clientWidth);
    var H = Math.max(170, el.clientHeight);
    var pad = { l: 30, r: 12, t: 16, b: 26 };
    var max = Math.max.apply(null, values.concat([1]));
    max = max * 1.18;
    var stepX = (W - pad.l - pad.r) / Math.max(1, values.length - 1);

    var pts = values.map(function (v, i) {
      return [pad.l + i * stepX, H - pad.b - (v / max) * (H - pad.t - pad.b)];
    });

    var accent = css('--accent', '#2ee6ff');
    var accent2 = css('--accent-3', '#a5f3fc');
    var gid = 'ag' + Math.random().toString(36).slice(2, 8);

    var grid = '';
    for (var g = 0; g <= 3; g++) {
      var gy = pad.t + ((H - pad.t - pad.b) / 3) * g;
      var val = Math.round(max - (max / 3) * g);
      grid += '<line class="chart-grid-line" x1="' + pad.l + '" y1="' + gy + '" x2="' + (W - pad.r) + '" y2="' + gy + '"/>';
      grid += '<text class="chart-axis-label" x="' + (pad.l - 8) + '" y="' + (gy + 3) + '" text-anchor="end">' + val + '</text>';
    }

    var labelStep = Math.ceil(labels.length / Math.max(3, Math.floor(W / 90)));
    var xlabels = labels.map(function (lab, i) {
      if (i % labelStep !== 0 && i !== labels.length - 1) return '';
      return '<text class="chart-axis-label" x="' + pts[i][0] + '" y="' + (H - 8) + '" text-anchor="middle">' + lab + '</text>';
    }).join('');

    var linePath = smoothPath(pts);
    var areaPath = linePath + ' L' + pts[pts.length - 1][0] + ',' + (H - pad.b) +
      ' L' + pts[0][0] + ',' + (H - pad.b) + ' Z';

    var dots = pts.map(function (p) {
      return '<circle class="chart-dot" cx="' + p[0] + '" cy="' + p[1] + '" r="3" stroke="' + accent + '"/>';
    }).join('');

    el.innerHTML =
      '<svg viewBox="0 0 ' + W + ' ' + H + '" width="100%" height="100%" role="img" aria-label="Announcement activity trend">' +
      '<defs><linearGradient id="' + gid + '" x1="0" y1="0" x2="0" y2="1">' +
      '<stop offset="0%" stop-color="' + accent + '" stop-opacity=".32"/>' +
      '<stop offset="55%" stop-color="' + accent + '" stop-opacity=".10"/>' +
      '<stop offset="100%" stop-color="' + accent + '" stop-opacity="0"/>' +
      '</linearGradient></defs>' +
      grid +
      '<path class="chart-area" d="' + areaPath + '" fill="url(#' + gid + ')"/>' +
      '<path class="chart-line" d="' + linePath + '" stroke="' + accent + '"/>' +
      '<path class="chart-line" d="' + linePath + '" stroke="' + accent2 + '" stroke-width=".7" opacity=".55"/>' +
      dots + xlabels +
      '<circle class="chart-last" cx="' + pts[pts.length - 1][0] + '" cy="' + pts[pts.length - 1][1] + '" r="4.5" fill="' + accent + '"/>' +
      '</svg>';

    var line = el.querySelector('.chart-line');
    if (line && !reduce) {
      var len = line.getTotalLength ? line.getTotalLength() : 1200;
      line.style.strokeDasharray = len;
      line.style.strokeDashoffset = len;
      line.style.transition = 'stroke-dashoffset 1.5s cubic-bezier(.22,.61,.36,1)';
      requestAnimationFrame(function () {
        requestAnimationFrame(function () { line.style.strokeDashoffset = '0'; });
      });
    }
    el.classList.add('chart-ready');

    /* Hover readout */
    var tip = document.createElement('div');
    tip.className = 'chart-tip';
    tip.innerHTML = '<b></b><span></span>';
    el.appendChild(tip);

    el.addEventListener('mousemove', function (e) {
      var rect = el.getBoundingClientRect();
      var mx = e.clientX - rect.left;
      var idx = Math.round((mx - pad.l) / stepX);
      if (idx < 0 || idx >= values.length) { tip.classList.remove('is-on'); return; }
      var p = pts[idx];
      tip.classList.add('is-on');
      tip.style.left = p[0] + 'px';
      tip.style.top = p[1] + 'px';
      tip.querySelector('b').textContent = values[idx];
      tip.querySelector('span').textContent = labels[idx] || '';
      var lastDot = el.querySelector('.chart-last');
      if (lastDot) {
        lastDot.setAttribute('cx', p[0]);
        lastDot.setAttribute('cy', p[1]);
      }
    });
    el.addEventListener('mouseleave', function () { tip.classList.remove('is-on'); });
  }

  /* --------------------------------------------------------------- Donut */
  function renderDonut(el) {
    var data = parse(el);
    var items = (data.items || []).filter(function (i) { return Number(i.value) > 0; });
    var total = items.reduce(function (sum, i) { return sum + Number(i.value); }, 0);

    var center = el.querySelector('[data-donut-total]');
    if (center) center.textContent = total;

    var svg = el.querySelector('svg');
    if (!svg) return;
    var R = 42, C = 2 * Math.PI * R;
    var offset = 0;
    var html = '<circle class="donut-track" cx="50" cy="50" r="' + R + '" fill="none"/>';

    if (!total) {
      svg.innerHTML = html + '<circle cx="50" cy="50" r="' + R + '" fill="none" stroke="' + css('--surface-3', '#333') + '" stroke-width="13"/>';
      return;
    }

    items.forEach(function (item, i) {
      var fraction = Number(item.value) / total;
      var length = Math.max(0, fraction * C - 2);
      var color = paint(item.color, css('--chart-' + ((i % 4) + 1), css('--accent', '#2ee6ff')));
      html += '<circle class="donut-arc" cx="50" cy="50" r="' + R + '" stroke="' + color + '" ' +
        'stroke-dasharray="0 ' + C + '" data-len="' + length + '" data-off="' + (-offset) + '"/>';
      offset += fraction * C;
    });

    svg.setAttribute('viewBox', '0 0 100 100');
    svg.innerHTML = html;

    requestAnimationFrame(function () {
      var arcs = svg.querySelectorAll('.donut-arc');
      Array.prototype.forEach.call(arcs, function (arc, i) {
        setTimeout(function () {
          arc.setAttribute('stroke-dasharray', arc.dataset.len + ' ' + C);
          arc.setAttribute('stroke-dashoffset', arc.dataset.off);
          arc.style.transition = 'stroke-dasharray 1s cubic-bezier(.16,1,.3,1), stroke-dashoffset 1s cubic-bezier(.16,1,.3,1)';
        }, 120 + i * 110);
      });
    });
  }

  /* --------------------------------------------------------------- Bars */
  function renderBars() {
    var bars = document.querySelectorAll('.bar-fill[data-w]');
    Array.prototype.forEach.call(bars, function (bar, i) {
      var w = bar.dataset.w;
      setTimeout(function () {
        bar.style.width = w;
        bar.closest('.bar-row') && bar.closest('.bar-row').classList.add('is-in');
      }, reduce ? 0 : 120 + i * 60);
    });
  }

  /* ----------------------------------------------------------- Sparklines */
  function renderSpark(el) {
    var data = parse(el);
    var values = (data.values || []).map(Number);
    if (values.length < 2) return;
    var W = Math.max(80, el.clientWidth || 220);
    var H = Math.max(24, el.clientHeight || 34);
    var min = Math.min.apply(null, values);
    var max = Math.max.apply(null, values);
    var span = (max - min) || 1;
    var pts = values.map(function (v, i) {
      return [
        (i / (values.length - 1)) * (W - 4) + 2,
        H - 3 - ((v - min) / span) * (H - 8)
      ];
    });
    var d = smoothPath(pts);
    var color = css('--accent', '#2ee6ff');
    var gid = 'sp' + Math.random().toString(36).slice(2, 8);
    el.innerHTML =
      '<svg viewBox="0 0 ' + W + ' ' + H + '" width="100%" height="100%">' +
      '<defs><linearGradient id="' + gid + '" x1="0" y1="0" x2="0" y2="1">' +
      '<stop offset="0%" stop-color="' + color + '" stop-opacity=".35"/>' +
      '<stop offset="100%" stop-color="' + color + '" stop-opacity="0"/>' +
      '</linearGradient></defs>' +
      '<path d="' + d + ' L' + pts[pts.length - 1][0] + ',' + H + ' L' + pts[0][0] + ',' + H + ' Z" fill="url(#' + gid + ')"/>' +
      '<path d="' + d + '" fill="none" stroke="' + color + '" stroke-width="1.6" stroke-linecap="round"/>' +
      '<circle cx="' + pts[pts.length - 1][0] + '" cy="' + pts[pts.length - 1][1] + '" r="2.4" fill="' + color + '"/>' +
      '</svg>';
  }

  function renderAll() {
    document.querySelectorAll('[data-chart="area"]').forEach(renderArea);
    document.querySelectorAll('[data-chart="donut"]').forEach(renderDonut);
    document.querySelectorAll('[data-spark]').forEach(renderSpark);
    renderBars();
  }

  var timer = null;
  window.addEventListener('resize', function () {
    clearTimeout(timer);
    timer = setTimeout(renderAll, 220);
  });

  document.addEventListener('sas:theme', function () {
    document.querySelectorAll('.chart-tip').forEach(function (t) { t.remove(); });
    renderAll();
  });

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', renderAll);
  } else {
    renderAll();
  }

  window.sasCharts = { renderAll: renderAll };
})();
