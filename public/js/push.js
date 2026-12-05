// Abonnement de cet appareil aux notifications push.
(function () {
    var node = document.querySelector('[data-push]');
    if (!node) return;
    var panel = document.querySelector('[data-push-panel]');
    var supported = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
    var owner = 'push-user';

    function say(text, subscribed) {
        if (!panel) return;
        panel.querySelector('[data-push-status]').textContent = text;
        panel.querySelector('[data-push-on]').hidden = subscribed !== false;
        panel.querySelector('[data-push-off]').hidden = subscribed !== true;
        panel.querySelector('[data-push-test]').hidden = subscribed !== true;
    }

    function call(method, url, body) {
        return fetch(url, {
            method: method, credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': node.dataset.csrf },
            body: body ? JSON.stringify(body) : undefined
        }).then(function (r) { if (!r.ok || r.redirected) throw new Error('Le serveur a refusé la demande (' + r.status + ').'); });
    }

    function bytes(base64) {
        var raw = atob((base64 + '==='.slice((base64.length + 3) % 4)).replace(/-/g, '+').replace(/_/g, '/'));
        return Uint8Array.from(raw, function (c) { return c.charCodeAt(0); });
    }

    // À la déconnexion, le serveur oublie cet appareil pour ce compte.
    function remember(subscription) {
        document.querySelectorAll('[data-push-endpoint]').forEach(function (input) { input.value = subscription ? subscription.endpoint : ''; });
    }

    if (!supported) {
        say('Ce navigateur ne gère pas les notifications push. Sur iPhone, ajoutez d’abord l’application à l’écran d’accueil.', null);
        return;
    }

    var ready = navigator.serviceWorker.register('/sw.js').then(function () { return navigator.serviceWorker.ready; });

    function save(subscription) {
        return call('POST', node.dataset.push, subscription.toJSON()).then(function () {
            localStorage.setItem(owner, node.dataset.user);
            remember(subscription);
            say('Activées sur cet appareil.', true);
        });
    }

    ready.then(function (worker) { return worker.pushManager.getSubscription(); }).then(function (subscription) {
        // Seul le compte qui a activé l'appareil le réinscrit automatiquement.
        if (subscription && Notification.permission === 'granted' && localStorage.getItem(owner) === node.dataset.user) return save(subscription);
        say(Notification.permission === 'denied' ? 'Bloquées : autorisez les notifications pour ce site dans le navigateur.' : 'Désactivées sur cet appareil.', false);
    }).catch(function (e) { say('Impossible de préparer les notifications : ' + e.message, false); });

    if (!panel) return;

    panel.querySelector('[data-push-on]').addEventListener('click', function () {
        say('Activation…', null);
        Notification.requestPermission().then(function (permission) {
            if (permission !== 'granted') { say('Autorisation refusée dans le navigateur.', false); return; }
            return ready.then(function (worker) {
                return worker.pushManager.getSubscription().then(function (existing) {
                    return existing || worker.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: bytes(node.dataset.key) });
                });
            }).then(save);
        }).catch(function (e) { say('Échec de l’activation : ' + e.message, false); });
    });

    panel.querySelector('[data-push-off]').addEventListener('click', function () {
        ready.then(function (worker) { return worker.pushManager.getSubscription(); }).then(function (subscription) {
            if (!subscription) return;
            return call('DELETE', node.dataset.push, { endpoint: subscription.endpoint }).then(function () { return subscription.unsubscribe(); });
        }).then(function () { localStorage.removeItem(owner); remember(null); say('Désactivées sur cet appareil.', false); })
          .catch(function (e) { say('Échec : ' + e.message, true); });
    });

    panel.querySelector('[data-push-test]').addEventListener('click', function () {
        call('POST', node.dataset.test).then(function () { say('Test envoyé. La notification doit apparaître dans quelques secondes.', true); })
            .catch(function (e) { say(e.message, true); });
    });
})();
