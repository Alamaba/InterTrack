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
    function frenchDateTime(input, closes, what) {
        var box = document.createElement('div');
        box.className = 'frtime';
        var hour = document.createElement('select'), minute = document.createElement('select');
        hour.setAttribute('aria-label', 'Heure du ' + (what || 'retour')); minute.setAttribute('aria-label', 'Minutes');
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
        function pick(value) { input.value = value; pop.hidden = true; label(); input.dispatchEvent(new Event('change', { bubbles: true })); }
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
                    var day = add(grid, number, value === input.value ? 'chosen' : value === isoDay(new Date()) ? 'today' : '', function () { pick(value); });
                    // Les jours antérieurs au minimum ne sont pas proposés.
                    if (input.dataset.min && value < input.dataset.min) day.disabled = true;
                    if (input.dataset.max && value > input.dataset.max) day.disabled = true;
                })(isoDay(new Date(cursor.getFullYear(), cursor.getMonth(), n)), n);
            }
            add(pop, 'Effacer la date', 'cal-clear', function () { pick(''); });
        }
        button.addEventListener('click', function (e) {
            e.stopPropagation();
            cursor = input.value ? new Date(input.value + 'T12:00') : new Date(); cursor.setDate(1);
            draw(); pop.hidden = !pop.hidden;
            pop.classList.remove('flip', 'up');
            if (pop.hidden) return;
            if (pop.getBoundingClientRect().right > document.documentElement.clientWidth - 12) pop.classList.add('flip');
            // Pas de place en dessous mais assez au-dessus : le calendrier s'ouvre vers le haut.
            if (pop.getBoundingClientRect().bottom > window.innerHeight - 8 && button.getBoundingClientRect().top > pop.offsetHeight + 12) pop.classList.add('up');
        });
        pop.addEventListener('click', function (e) { e.stopPropagation(); });
        document.addEventListener('click', function () { pop.hidden = true; });
        wrap.addEventListener('keydown', function (e) { if (e.key === 'Escape') pop.hidden = true; });
        input.addEventListener('sync', label);
        label();
    }
    each('[data-fr-date]', frenchDate);

    // Sélecteur d'heure : même esprit que le calendrier, heures sur 24 h, minutes par 5.
    function frenchTime(input) {
        var wrap = document.createElement('div'), button = document.createElement('button'), pop = document.createElement('div');
        wrap.className = 'frdate frtime'; button.type = 'button'; button.className = 'frdate-field'; pop.className = 'calendar timepick'; pop.hidden = true;
        input.type = 'hidden'; input.after(wrap); wrap.append(button, pop);
        var hour = null;

        function label() {
            button.textContent = input.value || '--:--';
            button.classList.toggle('empty', !input.value);
            button.disabled = input.disabled;
        }
        function cell(parent, text, className, action) {
            var b = document.createElement('button'); b.type = 'button'; b.textContent = text; b.className = className || '';
            b.addEventListener('click', function (e) { e.stopPropagation(); action(); }); parent.appendChild(b); return b;
        }
        function set(value) { input.value = value; label(); input.dispatchEvent(new Event('change', { bubbles: true })); }
        function draw() {
            pop.textContent = '';
            var current = input.value ? input.value.split(':') : [null, null];
            [['Heure', 24, 1, 6], ['Minutes', 12, 5, 6]].forEach(function (col, which) {
                var title = document.createElement('div'); title.className = 'time-title'; title.textContent = col[0]; pop.appendChild(title);
                var grid = document.createElement('div'); grid.className = 'time-grid'; pop.appendChild(grid);
                for (var i = 0; i < col[1]; i++) {
                    (function (n) {
                        var text = (n < 10 ? '0' : '') + n;
                        var chosen = which === 0 ? hour === n || (hour === null && current[0] !== null && +current[0] === n) : current[1] !== null && +current[1] === n;
                        cell(grid, text, chosen ? 'chosen' : '', function () {
                            if (which === 0) {
                                hour = n; set(text + ':' + (current[1] || '00')); draw();
                            } else {
                                var h = hour !== null ? hour : (current[0] !== null ? +current[0] : null);
                                if (h === null) return;
                                set((h < 10 ? '0' : '') + h + ':' + text); pop.hidden = true;
                            }
                        });
                    })(i * col[2]);
                }
            });
            cell(pop, 'Effacer', 'cal-clear', function () { hour = null; set(''); pop.hidden = true; });
        }
        button.addEventListener('click', function (e) {
            e.stopPropagation();
            document.querySelectorAll('.calendar').forEach(function (other) { if (other !== pop) other.hidden = true; });
            hour = null; draw(); pop.hidden = !pop.hidden;
            pop.classList.remove('flip', 'up');
            if (pop.hidden) return;
            if (pop.getBoundingClientRect().right > document.documentElement.clientWidth - 12) pop.classList.add('flip');
            if (pop.getBoundingClientRect().bottom > window.innerHeight - 8 && button.getBoundingClientRect().top > pop.offsetHeight + 12) pop.classList.add('up');
        });
        pop.addEventListener('click', function (e) { e.stopPropagation(); });
        document.addEventListener('click', function () { pop.hidden = true; });
        wrap.addEventListener('keydown', function (e) { if (e.key === 'Escape') pop.hidden = true; });
        input.addEventListener('sync', label);
        label();
    }
    each('[data-fr-time]', frenchTime);


    // Désignation d'un intérimaire : durées en un clic et résumé avant validation
    each('[data-interim]', function (form) {
        var from = form.querySelector('[name=starts_on]'), to = form.querySelector('[name=ends_on]');
        var recap = form.querySelector('[data-recap]');
        function date(value) { return new Date(value + 'T12:00'); }
        function end(span) {
            var d = date(from.value);
            // La semaine de travail se termine le jeudi.
            d.setDate(d.getDate() + (span === 'week' ? (4 - d.getDay() + 7) % 7 : Number(span)));
            return isoDay(d);
        }
        function apply(span) {
            if (!from.value) { from.value = form.dataset.today; from.dispatchEvent(new Event('sync')); }
            to.value = end(span);
            to.dispatchEvent(new Event('sync'));
        }
        function summary() {
            each('[data-span]', function (b) { b.classList.toggle('active', !!from.value && to.value === end(b.dataset.span)); }, form);
            var person = form.querySelector('[name=user_id]:checked');
            var days = from.value && to.value ? Math.round((date(to.value) - date(from.value)) / 86400000) + 1 : 0;
            recap.hidden = !person || days === 0;
            if (recap.hidden) return;
            recap.classList.toggle('wrong', days < 1);
            recap.textContent = days < 1 ? 'La date de fin doit suivre la date de début.'
                : person.dataset.name + ' assurera l\'intérim ' + (days === 1
                    ? 'le ' + longDay.format(date(from.value))
                    : 'du ' + longDay.format(date(from.value)) + ' au ' + longDay.format(date(to.value)) + ' (' + days + ' jours)') + '.';
        }
        form.addEventListener('click', function (e) {
            var chip = e.target.closest('[data-span]');
            if (chip) { apply(chip.dataset.span); summary(); }
        });
        form.addEventListener('change', summary);
        // Une seule personne possible : elle est déjà choisie.
        var people = form.querySelectorAll('[name=user_id]');
        if (people.length === 1) people[0].checked = true;
        if (!to.value) apply('week');
        summary();
    });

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
        var until = form.querySelector('[name=expected_return_at]'), planned = form.querySelector('[name=planned_start_at]');
        function syncType() {
            var type = form.querySelector('input[name=type]:checked').value;
            var personal = type === 'personnel';
            form.querySelector('[data-destination-label]').textContent = personal ? 'Lieu (facultatif)' : 'Où allez-vous ?';
            form.querySelector('[data-personal-hint]').hidden = !personal;
            form.querySelector('[data-planned]').hidden = !personal;
            form.querySelector('[data-return]').hidden = !personal;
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
            if (button.hasAttribute('data-start')) {
                var from = button.dataset.start;
                planned.value = from === '' ? '' : form.dataset.today + 'T' + clock(addWorked(minuteOfDay(new Date()), Number(from)));
                planned.dispatchEvent(new Event('sync'));
                each('[data-start]', function (b) { b.classList.toggle('active', b === button); }, form);
            }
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
        frenchDateTime(planned, form.dataset.closes, 'départ');
        planned.addEventListener('input', function () { each('[data-start]', function (b) { b.classList.toggle('active', b.dataset.start === '' && !planned.value); }, form); });
        until.addEventListener('input', function () { each('[data-minutes]', function (b) { b.classList.remove('active'); }, form); });
        if (!until.value) setDuration(form.querySelector('[data-minutes="60"]'));
        syncType();
    });

    // Listes déroulantes aux couleurs de l'application. Le <select> reste dans la page :
    // c'est lui qui est envoyé avec le formulaire, et il sert seul sur un navigateur ancien.
    var dropdowns = 0;
    function dropdown(select) {
        if (!HTMLElement.prototype.hasOwnProperty('popover') || select.multiple) return;
        var number = ++dropdowns;
        var wrap = document.createElement('div'), button = document.createElement('button'), text = document.createElement('span');
        var pop = document.createElement('div'), list = document.createElement('div'), search = null;
        wrap.className = 'dd'; button.type = 'button'; button.className = 'dd-field'; text.className = 'dd-text';
        pop.className = 'dd-pop'; pop.popover = 'auto'; pop.id = 'dd-' + number;
        list.className = 'dd-list'; list.setAttribute('role', 'listbox');
        // Heures et minutes : en grille, pour choisir sans long défilement.
        if (select.closest('.frtime') || select.dataset.grid !== undefined) pop.classList.add('grid-list');

        var name = select.getAttribute('aria-label') || '';
        if (select.id) {
            var label = document.querySelector('label[for="' + select.id + '"]');
            if (label) name = label.textContent.trim();
            button.id = select.id; select.removeAttribute('id');
        }
        button.setAttribute('aria-haspopup', 'listbox');
        button.setAttribute('aria-expanded', 'false');
        button.popoverTargetElement = pop;
        list.setAttribute('aria-label', name);

        select.before(wrap);
        wrap.append(select, button, pop);
        button.append(text);
        select.classList.add('dd-native'); select.tabIndex = -1; select.setAttribute('aria-hidden', 'true');

        var items = Array.prototype.map.call(select.options, function (source) {
            var item = document.createElement('button');
            item.type = 'button'; item.className = 'dd-item'; item.setAttribute('role', 'option'); item.tabIndex = -1;
            item.dataset.value = source.value;
            // « Service (Département) » : la précision passe sur une seconde ligne.
            var parts = source.textContent.trim().match(/^(.+?)\s*\((.+)\)$/);
            var main = document.createElement('span'); main.textContent = parts ? parts[1] : source.textContent.trim();
            if (parts) { var note = document.createElement('small'); note.textContent = parts[2]; main.appendChild(note); }
            item.appendChild(main);
            if (source.value === '') item.classList.add('blank');
            item.addEventListener('click', function () { choose(source.value); });
            list.appendChild(item);
            return item;
        });

        if (items.length > 10 && !pop.classList.contains('grid-list')) {
            search = document.createElement('input');
            search.type = 'search'; search.className = 'dd-search'; search.placeholder = 'Rechercher…';
            search.setAttribute('aria-label', 'Rechercher dans la liste');
            // La recherche ne fait pas partie du formulaire.
            search.setAttribute('form', 'dd-none');
            search.addEventListener('input', function () { filter(search.value); });
            search.addEventListener('change', function (e) { e.stopPropagation(); });
            pop.appendChild(search);
        }
        // Sur téléphone, le panneau rappelle ce que l'on choisit.
        var title = document.createElement('strong'); title.className = 'dd-title'; title.textContent = name; title.setAttribute('aria-hidden', 'true');
        pop.prepend(title);
        var nothing = document.createElement('p'); nothing.className = 'dd-empty'; nothing.textContent = 'Aucun résultat'; nothing.hidden = true;
        pop.append(list, nothing);

        function visible() { return items.filter(function (i) { return !i.hidden; }); }
        function filter(value) {
            var needle = normalize(value.trim());
            items.forEach(function (i) { i.hidden = normalize(i.textContent).indexOf(needle) === -1; });
            nothing.hidden = visible().length > 0;
        }
        function render() {
            var current = select.options[select.selectedIndex];
            text.textContent = current ? current.textContent.trim() : '';
            button.classList.toggle('blank', !current || current.value === '');
            button.disabled = select.disabled;
            if (name) button.setAttribute('aria-label', name + ' : ' + text.textContent);
            items.forEach(function (i, index) { i.setAttribute('aria-selected', index === select.selectedIndex ? 'true' : 'false'); });
        }
        function choose(value) {
            var changed = select.value !== value;
            select.value = value;
            pop.hidePopover();
            button.focus();
            if (!changed) return;
            wrap.classList.remove('invalid');
            select.dispatchEvent(new Event('input', { bubbles: true }));
            select.dispatchEvent(new Event('change', { bubbles: true }));
        }
        // Suit aussi les valeurs posées par le script (durées proposées, « Refaire mon dernier départ »).
        var native = Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, 'value');
        Object.defineProperty(select, 'value', {
            configurable: true,
            get: function () { return native.get.call(select); },
            set: function (value) { native.set.call(select, value); render(); }
        });
        select.addEventListener('change', render);
        select.addEventListener('invalid', function () { wrap.classList.add('invalid'); });

        // Sous le champ, ou au-dessus s'il manque de la place. Sur téléphone, le CSS l'ancre en bas.
        function place() {
            pop.style.cssText = '';
            if (window.matchMedia('(max-width:620px)').matches) return;
            var box = button.getBoundingClientRect(), view = document.documentElement.clientWidth;
            var width = Math.min(Math.max(box.width, pop.classList.contains('grid-list') ? 290 : 220), view - 24);
            var below = window.innerHeight - box.bottom - 14, above = box.top - 14;
            var up = below < Math.min(pop.scrollHeight, 300) && above > below;
            pop.style.width = width + 'px';
            pop.style.left = Math.max(12, Math.min(box.left, view - width - 12)) + 'px';
            pop.style.maxHeight = Math.max(140, Math.min(340, up ? above : below)) + 'px';
            if (up) { pop.style.bottom = (window.innerHeight - box.top + 6) + 'px'; pop.classList.add('up'); }
            else { pop.style.top = (box.bottom + 6) + 'px'; pop.classList.remove('up'); }
        }
        pop.addEventListener('toggle', function () {
            var open = pop.matches(':popover-open');
            button.setAttribute('aria-expanded', open ? 'true' : 'false');
            if (!open) return;
            if (search) { search.value = ''; filter(''); }
            place();
            var current = items[select.selectedIndex] || items[0];
            if (!current) return;
            list.scrollTop = current.offsetTop - list.offsetTop - list.clientHeight / 2 + current.offsetHeight / 2;
            current.focus({ preventScroll: true });
        });
        function follow(e) { if (pop.matches(':popover-open') && !pop.contains(e.target) && !window.matchMedia('(max-width:620px)').matches) pop.hidePopover(); }
        window.addEventListener('scroll', follow, true);
        window.addEventListener('resize', function () { if (pop.matches(':popover-open')) place(); });

        button.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); pop.showPopover(); }
        });
        var typed = '', timer;
        pop.addEventListener('keydown', function (e) {
            var shown = visible(), at = shown.indexOf(document.activeElement), next = null;
            var columns = pop.classList.contains('grid-list') ? getComputedStyle(list).gridTemplateColumns.split(' ').length : 1;
            if (e.key === 'Tab') { e.preventDefault(); pop.hidePopover(); button.focus(); return; }
            if (e.key === 'ArrowDown') next = at < 0 ? 0 : at + columns;
            else if (e.key === 'ArrowUp') next = at - columns;
            else if (e.key === 'ArrowRight' && columns > 1) next = at + 1;
            else if (e.key === 'ArrowLeft' && columns > 1) next = at - 1;
            else if (e.key === 'Home' && e.target !== search) next = 0;
            else if (e.key === 'End' && e.target !== search) next = shown.length - 1;
            else if (e.key === 'Enter' && e.target === search) { e.preventDefault(); if (shown.length) shown[0].click(); return; }
            else if (e.target !== search && e.key.length === 1 && e.key !== ' ') {
                // Saisie directe : va à la première entrée qui commence ainsi.
                typed += normalize(e.key); clearTimeout(timer); timer = setTimeout(function () { typed = ''; }, 700);
                var match = shown.filter(function (i) { return normalize(i.textContent).indexOf(typed) === 0; })[0];
                if (match) match.focus();
                return;
            }
            if (next === null || !shown.length) return;
            e.preventDefault();
            shown[Math.max(0, Math.min(shown.length - 1, next))].focus();
        });
        render();
    }
    each('select', dropdown);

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
    // Recherche d'une personne dans l'annuaire pour préremplir un compte.
    var lookup = document.querySelector('[data-directory]');
    if (lookup) {
        var term = lookup.querySelector('input'), list = lookup.querySelector('.dir-results');
        var status = lookup.querySelector('[role=status]'), timer, asked = 0;
        var pick = function (person) {
            var fields = term.form.elements;
            fields.name.value = person.name;
            fields.username.value = person.username;
            if (person.phone && !fields.phone.value) fields.phone.value = person.phone;
            term.value = ''; list.hidden = true;
            status.textContent = person.name + ' sélectionné(e). Choisissez maintenant le rôle.';
        };
        var show = function (people) {
            list.textContent = '';
            people.forEach(function (person) {
                var item = document.createElement('button'), name = document.createElement('strong'), detail = document.createElement('span');
                item.type = 'button';
                item.disabled = person.taken;
                name.textContent = person.name;
                detail.textContent = person.username + (person.taken ? ' · a déjà un compte' : '');
                item.append(name, detail);
                item.addEventListener('click', function () { pick(person); });
                list.appendChild(item);
            });
            list.hidden = !people.length;
            status.textContent = people.length ? '' : 'Aucune personne trouvée.';
        };
        term.addEventListener('input', function () {
            clearTimeout(timer);
            var value = term.value.trim(), turn = ++asked;
            if (value.length < 2) { list.hidden = true; return; }
            timer = setTimeout(function () {
                fetch(lookup.dataset.directory + '?q=' + encodeURIComponent(value), { headers: { Accept: 'application/json' } })
                    .then(function (response) { if (!response.ok) throw new Error(); return response.json(); })
                    .then(function (data) { if (turn === asked) show(data.people); })
                    .catch(function () { if (turn === asked) { list.hidden = true; status.textContent = 'L\'annuaire ne répond pas. Saisissez le nom et l\'identifiant à la main.'; } });
            }, 300);
        });
        // Entrée ne doit pas enregistrer le compte pendant la recherche.
        term.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
    }

    var accountForm = document.querySelector('[data-account-form]');
    if (accountForm) {
        var syncRole = function () {
            var role = accountForm.querySelector('input[name=role]:checked');
            each('[data-roles]', function (field) {
                field.hidden = !role || field.dataset.roles.split(',').indexOf(role.value) === -1;
                // Un champ masqué ne doit pas bloquer l'envoi du formulaire.
                each('[data-required]', function (input) { input.required = !field.hidden; }, field);
            }, accountForm);
        };
        // Mot de passe local : pour un administrateur ou pour un compte créé hors annuaire.
        var syncMode = function () {
            var role = accountForm.querySelector('input[name=role]:checked'), mode = accountForm.querySelector('input[name=directory_login]:checked');
            var local = !!role && (role.value === 'admin' || (mode && mode.value === '0'));
            each('[data-when]', function (field) {
                field.hidden = (field.dataset.when === 'local') !== local;
                each('[data-required]', function (input) { input.required = !field.hidden; }, field);
            }, accountForm);
        };
        accountForm.addEventListener('change', function () { syncRole(); syncMode(); });
        syncMode();
        syncRole();
    }

    // Copier une clé ou des codes
    each('[data-copy]', function (button) {
        button.addEventListener('click', function () {
            if (!navigator.clipboard) return;
            navigator.clipboard.writeText(button.dataset.copy).then(function () { button.textContent = 'Copié ✓'; });
        });
    });

    // Afficher le mot de passe
    each('[data-reveal]', function (button) {
        button.addEventListener('click', function () {
            var input = button.parentElement.querySelector('input');
            input.type = input.type === 'password' ? 'text' : 'password';
            button.textContent = input.type === 'password' ? 'Afficher' : 'Masquer';
        });
    });

    // Mot de passe provisoire tiré au hasard, sans les caractères qui se confondent (0 et O, 1, l et I)
    function randomIndex(length) {
        var box = new Uint32Array(1), limit = Math.floor(4294967296 / length) * length;
        do { window.crypto.getRandomValues(box); } while (box[0] >= limit);
        return box[0] % length;
    }
    function newPassword(banned) {
        var sets = ['ABCDEFGHJKMNPQRSTUVWXYZ', 'abcdefghjkmnpqrstuvwxyz', '23456789'], all = sets.join(''), value, plain;
        do {
            value = '';
            for (var i = 0; i < 12; i++) value += (i && i % 4 === 0 ? '-' : '') + all[randomIndex(all.length)];
            plain = value.toLowerCase();
        } while (!sets.every(function (set) { return value.split('').some(function (c) { return set.indexOf(c) !== -1; }); })
            || banned.some(function (part) { return plain.indexOf(part) !== -1; }));
        return value;
    }
    each('[data-generate]', function (button) {
        var form = button.form, input = document.getElementById(button.dataset.generate);
        var copy = form.querySelector('[data-copy-from]'), note = form.querySelector('[data-generated]');
        button.addEventListener('click', function () {
            // Le mot de passe ne doit contenir ni le nom ni l'identifiant, comme l'exige le serveur.
            var banned = (form.elements.username.value + ' ' + form.elements.name.value).toLowerCase().split(/\s+/)
                .filter(function (part) { return part.length >= 4; });
            input.value = newPassword(banned);
            input.type = 'text';
            input.parentElement.querySelector('[data-reveal]').textContent = 'Masquer';
            button.querySelector('span').textContent = 'Un autre';
            copy.textContent = 'Copier'; copy.hidden = false; note.hidden = false;
        });
        copy.addEventListener('click', function () {
            function done() { copy.textContent = 'Copié ✓'; }
            // Sans HTTPS, le presse-papiers moderne est indisponible : on copie la sélection.
            function fallback() { input.type = 'text'; input.select(); if (document.execCommand('copy')) done(); }
            if (navigator.clipboard) navigator.clipboard.writeText(input.value).then(done, fallback); else fallback();
        });
        input.addEventListener('input', function () { copy.hidden = !input.value; copy.textContent = 'Copier'; note.hidden = true; });
    });

    each('.toast.ok', function (t) { setTimeout(function () { t.remove(); }, 5000); });

    // Actualisation du tableau de bord, jamais pendant une saisie
    if (document.querySelector('[data-autorefresh]')) {
        setInterval(function () {
            var typing = document.activeElement && (/INPUT|TEXTAREA|SELECT/.test(document.activeElement.tagName) || document.activeElement.closest('.dd'));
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

    // Demande de congé : calcul des jours et signature dessinée.
    // Profil : la signature se dessine ici (ou s'importe) une fois pour toutes.
    each('[data-profile-signature]', function (form) {
        var dialog = document.getElementById('profile-signature'), pad = dialog.querySelector('canvas'), ctx = pad.getContext('2d'), drawing = false, inked = false;
        function reset() { ctx.clearRect(0, 0, pad.width, pad.height); ctx.lineWidth = 3; ctx.lineCap = 'round'; ctx.lineJoin = 'round'; ctx.strokeStyle = '#14206b'; inked = false; }
        function point(e) { var b = pad.getBoundingClientRect(); return [(e.clientX - b.left) * pad.width / b.width, (e.clientY - b.top) * pad.height / b.height]; }
        pad.addEventListener('pointerdown', function (e) { drawing = true; pad.setPointerCapture(e.pointerId); var p = point(e); ctx.beginPath(); ctx.moveTo(p[0], p[1]); ctx.lineTo(p[0] + .1, p[1] + .1); ctx.stroke(); inked = true; });
        pad.addEventListener('pointermove', function (e) { if (!drawing) return; var p = point(e); ctx.lineTo(p[0], p[1]); ctx.stroke(); });
        ['pointerup', 'pointercancel'].forEach(function (n) { pad.addEventListener(n, function () { drawing = false; }); });
        dialog.addEventListener('close', reset);
        dialog.querySelector('[data-profile-erase]').addEventListener('click', reset);
        dialog.querySelector('[data-profile-ok]').addEventListener('click', function () {
            if (!inked) return;
            form.querySelector('input[name=drawing]').value = pad.toDataURL('image/png');
            form.submit();
        });
        reset();
    });

    // Un fichier choisi s'envoie aussitôt.
    each('input[data-auto-submit]', function (input) { input.addEventListener('change', function () { if (input.files.length) input.form.submit(); }); });

    // Cachet de signature : cadre ouvert, nom en haut, signature, date et heure en bas, logo de l'application.
    function stampSignature(rawUrl, signer) {
        return new Promise(function (resolve) {
            var img = new Image();
            img.onload = function () {
                var W = 720, H = 214, c = document.createElement('canvas'); c.width = W; c.height = H;
                var g = c.getContext('2d'), line = '#8a93a8', ink = '#10192b';
                g.lineWidth = 2; g.strokeStyle = line; g.fillStyle = ink; g.textBaseline = 'middle';
                var now = new Date(), p = function (n) { return (n < 10 ? '0' : '') + n; }, off = -now.getTimezoneOffset();
                var when = p(now.getDate()) + '/' + p(now.getMonth() + 1) + '/' + now.getFullYear() + ' ' + p(now.getHours()) + ':' + p(now.getMinutes()) + ':' + p(now.getSeconds())
                    + '(UTC' + (off < 0 ? '-' : '+') + p(Math.floor(Math.abs(off) / 60)) + ':' + p(Math.abs(off) % 60) + ')';
                g.font = '24px Arial, Helvetica, sans-serif';
                var lx0 = W - 176, nameX = 92, nameW = g.measureText(signer).width, whenW = g.measureText(when).width, top = 22, bottom = H - 22;
                // Cadre : filet à gauche, en haut jusqu'au nom, en bas jusqu'à l'heure puis jusqu'au logo.
                g.beginPath(); g.moveTo(66, top); g.lineTo(14, top); g.lineTo(8, top + 6); g.lineTo(8, bottom - 6); g.lineTo(14, bottom); g.lineTo(80, bottom); g.stroke();
                g.beginPath(); g.moveTo(nameX + whenW + 12, bottom); g.lineTo(lx0 - 12, bottom); g.stroke();
                g.fillText(signer, nameX - 8, top); g.fillText(when, nameX - 8, bottom);
                // Signature : dans la zone centrale, sans la déformer.
                var zx = 28, zy = top + 18, zw = W - 56, zh = bottom - top - 36, r = Math.min(zw / img.width, zh / img.height);
                g.drawImage(img, zx + (zw - img.width * r) / 2, zy + (zh - img.height * r) / 2, img.width * r, img.height * r);
                // Logo : pastille aux couleurs de l'application et son nom.
                var lx = W - 176, ly = bottom + 17, s = 34;
                var grad = g.createConicGradient ? g.createConicGradient(Math.PI * 0.67, lx + s / 2, ly - s / 2) : g.createLinearGradient(lx, ly - s, lx + s, ly);
                [[0, '#ff6a3d'], [.33, '#ffb23d'], [.66, '#0e9f8a'], [1, '#ff6a3d']].forEach(function (a) { grad.addColorStop(a[0], a[1]); });
                g.fillStyle = grad; g.beginPath(); g.roundRect ? g.roundRect(lx, ly - s, s, s, 11) : g.rect(lx, ly - s, s, s); g.fill();
                g.fillStyle = '#ffffff'; g.beginPath(); g.arc(lx + s / 2, ly - s / 2, 7, 0, Math.PI * 2); g.fill();
                g.fillStyle = ink; g.font = 'bold 28px Arial, Helvetica, sans-serif'; g.fillText('InterTrack', lx + s + 10, ly - s / 2 + 1);
                resolve(c.toDataURL('image/png'));
            };
            img.src = rawUrl;
        });
    }

    // Fiche d'autorisation d'absence : signature dessinée, puis placée où l'on veut sur la fiche.
    each('[data-absence-sign]', function (form) {
        var page = document.querySelector('[data-sig-page]'), imgs = page.querySelectorAll('img[data-sig]');
        var value = form.querySelector('[data-sig-value]'), fx = form.querySelector('[data-sig-x]'), fy = form.querySelector('[data-sig-y]');
        var size = form.querySelector('[data-sig-size]'), help = form.querySelector('[data-sig-help]'), label = form.querySelector('[data-sig-label]');
        var dialog = document.getElementById('absence-signature'), pad = dialog.querySelector('canvas'), ctx = pad.getContext('2d');
        var signer = form.dataset.signer || '';
        var saves = form.querySelectorAll('[data-sig-save]'), state = { x: +form.dataset.x, y: +form.dataset.y, w: +form.dataset.w };
        var signed = form.hasAttribute('data-signed'), inked = false, drawing = false;


        function stamp(rawUrl) { return stampSignature(rawUrl, signer); }

        function slipOf(img) { return img.parentElement; }
        function clamp() {
            var img = imgs[0], box = slipOf(img).getBoundingClientRect();
            var h = box.height ? img.getBoundingClientRect().height / box.height * 100 : 10;
            state.w = Math.min(60, Math.max(8, state.w));
            state.x = Math.min(Math.max(0, state.x), 100 - state.w);
            state.y = Math.min(Math.max(0, state.y), Math.max(0, 100 - h));
        }
        function apply() {
            imgs.forEach(function (img) { img.style.width = state.w + '%'; });
            clamp();
            imgs.forEach(function (img) { img.style.left = state.x + '%'; img.style.top = state.y + '%'; });
            fx.value = state.x.toFixed(2); fy.value = state.y.toFixed(2); size.value = Math.round(state.w);
        }
        function show(url) {
            if (url) { value.value = url; imgs.forEach(function (img) { img.src = url; img.hidden = false; }); }
            signed = signed || !!url;
            size.disabled = !signed;
            saves.forEach(function (b) { b.disabled = !signed; });
            label.textContent = form.querySelector('[data-sig-reuse]') ? 'Signer avec ma signature' : 'Refaire la signature';
            help.textContent = 'Glissez la signature sur la fiche pour la déplacer ; elle se répète sur les deux exemplaires.';
            imgs[0].addEventListener('load', apply, { once: true });
            apply();
        }

        // Déplacement à la souris, au doigt ou au stylet : l'un ou l'autre exemplaire.
        imgs.forEach(function (img) {
            img.addEventListener('pointerdown', function (e) {
                e.preventDefault(); img.setPointerCapture(e.pointerId); img.classList.add('drag');
                var box = slipOf(img).getBoundingClientRect(), r = img.getBoundingClientRect();
                var dx = e.clientX - r.left, dy = e.clientY - r.top;
                function move(ev) {
                    state.x = (ev.clientX - dx - box.left) / box.width * 100;
                    state.y = (ev.clientY - dy - box.top) / box.height * 100;
                    apply();
                }
                function stop() { img.classList.remove('drag'); img.removeEventListener('pointermove', move); img.removeEventListener('pointerup', stop); img.removeEventListener('pointercancel', stop); }
                img.addEventListener('pointermove', move); img.addEventListener('pointerup', stop); img.addEventListener('pointercancel', stop);
            });
        });
        size.addEventListener('input', function () { state.w = +size.value; apply(); });

        // Cadre de signature.
        function reset() { ctx.clearRect(0, 0, pad.width, pad.height); ctx.lineWidth = 3; ctx.lineCap = 'round'; ctx.lineJoin = 'round'; ctx.strokeStyle = '#14206b'; inked = false; }
        function point(e) { var b = pad.getBoundingClientRect(); return [(e.clientX - b.left) * pad.width / b.width, (e.clientY - b.top) * pad.height / b.height]; }
        pad.addEventListener('pointerdown', function (e) { drawing = true; pad.setPointerCapture(e.pointerId); var p = point(e); ctx.beginPath(); ctx.moveTo(p[0], p[1]); ctx.lineTo(p[0] + .1, p[1] + .1); ctx.stroke(); inked = true; });
        pad.addEventListener('pointermove', function (e) { if (!drawing) return; var p = point(e); ctx.lineTo(p[0], p[1]); ctx.stroke(); });
        ['pointerup', 'pointercancel'].forEach(function (n) { pad.addEventListener(n, function () { drawing = false; }); });
        dialog.addEventListener('close', reset);
        dialog.querySelector('[data-sig-erase]').addEventListener('click', reset);
        dialog.querySelector('[data-sig-ok]').addEventListener('click', function () { if (!inked) return; var raw = pad.toDataURL('image/png'); stamp(raw).then(show); dialog.close(); });
        var reuse = form.querySelector('[data-sig-reuse]');
        if (reuse) reuse.addEventListener('click', function () { stamp(value.dataset.last).then(show); });
        reset();
        if (signed) { size.disabled = false; imgs[0].complete ? apply() : imgs[0].addEventListener('load', apply, { once: true }); }
    });

    // Ouverture de session : type de demande et heure limite selon le jour choisi.
    each('[data-session]', function (form) {
        var date = form.querySelector('input[name=work_date]'), note = form.querySelector('[data-session-note]');
        var holidays = JSON.parse(form.dataset.holidays), workdays = JSON.parse(form.dataset.workdays), cutoff = form.dataset.cutoff;
        var isWork = function (d) { return workdays.indexOf(d.getDay()) !== -1 && holidays.indexOf(isoDay(d)) === -1; };
        var long = new Intl.DateTimeFormat('fr-FR', { weekday: 'long', day: '2-digit', month: '2-digit' });
        function refresh() {
            if (!date.value) return;
            var day = new Date(date.value + 'T12:00'), limit = new Date(day), weekend = !isWork(day);
            for (var i = 0; i < 30 && !isWork(limit); i++) limit.setDate(limit.getDate() - 1);
            var parts = cutoff.split(':');
            var late = new Date(limit.getFullYear(), limit.getMonth(), limit.getDate(), +parts[0], +parts[1]) < new Date();
            var close = closes[date.value];
            note.textContent = (weekend ? 'Week-end ou jour férié' : 'Après les heures de travail') + ' : à déposer au plus tard le ' + long.format(limit) + ' à ' + cutoff + (late && !relax ? ' — ce délai est dépassé.' : '.') + (close ? ' Début possible à partir de ' + close + '.' : '');
            note.classList.toggle('error', late && !relax);
        }
        // Une ligne par personne : décochée, ses heures sont désactivées ; la première heure saisie est reprise par les lignes vides.
        var problem = form.querySelector('[data-session-error]');
        function fill(t, value) { t.value = value; t.dispatchEvent(new Event('sync')); }
        form.addEventListener('change', function (e) {
            var row = e.target.closest('[data-session-row]');
            if (row) {
                var box = row.querySelector('input[type=checkbox]');
                row.querySelectorAll('input[data-fr-time]').forEach(function (t) { t.disabled = !box.checked; t.dispatchEvent(new Event('sync')); });
                if (e.target.matches('input[data-fr-time]') && e.target.value) {
                    var which = e.target.name.split('[').pop();
                    form.querySelectorAll('[data-session-row] input[data-fr-time][name$="[' + which + '"]').forEach(function (t) {
                        if (!t.disabled && !t.value) fill(t, e.target.value);
                    });
                }
            }
            check();
            refresh();
        });
        // La fin doit venir après le début, pour chaque personne cochée.
        var relax = form.hasAttribute('data-relax'), closes = relax ? {} : JSON.parse(form.dataset.closes);
        function check() {
            var message = '', close = closes[date.value] || '';
            form.querySelectorAll('[data-session-row]').forEach(function (row) {
                var t = row.querySelectorAll('input[data-fr-time]'), who = row.querySelector('.switch span').firstChild.textContent.trim();
                if (message || t[0].disabled) return;
                if (!t[0].value || !t[1].value) message = who + ' : indiquez l\'heure de début et l\'heure de fin.';
                else if (close && t[0].value < close) message = who + ' : le travail se termine à ' + close + ' ce jour-là, la session ne peut pas commencer à ' + t[0].value + '.';
                else if (t[1].value <= t[0].value) message = who + ' : la fin (' + t[1].value + ') doit être après le début (' + t[0].value + ').';
            });
            return message;
        }
        function show() { var m = check(); problem.textContent = m; problem.hidden = !m; return m; }
        form.addEventListener('submit', function (e) {
            if (show()) { e.preventDefault(); delete form.dataset.sending; problem.scrollIntoView({ block: 'center' }); }
        });
        form.addEventListener('change', function () { if (!problem.hidden) show(); });
        refresh();
    });

    each('[data-leave]', function (form) {
        // Congé exceptionnel : la colonne choisie ressort dans le tableau, les autres s'estompent.
        var pick = form.querySelector('select[name=exceptional]'), keys = ['marriage', 'paternity', 'child_marriage', 'death_close', 'death_other'];
        function mark() {
            form.querySelectorAll('.paper-table tr').forEach(function (row) {
                Array.prototype.forEach.call(row.children, function (cell, i) {
                    cell.classList.toggle('is-pick', pick.value === keys[i]);
                    cell.classList.toggle('is-dim', pick.value !== keys[i]);
                });
            });
        }
        if (pick) { pick.addEventListener('change', mark); mark(); }
        var holidays = JSON.parse(form.dataset.holidays), workdays = JSON.parse(form.dataset.workdays);
        var from = form.querySelector('input[name=starts_on]'), to = form.querySelector('input[name=ends_on]'), note = form.querySelector('[data-leave-note]');
        var out = function (name) { return form.querySelector('[data-out=' + name + ']'); };
        var shown = new Intl.DateTimeFormat('fr-FR', { day: '2-digit', month: '2-digit', year: 'numeric' });
        var isWork = function (d) { return workdays.indexOf(d.getDay()) !== -1 && holidays.indexOf(isoDay(d)) === -1; };

        // Congé exceptionnel : la date de fin ne peut pas dépasser le nombre de jours autorisés.
        var today = to.dataset.min;
        function limit() {
            var max = pick && pick.value ? Number(pick.options[pick.selectedIndex].dataset.max) : 0, end = '';
            if (max && from.value) {
                var day = new Date(from.value + 'T12:00'), count = isWork(day) ? 1 : 0;
                while (count < max) { day.setDate(day.getDate() + 1); if (isWork(day)) count++; }
                end = isoDay(day);
            }
            to.dataset.min = from.value && from.value > today ? from.value : today;
            if (end) to.dataset.max = end; else delete to.dataset.max;
            if (end && to.value > end) { to.value = ''; to.dispatchEvent(new Event('sync')); }
            return max;
        }

        function compute() {
            var max = limit();
            if (!from.value || !to.value || to.value < from.value) {
                ['working', 'off', 'resume'].forEach(function (n) { out(n).textContent = '—'; });
                note.textContent = from.value && to.value ? 'La date de fin doit suivre la date de début.' : note.dataset.help;
                return;
            }
            var working = 0, off = 0, day = new Date(from.value + 'T12:00'), end = new Date(to.value + 'T12:00');
            for (; day <= end; day.setDate(day.getDate() + 1)) { if (isWork(day)) working++; else off++; }
            var resume = new Date(to.value + 'T12:00');
            for (var i = 0; i < 60; i++) { resume.setDate(resume.getDate() + 1); if (isWork(resume)) break; }
            out('working').textContent = working; out('off').textContent = off; out('resume').textContent = shown.format(resume);
            note.textContent = working ? '' : 'Cette période ne contient aucun jour ouvrable.';
            if (max && working > max) note.textContent = 'Ce congé exceptionnel est limité à ' + max + ' jour(s) ouvrable(s).';
        }
        note.dataset.help = note.textContent;
        form.addEventListener('change', compute);
        compute();

        // Signature : dessin sur un cadre, conservé en image PNG.
        var dialog = document.getElementById('signature'), pad = dialog.querySelector('canvas'), ctx = pad.getContext('2d');
        var value = form.querySelector('[data-signature-value]'), empty = form.querySelector('[data-signature-empty]');
        var done = form.querySelector('[data-signature-done]'), preview = form.querySelector('[data-signature-preview]');
        var drawing = false, inked = false, signer = form.dataset.signer || '';

        function reset() {
            ctx.clearRect(0, 0, pad.width, pad.height);
            ctx.lineWidth = 3; ctx.lineCap = 'round'; ctx.lineJoin = 'round'; ctx.strokeStyle = '#14206b';
            inked = false;
        }
        function point(e) {
            var box = pad.getBoundingClientRect();
            return [(e.clientX - box.left) * pad.width / box.width, (e.clientY - box.top) * pad.height / box.height];
        }
        function show(url) {
            value.value = url || '';
            preview.src = url || '';
            empty.hidden = !!url; done.hidden = !url;
        }
        pad.addEventListener('pointerdown', function (e) {
            drawing = true; pad.setPointerCapture(e.pointerId);
            var p = point(e); ctx.beginPath(); ctx.moveTo(p[0], p[1]); ctx.lineTo(p[0] + .1, p[1] + .1); ctx.stroke(); inked = true;
        });
        pad.addEventListener('pointermove', function (e) { if (!drawing) return; var p = point(e); ctx.lineTo(p[0], p[1]); ctx.stroke(); });
        ['pointerup', 'pointercancel'].forEach(function (n) { pad.addEventListener(n, function () { drawing = false; }); });
        dialog.addEventListener('close', reset);
        dialog.querySelector('[data-signature-erase]').addEventListener('click', reset);
        dialog.querySelector('[data-signature-save]').addEventListener('click', function () {
            if (!inked) return;
            stampSignature(pad.toDataURL('image/png'), signer).then(show);
            dialog.close();
        });
        form.querySelector('[data-signature-clear]').addEventListener('click', function () { show(''); });
        var reuse = form.querySelector('[data-signature-reuse]');
        if (reuse) reuse.addEventListener('click', function () { stampSignature(value.dataset.last, signer).then(show); });
        reset();
        if (value.value) show(value.value);

        form.addEventListener('submit', function (e) {
            if (value.value) return;
            e.preventDefault(); delete form.dataset.sending;
            note.textContent = 'Signez avant d\'envoyer la demande.';
            empty.scrollIntoView({ behavior: 'smooth', block: 'center' });
        });
    });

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
