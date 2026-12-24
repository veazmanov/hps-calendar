// Instant search: hides rows (and empty months) that don't match. Every word
// must appear somewhere in the event; ?q=... is kept in the URL.
(function () {
    var input = document.getElementById('q');
    var rows = Array.prototype.slice.call(document.querySelectorAll('details.event'));
    var months = Array.prototype.slice.call(document.querySelectorAll('section.month'));
    var past = document.getElementById('past');
    var none = document.getElementById('no-results');
    var empty = document.getElementById('no-upcoming');
    var filters = document.querySelectorAll('.filter-options a');
    if (!input || !rows.length) return;
    input.hidden = false;

    var params = new URLSearchParams(location.search);
    input.value = params.get('q') || '';

    function norm(s) {
        return s.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
    }
    rows.forEach(function (r) { r._text = norm(r.getAttribute('data-search') || ''); });

    function apply() {
        var words = norm(input.value).split(/\s+/).filter(Boolean);
        var shown = 0;
        rows.forEach(function (r) {
            var hit = words.every(function (w) { return r._text.indexOf(w) !== -1; });
            r.hidden = !hit;
            if (hit) shown++;
        });
        months.forEach(function (m) {
            m.hidden = !m.querySelector('details.event:not([hidden])');
            // The date is written once per day: on the first row still visible
            var prev = null;
            Array.prototype.forEach.call(m.querySelectorAll('details.event:not([hidden])'), function (r) {
                var day = r.getAttribute('data-day');
                r.querySelector('.day').classList.toggle('same-day', day === prev);
                prev = day;
            });
        });
        if (past) {
            document.querySelectorAll('#past, #past .year').forEach(function (group) {
                var hits = group.querySelectorAll('details.event:not([hidden])').length;
                group.hidden = hits === 0;
                group.querySelector('summary span').textContent = hits;
                if (words.length && hits) {
                    if (!group.open) group.dataset.autoOpened = 'true';
                    group.open = true;
                } else if (group.dataset.autoOpened) {
                    group.open = false;
                    delete group.dataset.autoOpened;
                }
            });
        }
        if (empty) empty.hidden = words.length > 0;
        filters.forEach(function (link) {
            var url = new URL(link.href);
            if (input.value) url.searchParams.set('q', input.value);
            else url.searchParams.delete('q');
            link.href = url.href;
        });
        none.hidden = !(words.length && shown === 0);

        if (input.value) params.set('q', input.value); else params.delete('q');
        var qs = params.toString();
        history.replaceState(null, '', (qs ? '?' + qs : location.pathname) + location.hash);
    }
    input.addEventListener('keydown', function (ev) {
        if (ev.key === 'Escape') { input.value = ''; apply(); input.blur(); }
    });
    input.addEventListener('input', apply);
    if (input.value) apply();
})();

// Filters menu
(function () {
    var toggle = document.getElementById('filter-toggle');
    var panel = document.getElementById('filter-panel');
    if (!toggle || !panel) return;
    toggle.addEventListener('click', function () {
        var open = toggle.getAttribute('aria-expanded') !== 'true';
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        panel.hidden = !open;
    });
})();

// A link to #<event id> opens that event
(function () {
    function openHash() {
        var el = location.hash && document.getElementById(decodeURIComponent(location.hash.slice(1)));
        if (!el || el.tagName !== 'DETAILS') return;
        el.open = true;
        var year = el.closest('.year');
        if (year) year.open = true;
        var past = el.closest('#past');
        if (past) past.open = true;
        el.scrollIntoView({ block: 'center' });
    }
    window.addEventListener('hashchange', openHash);
    openHash();
})();
