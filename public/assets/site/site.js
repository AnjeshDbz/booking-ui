/* Copied unchanged from the In A Swank Way! website (assets/main.js). */
/* In A Swank Way! — site interactions
   Parallax hero, scroll-reactive marquee, showreel zoom, fade-up reveals,
   count-up stats, expanding service tiles, draggable stickers, labelled cursor.
   Respects prefers-reduced-motion. No dependencies. */
(function () {
  var w = window, d = document;
  var mm = function (q) { return !!(w.matchMedia && w.matchMedia(q).matches); };
  var reduced = mm('(prefers-reduced-motion: reduce)');
  var fine = mm('(pointer: fine)');
  var $ = function (name) { return d.querySelector('[data-ref="' + name + '"]'); };
  var root = $('root') || d.body;
  var bg = $('bg'), fg = $('fg'), marq = $('marq'), reel = $('reel'), reelIn = $('reelIn');
  var cur = $('cur'), curTxt = $('curTxt'), stats = $('stats');

  /* Fade-up reveals */
  root.classList.add('js');
  var rv = Array.prototype.slice.call(d.querySelectorAll('.rv'));
  if (reduced || !('IntersectionObserver' in w)) {
    rv.forEach(function (e) { e.classList.add('in'); });
  } else {
    var rio = new IntersectionObserver(function (es) {
      es.forEach(function (x) { if (x.isIntersecting) { x.target.classList.add('in'); rio.unobserve(x.target); } });
    }, { threshold: 0.12 });
    rv.forEach(function (e) { rio.observe(e); });
  }

  /* Count-up stats */
  var counters = Array.prototype.slice.call(d.querySelectorAll('[data-count]'));
  if (counters.length && !reduced) {
    counters.forEach(function (c) { c.textContent = '0'; });
    var run = function () {
      var t0 = performance.now();
      var step = function (t) {
        var p = Math.min(1, (t - t0) / 1300), e = 1 - Math.pow(1 - p, 3);
        counters.forEach(function (c) { c.textContent = Math.round(Number(c.getAttribute('data-count')) * e); });
        if (p < 1) requestAnimationFrame(step);
      };
      requestAnimationFrame(step);
    };
    if ('IntersectionObserver' in w && stats) {
      var io = new IntersectionObserver(function (es) {
        if (es.some(function (x) { return x.isIntersecting; })) { io.disconnect(); run(); }
      }, { threshold: 0.3 });
      io.observe(stats);
    } else { run(); }
  }

  /* Service tiles: hover to open on desktop, tap to toggle on touch */
  var tiles = Array.prototype.slice.call(d.querySelectorAll('[data-tile]'));
  var openTile = function (i) {
    tiles.forEach(function (t) {
      var on = Number(t.getAttribute('data-tile')) === i;
      t.classList.toggle('open', on);
      t.setAttribute('aria-expanded', on ? 'true' : 'false');
    });
  };
  tiles.forEach(function (t) {
    var i = Number(t.getAttribute('data-tile'));
    t.addEventListener('mouseenter', function () { if (fine) openTile(i); });
    t.addEventListener('click', function () { openTile(!fine && t.classList.contains('open') ? -1 : i); });
  });

  /* Draggable stickers */
  Array.prototype.slice.call(d.querySelectorAll('.sk')).forEach(function (el) {
    var drag = null;
    el.addEventListener('pointerdown', function (e) {
      if (el.setPointerCapture) el.setPointerCapture(e.pointerId);
      drag = { sx: e.clientX, sy: e.clientY, ox: Number(el.dataset.x || 0), oy: Number(el.dataset.y || 0) };
      el.classList.add('grab');
      e.preventDefault();
    });
    el.addEventListener('pointermove', function (e) {
      if (!drag) return;
      var x = drag.ox + e.clientX - drag.sx, y = drag.oy + e.clientY - drag.sy;
      el.dataset.x = x; el.dataset.y = y;
      el.style.transform = 'translate(' + x + 'px,' + y + 'px)';
    });
    var end = function () { if (drag) { el.classList.remove('grab'); drag = null; } };
    el.addEventListener('pointerup', end);
    el.addEventListener('pointercancel', end);
  });

  /* Parallax, marquee velocity, showreel zoom */
  var mx = 0, my = 0, mpos = 0, vel = 0, dir = 1, lastY = w.scrollY || 0;
  if (!reduced) {
    var loop = function () {
      var y = w.scrollY || 0, dy = y - lastY;
      lastY = y;
      if (dy) dir = dy > 0 ? 1 : -1;
      vel = vel * 0.9 + Math.min(Math.abs(dy), 80) * 0.1;
      if (marq) {
        var half = marq.scrollWidth / 2;
        mpos -= (0.7 + vel * 0.9) * dir;
        if (half) { if (mpos <= -half) mpos += half; if (mpos > 0) mpos -= half; }
        marq.style.transform = 'translate3d(' + mpos + 'px,0,0)';
      }
      if (bg) bg.style.transform = 'translate3d(' + mx + 'px,' + (y * 0.25 + my) + 'px,0)';
      if (fg) fg.style.transform = 'translate3d(0,' + (y * -0.05) + 'px,0)';
      if (reel && reelIn) {
        var r = reel.getBoundingClientRect();
        var p = Math.max(0, Math.min(1, (w.innerHeight - r.top) / (w.innerHeight + r.height)));
        reelIn.style.transform = 'scale(' + (1.12 - 0.12 * p).toFixed(4) + ')';
      }
      requestAnimationFrame(loop);
    };
    requestAnimationFrame(loop);
  }

  /* Custom cursor (desktop only) */
  w.addEventListener('mousemove', function (e) {
    if (!reduced) {
      mx = (e.clientX / w.innerWidth - 0.5) * -18;
      my = (e.clientY / w.innerHeight - 0.5) * -18;
    }
    if (!fine || !cur) return;
    cur.style.transform = 'translate3d(' + e.clientX + 'px,' + e.clientY + 'px,0)';
    cur.classList.add('on');
    var t = e.target, lab = t && t.closest ? t.closest('[data-cursor]') : null;
    if (lab) {
      if (curTxt) curTxt.textContent = lab.getAttribute('data-cursor');
      cur.classList.add('lab'); cur.classList.remove('big');
    } else {
      cur.classList.remove('lab');
      cur.classList.toggle('big', !!(t && t.closest && t.closest('a,button,summary,label')));
    }
  }, { passive: true });
  d.addEventListener('mouseleave', function () { if (cur) cur.classList.remove('on'); });
})();
