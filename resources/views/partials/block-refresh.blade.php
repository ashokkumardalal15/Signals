{{-- Refreshes [data-block] cards via /blocks/{key}: stale ones on load, all on demand or every 60s. --}}
<script>
(function () {
    var base = @json(url('/blocks'));
    var inFlight = {};

    function refresh(key) {
        if (inFlight[key]) return inFlight[key];
        var card = document.querySelector('[data-block="' + key + '"]');
        if (card) card.setAttribute('aria-busy', 'true');
        inFlight[key] = fetch(base + '/' + encodeURIComponent(key), {
            headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'text/html'},
            credentials: 'same-origin', cache: 'no-store'
        }).then(function (r) {
            if (r.redirected || r.status === 401 || r.status === 419) { location.reload(); return; }
            if (!r.ok) throw new Error('HTTP ' + r.status);
            return r.text();
        }).then(function (html) {
            var current = document.querySelector('[data-block="' + key + '"]');
            if (html && current) {
                var t = document.createElement('template');
                t.innerHTML = html.trim();
                var fresh = t.content.firstElementChild;
                if (fresh) {
                    // Keep the same <details> open after the swap.
                    var was = Array.prototype.map.call(current.querySelectorAll('details'), function (d) { return d.open; });
                    fresh.querySelectorAll('details').forEach(function (d, i) { if (was[i]) d.open = true; });
                    fresh.setAttribute('data-needs-refresh', '0'); fresh.setAttribute('aria-busy', 'false'); current.replaceWith(fresh);
                }
            }
        }).catch(function () {
            var c = document.querySelector('[data-block="' + key + '"]');
            if (c) { c.setAttribute('aria-busy', 'false'); var s = c.querySelector('[data-role="status"]'); if (s) s.textContent = @json(__('Offline')); }
        }).finally(function () { delete inFlight[key]; });
        return inFlight[key];
    }

    function allKeys() { return Array.prototype.map.call(document.querySelectorAll('[data-block]'), function (c) { return c.dataset.block; }); }

    // First paint is from stored data; refresh only what is older than the cache TTL, all in parallel.
    document.querySelectorAll('[data-needs-refresh="1"]').forEach(function (c) { refresh(c.dataset.block); });

    var all = document.getElementById('refreshAll');
    if (all) all.addEventListener('click', function () { allKeys().forEach(refresh); });
    document.getElementById('blocks').addEventListener('click', function (e) {
        var b = e.target.closest('[data-refresh]');
        if (b) refresh(b.getAttribute('data-refresh'));
    });

    var box = document.getElementById('autoRefresh');
    if (!box) return;
    box.checked = localStorage.getItem('autoRefresh') !== '0';
    box.addEventListener('change', function () { localStorage.setItem('autoRefresh', box.checked ? '1' : '0'); });
    setInterval(function () {
        if (box.checked && document.visibilityState === 'visible' && navigator.onLine !== false) allKeys().forEach(refresh);
    }, 60000);
})();
</script>
