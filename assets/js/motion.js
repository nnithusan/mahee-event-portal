/* Mahee Events - slideshow, scroll reveal, count-up */
(function () {
    'use strict';

    var reduce = window.matchMedia &&
                 window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    /* ---------- Slideshows ---------- */
    document.querySelectorAll('.slideshow').forEach(function (box) {
        var slides = Array.prototype.slice.call(box.querySelectorAll('.slide'));
        if (slides.length === 0) { return; }

        var idx = 0;
        var timer = null;
        var interval = parseInt(box.getAttribute('data-interval'), 10) || 5000;

        slides.forEach(function (s, n) { s.classList.toggle('active', n === 0); });
        if (slides.length < 2) { return; }

        /* dots */
        var dotsWrap = document.createElement('div');
        dotsWrap.className = 'ss-dots';
        var dots = slides.map(function (s, n) {
            var b = document.createElement('button');
            b.type = 'button';
            b.setAttribute('aria-label', 'Show slide ' + (n + 1));
            b.addEventListener('click', function () { show(n); restart(); });
            dotsWrap.appendChild(b);
            return b;
        });
        box.appendChild(dotsWrap);

        /* arrows */
        [['prev', '\u2039', -1], ['next', '\u203A', 1]].forEach(function (a) {
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'ss-arrow ' + a[0];
            btn.setAttribute('aria-label', a[0] === 'prev' ? 'Previous slide' : 'Next slide');
            btn.innerHTML = a[1];
            btn.addEventListener('click', function () { show(idx + a[2]); restart(); });
            box.appendChild(btn);
        });

        function show(n) {
            slides[idx].classList.remove('active');
            dots[idx].classList.remove('on');
            idx = (n + slides.length) % slides.length;
            slides[idx].classList.add('active');
            dots[idx].classList.add('on');
        }
        function start() {
            if (reduce || timer) { return; }
            timer = setInterval(function () { show(idx + 1); }, interval);
        }
        function stop() { clearInterval(timer); timer = null; }
        function restart() { stop(); start(); }

        dots[0].classList.add('on');
        box.addEventListener('mouseenter', stop);
        box.addEventListener('mouseleave', start);
        document.addEventListener('visibilitychange', function () {
            if (document.hidden) { stop(); } else { start(); }
        });

        /* swipe on touch screens */
        var startX = null;
        box.addEventListener('touchstart', function (e) { startX = e.touches[0].clientX; stop(); }, { passive: true });
        box.addEventListener('touchend', function (e) {
            if (startX !== null) {
                var dx = e.changedTouches[0].clientX - startX;
                if (Math.abs(dx) > 40) { show(idx + (dx < 0 ? 1 : -1)); }
            }
            startX = null;
            start();
        }, { passive: true });

        start();
    });

    /* ---------- Scroll reveal ---------- */
    var reveals = document.querySelectorAll('.reveal');
    if ('IntersectionObserver' in window && !reduce) {
        var io = new IntersectionObserver(function (entries) {
            entries.forEach(function (en) {
                if (en.isIntersecting) {
                    var t = en.target;
                    t.classList.add('in');
                    setTimeout(function () { t.classList.add('done'); }, 1300);
                    io.unobserve(t);
                }
            });
        }, { threshold: 0.12, rootMargin: '0px 0px -40px 0px' });
        reveals.forEach(function (el) { io.observe(el); });
    } else {
        reveals.forEach(function (el) { el.classList.add('in', 'done'); });
    }

    /* ---------- Number count-up ---------- */
    var counters = document.querySelectorAll('[data-count]');
    function runCount(el) {
        var target = parseInt(el.getAttribute('data-count'), 10) || 0;
        var suffix = el.getAttribute('data-suffix') || '';
        if (reduce || target === 0) { el.textContent = target + suffix; return; }
        var t0 = null;
        var dur = 1200;
        function step(ts) {
            if (t0 === null) { t0 = ts; }
            var p = Math.min((ts - t0) / dur, 1);
            var eased = 1 - Math.pow(1 - p, 3);
            el.textContent = Math.round(target * eased) + suffix;
            if (p < 1) { requestAnimationFrame(step); }
        }
        requestAnimationFrame(step);
    }
    if ('IntersectionObserver' in window) {
        var co = new IntersectionObserver(function (entries) {
            entries.forEach(function (en) {
                if (en.isIntersecting) { runCount(en.target); co.unobserve(en.target); }
            });
        }, { threshold: 0.4 });
        counters.forEach(function (el) { co.observe(el); });
    } else {
        counters.forEach(runCount);
    }
})();
