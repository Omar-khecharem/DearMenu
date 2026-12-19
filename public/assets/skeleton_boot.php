<script>
(function () {
    'use strict';
    var D = document, W = window;
    if (W.__dmSkeletonBoot) return;
    W.__dmSkeletonBoot = true;

    var queue = [];
    var loading = false;
    var initialDone = false;
    var reqId = 0;
    var initTimers = [];

    function loadSkeleton(cb) {
        if (W.DMSkeleton) { cb(); return; }
        queue.push(cb);
        if (loading) return;
        loading = true;

        if (!D.getElementById('dm-skel-css')) {
            var l = D.createElement('link');
            l.id = 'dm-skel-css';
            l.rel = 'stylesheet';
            l.href = '/assets/skeleton.css';
            (D.head || D.documentElement).appendChild(l);
        }

        var s = D.createElement('script');
        s.src = '/assets/skeleton.js';
        s.onload = function () {
            loading = false;
            var q = queue;
            queue = [];
            for (var i = 0; i < q.length; i++) {
                try { q[i](); } catch (e) {}
            }
        };
        s.onerror = function () { loading = false; };
        (D.head || D.documentElement).appendChild(s);
    }

    function showOverlay(path) {
        var token = ++reqId;
        loadSkeleton(function () {
            if (token !== reqId || !W.DMSkeleton) return;
            W.DMSkeleton.show(path);
        });
    }

    function finishInitial() {
        if (initialDone) return;
        initialDone = true;
        reqId++;
        for (var i = 0; i < initTimers.length; i++) clearTimeout(initTimers[i]);
        initTimers = [];
        if (W.DMSkeleton) W.DMSkeleton.hide();
    }

    var conn = navigator.connection || navigator.mozConnection || navigator.webkitConnection || null;
    var verySlow = !!(conn && (conn.saveData || /(^|-)2g$/.test(conn.effectiveType || '')));
    var initDelay = verySlow ? 320 : 1400;

    if (D.readyState === 'complete') {
        finishInitial();
    } else {
        initTimers.push(setTimeout(function () {
            if (!initialDone && D.readyState !== 'complete') {
                showOverlay(location.pathname + location.search);
            }
        }, initDelay));
        D.addEventListener('DOMContentLoaded', finishInitial);
        W.addEventListener('load', finishInitial);
        W.addEventListener('pageshow', function (e) {
            if (e.persisted) { initialDone = true; if (W.DMSkeleton) W.DMSkeleton.hide(true); }
        });
    }

    D.addEventListener('click', function (e) {
        if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
        var a = e.target && e.target.closest ? e.target.closest('a[href]') : null;
        if (!a) return;
        if (a.target && a.target !== '_self') return;
        if (a.hasAttribute('download')) return;
        var href = a.getAttribute('href');
        if (!href || href.charAt(0) === '#' || /^(mailto:|tel:|javascript:)/i.test(href)) return;

        var url;
        try { url = new URL(a.href, location.href); } catch (err) { return; }
        if (url.origin !== location.origin) return;
        if (url.pathname === location.pathname && url.search === location.search && url.hash) return;

        var navDelay = verySlow ? 280 : 700;
        var navTimer = setTimeout(function () {
            showOverlay(url.pathname + url.search);
        }, navDelay);
        initTimers.push(navTimer);
    });
})();
</script>
