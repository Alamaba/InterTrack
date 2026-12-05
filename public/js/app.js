(function () {
    function pad(n) { return String(n).padStart(2, '0'); }
    function toLocal(d) {
        return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()) + 'T' + pad(d.getHours()) + ':' + pad(d.getMinutes());
    }
    function normalize(text) { return text.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase(); }
    function each(selector, fn, root) { (root || document).querySelectorAll(selector).forEach(fn); }

    // Ouverture et fermeture des fenêtres
    document.addEventListener('click', function (event) {
        var opener = event.target.closest('[data-open]');
        if (opener) {
            var dialog = document.getElementById(opener.dataset.open);
            if (dialog && dialog.showModal) { event.preventDefault(); dialog.showModal(); }
        }
        var closer = event.target.closest('[data-close]');
        if (closer) {
            var box = closer.closest('dialog, .toast');
            if (box && box.close) box.close(); else if (box) box.remove();
        }
    });
    each('dialog[data-autoopen]', function (d) { d.showModal(); });

    // Confirmation avant les actions sensibles
    var confirmBox = document.getElementById('confirm');
    var waiting = null;
    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (!form.dataset.confirm || !confirmBox || form.dataset.confirmed) return;
        event.preventDefault();
        waiting = form;
        confirmBox.querySelector('[data-message]').textContent = form.dataset.confirm;
        confirmBox.showModal();
    });
    if (confirmBox) {
        confirmBox.querySelector('[data-yes]').addEventListener('click', function () {
            waiting.dataset.confirmed = '1';
            confirmBox.close();
            waiting.requestSubmit();
        });
    }

    // Plages travaillées du jour, en minutes depuis minuit
    var hours = ((document.querySelector('[data-hours]') || { dataset: {} }).dataset.hours || '')
        .split(',').filter(Boolean).map(function (part) { return part.split('-').map(Number); });
    function minuteOfDay(d) { return d.getHours() * 60 + d.getMinutes(); }
    function clock(minutes) { return pad(Math.floor(minutes / 60)) + ':' + pad(minutes % 60); }
    function worked(from, to) {
        return hours.reduce(function (sum, s) { return sum + Math.max(0, Math.min(s[1], to) - Math.max(s[0], from)); }, 0);
    }
    function addWorked(from, minutes) {
        var cursor = from;
        for (var i = 0; i < hours.length; i++) {
            if (cursor >= hours[i][1]) continue;
            cursor = Math.max(cursor, hours[i][0]);
            if (minutes <= hours[i][1] - cursor) return cursor + minutes;
            minutes -= hours[i][1] - cursor;
            cursor = hours[i][1];
        }
        return hours.length ? hours[hours.length - 1][1] : cursor;
    }

    // Date et heure toujours en français, quel que soit le navigateur
    var longDay = new Intl.DateTimeFormat('fr-FR', { weekday: 'long', day: 'numeric', month: 'long' });
    function isoDay(d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); }
    function option(value, text) { var o = document.createElement('option'); o.value = value; o.textContent = text; return o; }

    // Heure de retour : aujourd'hui, entre maintenant et la fin de journée
    function frenchDateTime(input, closes) {
        var box = document.createElement('div');
        box.className = 'frtime';
        var hour = document.createElement('select'), minute = document.createElement('select');
        hour.setAttribute('aria-label', 'Heure du retour'); minute.setAttribute('aria-label', 'Minutes');
        for (var h = new Date().getHours(); h <= Number(closes.slice(0, 2)); h++) hour.appendChild(option(pad(h), pad(h) + ' h'));
        for (var m = 0; m < 60; m++) minute.appendChild(option(pad(m), pad(m) + ' min'));
        box.append(hour, minute);
        input.type = 'hidden';
        input.after(box);
        var today = input.form.dataset.today;

        function read() {
            if (!input.value) return;
            hour.value = input.value.slice(11, 13); minute.value = input.value.slice(14, 16);
        }
        box.addEventListener('change', function (e) {
            e.stopPropagation();
            var time = hour.value + ':' + minute.value;
            if (time > closes) { time = closes; minute.value = closes.slice(3); }
            input.value = today + 'T' + time;
            input.dispatchEvent(new Event('input'));
        });
        input.addEventListener('sync', read);
        read();
    }

    function frenchDate(input) {
        var shown = new Intl.DateTimeFormat('fr-FR', { day: '2-digit', month: '2-digit', year: 'numeric' });
        var title = new Intl.DateTimeFormat('fr-FR', { month: 'long', year: 'numeric' });
        var wrap = document.createElement('div'), button = document.createElement('button'), pop = document.createElement('div');
        wrap.className = 'frdate'; button.type = 'button'; button.className = 'frdate-field'; button.id = input.id; pop.className = 'calendar'; pop.hidden = true;
        input.removeAttribute('id'); input.type = 'hidden'; input.after(wrap); wrap.append(button, pop);
        var cursor;

        function label() { button.textContent = input.value ? shown.format(new Date(input.value + 'T12:00')) : 'jj/mm/aaaa'; }
        function add(parent, text, className, action) {
            var b = document.createElement('button'); b.type = 'button'; b.textContent = text; b.className = className || '';
            b.addEventListener('click', function (e) { e.stopPropagation(); action(); }); parent.appendChild(b); return b;
        }
        function pick(value) { input.value = value; pop.hidden = true; label(); }
        function draw() {
            pop.textContent = '';
            var head = document.createElement('div'); head.className = 'cal-head'; pop.appendChild(head);
            add(head, '‹', '', function () { cursor.setMonth(cursor.getMonth() - 1); draw(); }).setAttribute('aria-label', 'Mois précédent');
            var name = document.createElement('strong'); name.textContent = title.format(cursor); head.appendChild(name);
            add(head, '›', '', function () { cursor.setMonth(cursor.getMonth() + 1); draw(); }).setAttribute('aria-label', 'Mois suivant');
            var grid = document.createElement('div'); grid.className = 'cal-grid'; pop.appendChild(grid);
            ['lu', 'ma', 'me', 'je', 've', 'sa', 'di'].forEach(function (n) { var s = document.createElement('span'); s.textContent = n; grid.appendChild(s); });
            var blank = (cursor.getDay() + 6) % 7;
            for (var i = 0; i < blank; i++) grid.appendChild(document.createElement('i'));
            var length = new Date(cursor.getFullYear(), cursor.getMonth() + 1, 0).getDate();
            for (var n = 1; n <= length; n++) {
                (function (value, number) {
                    add(grid, number, value === input.value ? 'chosen' : value === isoDay(new Date()) ? 'today' : '', function () { pick(value); });
                })(isoDay(new Date(cursor.getFullYear(), cursor.getMonth(), n)), n);
            }
            add(pop, 'Effacer la date', 'cal-clear', function () { pick(''); });
        }
        button.addEventListener('click', function (e) {
            e.stopPropagation();
            cursor = input.value ? new Date(input.value + 'T12:00') : new Date(); cursor.setDate(1);
            draw(); pop.hidden = !pop.hidden;
            pop.classList.remove('flip');
            if (!pop.hidden && pop.getBoundingClientRect().right > document.documentElement.clientWidth - 12) pop.classList.add('flip');
        });
        pop.addEventListener('click', function (e) { e.stopPropagation(); });
        document.addEventListener('click', function () { pop.hidden = true; });
        wrap.addEventListener('keydown', function (e) { if (e.key === 'Escape') pop.hidden = true; });
        label();
    }
    each('[data-fr-date]', frenchDate);

    // Alertes : interrogation régulière, message à l'écran et son
    (function () {
        var node = document.querySelector('[data-poll]');
        var sound = document.querySelector('[data-sound]');
        function soundOn() { try { return localStorage.getItem('sound') !== 'off'; } catch (e) { return true; } }
        var audio = null;
        function wake() {
            var Context = window.AudioContext || window.webkitAudioContext;
            if (!audio && Context) audio = new Context();
            if (audio && audio.state === 'suspended') audio.resume();
        }
        function beep() {
            if (!audio || audio.state !== 'running') return;
            [660, 880].forEach(function (frequency, i) {
                var osc = audio.createOscillator(), gain = audio.createGain(), at = audio.currentTime + i * 0.16;
                osc.frequency.value = frequency; gain.gain.setValueAtTime(0.12, at); gain.gain.exponentialRampToValueAtTime(0.001, at + 0.3);
                osc.connect(gain).connect(audio.destination); osc.start(at); osc.stop(at + 0.3);
            });
        }
        // Les navigateurs n'autorisent le son qu'après une première action sur la page.
        document.addEventListener('pointerdown', wake);
        if (sound) {
            sound.checked = soundOn();
            sound.addEventListener('change', function () {
                try { localStorage.setItem('sound', sound.checked ? 'on' : 'off'); } catch (e) {}
                if (sound.checked) { wake(); setTimeout(beep, 60); }
            });
        }
        if (!node) return;

        var key = 'alerted:' + node.dataset.user;
        function show(item) {
            var stack = document.querySelector('.alerts');
            if (!stack) { stack = document.createElement('div'); stack.className = 'alerts'; stack.setAttribute('aria-live', 'polite'); document.body.appendChild(stack); }
            var card = document.createElement('div'); card.className = 'toast live ' + item.tone;
            var text = document.createElement('a'); text.href = node.dataset.page; text.className = 'grow';
            var strong = document.createElement('strong'); strong.textContent = item.title;
            var small = document.createElement('div'); small.className = 'small'; small.textContent = item.body;
            text.append(strong, small);
            var close = document.createElement('button'); close.type = 'button'; close.className = 'iconbtn'; close.textContent = '×';
            close.setAttribute('aria-label', 'Fermer'); close.setAttribute('data-close', '');
            card.append(text, close); stack.appendChild(card);
            setTimeout(function () { card.remove(); }, 12000);
        }
        function poll() {
            fetch(node.dataset.poll, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
                .then(function (r) { return r.ok && !r.redirected ? r.json() : null; })
                .then(function (data) {
                    if (!data) return;
                    each('[data-alert-count]', function (c) { c.textContent = data.unread; c.hidden = !data.unread; });
                    document.title = (data.unread ? '(' + data.unread + ') ' : '') + document.title.replace(/^\(\d+\) /, '');
                    var seen = [];
                    try { seen = JSON.parse(localStorage.getItem(key)) || []; } catch (e) {}
                    var fresh = data.items.filter(function (i) { return seen.indexOf(i.id) === -1; });
                    if (!fresh.length) return;
                    fresh.slice(0, 3).reverse().forEach(show);
                    each('.bell, .nav a[href="' + new URL(node.dataset.page).href + '"]', function (bell) {
                        bell.classList.remove('ring-now'); void bell.offsetWidth; bell.classList.add('ring-now');
                    });
                    if (soundOn()) beep();
                    try { localStorage.setItem(key, JSON.stringify(seen.concat(fresh.map(function (i) { return i.id; })).slice(-100))); } catch (e) {}
                })
                .catch(function () {});
        }
        poll();
        setInterval(poll, 20000);
    })();

    // Envoi de la photo dès qu'elle est choisie
    each('[data-photo]', function (input) { input.addEventListener('change', function () { if (input.files.length) input.form.submit(); }); });

    each('.fx', function (fx) { setTimeout(function () { fx.remove(); }, 1700); });

    // Formulaire de départ
    each('[data-departure-form]', function (form) {
        var until = form.querySelector('[name=expected_return_at]');
        function syncType() {
            var type = form.querySelector('input[name=type]:checked').value;
            var personal = type === 'personnel';
            form.querySelector('[data-destination-label]').textContent = personal ? 'Lieu (facultatif)' : 'Où allez-vous ?';
            form.querySelector('[data-personal-hint]').hidden = !personal;
            form.querySelector('[data-submit]').textContent = personal ? 'Envoyer la demande' : 'Signaler mon départ';
            each('[data-for]', function (group) { group.hidden = group.dataset.for !== type; }, form);
        }
        function setReturn(minutes) {
            var now = minuteOfDay(new Date());
            var end = minutes === null ? form.dataset.closes : clock(addWorked(now, minutes));
            until.value = form.dataset.today + 'T' + (end > form.dataset.closes ? form.dataset.closes : end);
            until.dispatchEvent(new Event('sync'));
        }
        function setDuration(button) {
            setReturn(Number(button.dataset.minutes));
            each('[data-minutes], [data-end]', function (b) { b.classList.toggle('active', b === button); }, form);
        }
        form.addEventListener('change', function (e) { if (e.target.name === 'type') syncType(); });
        form.addEventListener('click', function (e) {
            var button = e.target.closest('button');
            if (!button) return;
            if (button.dataset.minutes) setDuration(button);
            if (button.hasAttribute('data-end')) { setReturn(null); each('[data-minutes], [data-end]', function (b) { b.classList.toggle('active', b === button); }, form); }
            if (button.dataset.reason) form.querySelector('[name=reason]').value = button.dataset.reason;
            if (button.dataset.place) form.querySelector('[name=destination]').value = button.dataset.place;
        });
        var repeat = form.querySelector('[data-repeat]');
        if (repeat) repeat.addEventListener('click', function () {
            var d = repeat.dataset;
            form.querySelector('input[name=type][value=' + d.type + ']').checked = true;
            form.querySelector('[name=reason]').value = d.motive;
            form.querySelector('[name=destination]').value = d.destination;
            setReturn(Number(d.length));
            each('[data-minutes]', function (b) { b.classList.remove('active'); }, form);
            syncType();
        });
        frenchDateTime(until, form.dataset.closes);
        until.addEventListener('input', function () { each('[data-minutes]', function (b) { b.classList.remove('active'); }, form); });
        if (!until.value) setDuration(form.querySelector('[data-minutes="60"]'));
        syncType();
    });

    // Compte à rebours des retours
    function duration(minutes) {
        if (minutes < 60) return minutes + ' min';
        if (minutes < 1440) return Math.floor(minutes / 60) + ' h ' + pad(minutes % 60);
        return Math.floor(minutes / 1440) + ' j ' + Math.floor(minutes % 1440 / 60) + ' h';
    }
    function tick() {
        each('[data-until]', function (el) {
            var until = new Date(Number(el.dataset.until) * 1000), now = new Date();
            var left = Math.round((until - now) / 60000);
            if (left >= 0) { el.textContent = 'Retour dans ' + duration(left); return; }
            // Le retard ne compte que les heures de travail ; un autre jour, on garde la valeur du serveur.
            var late = until.toDateString() === now.toDateString() ? worked(minuteOfDay(until), minuteOfDay(now)) : Number(el.dataset.late || 0);
            el.textContent = late > 0 ? 'En retard de ' + duration(late) : 'Retour attendu à la reprise';
        });
    }
    tick();
    setInterval(tick, 30000);

    // Recherche et filtre de l'équipe (sur le nom uniquement)
    var search = document.querySelector('[data-search]');
    var state = 'all';
    function filterTeam() {
        var needle = normalize(search.value.trim());
        var total = 0;
        each('[data-team]', function (team) {
            var shown = 0;
            each('[data-person]', function (p) {
                var ok = normalize(p.dataset.person).indexOf(needle) !== -1 && (state === 'all' || p.dataset.state === state);
                p.hidden = !ok;
                if (ok) shown++;
            }, team);
            team.hidden = shown === 0 && (needle !== '' || state !== 'all');
            total += team.hidden ? 0 : 1;
        });
        document.querySelector('[data-nomatch]').hidden = total > 0 || (needle === '' && state === 'all');
    }
    if (search) {
        search.addEventListener('input', filterTeam);
        each('[data-filter]', function (button) {
            button.addEventListener('click', function () {
                state = button.dataset.filter;
                each('[data-filter]', function (b) { b.classList.toggle('active', b === button); });
                filterTeam();
            });
        });
    }

    // Formulaire de compte : n'affiche que l'affectation utile au rôle
    var accountForm = document.querySelector('[data-account-form]');
    if (accountForm) {
        var syncRole = function () {
            var role = accountForm.querySelector('input[name=role]:checked');
            each('[data-roles]', function (field) {
                field.hidden = !role || field.dataset.roles.split(',').indexOf(role.value) === -1;
            }, accountForm);
        };
        accountForm.addEventListener('change', syncRole);
        syncRole();
    }

    // Afficher le mot de passe
    each('[data-reveal]', function (button) {
        button.addEventListener('click', function () {
            var input = button.parentElement.querySelector('input');
            input.type = input.type === 'password' ? 'text' : 'password';
            button.textContent = input.type === 'password' ? 'Afficher' : 'Masquer';
        });
    });

    each('.toast.ok', function (t) { setTimeout(function () { t.remove(); }, 5000); });

    // Actualisation du tableau de bord, jamais pendant une saisie
    if (document.querySelector('[data-autorefresh]')) {
        setInterval(function () {
            var typing = document.activeElement && /INPUT|TEXTAREA|SELECT/.test(document.activeElement.tagName);
            var filled = Array.prototype.some.call(document.querySelectorAll('[data-keep]'), function (i) { return i.value !== ''; });
            if (!document.hidden && !typing && !filled && state === 'all' && !document.querySelector('dialog[open]')) window.location.reload();
        }, 60000);
    }

    // Mode clair / sombre, mémorisé sur l'appareil
    each('[data-theme-toggle]', function (button) {
        button.addEventListener('click', function () {
            var next = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
            document.documentElement.classList.add('theming');
            setTimeout(function () { document.documentElement.classList.remove('theming'); }, 400);
            document.documentElement.dataset.theme = next;
            try { localStorage.setItem('theme', next); } catch (e) {}
        });
    });

    // Info-bulle des graphiques (survol et clavier)
    var tip = null;
    function hideTip() { if (tip) { tip.remove(); tip = null; } }
    function showTip(target, x, y) {
        if (!tip) { tip = document.createElement('div'); tip.className = 'tip'; document.body.appendChild(tip); }
        tip.textContent = target.dataset.tip;
        tip.style.left = Math.max(8, Math.min(x + 14, window.innerWidth - tip.offsetWidth - 8)) + 'px';
        tip.style.top = Math.max(8, y - tip.offsetHeight - 12) + 'px';
    }
    document.addEventListener('pointermove', function (e) {
        var target = e.target.closest && e.target.closest('[data-tip]');
        if (target) showTip(target, e.clientX, e.clientY); else hideTip();
    });
    document.addEventListener('focusin', function (e) {
        if (!e.target.dataset || !e.target.dataset.tip) return hideTip();
        var box = e.target.getBoundingClientRect();
        showTip(e.target, box.left, box.top + 20);
    });
    window.addEventListener('scroll', hideTip, { passive: true });

    // Les chiffres montent jusqu'à leur valeur à l'arrivée sur la page
    var calm = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (!calm && document.documentElement.classList.contains('animate')) {
        each('.gauge strong, .legend b, .kpi strong, .tile strong.big, .hero h1 span', function (el) {
            var parts = el.textContent.trim().match(/^(\d+)(\s?%)?$/);
            if (!parts || Number(parts[1]) === 0) return;
            var target = Number(parts[1]), suffix = parts[2] || '', start = null;
            function step(now) {
                if (start === null) start = now;
                var t = Math.min(1, (now - start) / 900);
                el.textContent = Math.round(target * (1 - Math.pow(1 - t, 3))) + suffix;
                if (t < 1) requestAnimationFrame(step);
            }
            el.textContent = '0' + suffix;
            requestAnimationFrame(step);
        });
    }

    // Indicateur d'envoi. Le bouton n'est pas désactivé : sa valeur doit être transmise.
    document.addEventListener('submit', function (event) {
        if (event.defaultPrevented) return;
        var form = event.target;
        if (form.dataset.sending) { event.preventDefault(); return; }
        form.dataset.sending = '1';
        var button = event.submitter || form.querySelector('button:not([type=button])');
        if (button && button.classList.contains('btn')) button.classList.add('loading');
    });
    // Retour arrière du navigateur : la page restaurée doit redevenir utilisable.
    window.addEventListener('pageshow', function (event) {
        if (!event.persisted) return;
        each('form[data-sending]', function (f) { delete f.dataset.sending; delete f.dataset.confirmed; });
        each('.btn.loading', function (b) { b.classList.remove('loading'); });
    });
})();
