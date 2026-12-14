/*
 * MASS KENSHI - Randori Warning TV v1
 * - Tidak menambah polling/request.
 * - Membaca randori_warning_* yang sudah ikut api_tv_snapshot.php (SELECT * session_matras).
 * - BroadcastChannel hanya mempercepat tampilan pada browser/origin yang sama.
 */
(function () {
    'use strict';

    const labels = {
        MUNDUR: 'MUNDUR',
        MUTER: 'MUTER',
        MENYERANG_DI_LUAR_DO: 'MENYERANG DI LUAR DO'
    };

    let initialized = false;
    let lastSeenId = 0;

    function injectStyle() {
        if (document.getElementById('randori-warning-tv-style')) return;
        const style = document.createElement('style');
        style.id = 'randori-warning-tv-style';
        style.textContent = `
            .randori-warning-tv-panel {
                margin-top: 12px;
                padding: 10px 12px;
                border: 1px solid rgba(245, 158, 11, .45);
                border-radius: 12px;
                background: rgba(120, 53, 15, .18);
                min-height: 48px;
            }
            .randori-warning-tv-title {
                font-size: .72rem;
                font-weight: 900;
                letter-spacing: .08em;
                color: #fbbf24;
                text-transform: uppercase;
                margin-bottom: 4px;
            }
            .randori-warning-tv-items {
                font-size: .9rem;
                font-weight: 900;
                color: #fde68a;
                line-height: 1.35;
            }
            #randori-warning-tv-flash {
                position: fixed;
                left: 50%;
                bottom: 26px;
                transform: translateX(-50%);
                z-index: 10050;
                min-width: min(620px, calc(100vw - 32px));
                max-width: calc(100vw - 32px);
                padding: 16px 22px;
                border: 2px solid #f59e0b;
                border-radius: 16px;
                background: rgba(69, 26, 3, .96);
                color: #fff7ed;
                box-shadow: 0 18px 50px rgba(0,0,0,.5);
                text-align: center;
                font-weight: 950;
                letter-spacing: .04em;
                opacity: 0;
                pointer-events: none;
                transition: opacity .18s ease, transform .18s ease;
            }
            #randori-warning-tv-flash.show {
                opacity: 1;
                transform: translateX(-50%) translateY(-5px);
            }
            #randori-warning-tv-flash .side { color: #fbbf24; }
            @media (max-width: 768px) {
                .randori-warning-tv-panel { padding: 8px 9px; }
                .randori-warning-tv-title { font-size: .62rem; }
                .randori-warning-tv-items { font-size: .75rem; }
                #randori-warning-tv-flash { bottom: 14px; padding: 12px 14px; font-size: .86rem; }
            }
        `;
        document.head.appendChild(style);
    }

    function parseJson(value, fallback) {
        if (value && typeof value === 'object') return value;
        if (typeof value !== 'string' || value.trim() === '') return fallback;
        try {
            const parsed = JSON.parse(value);
            return parsed && typeof parsed === 'object' ? parsed : fallback;
        } catch (e) {
            return fallback;
        }
    }

    function ensurePanel(side) {
        const id = 'randori-warning-tv-' + side;
        let panel = document.getElementById(id);
        if (panel) return panel;

        const score = document.getElementById('randori_skor_' + side);
        const card = score ? score.closest('.winner-card-box') : null;
        if (!card) return null;

        panel = document.createElement('div');
        panel.id = id;
        panel.className = 'randori-warning-tv-panel';
        panel.innerHTML = '<div class="randori-warning-tv-title">⚠ PERINGATAN WASIT</div><div class="randori-warning-tv-items">-</div>';
        card.appendChild(panel);
        return panel;
    }

    function buildText(summary) {
        const parts = [];
        Object.keys(labels).forEach(function (key) {
            const count = parseInt((summary || {})[key] || 0, 10);
            if (count > 0) parts.push(labels[key] + ' ×' + count);
        });
        return parts.length ? parts.join('  •  ') : '-';
    }

    function ensureFlash() {
        let el = document.getElementById('randori-warning-tv-flash');
        if (el) return el;
        el = document.createElement('div');
        el.id = 'randori-warning-tv-flash';
        document.body.appendChild(el);
        return el;
    }

    function showFlash(last) {
        if (!last || !last.id || String(last.action || '').toLowerCase() === 'undo') return;
        const el = ensureFlash();
        const side = String(last.sudut || '').toLowerCase() === 'putih' ? 'PITA PUTIH' : 'PITA MERAH';
        const label = last.label || labels[last.jenis] || last.jenis || 'PERINGATAN';
        el.innerHTML = '⚠ PERINGATAN <span class="side">' + side + '</span> — ' + String(label);
        el.classList.remove('show');
        void el.offsetWidth;
        el.classList.add('show');
        clearTimeout(el._hideTimer);
        el._hideTimer = setTimeout(function () { el.classList.remove('show'); }, 1900);
    }

    function renderWarnings(warnings, last, options) {
        injectStyle();
        warnings = warnings || { merah: {}, putih: {} };
        ['merah', 'putih'].forEach(function (side) {
            const panel = ensurePanel(side);
            if (!panel) return;
            const items = panel.querySelector('.randori-warning-tv-items');
            if (items) items.textContent = buildText(warnings[side] || {});
        });

        const id = last && last.id ? parseInt(last.id, 10) : 0;
        if (!initialized) {
            lastSeenId = id;
            initialized = true;
            return;
        }
        if ((options && options.silent) || (last && String(last.action || '').toLowerCase() === 'undo')) {
            lastSeenId = id;
            return;
        }
        if (id > 0 && id !== lastSeenId) {
            lastSeenId = id;
            showFlash(last);
        }
    }

    function renderFromSession(data) {
        if (!data || parseInt(data.is_randori || 0, 10) !== 1) return;
        const warnings = {
            merah: parseJson(data.randori_warning_merah, {}),
            putih: parseJson(data.randori_warning_putih, {})
        };
        const last = parseJson(data.randori_warning_last, null);
        renderWarnings(warnings, last);
    }

    function installRenderHook() {
        const original = window.renderTVUI;
        if (typeof original !== 'function' || original.__randoriWarningWrapped) return false;
        function wrapped(data) {
            const result = original.apply(this, arguments);
            try { renderFromSession(data); } catch (e) { console.debug('[Randori Warning TV]', e); }
            return result;
        }
        wrapped.__randoriWarningWrapped = true;
        window.renderTVUI = wrapped;
        return true;
    }

    // Jalur instan browser/origin sama. Tidak menggantikan snapshot DB.
    try {
        if ('BroadcastChannel' in window) {
            const params = new URLSearchParams(window.location.search);
            const currentCourtId = parseInt(params.get('court') || params.get('court_id') || '1', 10) || 1;
            const channel = new BroadcastChannel('kempo_tv_sync_channel');
            channel.addEventListener('message', function (event) {
                const p = event.data || {};
                if (p.type !== 'TV_RANDORI_WARNING') return;
                if (p.court_id && parseInt(p.court_id, 10) !== currentCourtId) return;
                renderWarnings(p.warnings || {}, p.last || null, { silent: !!p.undo });
            });
        }
    } catch (e) {}

    injectStyle();
    installRenderHook();
    setTimeout(installRenderHook, 80);
    setTimeout(installRenderHook, 300);
})();
