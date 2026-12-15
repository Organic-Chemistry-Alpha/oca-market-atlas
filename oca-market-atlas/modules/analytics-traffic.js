/* Local opt-in traffic events, sent only after a positive consent decision. */
(() => {
    'use strict';
    const cfg = window.ocaAtlasTraffic;
    if (!cfg || !window.crypto || !window.fetch) return;
    const prefix = 'oca_atlas.';
    const lifetime = 30 * 24 * 60 * 60 * 1000;
    const read = key => localStorage.getItem(prefix + key);
    const save = (key, value) => localStorage.setItem(prefix + key, value);
    function id() {
        return Array.from(crypto.getRandomValues(new Uint8Array(16)), x => x.toString(16).padStart(2, '0')).join('');
    }
    function clearIdentity() {
        ['visitor','expires','session','activity'].forEach(key => localStorage.removeItem(prefix + key));
    }
    function allowed() {
        if (navigator.globalPrivacyControl || navigator.doNotTrack === '1' || read('consent') === 'deny') return false;
        // An installed consent manager is authoritative; a local choice never overrides its rejection.
        if (typeof window.wp_has_consent === 'function') {
            return window.wp_has_consent('statistics') === true && (document.cookie.indexOf('wp_consent_statistics=allow') !== -1 || read('consent') === 'allow');
        }
        return read('consent') === 'allow';
    }
    function send(event) {
        try {
            if (!allowed()) { clearIdentity(); return false; }
            const now = Date.now();
            if (!read('visitor') || Number(read('expires')) <= now) {
                clearIdentity();
                save('visitor', id());
                save('expires', now + lifetime);
            }
            if (!read('session') || now - Number(read('activity')) > 30 * 60 * 1000) save('session', id());
            save('activity', now);
            let source = '';
            if (document.referrer) {
                const hostname = new URL(document.referrer).hostname;
                if (hostname !== location.hostname) source = hostname;
            }
            const payload = {type: cfg.type, id: cfg.id, expiry: cfg.expiry, token: cfg.token, event,
                key: id(), visitor: read('visitor'), session: read('session'), source};
            fetch(cfg.endpoint, {method: 'POST', credentials: 'omit', keepalive: true, headers: {'Content-Type':'application/json'}, body: JSON.stringify(payload)}).catch(() => {});
            return true;
        } catch { return false; }
    }
    let viewed = false;
    function pageView() {
        if (!viewed) viewed = send(cfg.type);
    }
    document.addEventListener('click', event => {
        if (!event.target || typeof event.target.closest !== 'function') return;
        const choice = event.target.closest('[data-oca-stat-consent]');
        if (choice) {
            try {
                const value = choice.dataset.ocaStatConsent;
                save('consent', value);
                if (value === 'allow') pageView(); else clearIdentity();
                const feedback = choice.parentElement.querySelector('[data-oca-stat-message]');
                if (feedback) feedback.textContent = allowed() ? 'Pomiar włączony.' : 'Pomiar wyłączony.';
            } catch {}
            return;
        }
        const target = event.target.closest('a,button');
        if (!target) return;
        if (target.matches('.single_add_to_cart_button,.add_to_cart_button,.checkout-button,[name=woocommerce_checkout_place_order]')) {
            send('buy_click');
        } else if (target.href) {
            try {
                const url = new URL(target.href, location.href);
                if (url.hostname === 'github.com') send('github');
                else if (url.origin === location.origin && (url.searchParams.has('download_file') || /\.(zip|pdf)$/i.test(url.pathname))) send('download_click');
            } catch {}
        }
    });
    document.addEventListener('wp_listen_for_consent_change', pageView);
    pageView();
})();
