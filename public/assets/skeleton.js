(function () {
    'use strict';
    if (window.DMSkeleton) return;

    var overlay = null;
    var hideTimer = null;

    function bar(w, h, r, extra) {
        return '<span class="dm-skel" style="width:' + w + ';height:' + h + 'px;border-radius:' + (r == null ? 8 : r) + 'px;' + (extra || '') + '"></span>';
    }

    function card(inner, style) {
        return '<div class="dm-sk-card" style="' + (style || '') + '">' + inner + '</div>';
    }

    function field(labelW) {
        return '<div class="dm-sk-field">' + bar(labelW || '76px', '9px', 4) + bar('100%', '40px', 10) + '</div>';
    }

    function sidebar() {
        var widths = [64, 52, 44, 58, 48, 62];
        var items = '';
        for (var i = 0; i < widths.length; i++) {
            items += '<div class="dm-sk-navitem"' + (i === 0 ? ' style="background:#F3F4F6"' : '') + '>' +
                bar('20px', '20px', 6) + bar(widths[i] + 'px', '10px', 5) + '</div>';
        }
        return '<aside class="dm-sk-side">' +
            '<div class="dm-sk-logo">' + bar('28px', '28px', 9) + bar('92px', '18px', 6) + '</div>' +
            '<div class="dm-sk-nav">' + items + '</div>' +
            '</aside>';
    }

    function header(titleW, subW, actions) {
        var acts = actions || (bar('98px', '36px', 10) + bar('36px', '36px', 10));
        return '<header class="dm-sk-head">' +
            '<div class="dm-sk-lines">' + bar(titleW || '168px', '15px', 6) + bar(subW || '120px', '10px', 5) + '</div>' +
            '<div class="dm-sk-actions">' + acts + '</div>' +
            '</header>';
    }

    function phone() {
        var items = '';
        for (var i = 0; i < 3; i++) {
            items += '<div class="dm-sk-row" style="gap:10px;align-items:flex-start">' +
                bar('54px', '54px', 12, 'flex:none') +
                '<div class="dm-sk-lines dm-sk-grow">' + bar('70%', '10px', 5) + bar('46%', '8px', 4) + bar('30%', '10px', 5) + '</div>' +
                '</div>';
        }
        return '<div class="dm-sk-phone">' +
            '<span class="dm-sk-island"></span>' +
            '<div class="dm-sk-phone-inner">' +
                '<div class="dm-sk-row" style="gap:10px">' +
                    bar('44px', '44px', 12, 'flex:none') +
                    '<div class="dm-sk-lines dm-sk-grow">' + bar('72%', '13px', 6) + bar('56%', '8px', 4) + '</div>' +
                '</div>' +
                '<div class="dm-sk-row" style="gap:8px">' +
                    bar('58px', '24px', 99) + bar('58px', '24px', 99) + bar('46px', '24px', 99) +
                '</div>' +
                items +
            '</div>' +
            '</div>';
    }

    function settingsBody() {
        var html = '<div class="dm-sk-scroll">';

        html += card(
            bar('104px', '13px', 5) +
            '<div class="dm-sk-row" style="margin-top:18px;gap:16px">' +
                '<span class="dm-skel dm-sk-circle" style="width:64px;height:64px;flex:none"></span>' +
                '<div class="dm-sk-lines dm-sk-grow">' + bar('86px', '12px', 5) + bar('64%', '9px', 5) + '</div>' +
                bar('104px', '34px', 10, 'flex:none') +
            '</div>' +
            '<div class="dm-sk-grid2" style="margin-top:20px">' + field('70px') + field('82px') + '</div>' +
            '<div class="dm-sk-grid2" style="margin-top:14px">' + field('92px') + field('64px') + '</div>' +
            '<div class="dm-sk-row" style="margin-top:16px">' + bar('100%', '40px', 10) + bar('118px', '40px', 10, 'flex:none') + '</div>'
        );

        html += card(
            '<div class="dm-sk-row" style="justify-content:space-between">' +
                '<div class="dm-sk-lines">' + bar('88px', '12px', 5) + bar('58%', '9px', 5) + '</div>' +
                bar('44px', '24px', 99, 'flex:none') +
            '</div>' +
            '<div style="margin-top:18px">' + field('104px') + '</div>'
        );

        html += card(
            '<div class="dm-sk-row" style="justify-content:space-between">' +
                '<div class="dm-sk-lines">' + bar('122px', '12px', 5) + bar('48%', '9px', 5) + '</div>' +
                bar('44px', '24px', 99, 'flex:none') +
            '</div>' +
            '<div class="dm-sk-grid2" style="margin-top:18px">' + field('84px') + field('78px') + '</div>'
        );

        var swatches = '';
        for (var i = 0; i < 7; i++) {
            swatches += '<span class="dm-skel dm-sk-circle" style="width:34px;height:34px;flex:none"></span>';
        }
        html += card(
            bar('72px', '12px', 5) +
            '<div class="dm-sk-row" style="margin-top:16px;gap:10px;flex-wrap:wrap">' + swatches + '</div>'
        );

        html += card(
            bar('100px', '12px', 5) +
            '<div class="dm-sk-row" style="margin-top:16px">' +
                bar('100%', '40px', 10) + bar('64px', '40px', 10, 'flex:none') + bar('58px', '40px', 10, 'flex:none') +
            '</div>' +
            '<div style="margin-top:18px;padding-top:18px;border-top:1px solid #F1F3F5">' +
                bar('108px', '9px', 4) +
                '<div class="dm-sk-row" style="margin-top:10px">' +
                    bar('100%', '42px', 10) + bar('88px', '42px', 10, 'flex:none') + bar('128px', '42px', 10, 'flex:none') +
                '</div>' +
            '</div>'
        );

        html += '</div>';
        return html;
    }

    function builderBody() {
        var left = '<div class="dm-sk-builder-left">';
        left += '<div class="dm-sk-row" style="justify-content:space-between">' +
            '<div class="dm-sk-row" style="gap:8px">' +
                bar('96px', '34px', 10) + bar('96px', '34px', 10) + bar('96px', '34px', 10) +
            '</div>' +
            bar('124px', '34px', 10, 'flex:none') +
            '</div>';

        for (var i = 0; i < 6; i++) {
            left += '<div class="dm-sk-itemcard" style="animation-delay:' + (i * 55) + 'ms">' +
                bar('56px', '56px', 12, 'flex:none') +
                '<div class="dm-sk-lines dm-sk-grow">' + bar(i % 2 ? '52%' : '68%', '12px', 5) + bar('38%', '9px', 5) + '</div>' +
                bar('54px', '14px', 5, 'flex:none') +
                '<div class="dm-sk-row" style="gap:6px;flex:none">' +
                    bar('26px', '20px', 99) + bar('26px', '20px', 99) + bar('26px', '20px', 99) +
                '</div>' +
                bar('32px', '32px', 9, 'flex:none') +
                '</div>';
        }
        left += '</div>';

        return '<div class="dm-sk-builder">' + left +
            '<div class="dm-sk-builder-right">' + phone() + '</div>' +
            '</div>';
    }

    function ordersBody() {
        var html = '<div class="dm-sk-scroll">';
        var stats = '';
        for (var i = 0; i < 4; i++) {
            stats += card(
                bar('64px', '9px', 4) + '<div style="margin-top:12px">' + bar('44%', '22px', 7) + '</div>',
                'padding:18px;animation-delay:' + (i * 45) + 'ms'
            );
        }
        html += '<div class="dm-sk-grid4">' + stats + '</div>';
        html += '<div class="dm-sk-row" style="gap:8px">' +
            bar('82px', '30px', 99) + bar('70px', '30px', 99) + bar('92px', '30px', 99) + bar('76px', '30px', 99) +
            '</div>';

        for (var j = 0; j < 4; j++) {
            html += card(
                '<div class="dm-sk-row" style="justify-content:space-between">' +
                    '<div class="dm-sk-row dm-sk-grow">' +
                        '<span class="dm-skel dm-sk-circle" style="width:40px;height:40px;flex:none"></span>' +
                        '<div class="dm-sk-lines dm-sk-grow">' + bar('168px', '11px', 5) + bar('112px', '9px', 4) + '</div>' +
                    '</div>' +
                    '<div class="dm-sk-row" style="gap:14px;flex:none">' + bar('84px', '24px', 99) + bar('62px', '12px', 5) + '</div>' +
                '</div>',
                'padding:18px;animation-delay:' + (j * 60) + 'ms'
            );
        }
        html += '</div>';
        return html;
    }

    function posBody() {
        var grid = '';
        for (var i = 0; i < 8; i++) {
            grid += card(
                bar('100%', '72px', 12) +
                '<div style="margin-top:10px">' + bar('78%', '10px', 4) + '</div>' +
                '<div class="dm-sk-row" style="justify-content:space-between;margin-top:8px">' +
                    bar('48%', '9px', 4) + bar('40px', '16px', 99) +
                '</div>',
                'padding:10px;animation-delay:' + (i * 40) + 'ms'
            );
        }

        var cart = '<aside class="dm-sk-cart">' +
            '<div class="dm-sk-row" style="justify-content:space-between">' + bar('96px', '13px', 5) + bar('28px', '28px', 8) + '</div>' +
            '<div class="dm-sk-lines" style="gap:14px">';
        for (var j = 0; j < 3; j++) {
            cart += '<div class="dm-sk-row">' +
                bar('42px', '42px', 10, 'flex:none') +
                '<div class="dm-sk-lines dm-sk-grow">' + bar('64%', '10px', 5) + bar('34%', '8px', 4) + '</div>' +
                bar('42px', '12px', 5, 'flex:none') +
                '</div>';
        }
        cart += '</div>' +
            '<div class="dm-sk-row" style="justify-content:space-between">' + bar('64px', '10px', 5) + bar('72px', '13px', 5) + '</div>' +
            bar('100%', '46px', 12) +
            '</aside>';

        return '<div class="dm-sk-builder">' +
            '<div class="dm-sk-builder-left">' +
                '<div class="dm-sk-row" style="justify-content:space-between">' +
                    bar('56%', '40px', 11) +
                    '<div class="dm-sk-row" style="gap:8px;flex:none">' + bar('120px', '40px', 10) + bar('40px', '40px', 10) + '</div>' +
                '</div>' +
                '<div class="dm-sk-posgrid">' + grid + '</div>' +
            '</div>' + cart +
            '</div>';
    }

    function qrBody() {
        var dots = '';
        for (var i = 0; i < 6; i++) {
            dots += '<span class="dm-skel dm-sk-circle" style="width:28px;height:28px;flex:none"></span>';
        }
        var left = '<div class="dm-sk-col" style="grid-column:span 3;gap:18px">' +
            card(
                bar('90px', '12px', 5) +
                '<div style="margin-top:16px">' + field('74px') + '</div>' +
                '<div class="dm-sk-row" style="margin-top:18px;gap:10px">' + dots + '</div>' +
                '<div style="margin-top:20px">' + bar('100%', '42px', 10) + '</div>'
            ) +
            card(bar('104px', '12px', 5) + '<div style="margin-top:16px">' + field('82px') + '</div>') +
            '</div>';
        var right = '<div class="dm-sk-col" style="grid-column:span 2">' +
            '<div class="dm-sk-card" style="display:flex;flex-direction:column;align-items:center;gap:18px;padding:30px">' +
                bar('120px', '12px', 5) +
                '<div style="padding:14px;border-radius:22px;background:#fff;box-shadow:0 8px 24px rgba(15,23,42,.08)">' +
                    bar('190px', '190px', 14) +
                '</div>' +
                bar('70%', '10px', 5) +
                bar('100%', '42px', 10) +
            '</div>' +
            '</div>';
        return '<div class="dm-sk-scroll"><div class="dm-sk-grid5">' + left + right + '</div></div>';
    }

    function previewBody() {
        return '<div class="dm-sk-preview-area">' + phone() + '</div>';
    }

    function adminBody() {
        var html = '<div class="dm-sk-scroll">';
        var stats = '';
        for (var i = 0; i < 4; i++) {
            stats += card(
                bar('58px', '9px', 4) + '<div style="margin-top:12px">' + bar('46%', '22px', 7) + '</div>',
                'padding:18px;animation-delay:' + (i * 45) + 'ms'
            );
        }
        html += '<div class="dm-sk-grid4">' + stats + '</div>';
        html += card(
            '<div class="dm-sk-row" style="justify-content:space-between">' +
                bar('110px', '12px', 5) + bar('140px', '32px', 9) +
            '</div>'
        );
        for (var j = 0; j < 6; j++) {
            html += '<div class="dm-sk-row" style="padding:4px 6px;animation-delay:' + (j * 40) + 'ms">' +
                bar('34px', '34px', 99, 'flex:none') +
                '<div class="dm-sk-lines dm-sk-grow">' + bar(j % 2 ? '34%' : '46%', '10px', 5) + bar('24%', '8px', 4) + '</div>' +
                bar('72px', '22px', 99, 'flex:none') + bar('44px', '10px', 5, 'flex:none') +
                '</div>';
        }
        html += '</div>';
        return html;
    }

    function appGenericBody() {
        var rows = '';
        for (var i = 0; i < 5; i++) {
            rows += '<div class="dm-sk-row">' +
                bar('44px', '44px', 12, 'flex:none') +
                '<div class="dm-sk-lines dm-sk-grow">' + bar('52%', '11px', 5) + bar('34%', '9px', 4) + '</div>' +
                bar('64px', '22px', 99, 'flex:none') +
                '</div>';
        }
        return '<div class="dm-sk-scroll">' +
            card(
                '<div class="dm-sk-row" style="justify-content:space-between">' + bar('140px', '13px', 5) + bar('100px', '34px', 10) + '</div>' +
                '<div class="dm-sk-grid2" style="margin-top:18px">' + field() + field() + '</div>'
            ) +
            card('<div class="dm-sk-lines" style="gap:16px">' + rows + '</div>') +
            '</div>';
    }

    function authBody(path) {
        var n = /step2/i.test(path || '') ? 5 : 2;
        var fields = '';
        for (var i = 0; i < n; i++) {
            fields += field(i === 0 ? '70px' : '84px');
        }
        var register = /register/i.test(path || '');
        var footer = register
            ? '<div class="dm-sk-row" style="justify-content:center;gap:8px">' + bar('102px', '9px', 4) + bar('58px', '9px', 4) + '</div>'
            : '<div class="dm-sk-row" style="justify-content:center">' + bar('128px', '9px', 4) + '</div>';
        return '<div class="dm-sk-auth"><div class="dm-sk-auth-card">' +
            '<div class="dm-sk-row" style="justify-content:center">' + bar('48px', '48px', 14) + '</div>' +
            '<div class="dm-sk-col" style="align-items:center;gap:9px">' + bar('168px', '18px', 6) + bar('220px', '10px', 5) + '</div>' +
            fields +
            bar('100%', '44px', 11, 'margin-top:4px') +
            footer +
            '</div></div>';
    }

    function publicBody() {
        var cards = '';
        for (var i = 0; i < 5; i++) {
            cards += '<div class="dm-sk-pub-card" style="animation-delay:' + (i * 55) + 'ms">' +
                bar('82px', '82px', 14, 'flex:none') +
                '<div class="dm-sk-lines dm-sk-grow">' +
                    bar(i % 2 ? '62%' : '78%', '12px', 5) + bar('92%', '9px', 4) + bar('54%', '9px', 4) +
                    '<div class="dm-sk-row" style="justify-content:space-between;margin-top:4px">' +
                        bar('48px', '14px', 5) + bar('28px', '28px', 99) +
                    '</div>' +
                '</div>' +
                '</div>';
        }
        return '<div class="dm-sk-public"><div class="dm-sk-pub-wrap">' +
            '<div class="dm-sk-pub-top">' +
                '<div class="dm-sk-row">' + bar('36px', '36px', 11) +
                    '<div class="dm-sk-lines">' + bar('112px', '12px', 5) + bar('76px', '8px', 4) + '</div>' +
                '</div>' +
                bar('34px', '34px', 99) +
            '</div>' +
            '<div class="dm-sk-pub-scroll">' +
                '<div class="dm-sk-pub-hero">' +
                    bar('56px', '56px', 16, 'flex:none') +
                    '<div class="dm-sk-lines dm-sk-grow">' + bar('60%', '15px', 6) + bar('42%', '9px', 4) + bar('72%', '9px', 4) + '</div>' +
                '</div>' +
                '<div class="dm-sk-row" style="gap:8px">' +
                    bar('64px', '28px', 99) + bar('78px', '28px', 99) + bar('58px', '28px', 99) + bar('72px', '28px', 99) +
                '</div>' +
                cards +
            '</div>' +
            '</div></div>';
    }

    function detect(path) {
        var p = String(path || '').split('#')[0].split('?')[0].toLowerCase().replace(/\/+$/, '') || '/';
        if (p === '/settings' || p === '/settings.php') return 'settings';
        if (p.indexOf('/menu-builder') === 0 || p.indexOf('/menu_builder') === 0) return 'builder';
        if (p.indexOf('/orders') === 0) return 'orders';
        if (p.indexOf('/pos') === 0) return 'pos';
        if (p.indexOf('/qr-codes') === 0 || p.indexOf('/qr_code') === 0) return 'qr';
        if (p.indexOf('/dashboard') === 0 || p.indexOf('/live-preview') === 0) return 'preview';
        if (p.indexOf('/admin') === 0) return 'admin';
        if (p === '/' || p.indexOf('/login') === 0 || p.indexOf('/register') === 0) return 'auth';
        return 'public';
    }

    function buildHtml(path) {
        var type = detect(path);
        if (type === 'auth') return authBody(path);
        if (type === 'public') return publicBody();

        var body = '';
        var title = '168px';
        var sub = '120px';
        var actions;

        switch (type) {
            case 'settings': body = settingsBody(); title = '132px'; sub = '220px'; break;
            case 'builder': body = builderBody(); title = '156px'; sub = '96px'; break;
            case 'orders': body = ordersBody(); title = '112px'; sub = '132px'; break;
            case 'pos': body = posBody(); title = '96px'; sub = '88px'; break;
            case 'qr': body = qrBody(); title = '96px'; sub = '142px'; break;
            case 'preview': body = previewBody(); title = '176px'; sub = '104px'; actions = bar('110px', '34px', 10) + bar('36px', '34px', 99); break;
            case 'admin': body = adminBody(); title = '132px'; sub = '104px'; break;
            default: body = appGenericBody();
        }

        return '<div class="dm-sk-app">' + sidebar() +
            '<main class="dm-sk-main">' + header(title, sub, actions) + body + '</main>' +
            '</div>';
    }

    function show(path) {
        if (overlay) return;
        var root = document.body || document.documentElement;
        if (!root) return;
        overlay = document.createElement('div');
        overlay.className = 'dm-skel-overlay';
        overlay.setAttribute('role', 'status');
        overlay.setAttribute('aria-live', 'polite');
        overlay.setAttribute('aria-label', 'Loading');
        overlay.innerHTML = buildHtml(path || (location.pathname + location.search));
        root.appendChild(overlay);
        var raf = window.requestAnimationFrame || function (fn) { return setTimeout(fn, 16); };
        raf(function () {
            if (overlay) overlay.classList.add('is-visible');
        });
    }

    function hide(immediate) {
        if (!overlay) return;
        var el = overlay;
        overlay = null;
        clearTimeout(hideTimer);
        if (immediate) {
            if (el.parentNode) el.parentNode.removeChild(el);
            return;
        }
        el.classList.remove('is-visible');
        el.classList.add('is-leaving');
        hideTimer = setTimeout(function () {
            if (el.parentNode) el.parentNode.removeChild(el);
        }, 280);
    }

    window.DMSkeleton = {
        show: show,
        hide: hide,
        build: buildHtml,
        detect: detect,
        isVisible: function () { return !!overlay; }
    };
})();
