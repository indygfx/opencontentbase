/* Excerpt slider on the writing overview: auto-advance + dot navigation.
   Pacing: SLIDE_INTERVAL_MS is deliberately slow (2x the original 8s) so the
   cross-fade is not frantic; hover/pointer pauses it, and users with
   prefers-reduced-motion get no auto-advance at all (dots still work). */
(function () {
    'use strict';
    const SLIDE_INTERVAL_MS = 16000;

    var slider = document.querySelector('.story-slider');
    if (!slider || slider.dataset.count === '1') {
        return;
    }
    var slides = slider.querySelectorAll('.story-slide');
    var dots = slider.querySelectorAll('.story-slider-nav button');

    /* Prompt 39: uniform slider height - the content area gets ONE height,
       measured from the tallest current slide (blocks are absolutely stacked,
       so each is measured in a temporary static+hidden state). Recomputed on
       window resize, debounced 150 ms. The height is constant per content set,
       so sliding never jumps vertically. Runs before the single-slide early
       return: a one-slide slider still gets its measured height. */
    var wrap = slider.querySelector('.story-slides');
    var RESIZE_DEBOUNCE_MS = 150;
    function measureTallest() {
        var max = 0;
        slides.forEach(function (slide) {
            slide.classList.add('is-measuring');
            if (slide.offsetHeight > max) { max = slide.offsetHeight; }
            slide.classList.remove('is-measuring');
        });
        if (max > 0) { wrap.style.height = max + 'px'; }
    }
    var resizeTimer = null;
    window.addEventListener('resize', function () {
        if (resizeTimer !== null) { clearTimeout(resizeTimer); }
        resizeTimer = setTimeout(function () {
            wrap.style.height = '';
            measureTallest();
        }, RESIZE_DEBOUNCE_MS);
    });
    measureTallest();
    window.addEventListener('load', measureTallest);

    if (slides.length < 2) {
        return;
    }
    var current = 0;
    var timer = null;
    var reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    function show(index) {
        current = (index + slides.length) % slides.length;
        slides.forEach(function (slide, i) {
            slide.classList.toggle('is-active', i === current);
        });
        dots.forEach(function (dot, i) {
            dot.classList.toggle('is-active', i === current);
        });
    }

    function next() {
        show(current + 1);
    }

    function stop() {
        if (timer !== null) {
            clearInterval(timer);
            timer = null;
        }
    }

    function restart() {
        stop();
        if (!reducedMotion) {
            timer = setInterval(next, SLIDE_INTERVAL_MS);
        }
    }

    // Pause on hover/touch-hold; resume on leave (Pointer Events cover touch).
    slider.addEventListener('pointerenter', stop);
    slider.addEventListener('pointerleave', restart);

    dots.forEach(function (dot) {
        dot.addEventListener('click', function () {
            show(parseInt(dot.dataset.slide, 10));
            restart();
        });
    });

    restart();
})();
