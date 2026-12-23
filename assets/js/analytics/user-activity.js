(() => {
    const root = document.getElementById('activity-comparison');
    if (!root) return;

    const colors = ['var(--iu-primary)', 'var(--iu-success)'];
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

        if (!hasData) return;
        IntegroUI.init(chartEl);
        IntegroUI.get(chartEl).set({
            labels: payload.axis,
            series: payload.series.map((series,index) => ({
                name: series.label, values: series.values, color: colors[index]
            }))
        });
        // Keep the actual dates for aligned comparison periods.
        const plot = chartEl.querySelector('.iu-plot');
        const dates = document.createElement('small');
        dates.className = 'iu-muted';
        chartEl.querySelector('.iu-readout').after(dates);
        const showDates = () => {
            const i = Number(plot.querySelector('[aria-valuenow]')?.getAttribute('aria-valuenow'));
            dates.textContent = payload.series.map(item => item.dates[i] ? formatActualPoint(item.dates[i], payload.granularity) : '').filter(Boolean).join(' · ');
        };
        showDates();
        const observer = new MutationObserver(showDates);
        observer.observe(plot, {subtree: true, childList: true, attributes: true, attributeFilter: ['aria-valuenow']});
        chart = {destroy() { observer.disconnect(); dates.remove(); }};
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
        const params = new URLSearchParams({ period: periodEl.value, metric: metricEl.value, traffic: root.dataset.traffic || 'human' });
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
