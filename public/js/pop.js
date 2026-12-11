// Hover (mouse) / tap (touch) / focus (keyboard) popovers.
// <span class="pop" tabindex="0" data-pop-title="…"> trigger <template class="pop-body">…</template></span>
// Add data-spark-date / data-spark-symbol (+ data-spark-ref, data-spark-lo, data-spark-hi, data-spark-dir)
// to also show that symbol's prices through the session, drawn from /intraday.
(function () {
    'use strict';
    var I = window.SIG_POP || {};
    var NS = 'http://www.w3.org/2000/svg';
    var card = null, owner = null, pinned = false, hideT = null, showT = null, cache = {};

    function ensureCard() {
        if (card) return card;
        card = document.createElement('div');
        card.className = 'pop-card';
        card.hidden = true;
        card.setAttribute('role', 'dialog');
        card.addEventListener('pointerenter', function () { clearTimeout(hideT); });
        card.addEventListener('pointerleave', function (e) { if (e.pointerType === 'mouse' && !pinned) scheduleHide(); });
        document.body.appendChild(card);
        return card;
    }

    function el(tag, attrs, parent) {
        var e = document.createElementNS(NS, tag);
        for (var a in attrs) e.setAttribute(a, attrs[a]);
        if (parent) parent.appendChild(e);
        return e;
    }
    function txt(attrs, s, parent) { var e = el('text', attrs, parent); e.textContent = s; return e; }
    var nf = new Intl.NumberFormat('en-IN', {maximumFractionDigits: 2});
    function mins(t) { var p = t.split(':'); return +p[0] * 60 + +p[1]; }

    function spark(box, d, points) {
        box.replaceChildren();
        if (!points.length) {
            var p = document.createElement('p');
            p.className = 'pop-empty';
            p.textContent = I.noData || 'No prices stored for this day.';
            box.appendChild(p);
            return;
        }
        var W = 280, H = 138, m = {l: 50, r: 10, t: 16, b: 20};
        var ref = d.sparkRef ? +d.sparkRef : null, lo = d.sparkLo ? +d.sparkLo : null, hi = d.sparkHi ? +d.sparkHi : null;
        var vals = points.map(function (p) { return p[1]; }).concat([ref, lo, hi].filter(function (v) { return v !== null; }));
        var ymin = Math.min.apply(null, vals), ymax = Math.max.apply(null, vals), pad = (ymax - ymin) * 0.08 || ymax * 0.002 || 1;
        ymin -= pad; ymax += pad;
        var t0 = mins('09:15'), t1 = mins('15:30');
        var x = function (t) { return m.l + (mins(t) - t0) / (t1 - t0) * (W - m.l - m.r); };
        var y = function (v) { return H - m.b - (v - ymin) / (ymax - ymin) * (H - m.t - m.b); };
        var svg = el('svg', {width: W, height: H, viewBox: '0 0 ' + W + ' ' + H, class: 'spark'}, box);

        if (lo !== null && hi !== null) el('rect', {x: m.l, width: W - m.l - m.r, y: y(hi), height: Math.max(1, y(lo) - y(hi)), class: 'band'}, svg);
        if (ref !== null) {
            el('line', {x1: m.l, x2: W - m.r, y1: y(ref), y2: y(ref), class: 'ref'}, svg);
            txt({x: m.l - 4, y: y(ref) + 3.5, class: 'tick', 'text-anchor': 'end'}, nf.format(ref), svg);
        }
        var check = d.checkAt || '15:00';
        el('line', {x1: x(check), x2: x(check), y1: m.t, y2: H - m.b, class: 'chk'}, svg);
        txt({x: x(check), y: m.t - 5, class: 'tick', 'text-anchor': 'middle'}, check, svg);
        txt({x: m.l, y: H - 6, class: 'tick'}, '09:15', svg);
        txt({x: x('12:00'), y: H - 6, class: 'tick', 'text-anchor': 'middle'}, '12:00', svg);
        txt({x: W - m.r, y: H - 6, class: 'tick', 'text-anchor': 'end'}, '15:30', svg);

        var last = points[points.length - 1];
        var dir = d.sparkDir, good = null;
        if (ref !== null && dir === 'up') good = last[1] > ref;
        if (ref !== null && dir === 'down') good = last[1] < ref;
        if (dir === 'range' && lo !== null) good = last[1] >= lo && last[1] <= hi;
        var path = points.map(function (p, i) { return (i ? 'L' : 'M') + x(p[0]).toFixed(1) + ',' + y(p[1]).toFixed(1); }).join('');
        el('path', {d: path, class: 'line'}, svg);
        el('circle', {cx: x(last[0]), cy: y(last[1]), r: 4, class: 'dot'}, svg);

        var read = document.createElement('div');
        read.className = 'pop-read';
        box.appendChild(read);
        var setRead = function (p) {
            var chg = ref ? ' (' + ((p[1] - ref) / ref * 100 >= 0 ? '+' : '') + ((p[1] - ref) / ref * 100).toFixed(2) + '%)' : '';
            read.textContent = p[0] + ' · ' + nf.format(p[1]) + chg;
        };
        setRead(last);
        if (good !== null) {
            var tag = document.createElement('span');
            tag.className = 'pop-tag ' + (good ? 'ok' : 'bad');
            tag.textContent = good ? '✓ ' + (I.asExpected || 'as expected') : '✗ ' + (I.against || 'against');
            box.appendChild(tag);
        }
        var xh = el('line', {class: 'xh', y1: m.t, y2: H - m.b, visibility: 'hidden'}, svg);
        svg.addEventListener('pointermove', function (e) {
            var r = svg.getBoundingClientRect(), px = (e.clientX - r.left) * W / r.width, best = points[0];
            points.forEach(function (p) { if (Math.abs(x(p[0]) - px) < Math.abs(x(best[0]) - px)) best = p; });
            xh.setAttribute('x1', x(best[0])); xh.setAttribute('x2', x(best[0])); xh.setAttribute('visibility', 'visible');
            setRead(best);
        });
        svg.addEventListener('pointerleave', function () { xh.setAttribute('visibility', 'hidden'); setRead(last); });
    }

    function fill(t) {
        var c = ensureCard();
        c.replaceChildren();
        var d = t.dataset;
        if (d.popTitle) {
            var h = document.createElement('div');
            h.className = 'pop-h';
            h.textContent = d.popTitle;
            c.appendChild(h);
        }
        if (d.sparkSymbol && d.sparkDate) {
            var box = document.createElement('div');
            box.className = 'pop-spark';
            var sub = document.createElement('div');
            sub.className = 'pop-sub';
            sub.textContent = (I.session || 'Prices on') + ' ' + d.sparkDate.split('-').reverse().join('-') + (d.sparkRef ? ' · ' + (I.line || 'line = pick-day close') : '');
            c.appendChild(sub);
            c.appendChild(box);
            var key = d.sparkDate + '|' + d.sparkSymbol;
            if (cache[key]) spark(box, Object.assign({checkAt: cache[key].check_at}, d), cache[key].points);
            else {
                box.textContent = '…';
                fetch((I.url || '/intraday') + '?date=' + encodeURIComponent(d.sparkDate) + '&symbol=' + encodeURIComponent(d.sparkSymbol), {credentials: 'same-origin', headers: {'Accept': 'application/json'}})
                    .then(function (r) { return r.ok ? r.json() : {points: []}; })
                    .then(function (j) {
                        // A today's chart keeps changing, so only cache past days.
                        if (j.date && j.date < new Date().toISOString().slice(0, 10)) cache[key] = j;
                        if (owner === t) spark(box, Object.assign({checkAt: j.check_at}, d), j.points || []);
                    })
                    .catch(function () { if (owner === t) spark(box, d, []); });
            }
        }
        var tpl = t.querySelector('template.pop-body');
        if (tpl) {
            var b = document.createElement('div');
            b.className = 'pop-b';
            b.appendChild(tpl.content.cloneNode(true));
            c.appendChild(b);
        }
    }

    function place(t) {
        var c = card, r = t.getBoundingClientRect();
        c.style.left = '0px';
        c.style.top = '0px';
        var w = c.offsetWidth, h = c.offsetHeight, vw = document.documentElement.clientWidth, vh = window.innerHeight;
        var left = Math.min(Math.max(8, r.left), vw - w - 8);
        var top = r.bottom + 6 + h > vh && r.top - 6 - h > 0 ? r.top - 6 - h : r.bottom + 6;
        c.style.left = (left + window.scrollX) + 'px';
        c.style.top = (top + window.scrollY) + 'px';
    }

    function show(t, pin) {
        clearTimeout(hideT);
        if (owner && owner !== t) owner.setAttribute('aria-expanded', 'false');
        owner = t;
        pinned = !!pin;
        fill(t);
        card.hidden = false;
        t.setAttribute('aria-expanded', 'true');
        place(t);
    }
    function hide() {
        if (!card) return;
        card.hidden = true;
        if (owner) owner.setAttribute('aria-expanded', 'false');
        owner = null;
        pinned = false;
    }
    function scheduleHide() { clearTimeout(hideT); hideT = setTimeout(hide, 180); }

    function trigger(e) { return e.target.closest ? e.target.closest('.pop') : null; }
    document.addEventListener('pointerover', function (e) {
        var t = trigger(e);
        if (!t || e.pointerType !== 'mouse' || pinned) return;
        clearTimeout(hideT);
        clearTimeout(showT);
        showT = setTimeout(function () { show(t, false); }, 120);
    });
    document.addEventListener('pointerout', function (e) {
        var t = trigger(e);
        if (!t || e.pointerType !== 'mouse' || pinned || t.contains(e.relatedTarget)) return;
        clearTimeout(showT);
        scheduleHide();
    });
    document.addEventListener('click', function (e) {
        var t = trigger(e);
        if (t) {
            e.preventDefault();
            if (owner === t && pinned) hide(); else show(t, true);
        } else if (card && !card.hidden && !card.contains(e.target)) hide();
    });
    document.addEventListener('focusin', function (e) { var t = trigger(e); if (t && !pinned) show(t, false); });
    document.addEventListener('focusout', function (e) { var t = trigger(e); if (t && !pinned && owner === t) scheduleHide(); });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') hide();
        var t = trigger(e);
        if (t && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); show(t, true); }
    });
    window.addEventListener('resize', hide);
})();
