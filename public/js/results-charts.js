// Results page charts: plain SVG drawn from the JSON the page embeds. Values also sit in the table view below.
(function () {
    'use strict';
    var root = document.getElementById('results-charts');
    var src = document.getElementById('results-chart-data');
    if (!root || !src) return;
    var data = JSON.parse(src.textContent);
    var P = data.points, S = data.symbols, T = data.i18n;
    var NS = 'http://www.w3.org/2000/svg';
    var SERIES = [{k: 'up', cls: 's1', name: T.up}, {k: 'down', cls: 's2', name: T.down}, {k: 'index', cls: 's3', name: T.index}];
    var rateType = localStorage.getItem('resultsChartType') === 'bar' ? 'bar' : 'line';
    var inr = new Intl.NumberFormat('en-IN', {maximumFractionDigits: 0});

    function el(tag, attrs, parent) {
        var e = document.createElementNS(NS, tag);
        for (var a in attrs) e.setAttribute(a, attrs[a]);
        if (parent) parent.appendChild(e);
        return e;
    }
    function txt(attrs, s, parent) { var e = el('text', attrs, parent); e.textContent = s; return e; }
    function money(v) { return v === null ? '—' : (v > 0 ? '+' : v < 0 ? '−' : '') + '₹' + inr.format(Math.abs(v)); }
    function pct(r) { return r.pct === null ? '—' : Math.round(r.pct) + '% (' + r.hits + '/' + r.n + ')'; }

    function tooltip(box) {
        var t = document.createElement('div');
        t.className = 'viz-tip';
        t.hidden = true;
        box.appendChild(t);
        return {
            show: function (x, y, title, rows) {
                t.replaceChildren();
                var h = document.createElement('div');
                h.className = 'tt-h';
                h.textContent = title;
                t.appendChild(h);
                rows.forEach(function (r) {
                    var d = document.createElement('div');
                    d.className = 'tt-r';
                    var k = document.createElement('i');
                    k.className = r.key || '';
                    d.appendChild(k);
                    var b = document.createElement('b');
                    b.textContent = r.value;
                    d.appendChild(b);
                    var s = document.createElement('span');
                    s.textContent = r.label;
                    d.appendChild(s);
                    t.appendChild(d);
                });
                t.hidden = false;
                var bw = box.clientWidth, tw = t.offsetWidth;
                var left = x + 14 + tw > bw ? x - tw - 14 : x + 14;
                t.style.left = Math.max(0, left) + 'px';
                t.style.top = Math.max(0, y - 12) + 'px';
            },
            hide: function () { t.hidden = true; }
        };
    }

    function frame(box, h, m) {
        box.replaceChildren();
        var w = Math.max(260, box.clientWidth);
        var svg = el('svg', {width: w, height: h, viewBox: '0 0 ' + w + ' ' + h, 'aria-hidden': 'true'}, box);
        return {box: box, svg: svg, w: w, h: h, x0: m.l, x1: w - m.r, y0: m.t, y1: h - m.b, tip: tooltip(box)};
    }

    function niceTicks(lo, hi, n) {
        var span = hi - lo || 1;
        var step = Math.pow(10, Math.floor(Math.log10(span / n)));
        var err = span / n / step;
        step *= err >= 7.5 ? 10 : err >= 3.5 ? 5 : err >= 1.5 ? 2 : 1;
        var out = [];
        for (var v = Math.floor(lo / step) * step; v <= Math.ceil(hi / step) * step + step / 2; v += step) out.push(Math.round(v));
        return out;
    }

    function compact(v) {
        var a = Math.abs(v), s = v < 0 ? '−' : '';
        if (a >= 100000) return s + '₹' + (a / 100000).toFixed(a >= 1000000 ? 0 : 1).replace(/\.0$/, '') + 'L';
        if (a >= 1000) return s + '₹' + (a / 1000).toFixed(a >= 10000 ? 0 : 1).replace(/\.0$/, '') + 'K';
        return s + '₹' + inr.format(a);
    }

    function yAxis(f, ticks, y, fmt) {
        ticks.forEach(function (v) {
            var yy = y(v);
            el('line', {x1: f.x0, x2: f.x1, y1: yy, y2: yy, class: v === 0 ? 'axis' : 'grid'}, f.svg);
            txt({x: f.x0 - 6, y: yy + 3.5, class: 'tick', 'text-anchor': 'end'}, fmt(v), f.svg);
        });
    }

    function bands(f) {
        var slot = (f.x1 - f.x0) / Math.max(1, P.length);
        return {slot: slot, cx: function (i) { return f.x0 + slot * (i + 0.5); }};
    }

    function xLabels(f, b) {
        var n = P.length, fit = Math.max(2, Math.floor((f.x1 - f.x0) / 58)), step = Math.ceil(n / fit);
        for (var i = 0; i < n; i += step) txt({x: b.cx(i), y: f.y1 + 16, class: 'tick', 'text-anchor': 'middle'}, P[i].label, f.svg);
    }

    // Column with a 4px rounded data end, square at the baseline (works for negative values too).
    function colPath(x, w, yBase, yEnd) {
        var r = Math.min(4, w / 2, Math.abs(yBase - yEnd));
        if (yEnd <= yBase) {
            return 'M' + x + ',' + yBase + 'V' + (yEnd + r) + 'Q' + x + ',' + yEnd + ' ' + (x + r) + ',' + yEnd + 'H' + (x + w - r) +
                'Q' + (x + w) + ',' + yEnd + ' ' + (x + w) + ',' + (yEnd + r) + 'V' + yBase + 'Z';
        }
        return 'M' + x + ',' + yBase + 'V' + (yEnd - r) + 'Q' + x + ',' + yEnd + ' ' + (x + r) + ',' + yEnd + 'H' + (x + w - r) +
            'Q' + (x + w) + ',' + yEnd + ' ' + (x + w) + ',' + (yEnd - r) + 'V' + yBase + 'Z';
    }

    // Bar growing right from x0, 4px rounded at the end when `round`.
    function barPath(x0, x1, y, h, round) {
        var r = round ? Math.min(4, h / 2, x1 - x0) : 0;
        return 'M' + x0 + ',' + y + 'H' + (x1 - r) + 'Q' + x1 + ',' + y + ' ' + x1 + ',' + (y + r) + 'V' + (y + h - r) +
            'Q' + x1 + ',' + (y + h) + ' ' + (x1 - r) + ',' + (y + h) + 'H' + x0 + 'Z';
    }

    // One hit area per time slot (bigger than the marks): crosshair / slot highlight + one tooltip for every series.
    function slotHover(f, b, rows, mode) {
        var marker = mode === 'line'
            ? el('line', {class: 'xhair', y1: f.y0, y2: f.y1, visibility: 'hidden'}, f.svg)
            : el('rect', {class: 'slot-hl', y: f.y0, height: f.y1 - f.y0, width: b.slot, visibility: 'hidden'}, f.svg);
        P.forEach(function (p, i) {
            var r = el('rect', {class: 'hit', x: f.x0 + b.slot * i, y: f.y0, width: b.slot, height: f.y1 - f.y0, tabindex: 0}, f.svg);
            function on(e) {
                if (mode === 'line') { marker.setAttribute('x1', b.cx(i)); marker.setAttribute('x2', b.cx(i)); }
                else marker.setAttribute('x', f.x0 + b.slot * i);
                marker.setAttribute('visibility', 'visible');
                var box = f.svg.getBoundingClientRect();
                f.tip.show(e && e.clientX ? e.clientX - box.left : b.cx(i), e && e.clientY ? e.clientY - box.top : f.y0 + 16, p.label, rows(p));
            }
            function off() { marker.setAttribute('visibility', 'hidden'); f.tip.hide(); }
            r.addEventListener('pointermove', on);
            r.addEventListener('focus', function () { on(null); });
            r.addEventListener('pointerleave', off);
            r.addEventListener('blur', off);
        });
    }

    function drawRate(box) {
        var line = rateType === 'line';
        var f = frame(box, 240, {l: 40, r: line ? 108 : 12, t: 12, b: 26});
        var y = function (v) { return f.y1 - v / 100 * (f.y1 - f.y0); };
        yAxis(f, [0, 25, 50, 75, 100], y, function (v) { return v + '%'; });
        el('line', {x1: f.x0, x2: f.x1, y1: y(50), y2: y(50), class: 'ref'}, f.svg);
        var b = bands(f);
        xLabels(f, b);

        if (line) {
            var ends = [];
            SERIES.forEach(function (s) {
                var d = '', last = null;
                P.forEach(function (p, i) {
                    var v = p[s.k].pct;
                    if (v === null) { last = null; return; }
                    d += (last === null ? 'M' : 'L') + b.cx(i) + ',' + y(v);
                    last = i;
                });
                if (d) el('path', {d: d, class: 'ln-path ' + s.cls}, f.svg);
                var lastI = -1;
                P.forEach(function (p, i) { if (p[s.k].pct !== null) lastI = i; });
                if (P.length <= 60 || lastI >= 0) {
                    P.forEach(function (p, i) {
                        if (p[s.k].pct === null || (P.length > 60 && i !== lastI)) return;
                        el('circle', {cx: b.cx(i), cy: y(p[s.k].pct), r: 4, class: 'dot ' + s.cls}, f.svg);
                    });
                }
                if (lastI >= 0) ends.push({y: y(P[lastI][s.k].pct), x: b.cx(lastI), t: s.name + ' ' + Math.round(P[lastI][s.k].pct) + '%'});
            });
            ends.sort(function (a, c) { return a.y - c.y; });
            var apart = ends.every(function (e, i) { return i === 0 || e.y - ends[i - 1].y >= 13; });
            if (apart) ends.forEach(function (e) { txt({x: e.x + 8, y: e.y + 4, class: 'end-lbl'}, e.t, f.svg); });
        } else {
            var bw = Math.max(2, Math.min(24, (b.slot - 8) / 3 - 2));
            P.forEach(function (p, i) {
                var gx = b.cx(i) - (bw * 3 + 4) / 2;
                SERIES.forEach(function (s, j) {
                    var v = p[s.k].pct;
                    if (v === null || v <= 0) return;
                    el('path', {d: colPath(gx + j * (bw + 2), bw, y(0), y(v)), class: 'fill ' + s.cls}, f.svg);
                });
            });
        }
        slotHover(f, b, function (p) {
            return SERIES.map(function (s) { return {key: 'ln ' + s.cls, value: pct(p[s.k]), label: s.name}; });
        }, line ? 'line' : 'bar');
    }

    function drawPnl(box) {
        var vals = P.map(function (p) { return p.pnl; }).filter(function (v) { return v !== null; });
        var f = frame(box, 220, {l: 52, r: 12, t: 12, b: 26});
        var ticks = niceTicks(Math.min(0, Math.min.apply(null, vals.concat([0]))), Math.max(0, Math.max.apply(null, vals.concat([0]))), 4);
        var lo = ticks[0], hi = ticks[ticks.length - 1] === lo ? lo + 1 : ticks[ticks.length - 1];
        var y = function (v) { return f.y1 - (v - lo) / (hi - lo) * (f.y1 - f.y0); };
        yAxis(f, ticks, y, compact);
        var b = bands(f);
        xLabels(f, b);
        var bw = Math.max(2, Math.min(24, b.slot - 4));
        if (rateType === 'line') {
            var d = '', open = false;
            P.forEach(function (p, i) {
                if (p.pnl === null) { open = false; return; }
                d += (open ? 'L' : 'M') + b.cx(i) + ',' + y(p.pnl);
                open = true;
            });
            if (d) el('path', {d: d, class: 'ln-path muted-ln'}, f.svg);
            P.forEach(function (p, i) {
                if (p.pnl !== null) el('circle', {cx: b.cx(i), cy: y(p.pnl), r: 4, class: 'dot ' + (p.pnl >= 0 ? 'pos' : 'neg')}, f.svg);
            });
        } else {
            P.forEach(function (p, i) {
                if (p.pnl === null || p.pnl === 0) return;
                el('path', {d: colPath(b.cx(i) - bw / 2, bw, y(0), y(p.pnl)), class: 'fill ' + (p.pnl > 0 ? 'pos' : 'neg')}, f.svg);
            });
        }
        slotHover(f, b, function (p) {
            return [{key: 'bx ' + (p.pnl >= 0 ? 'pos' : 'neg'), value: money(p.pnl), label: T.money}, {key: '', value: String(p.readings), label: T.readings}];
        }, rateType === 'line' ? 'line' : 'bar');
    }

    function drawCum(box) {
        var f = frame(box, 220, {l: 52, r: 64, t: 12, b: 26});
        var vals = P.map(function (p) { return p.cum; });
        var ticks = niceTicks(Math.min(0, Math.min.apply(null, vals)), Math.max(0, Math.max.apply(null, vals)), 4);
        var lo = ticks[0], hi = ticks[ticks.length - 1] === lo ? lo + 1 : ticks[ticks.length - 1];
        var y = function (v) { return f.y1 - (v - lo) / (hi - lo) * (f.y1 - f.y0); };
        yAxis(f, ticks, y, compact);
        var b = bands(f);
        xLabels(f, b);
        var li = P.length - 1;
        if (rateType === 'bar') {
            var bw = Math.max(2, Math.min(24, b.slot - 4));
            P.forEach(function (p, i) {
                if (p.cum !== 0) el('path', {d: colPath(b.cx(i) - bw / 2, bw, y(0), y(p.cum)), class: 'fill ' + (p.cum > 0 ? 'pos' : 'neg')}, f.svg);
            });
        } else {
            var d = '';
            P.forEach(function (p, i) { d += (i ? 'L' : 'M') + b.cx(i) + ',' + y(p.cum); });
            el('path', {d: d + 'L' + b.cx(li) + ',' + y(0) + 'L' + b.cx(0) + ',' + y(0) + 'Z', class: 'area'}, f.svg);
            el('path', {d: d, class: 'ln-path pos'}, f.svg);
            el('circle', {cx: b.cx(li), cy: y(P[li].cum), r: 4, class: 'dot pos'}, f.svg);
        }
        txt({x: b.cx(li) + 8, y: y(P[li].cum) + 4, class: 'end-lbl'}, money(P[li].cum), f.svg);
        slotHover(f, b, function (p) { return [{key: 'ln ' + (p.cum >= 0 ? 'pos' : 'neg'), value: money(p.cum), label: T.total}]; }, rateType === 'bar' ? 'bar' : 'line');
    }

    function drawSymbols(box) {
        var rowH = 26, f = frame(box, S.length * rowH + 8, {l: 96, r: 56, t: 4, b: 4});
        var max = Math.max.apply(null, S.map(function (s) { return s.right + s.wrong; }).concat([1]));
        var x = function (v) { return f.x0 + v / max * (f.x1 - f.x0); };
        var bh = 14;
        S.forEach(function (s, i) {
            var yy = f.y0 + i * rowH + (rowH - bh) / 2;
            txt({x: f.x0 - 8, y: yy + bh - 3, class: 'row-lbl', 'text-anchor': 'end'}, s.symbol, f.svg);
            var xr = x(s.right), end = x(s.right + s.wrong);
            if (s.right > 0) el('path', {d: barPath(f.x0, s.wrong > 0 ? xr - 1 : xr, yy, bh, s.wrong === 0), class: 'fill pos'}, f.svg);
            if (s.wrong > 0) el('path', {d: barPath(s.right > 0 ? xr + 1 : f.x0, end, yy, bh, true), class: 'fill neg'}, f.svg);
            txt({x: end + 6, y: yy + bh - 3, class: 'end-lbl'}, s.right + '/' + (s.right + s.wrong), f.svg);
            var hit = el('rect', {class: 'hit', x: 0, y: f.y0 + i * rowH, width: f.w, height: rowH, tabindex: 0}, f.svg);
            function on(e) {
                var bb = f.svg.getBoundingClientRect();
                f.tip.show(e && e.clientX ? e.clientX - bb.left : end, e && e.clientY ? e.clientY - bb.top : yy, s.symbol, [
                    {key: 'bx pos', value: String(s.right), label: T.right},
                    {key: 'bx neg', value: String(s.wrong), label: T.wrong},
                    {key: '', value: (s.avg > 0 ? '+' : '') + s.avg.toFixed(2) + '%', label: T.avg}
                ]);
            }
            hit.addEventListener('pointermove', on);
            hit.addEventListener('focus', function () { on(null); });
            hit.addEventListener('pointerleave', function () { f.tip.hide(); });
            hit.addEventListener('blur', function () { f.tip.hide(); });
        });
    }

    var draw = {rate: drawRate, pnl: drawPnl, cum: drawCum, symbols: drawSymbols};
    var tab = 'rate';
    // Only the visible pane is drawn (a hidden one has no width).
    function render() {
        if (!P.length) return;
        var box = root.querySelector('.viz[data-chart="' + tab + '"]');
        if (box) draw[tab](box);
    }
    root.querySelectorAll('.viz-tabs button').forEach(function (btn) {
        btn.addEventListener('click', function () {
            tab = btn.dataset.tab;
            root.querySelectorAll('.viz-tabs button').forEach(function (o) {
                o.classList.toggle('active', o === btn);
                o.setAttribute('aria-selected', o === btn ? 'true' : 'false');
            });
            root.querySelectorAll('.viz-pane').forEach(function (p) { p.hidden = p.dataset.pane !== tab; });
            root.querySelector('.viz-toggle').style.visibility = tab === 'symbols' ? 'hidden' : 'visible';
            render();
        });
    });

    root.querySelectorAll('.viz-toggle button').forEach(function (btn) {
        var set = function () {
            root.querySelectorAll('.viz-toggle button').forEach(function (o) {
                o.classList.toggle('active', o.dataset.type === rateType);
                o.setAttribute('aria-pressed', o.dataset.type === rateType ? 'true' : 'false');
            });
        };
        btn.addEventListener('click', function () {
            rateType = btn.dataset.type;
            localStorage.setItem('resultsChartType', rateType);
            set();
            render();
        });
        set();
    });

    var t;
    window.addEventListener('resize', function () { clearTimeout(t); t = setTimeout(render, 150); });
    render();
})();
