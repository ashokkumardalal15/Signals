@push('scripts')
<script>
    // Refresh the live panel every minute from stored data until it is final.
    (function () {
        setInterval(function () {
            var el = document.getElementById('live-picks');
            if (!el || el.dataset.state === 'final' || document.hidden) return;
            fetch(el.dataset.url, {credentials: 'same-origin', cache: 'no-store', headers: {'X-Requested-With': 'XMLHttpRequest'}})
                .then(function (r) { return r.status === 200 ? r.text() : null; })
                .then(function (h) {
                    if (!h) return;
                    var t = document.createElement('div');
                    t.innerHTML = h.trim();
                    if (t.firstElementChild && t.firstElementChild.id === 'live-picks') el.replaceWith(t.firstElementChild);
                })
                .catch(function () {});
        }, 60000);
    })();
</script>
@endpush
