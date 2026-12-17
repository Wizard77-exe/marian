/* ==========================================================================
   SAS CMS — Interaction layer
   Theme engine, preloader, reveals, tilt, magnetic controls, popovers,
   toasts, confirmation dialogs, loading states, and page transitions.
   ========================================================================== */
(function () {
  'use strict';

  var root = document.documentElement;
  var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var THEMES = ['obsidian', 'cyan', 'purple', 'blue', 'pink'];
  var MODES = ['dark', 'light'];

  function $(sel, ctx) { return (ctx || document).querySelector(sel); }
  function $$(sel, ctx) { return Array.prototype.slice.call((ctx || document).querySelectorAll(sel)); }
  function store(key, value) {
    try { localStorage.setItem(key, value); } catch (e) { /* private mode */ }
  }
  function load(key) {
    try { return localStorage.getItem(key); } catch (e) { return null; }
  }

  /* ---------------------------------------------------------------- Theme */
  function paintThemeControls() {
    var theme = root.dataset.theme || 'obsidian';
    var mode = root.dataset.mode || 'dark';
    $$('[data-set-theme]').forEach(function (btn) {
      btn.classList.toggle('is-active', btn.dataset.setTheme === theme);
      btn.setAttribute('aria-pressed', btn.dataset.setTheme === theme ? 'true' : 'false');
    });
    $$('[data-toggle-mode]').forEach(function (btn) {
      var use = btn.querySelector('use');
      if (use) use.setAttribute('href', mode === 'dark' ? '#i-sun' : '#i-moon');
      btn.setAttribute('aria-label', mode === 'dark' ? 'Switch to light mode' : 'Switch to dark mode');
      btn.title = mode === 'dark' ? 'Light mode' : 'Dark mode';
    });
    var meta = document.querySelector('meta[name="theme-color"]');
    if (meta) {
      var bg = getComputedStyle(root).getPropertyValue('--bg').trim();
      if (bg) meta.setAttribute('content', bg);
    }
  }

  function setTheme(theme, mode, animate) {
    if (THEMES.indexOf(theme) === -1) theme = 'obsidian';
    if (MODES.indexOf(mode) === -1) mode = 'dark';

    var commit = function () {
      root.dataset.theme = theme;
      root.dataset.mode = mode;
      paintThemeControls();
      document.dispatchEvent(new CustomEvent('sas:theme', { detail: { theme: theme, mode: mode } }));
    };

    if (animate && !reduce && document.startViewTransition) {
      document.startViewTransition(commit);
    } else {
      commit();
    }
    store('sas-theme', theme);
    store('sas-mode', mode);
  }

  paintThemeControls();

  document.addEventListener('click', function (e) {
    var themeBtn = e.target.closest('[data-set-theme]');
    if (themeBtn) {
      setTheme(themeBtn.dataset.setTheme, root.dataset.mode || 'dark', true);
      return;
    }
    var modeBtn = e.target.closest('[data-toggle-mode]');
    if (modeBtn) {
      setTheme(root.dataset.theme || 'obsidian', (root.dataset.mode || 'dark') === 'dark' ? 'light' : 'dark', true);
    }
  });

  /* ------------------------------------------------------------ Preloader */
  var preloader = document.getElementById('preloader');
  if (preloader) {
    var bar = preloader.querySelector('.loader-bar span');
    var pct = preloader.querySelector('.loader-pct');
    var progress = 6;
    var finished = false;

    var tick = setInterval(function () {
      progress = Math.min(progress + Math.random() * 16, 92);
      if (bar) bar.style.width = progress + '%';
      if (pct) pct.textContent = String(Math.round(progress)).padStart(2, '0') + '%';
    }, 210);

    var finish = function () {
      if (finished) return;
      finished = true;
      clearInterval(tick);
      if (bar) bar.style.width = '100%';
      if (pct) pct.textContent = '100%';
      setTimeout(function () {
        preloader.classList.add('done');
        document.body.classList.add('is-loaded');
        setTimeout(function () { if (preloader.parentNode) preloader.parentNode.removeChild(preloader); }, 900);
      }, 320);
    };

    if (document.readyState === 'complete') setTimeout(finish, 280);
    else window.addEventListener('load', function () { setTimeout(finish, 220); });
    setTimeout(finish, 3400);
  }

  /* --------------------------------------------------------------- Reveal */
  var revealItems = $$('[data-reveal]');
  revealItems.forEach(function (el) {
    var group = el.closest('[data-stagger]');
    if (group) {
      var siblings = $$('[data-reveal]', group);
      var index = siblings.indexOf(el);
      el.style.setProperty('--reveal-delay', (index * 80) + 'ms');
    } else if (el.dataset.delay) {
      el.style.setProperty('--reveal-delay', el.dataset.delay + 'ms');
    }
  });

  if ('IntersectionObserver' in window) {
    var revealObserver = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (entry.isIntersecting) {
          entry.target.classList.add('in');
          revealObserver.unobserve(entry.target);
        }
      });
    }, { threshold: 0.1, rootMargin: '0px 0px -6% 0px' });
    revealItems.forEach(function (el) { revealObserver.observe(el); });
  } else {
    revealItems.forEach(function (el) { el.classList.add('in'); });
  }

  /* ---------------------------------------------------------------- Count */
  function animateCount(el) {
    var target = parseFloat(el.dataset.count || '0');
    var decimals = parseInt(el.dataset.decimals || '0', 10);
    var duration = parseInt(el.dataset.countDuration || '1400', 10);
    var prefix = el.dataset.countPrefix || '';
    var suffix = el.dataset.countSuffix || '';
    var start = null;

    function frame(ts) {
      if (start === null) start = ts;
      var p = Math.min((ts - start) / duration, 1);
      var eased = 1 - Math.pow(1 - p, 3);
      var value = target * eased;
      el.textContent = prefix + value.toLocaleString('en-US', {
        minimumFractionDigits: decimals,
        maximumFractionDigits: decimals
      }) + suffix;
      if (p < 1) requestAnimationFrame(frame);
      else el.textContent = prefix + target.toLocaleString('en-US', {
        minimumFractionDigits: decimals,
        maximumFractionDigits: decimals
      }) + suffix;
    }
    requestAnimationFrame(frame);
  }

  var counters = $$('[data-count]');
  if (reduce) {
    counters.forEach(function (el) { el.textContent = parseFloat(el.dataset.count).toLocaleString('en-US'); });
  } else if ('IntersectionObserver' in window) {
    var countObserver = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (entry.isIntersecting) {
          animateCount(entry.target);
          countObserver.unobserve(entry.target);
        }
      });
    }, { threshold: 0.4 });
    counters.forEach(function (el) { countObserver.observe(el); });
  } else {
    counters.forEach(animateCount);
  }

  /* ----------------------------------------------------------------- Tilt */
  if (!reduce && window.matchMedia('(hover: hover)').matches) {
    $$('[data-tilt]').forEach(function (el) {
      var max = parseFloat(el.dataset.tiltMax || '7');
      var raf = null;
      el.addEventListener('pointermove', function (e) {
        if (e.pointerType === 'touch') return;
        var rect = el.getBoundingClientRect();
        var px = (e.clientX - rect.left) / rect.width - 0.5;
        var py = (e.clientY - rect.top) / rect.height - 0.5;
        if (raf) cancelAnimationFrame(raf);
        raf = requestAnimationFrame(function () {
          el.classList.add('is-tilting');
          el.style.transform = 'perspective(1200px) rotateX(' + (-py * max).toFixed(2) + 'deg) rotateY(' +
            (px * max).toFixed(2) + 'deg) translateY(-4px)';
        });
      });
      el.addEventListener('pointerleave', function () {
        if (raf) cancelAnimationFrame(raf);
        el.classList.remove('is-tilting');
        el.style.transform = '';
      });
    });

    /* Magnetic controls */
    $$('[data-magnetic]').forEach(function (el) {
      var strength = parseFloat(el.dataset.magnetic || '6');
      el.addEventListener('pointermove', function (e) {
        if (e.pointerType === 'touch') return;
        var rect = el.getBoundingClientRect();
        var x = (e.clientX - rect.left - rect.width / 2) / (rect.width / 2);
        var y = (e.clientY - rect.top - rect.height / 2) / (rect.height / 2);
        el.classList.add('is-magnet');
        el.style.transform = 'translate(' + (x * strength) + 'px,' + (y * strength) + 'px)';
      });
      el.addEventListener('pointerleave', function () {
        el.classList.remove('is-magnet');
        el.style.transform = '';
      });
    });
  }

  /* ------------------------------------------------- Cursor & scroll light */
  var cursorRaf = null;
  var px = window.innerWidth / 2, py = window.innerHeight * 0.3;
  window.addEventListener('pointermove', function (e) {
    if (e.pointerType === 'touch') return;
    px = e.clientX; py = e.clientY;
    if (cursorRaf) return;
    cursorRaf = requestAnimationFrame(function () {
      root.style.setProperty('--mx', px + 'px');
      root.style.setProperty('--my', py + 'px');
      cursorRaf = null;
    });
  }, { passive: true });

  var head = $('.site-head');
  var scrollFill = $('.scroll-line span');
  var parallaxItems = $$('[data-parallax]');

  function onScroll() {
    var y = window.scrollY || 0;
    if (head) head.classList.toggle('is-stuck', y > 12);
    if (scrollFill) {
      var max = document.documentElement.scrollHeight - window.innerHeight;
      scrollFill.style.width = (max > 0 ? Math.min((y / max) * 100, 100) : 0) + '%';
    }
    if (!reduce) {
      parallaxItems.forEach(function (el) {
        var speed = parseFloat(el.dataset.parallax || '0.08');
        el.style.transform = 'translate3d(0,' + (y * speed).toFixed(1) + 'px,0)';
      });
    }
  }
  window.addEventListener('scroll', onScroll, { passive: true });
  onScroll();

  /* --------------------------------------------------------------- Popover */
  function closePopovers(except) {
    $$('.popover.is-open').forEach(function (p) {
      if (p !== except) {
        p.classList.remove('is-open');
        var trigger = $('[data-popover="' + p.id + '"]');
        if (trigger) trigger.setAttribute('aria-expanded', 'false');
      }
    });
  }

  document.addEventListener('click', function (e) {
    var trigger = e.target.closest('[data-popover]');
    if (trigger) {
      e.preventDefault();
      e.stopPropagation();
      var panel = document.getElementById(trigger.dataset.popover);
      if (!panel) return;
      var willOpen = !panel.classList.contains('is-open');
      closePopovers(panel);
      panel.classList.toggle('is-open', willOpen);
      trigger.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
      return;
    }
    if (!e.target.closest('.popover')) closePopovers(null);
  });

  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
      closePopovers(null);
      root.classList.remove('nav-open');
      document.body.classList.remove('nav-open');
    }
  });

  /* --------------------------------------------------------------- Sidebar */
  var railBtn = $('[data-rail-toggle]');
  if (railBtn) {
    railBtn.addEventListener('click', function () {
      var next = root.dataset.rail === '1' ? '0' : '1';
      root.dataset.rail = next;
      store('sas-rail', next);
      document.dispatchEvent(new CustomEvent('sas:rail'));
    });
  }

  $$('[data-nav-toggle]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      root.classList.toggle('nav-open');
      document.body.classList.toggle('nav-open');
    });
  });
  var scrim = $('.nav-scrim');
  if (scrim) {
    scrim.addEventListener('click', function () {
      root.classList.remove('nav-open');
      document.body.classList.remove('nav-open');
    });
  }

  /* ---------------------------------------------------------------- Toasts */
  var toastStack = $('.toast-stack');
  if (!toastStack) {
    toastStack = document.createElement('div');
    toastStack.className = 'toast-stack';
    document.body.appendChild(toastStack);
  }

  var ICONS = { success: 'check-circle', error: 'x-circle', warning: 'alert', info: 'info' };

  function toast(message, type, title) {
    type = type || 'info';
    var el = document.createElement('div');
    el.className = 'toast';
    el.dataset.type = type;
    el.setAttribute('role', 'status');

    var iconSvg = '<svg class="ico" width="18" height="18" aria-hidden="true"><use href="#i-' + (ICONS[type] || 'info') + '"></use></svg>';
    el.insertAdjacentHTML('afterbegin', iconSvg);

    var body = document.createElement('div');
    body.className = 'toast-body';
    if (title) {
      var titleEl = document.createElement('div');
      titleEl.className = 'toast-title';
      titleEl.textContent = title;
      body.appendChild(titleEl);
    }
    var textEl = document.createElement('div');
    textEl.textContent = message;
    body.appendChild(textEl);
    el.appendChild(body);

    var close = document.createElement('button');
    close.className = 'toast-close';
    close.setAttribute('aria-label', 'Dismiss');
    close.innerHTML = '<svg class="ico" width="14" height="14" aria-hidden="true"><use href="#i-x"></use></svg>';
    el.appendChild(close);
    toastStack.appendChild(el);

    var dismiss = function () {
      if (el.classList.contains('is-out')) return;
      el.classList.add('is-out');
      setTimeout(function () { if (el.parentNode) el.parentNode.removeChild(el); }, 380);
    };
    close.addEventListener('click', dismiss);
    setTimeout(dismiss, 4600);
  }
  window.sasToast = toast;

  var flashData = document.getElementById('flash-data');
  if (flashData) {
    try {
      var items = JSON.parse(flashData.textContent);
      items.forEach(function (item, i) {
        setTimeout(function () {
          toast(item.message, item.type === 'ok' ? 'success' : (item.type === 'error' ? 'error' : item.type));
        }, 500 + i * 180);
      });
    } catch (err) { /* ignore malformed flash payload */ }
  }

  /* --------------------------------------------------------- Confirmation */
  var confirmDialog = null;

  function buildConfirm() {
    var dlg = document.createElement('dialog');
    dlg.className = 'modal';
    dlg.innerHTML =
      '<div class="modal-card">' +
      '  <div class="modal-head">' +
      '    <div class="modal-ico"><svg class="ico" width="22" height="22"><use href="#i-alert"></use></svg></div>' +
      '    <div><div class="modal-title" data-title>Confirm action</div>' +
      '    <div class="modal-text" data-text></div></div>' +
      '  </div>' +
      '  <div class="modal-actions">' +
      '    <button class="btn" data-cancel type="button">Cancel</button>' +
      '    <button class="btn btn-primary" data-ok type="button">Confirm</button>' +
      '  </div>' +
      '</div>';
    document.body.appendChild(dlg);
    return dlg;
  }

  function askConfirm(text, title, okLabel) {
    return new Promise(function (resolve) {
      if (!confirmDialog) confirmDialog = buildConfirm();
      confirmDialog.querySelector('[data-title]').textContent = title || 'Confirm action';
      confirmDialog.querySelector('[data-text]').textContent = text;
      confirmDialog.querySelector('[data-ok]').textContent = okLabel || 'Confirm';
      var settled = false;
      function done(result) {
        if (settled) return;
        settled = true;
        if (confirmDialog.open) confirmDialog.close();
        resolve(result);
      }
      confirmDialog.querySelector('[data-ok]').onclick = function () { done(true); };
      confirmDialog.querySelector('[data-cancel]').onclick = function () { done(false); };
      confirmDialog.oncancel = function (e) { e.preventDefault(); done(false); };
      if (typeof confirmDialog.showModal === 'function') confirmDialog.showModal();
      else done(window.confirm(text));
    });
  }
  window.sasConfirm = askConfirm;

  $$('form[data-confirm]').forEach(function (form) {
    form.addEventListener('submit', function (e) {
      if (form.dataset.confirmed === '1') return;
      e.preventDefault();
      askConfirm(form.dataset.confirm, form.dataset.confirmTitle || 'Please confirm', form.dataset.confirmOk || 'Continue').then(function (ok) {
        if (ok) {
          form.dataset.confirmed = '1';
          if (typeof form.requestSubmit === 'function') form.requestSubmit();
          else form.submit();
        }
      });
    });
  });

  /* --------------------------------------------------------- Submit locking */
  $$('form').forEach(function (form) {
    form.addEventListener('submit', function () {
      var btn = form.querySelector('[data-lock-button]') || form.querySelector('button[type="submit"]');
      if (btn && !btn.classList.contains('is-loading')) {
        btn.classList.add('is-loading');
        btn.setAttribute('aria-busy', 'true');
      }
    });
  });

  /* -------------------------------------------------------- Password toggle */
  $$('[data-password-toggle]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var field = btn.closest('.auth-field, .input-icon, .field');
      var input = field ? field.querySelector('input') : null;
      if (!input) return;
      var show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      var use = btn.querySelector('use');
      if (use) use.setAttribute('href', show ? '#i-eye' : '#i-eye');
      btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
    });
  });

  /* -------------------------------------------------------- Demo account fill */
  $$('[data-demo-user]').forEach(function (chip) {
    chip.addEventListener('click', function () {
      var user = document.getElementById('username');
      var pass = document.getElementById('password');
      if (user) { user.value = chip.dataset.demoUser; user.dispatchEvent(new Event('input', { bubbles: true })); }
      if (pass) { pass.value = chip.dataset.demoPass; pass.dispatchEvent(new Event('input', { bubbles: true })); }
      if (pass) pass.focus();
      toast('Credentials filled for ' + chip.dataset.demoUser + '.', 'info');
    });
  });

  /* ----------------------------------------------------------- File inputs */
  $$('input[type="file"][data-file]').forEach(function (input) {
    var label = document.querySelector('[data-file-name="' + input.dataset.file + '"]');
    var drop = input.closest('.file-drop');
    input.addEventListener('change', function () {
      if (!label) return;
      var names = Array.prototype.map.call(input.files, function (f) { return f.name; });
      label.textContent = names.length ? names.join(', ') : 'No file selected';
      if (drop) drop.classList.toggle('is-drag', false);
    });
    if (drop) {
      ['dragenter', 'dragover'].forEach(function (ev) {
        drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('is-drag'); });
      });
      ['dragleave', 'drop'].forEach(function (ev) {
        drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.remove('is-drag'); });
      });
    }
  });

  /* -------------------------------------------------------- Page transition */
  var routeProgress = document.querySelector('.route-progress');
  document.addEventListener('click', function (e) {
    var link = e.target.closest('a');
    if (!link) return;
    var href = link.getAttribute('href');
    if (!href || href.charAt(0) === '#' || link.target === '_blank' || link.hasAttribute('download')) return;
    if (link.dataset.noTransition !== undefined) return;
    if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0) return;
    if (link.host && link.host !== window.location.host) return;
    if (!/\.php(\?|$)/.test(link.pathname)) return;

    document.body.classList.add('is-leaving');
    if (routeProgress) {
      routeProgress.classList.add('is-active');
      routeProgress.style.transform = 'scaleX(0)';
    }
  });

  window.addEventListener('pageshow', function () {
    document.body.classList.remove('is-leaving');
    if (routeProgress) routeProgress.classList.remove('is-active');
  });

  /* -------------------------------------------------------------- Shortcuts */
  document.addEventListener('keydown', function (e) {
    if (e.key === '/' && !/input|textarea|select/i.test((document.activeElement || {}).tagName || '')) {
      var search = document.querySelector('[data-quick-search]');
      if (search) { e.preventDefault(); search.focus(); }
    }
  });
})();
