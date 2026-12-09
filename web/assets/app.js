/* GLUCAST — interaksi UI & chart klinis. */
(function () {
    'use strict';

    var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var colors = {
        teal: '#2F3FE0',
        tealDark: '#2230B5',
        gold: '#111418',
        normal: '#12805C',
        warning: '#B26B00',
        warningInk: '#8A5200',
        danger: '#C7372F',
        text: '#16191D',
        ink: '#111418',
        text2: '#4A4F55',
        text3: '#6B7077',
        grid: '#EEECE6',
        border: '#E3E1DA'
    };

    function riskColor(riskClass) {
        if (riskClass === 'normal') return colors.normal;
        if (riskClass === 'warning') return colors.warning;
        if (riskClass === 'danger') return colors.danger;
        return colors.teal;
    }

    function formatValue(value) {
        var n = Number(value);
        return Number.isInteger(n) ? n.toFixed(0) : n.toFixed(1);
    }

    /* ── Sidebar ──────────────────────────────────────────────────────── */
    var body = document.body;
    var toggle = document.querySelector('[data-sidebar-toggle]');
    var scrim = document.querySelector('[data-sidebar-close]');

    function setNav(open) {
        body.classList.toggle('nav-open', open);
        if (toggle) toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    }

    if (toggle) {
        toggle.addEventListener('click', function () {
            setNav(!body.classList.contains('nav-open'));
        });
    }
    if (scrim) scrim.addEventListener('click', function () { setNav(false); });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && body.classList.contains('nav-open')) setNav(false);
    });
    document.querySelectorAll('.nav-link').forEach(function (link) {
        link.addEventListener('click', function () { setNav(false); });
    });

    /* ── Tables: pencarian & filter status ────────────────────────────── */
    var searchInput = document.querySelector('[data-filter-search]');
    var statusSelect = document.querySelector('[data-filter-status]');
    var table = document.querySelector('[data-filter-table]');
    var countEl = document.querySelector('[data-filter-count]');
    var emptyEl = document.querySelector('[data-filter-empty]');

    function applyFilters() {
        if (!table) return;
        var q = (searchInput && searchInput.value || '').trim().toLowerCase();
        var status = statusSelect && statusSelect.value || '';
        var rows = table.querySelectorAll('tbody tr');
        var visible = 0;

        rows.forEach(function (row) {
            var haystack = (row.dataset.search || row.textContent || '').toLowerCase();
            var rowStatus = row.dataset.status || '';
            var ok = (!q || haystack.indexOf(q) !== -1) && (!status || rowStatus === status);
            row.hidden = !ok;
            if (ok) visible++;
        });

        if (countEl) countEl.textContent = visible + ' dari ' + rows.length + ' pasien';
        if (emptyEl) emptyEl.hidden = visible !== 0;
    }

    if (table) {
        if (searchInput) searchInput.addEventListener('input', applyFilters);
        if (statusSelect) statusSelect.addEventListener('change', applyFilters);
        applyFilters();
    }

    /* ── Prediction source tabs ───────────────────────────────────────── */
    var sourceTabs = document.querySelectorAll('[data-source-tab]');
    var sourcePanels = document.querySelectorAll('[data-source-panel]');
    var sourceInput = document.querySelector('[data-source-input]');

    function setSource(name) {
        sourceTabs.forEach(function (tab) {
            var active = tab.dataset.sourceTab === name;
            tab.classList.toggle('is-active', active);
            tab.setAttribute('aria-selected', active ? 'true' : 'false');
            tab.tabIndex = active ? 0 : -1;
        });
        sourcePanels.forEach(function (panel) {
            panel.hidden = panel.dataset.sourcePanel !== name;
        });
        if (sourceInput) sourceInput.value = name;
    }

    sourceTabs.forEach(function (tab) {
        tab.addEventListener('click', function () { setSource(tab.dataset.sourceTab); });
        tab.addEventListener('keydown', function (e) {
            if (['ArrowLeft', 'ArrowRight', 'Home', 'End'].indexOf(e.key) === -1) return;
            e.preventDefault();
            var tabs = Array.prototype.slice.call(sourceTabs);
            var index = tabs.indexOf(tab);
            var next;
            if (e.key === 'Home') {
                next = tabs[0];
            } else if (e.key === 'End') {
                next = tabs[tabs.length - 1];
            } else {
                next = tabs[(index + (e.key === 'ArrowRight' ? 1 : -1) + tabs.length) % tabs.length];
            }
            setSource(next.dataset.sourceTab);
            next.focus();
        });
    });

    if (sourceTabs.length) {
        setSource(sourceInput ? sourceInput.value : 'manual');
    }

    /* ── Validasi input glukosa ───────────────────────────────────────── */
    var glucoseInput = document.querySelector('[data-glucose-input]');
    var statusEl = document.querySelector('[data-glucose-status]');
    var countEl2 = document.querySelector('[data-glucose-count]');
    var invalidEl = document.querySelector('[data-glucose-invalid]');
    var submitBtn = document.querySelector('[data-predict-submit]');
    var minReadings = 12;

    function parseGlucose(raw) {
        var tokens = raw.trim() ? raw.trim().split(/[\s,;]+/).filter(Boolean) : [];
        var valid = [];
        var invalid = [];
        tokens.forEach(function (token) {
            var normalized = token.replace(',', '.');
            var num = Number(normalized);
            if (normalized !== '' && isFinite(num) && num >= 20 && num <= 600) {
                valid.push(num);
            } else {
                invalid.push(token);
            }
        });
        return { valid: valid, invalid: invalid };
    }

    function validateGlucose(source) {
        if (!glucoseInput || !statusEl) return;
        var parsed = parseGlucose(glucoseInput.value);
        var isManual = source === 'manual';
        var count = parsed.valid.length;

        if (countEl2) countEl2.textContent = count;
        if (invalidEl) {
            invalidEl.textContent = parsed.invalid.length
                ? 'Nilai tidak valid: ' + parsed.invalid.slice(0, 4).join(', ') + (parsed.invalid.length > 4 ? '…' : '')
                : 'Rentang valid 20–600 mg/dL.';
            invalidEl.className = 'field-hint ' + (parsed.invalid.length ? 'field-hint--danger' : '');
        }

        var message;
        var state = '';
        if (!isManual) {
            message = 'Data pasien akan dimuat otomatis saat halaman dikirim.';
            state = '';
        } else if (count === 0) {
            message = 'Belum ada nilai. Model membutuhkan minimal ' + minReadings + ' pembacaan.';
            state = 'is-low';
        } else if (parsed.invalid.length) {
            message = 'Perbaiki ' + parsed.invalid.length + ' nilai tidak valid sebelum melanjutkan.';
            state = 'is-error';
        } else if (count < minReadings) {
            message = 'Kurang ' + (minReadings - count) + ' pembacaan lagi.';
            state = 'is-low';
        } else {
            message = '';
            state = 'is-ok';
        }

        statusEl.className = 'input-status ' + state;
        var textEl = statusEl.querySelector('[data-glucose-message]');
        if (textEl) textEl.textContent = message;

        if (submitBtn) {
            var blocked = isManual && (count < minReadings || parsed.invalid.length > 0);
            submitBtn.disabled = blocked;
        }
    }

    if (glucoseInput) {
        glucoseInput.addEventListener('input', function () {
            validateGlucose(sourceInput ? sourceInput.value : 'manual');
        });
        validateGlucose(sourceInput ? sourceInput.value : 'manual');
    }

    sourceTabs.forEach(function (tab) {
        tab.addEventListener('click', function () {
            validateGlucose(tab.dataset.sourceTab);
        });
    });

    /* ── Loading overlay untuk form prediksi ──────────────────────────── */
    var overlay = document.querySelector('[data-loading-overlay]');
    document.querySelectorAll('[data-loading-form]').forEach(function (form) {
        form.addEventListener('submit', function () {
            if (form.querySelector('[data-predict-submit]') &&
                form.querySelector('[data-predict-submit]').disabled) {
                return;
            }
            if (overlay) overlay.classList.add('is-visible');
            form.querySelectorAll('button[type="submit"]').forEach(function (btn) {
                btn.disabled = true;
            });
        });
    });

    /* ── Chart klinis ─────────────────────────────────────────────────── */
    var bandPlugin = {
        id: 'clinicalBands',
        beforeDatasetsDraw: function (chart) {
            var options = chart.options.plugins.clinicalBands;
            if (!options || options.enabled === false) return;
            var area = chart.chartArea;
            if (!area) return;
            var y = chart.scales.y;
            var ctx = chart.ctx;

            var bands = [
                { from: 0, to: 54, fill: 'rgba(192,57,43,.05)' },
                { from: 54, to: 70, fill: 'rgba(184,107,8,.06)' },
                { from: 70, to: 180, fill: 'rgba(22,132,91,.055)' },
                { from: 180, to: 250, fill: 'rgba(184,107,8,.05)' },
                { from: 250, to: 600, fill: 'rgba(192,57,43,.045)' }
            ];

            ctx.save();
            bands.forEach(function (band) {
                var top = y.getPixelForValue(Math.min(band.to, y.max));
                var bottom = y.getPixelForValue(Math.max(band.from, y.min));
                if (bottom - top <= 0) return;
                ctx.fillStyle = band.fill;
                ctx.fillRect(area.left, top, area.right - area.left, bottom - top);
            });

            ctx.strokeStyle = 'rgba(93,112,130,.22)';
            ctx.setLineDash([3, 3]);
            ctx.lineWidth = 1;
            [70, 180].forEach(function (value) {
                if (value < y.min || value > y.max) return;
                var py = y.getPixelForValue(value);
                ctx.beginPath();
                ctx.moveTo(area.left, py);
                ctx.lineTo(area.right, py);
                ctx.stroke();
            });
            ctx.restore();

            ctx.save();
            ctx.fillStyle = colors.text3;
            ctx.font = '500 10px "JetBrains Mono", "Segoe UI", sans-serif';
            ctx.textAlign = 'left';
            var targetTop = y.getPixelForValue(180);
            ctx.fillText('Target 70–180', area.left + 6, Math.max(area.top + 10, targetTop + 11));
            ctx.restore();
        }
    };

    var predictionPointPlugin = {
        id: 'predictionPoint',
        afterDatasetsDraw: function (chart) {
            var payload = chart.$glucast;
            if (!payload || !payload.prediction || payload.prediction.value === null) return;
            var meta = chart.getDatasetMeta(1);
            if (!meta || !meta.data.length) return;
            var point = meta.data[meta.data.length - 1];
            if (!point) return;

            var area = chart.chartArea;
            var ctx = chart.ctx;
            var riskClass = payload.prediction.riskClass;
            var color = riskColor(riskClass);
            var textColor = riskClass === 'warning' ? colors.warningInk : color;
            var text = 'Perkiraan ' + formatValue(payload.prediction.value);

            ctx.save();
            ctx.font = '500 11px "JetBrains Mono", "Segoe UI", sans-serif';
            var padding = 7;
            var width = ctx.measureText(text).width + padding * 2;
            var height = 22;
            // Tempatkan label di dalam area chart; pindah ke kiri titik
            // bila ruang di kanan tidak cukup (titik prediksi di ujung).
            var x = point.x + 10;
            if (x + width > area.right - 4) {
                x = point.x - width - 10;
            }
            x = Math.max(area.left + 4, Math.min(x, area.right - width - 4));
            var y = point.y - height - 12;
            if (y < area.top + 2) {
                y = point.y + 12;
            }
            y = Math.min(y, area.bottom - height - 2);

            ctx.fillStyle = '#FFFFFF';
            ctx.strokeStyle = color;
            ctx.lineWidth = 1.2;
            ctx.beginPath();
            if (ctx.roundRect) {
                ctx.roundRect(x, y, width, height, 5);
            } else {
                ctx.rect(x, y, width, height);
            }
            ctx.fill();
            ctx.stroke();

            ctx.fillStyle = textColor;
            ctx.textAlign = 'left';
            ctx.textBaseline = 'middle';
            ctx.fillText(text, x + padding, y + height / 2 + 0.5);
            ctx.restore();
        }
    };


    function renderChart(canvas) {
        if (!window.Chart) {
            canvas.insertAdjacentHTML('afterend', '<div class="chart-empty">Komponen grafik tidak tersedia.</div>');
            canvas.remove();
            return;
        }
        var sourceId = canvas.dataset.chartSource;
        var node = sourceId ? document.getElementById(sourceId) : null;
        if (!node) return;

        var payload;
        try {
            payload = JSON.parse(node.textContent);
        } catch (e) {
            return;
        }

        var observed = payload.observed || [];
        var predicted = payload.predicted || [];
        var hasPrediction = payload.prediction && payload.prediction.value !== null;
        var predColor = hasPrediction ? riskColor(payload.prediction.riskClass) : colors.teal;

        var datasets = [{
            label: 'Terukur',
            data: observed,
            borderColor: colors.teal,
            backgroundColor: function (ctx) {
                var area = ctx.chart.chartArea;
                if (!area) return 'rgba(47,63,224,.08)';
                var g = ctx.chart.ctx.createLinearGradient(0, area.top, 0, area.bottom);
                g.addColorStop(0, 'rgba(47,63,224,.16)');
                g.addColorStop(1, 'rgba(47,63,224,0)');
                return g;
            },
            borderWidth: 2.5,
            pointRadius: 0,
            pointHoverRadius: 4,
            pointHoverBackgroundColor: colors.teal,
            pointHoverBorderColor: '#fff',
            pointHoverBorderWidth: 2,
            fill: true,
            tension: 0.25,
            spanGaps: false
        }];

        if (predicted.length) {
            datasets.push({
                label: 'Perkiraan',
                data: predicted,
                borderColor: predColor,
                backgroundColor: predColor,
                borderWidth: 2,
                borderDash: [5, 4],
                pointRadius: function (ctx) {
                    return ctx.dataIndex === predicted.length - 1 ? 6 : 0;
                },
                pointBackgroundColor: '#fff',
                pointBorderColor: predColor,
                pointBorderWidth: 2.5,
                pointHoverRadius: 7,
                fill: false,
                tension: 0,
                spanGaps: false
            });
        }

        var maxObserved = 0;
        observed.concat(predicted).forEach(function (v) {
            if (typeof v === 'number' && v > maxObserved) maxObserved = v;
        });
        var yMax = Math.min(400, Math.max(200, maxObserved + 30));

        canvas.setAttribute('role', 'img');
        canvas.setAttribute('aria-label', payload.summary || 'Grafik kadar glukosa');

        var chart = new Chart(canvas, {
            type: 'line',
            data: { labels: payload.labels, datasets: datasets },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                animation: reduceMotion ? false : { duration: 260 },
                layout: { padding: { top: 8, right: 6 } },
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { display: false },
                    clinicalBands: { enabled: payload.bands !== false },
                    tooltip: {
                        backgroundColor: colors.ink,
                        padding: 12,
                        cornerRadius: 10,
                        titleFont: { size: 11.5, weight: '600' },
                        bodyFont: { size: 12 },
                        displayColors: true,
                        boxWidth: 8,
                        boxHeight: 8,
                        usePointStyle: true,
                        callbacks: {
                            title: function (items) {
                                var i = items[0].dataIndex;
                                return (payload.tooltips && payload.tooltips[i]) || items[0].label;
                            },
                            label: function (item) {
                                if (item.parsed.y === null) return '';
                                var suffix = item.datasetIndex === 1 ? 'perkiraan' : 'terukur';
                                return ' ' + formatValue(item.parsed.y) + ' mg/dL · ' + suffix;
                            }
                        }
                    }
                },
                scales: {
                    x: {
                        grid: { display: false, drawBorder: false },
                        border: { display: false },
                        ticks: {
                            color: colors.text3,
                            font: { size: 10.5 },
                            maxTicksLimit: 8,
                            maxRotation: 0,
                            autoSkip: true
                        }
                    },
                    y: {
                        min: 40,
                        max: yMax,
                        grid: { color: colors.grid, drawTicks: false },
                        border: { display: false },
                        ticks: {
                            color: colors.text3,
                            font: { size: 10.5 },
                            padding: 6,
                            maxTicksLimit: 6,
                            callback: function (value) { return value + ' mg/dL'; }
                        }
                    }
                }
            }
        });

        chart.$glucast = payload;
        chart.update();
    }

    /* Chart.js (200 KB) hanya dimuat di halaman yang benar-benar punya grafik. */
    (function bootCharts() {
        var canvases = document.querySelectorAll('canvas[data-chart-source]');
        if (!canvases.length) return;
        function draw() {
            if (window.Chart) {
                Chart.defaults.font.family = '"Plus Jakarta Sans", "Segoe UI", sans-serif';
                Chart.register(bandPlugin, predictionPointPlugin);
            }
            canvases.forEach(renderChart);
        }
        if (window.Chart) { draw(); return; }
        var script = document.createElement('script');
        script.src = '/assets/vendor/chart.umd.min.js';
        script.onload = draw;
        script.onerror = draw;
        document.head.appendChild(script);
    })();

    /* ── Print / detail buttons ───────────────────────────────────────── */
    document.querySelectorAll('[data-print]').forEach(function (btn) {
        btn.addEventListener('click', function () { window.print(); });
    });
})();
