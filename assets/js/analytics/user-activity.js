(() => {
    const root = document.getElementById('activity-comparison');
    if (!root) return;

    const colors = ['#206bc4', '#f59f00'];
    const periodEl = document.getElementById('comparison-period');
    const metricEl = document.getElementById('comparison-metric');
    const noteEl = document.getElementById('comparison-period-note');
    const errorEl = document.getElementById('comparison-error');
    const loadingEl = document.getElementById('comparison-loading');
    const emptyEl = document.getElementById('comparison-empty');
    const summariesEl = document.getElementById('comparison-summaries');
    const chartEl = document.getElementById('chart-activity-timeline');
    let chart = null;
    let requestController = null;

    const escapeHtml = value => String(value)
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');

    const showError = message => {
        errorEl.textContent = message;
        errorEl.classList.toggle('d-none', !message);
    };

    const formatActualPoint = (value, granularity) => {
        const match = String(value).match(/^(\d{4})-(\d{2})-(\d{2})(?: (\d{2}):00)?$/);
        if (!match) return String(value);
        const date = new Date(Number(match[1]), Number(match[2]) - 1, Number(match[3]), Number(match[4] || 0));
        const options = { weekday: 'short', day: '2-digit', month: 'short', year: 'numeric' };
        if (granularity === 'hour') {
            options.hour = '2-digit';
            options.minute = '2-digit';
            options.hourCycle = 'h23';
        }
        return new Intl.DateTimeFormat('en-GB', options).format(date);
    };

    function updatePeriodNote() {
        const notes = {
            '1d': 'Today vs yesterday, hour by hour · WIB',
            '3d': 'Current 3 days vs immediately previous 3 days · WIB',
            '7d': 'Current 7 days vs immediately previous 7 days · WIB',
            '14d': 'Current 14 days vs immediately previous 14 days · WIB',
            '1m': 'Month-to-date vs the same elapsed-day window from the previous month · WIB',
        };
        noteEl.textContent = notes[periodEl.value];
    }

    function renderComparison(payload) {
        const hasData = payload.series.some(item => item.values.some(value => value !== null && value > 0));
        emptyEl.classList.toggle('d-none', hasData);
        chartEl.classList.toggle('d-none', !hasData);
        summariesEl.innerHTML = payload.series.map((item, index) => {
            const totalLabel = payload.metric === 'unique_users'
                ? (payload.granularity === 'hour' ? 'Sum of hourly users' : 'Sum of daily users')
                : 'Total';
            const average = payload.granularity === 'day'
                ? ` · Daily avg ${Number(item.daily_average).toLocaleString()}`
                : '';
            return `<div class="comparison-summary" style="--comparison-color:${colors[index]}">
                <div class="fw-medium">${escapeHtml(item.label)}</div>
                <div class="text-secondary small">${escapeHtml(item.start)} – ${escapeHtml(item.end)} · ${totalLabel} ${Number(item.total).toLocaleString()}${average}</div>
            </div>`;
        }).join('');

        if (chart) {
            chart.destroy();
            chart = null;
        }
        if (!hasData || !window.ApexCharts) return;

        chart = new ApexCharts(chartEl, {
            chart: { type: 'line', height: 320, toolbar: { show: false }, fontFamily: 'inherit', animations: { enabled: false } },
            series: payload.series.map(item => ({ name: item.label, data: item.values })),
            xaxis: { categories: payload.axis, labels: { rotate: payload.granularity === 'hour' ? -45 : -35 } },
            yaxis: { min: 0, forceNiceScale: true, title: { text: metricEl.options[metricEl.selectedIndex].text } },
            colors,
            dataLabels: { enabled: false },
            stroke: { curve: 'smooth', width: 2 },
            markers: { size: 3, hover: { size: 5 } },
            legend: { position: 'top', horizontalAlign: 'left' },
            grid: { strokeDashArray: 4 },
            tooltip: {
                shared: true,
                intersect: false,
                custom({ dataPointIndex }) {
                    const lines = payload.series.map((item, index) => {
                        const actual = item.dates[dataPointIndex];
                        const value = item.values[dataPointIndex];
                        if (actual === null || value === null) return '';
                        return `<div class="apexcharts-tooltip-series-group apexcharts-active" style="display:flex">
                            <span class="apexcharts-tooltip-marker" style="background:${colors[index]}"></span>
                            <div><strong>${escapeHtml(item.label)}</strong><br>${escapeHtml(formatActualPoint(actual, payload.granularity))} WIB: ${Number(value).toLocaleString()}</div>
                        </div>`;
                    }).join('');
                    return `<div class="apexcharts-tooltip-title">${escapeHtml(payload.axis[dataPointIndex])}</div>${lines}`;
                },
            },
        });
        chart.render();
    }

    async function loadComparison() {
        requestController?.abort();
        const controller = new AbortController();
        requestController = controller;
        updatePeriodNote();
        showError('');
        if (chart) {
            chart.destroy();
            chart = null;
        }
        chartEl.classList.add('d-none');
        summariesEl.innerHTML = '';
        loadingEl.classList.remove('d-none');
        emptyEl.classList.add('d-none');
        const params = new URLSearchParams({ period: periodEl.value, metric: metricEl.value });
        if (root.dataset.pagePath) params.set('page_path', root.dataset.pagePath);

        try {
            const response = await fetch(`/api/user-activity/timeline?${params}`, {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
                signal: controller.signal,
            });
            const payload = await response.json();
            if (!response.ok || !payload.success) throw new Error(payload.message || 'Comparison gagal dimuat.');
            renderComparison(payload);
        } catch (error) {
            if (error.name === 'AbortError') return;
            showError(error.message || 'Comparison gagal dimuat.');
            if (chart) {
                chart.destroy();
                chart = null;
            }
            chartEl.classList.add('d-none');
            summariesEl.innerHTML = '';
        } finally {
            if (requestController === controller) loadingEl.classList.add('d-none');
        }
    }

    periodEl.addEventListener('change', loadComparison);
    metricEl.addEventListener('change', loadComparison);
    loadComparison();
})();
