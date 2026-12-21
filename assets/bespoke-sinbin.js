/**
 * BEspoke Sport – SIN:Bin section: the phone turns as the page scrolls.
 * Printed by includes/customiser-sinbin.php.
 *
 * 61 frames from Nick's Cinema 4D render (frame 30 = front-on), AVIF, in
 * assets/sinbin-phone/d (computers) and /m (phones). They load only once the
 * section is within 1200px, every 8th frame first so it can turn straight
 * away. Until the first frame arrives (and for anyone who asks for reduced
 * motion or data saving) the still, front-on picture shows instead.
 */
(function () {
  var reduce = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;
  var saver = navigator.connection && navigator.connection.saveData;
  if (reduce || saver || !('IntersectionObserver' in window)) return; /* the still, front-on phone stays */

  Array.prototype.forEach.call(document.querySelectorAll('[data-bsb]'), function (box) {
    var phone = box.querySelector('.bsb__phone');
    var canvas = phone.querySelector('canvas');
    var ctx = canvas.getContext('2d');
    var total = parseInt(box.getAttribute('data-frames'), 10) || 61;
    var ver = box.getAttribute('data-v') ? '?v=' + box.getAttribute('data-v') : '';
    var dir = box.getAttribute('data-bsb') + (matchMedia('(max-width: 767px)').matches ? '/m/' : '/d/');
    var frames = [], started = false, near = false, ticking = false;
    var now = (total - 1) / 2; /* starts front-on, like the still picture it replaces */
    var drawn = -1, last = 0;

    /* Every 8th frame first, then the gaps, so it can turn before everything has arrived. */
    function load() {
      if (started) return;
      started = true;
      var order = [], step, i;
      for (step = 8; step >= 1; step /= 2) for (i = 0; i < total; i += step) if (order.indexOf(i) < 0) order.push(i);
      var next = 0;
      function one() {
        if (next >= order.length) return;
        var n = order[next++], img = new Image();
        img.decoding = 'async';
        img.onload = function () { frames[n] = img; wake(); one(); };
        img.onerror = one;
        img.src = dir + (n < 10 ? '0' : '') + n + '.avif' + ver;
      }
      for (i = 0; i < 6; i++) one();
    }

    function nearest(n) {
      for (var d = 0; d < total; d++) {
        if (frames[n - d]) return n - d;
        if (frames[n + d]) return n + d;
      }
      return -1;
    }

    /* 0 = one side, 1 = the other, 0.5 = front-on when the phone is mid-screen. */
    function target() {
      var r = phone.getBoundingClientRect(), vh = window.innerHeight;
      var p = 0.5 + (vh / 2 - (r.top + r.height / 2)) / (0.75 * (vh + r.height));
      p = Math.max(0, Math.min(1, p));
      /* the render eases in and out; this evens it out so the scroll alone sets the speed */
      return (0.5 - Math.sin(Math.asin(1 - 2 * p) / 3)) * (total - 1);
    }

    function tick(ms) {
      ticking = false;
      if (!near) return;
      var t = target(), gap = t - now;
      /* by time, not by screen refresh, so 60Hz and 120Hz screens feel the same */
      var dt = last ? Math.min(100, ms - last) : 16;
      last = ms;
      now = Math.abs(gap) < 0.05 ? t : now + gap * (1 - Math.exp(-dt / 95));
      var n = nearest(Math.round(now));
      if (n >= 0 && n !== drawn) {
        var img = frames[n];
        if (canvas.width !== img.naturalWidth) { canvas.width = img.naturalWidth; canvas.height = img.naturalHeight; }
        ctx.clearRect(0, 0, canvas.width, canvas.height);
        ctx.drawImage(img, 0, 0);
        if (drawn < 0) phone.classList.add('is-live');
        drawn = n;
      }
      if (now !== t) wake(); else last = 0;
    }
    function wake() { if (!ticking && near) { ticking = true; requestAnimationFrame(tick); } }

    new IntersectionObserver(function (e) { if (e[0].isIntersecting) { load(); this.disconnect && this.disconnect(); } }, { rootMargin: '1200px 0px' }).observe(phone);
    new IntersectionObserver(function (e) { near = e[e.length - 1].isIntersecting; wake(); }, { rootMargin: '150px 0px' }).observe(phone);
    addEventListener('scroll', wake, { passive: true });
    addEventListener('resize', wake, { passive: true });
  });
})();
