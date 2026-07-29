(() => {
    const root = document.getElementById('activity-comparison');
    if (!root) return;

    const colors = ['#206bc4', '#f59f00', '#0ca678'];
    const rangesEl = document.getElementById('comparison-ranges');
    const addButton = document.getElementById('comparison-add');
    const errorEl = document.getElementById('comparison-error');
    const overlapEl = document.getElementById('comparison-overlap');
    const loadingEl = document.getElementById('comparison-loading');
    const emptyEl = document.getElementById('comparison-empty');
    const summariesEl = document.getElementById('comparison-summaries');
    const metricEl = document.getElementById('comparison-metric');
    const initialMarkup = rangesEl.innerHTML;
    let chart = null;
    let payload = null;

    const pad = value => String(value).padStart(2, '0');
    const escapeHtml = value => String(value)
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
    const dateText = date => `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
    const localDate = value => {
        const parts = String(value).split('-').map(Number);
        return parts.length === 3 ? new Date(parts[0], parts[1] - 1, parts[2]) : null;
    };
    const formatActualDate = value => {
        const date = localDate(value);
        return date ? new Intl.DateTimeFormat('en-GB', { weekday: 'short', day: '2-digit', month: 'short', year: 'numeric' }).format(date) : '';
    };
    const rows = () => [...rangesEl.querySelectorAll('.comparison-range')];
    const showError = message => {
        errorEl.textContent = message;
        errorEl.classList.toggle('d-none', !message);
    };

    function addRange(values = {}) {
        if (rows().length >= 3) return;
        const row = document.createElement('div');
        row.className = 'comparison-range';
        row.innerHTML = `
            <input class="form-control comparison-label" aria-label="Range label">
            <input class="form-control comparison-start" type="date" max="${root.dataset.today}">
            <span>to</span>
            <input class="form-control comparison-end" type="date" max="${root.dataset.today}">
            <button class="btn btn-icon comparison-remove" type="button" aria-label="Remove range">×</button>`;
        row.querySelector('.comparison-label').value = values.label || `Range ${rows().length + 1}`;
        row.querySelector('.comparison-start').value = values.start || '';
        row.querySelector('.comparison-end').value = values.end || '';
        rangesEl.appendChild(row);
        syncAddButton();
    }

    function syncAddButton() {
        addButton.disabled = rows().length >= 3;
        rangesEl.querySelectorAll('.comparison-remove').forEach(button => {
            button.disabled = rows().length <= 1;
        });
    }

    function selectedRanges() {
        return rows().map(row => ({
            label: row.querySelector('.comparison-label').value.trim(),
            start: row.querySelector('.comparison-start').value,
            end: row.querySelector('.comparison-end').value,
        }));
    }

    function validate(ranges) {
        const today = localDate(root.dataset.today);
        for (const range of ranges) {
            const start = localDate(range.start);
            const end = localDate(range.end);
            if (!start || !end) return 'Start date dan end date wajib diisi.';
            if (start > end) return 'Start date tidak boleh setelah end date.';
            if (end > today) return 'Date range tidak boleh melewati hari ini.';
            const days = Math.round((end - start) / 86400000) + 1;
            if (days > 90) return 'Maksimal 90 hari per date range.';
        }
        return '';
    }

    function showOverlap(ranges) {
        let overlaps = false;
        for (let i = 0; i < ranges.length; i++) {
            for (let j = i + 1; j < ranges.length; j++) {
                if (ranges[i].start <= ranges[j].end && ranges[j].start <= ranges[i].end) overlaps = true;
            }
        }
        overlapEl.classList.toggle('d-none', !overlaps);
    }

    async function loadComparison() {
        const ranges = selectedRanges();
        const validationError = validate(ranges);
        showError(validationError);
        if (validationError) return;
        showOverlap(ranges);
        loadingEl.classList.remove('d-none');
        emptyEl.classList.add('d-none');
        const params = new URLSearchParams({ metric: metricEl.value });
        if (root.dataset.pagePath) params.set('page_path', root.dataset.pagePath);
        ranges.forEach((range, index) => {
            params.set(`ranges[${index}][label]`, range.label);
            params.set(`ranges[${index}][start]`, range.start);
            params.set(`ranges[${index}][end]`, range.end);
        });
        try {
            const response = await fetch(`/api/user-activity/timeline?${params}`, {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
            });
            const result = await response.json();
            if (!response.ok || !result.success) throw new Error(result.message || 'Comparison gagal dimuat.');
            payload = result;
            renderChart();
        } catch (error) {
            showError(error.message || 'Comparison gagal dimuat.');
            if (chart) { chart.destroy(); chart = null; }
        } finally {
            loadingEl.classList.add('d-none');
        }
    }

    function renderChart() {
        const hasData = payload.series.some(item => item.values.some(value => value !== null && value > 0));
        emptyEl.classList.toggle('d-none', hasData);
        const chartEl = document.getElementById('chart-activity-timeline');
        chartEl.classList.toggle('d-none', !hasData);
        summariesEl.innerHTML = payload.series.map((item, index) => `
            <div class="comparison-summary" style="--comparison-color:${colors[index]}">
                <div class="fw-medium">${escapeHtml(item.label)}</div>
                <div class="text-secondary small">${item.days} days · ${payload.metric === 'unique_users' ? 'Sum of daily users' : 'Total'} ${Number(item.total).toLocaleString()} · Daily avg ${Number(item.daily_average).toLocaleString()}</div>
            </div>`).join('');
        if (!hasData || !window.ApexCharts) return;
        if (chart) chart.destroy();
        chart = new ApexCharts(chartEl, {
            chart: { type: 'line', height: 320, toolbar: { show: false }, fontFamily: 'inherit', animations: { enabled: false } },
            series: payload.series.map(item => ({ name: item.label, data: item.values })),
            xaxis: { categories: payload.axis, labels: { rotate: -35 } },
            yaxis: { min: 0, forceNiceScale: true, title: { text: metricEl.options[metricEl.selectedIndex].text } },
            colors,
            dataLabels: { enabled: false },
            stroke: { curve: 'smooth', width: 2 },
            markers: { size: 3, hover: { size: 5 } },
            legend: { position: 'top', horizontalAlign: 'left' },
            grid: { strokeDashArray: 4 },
            noData: { text: 'No activity was recorded.' },
            tooltip: {
                shared: true,
                intersect: false,
                custom({ dataPointIndex }) {
                    const lines = payload.series.map((item, index) => {
                        const date = item.dates[dataPointIndex];
                        const value = item.values[dataPointIndex];
                        if (date === null || value === null) return '';
                        return `<div class="apexcharts-tooltip-series-group apexcharts-active" style="display:flex">
                            <span class="apexcharts-tooltip-marker" style="background:${colors[index]}"></span>
                            <div><strong>${escapeHtml(item.label)}</strong><br>${escapeHtml(payload.axis[dataPointIndex])} · ${escapeHtml(formatActualDate(date))}: ${Number(value).toLocaleString()}</div>
                        </div>`;
                    }).join('');
                    return `<div class="apexcharts-tooltip-title">${payload.axis[dataPointIndex]} · WIB</div>${lines}`;
                },
            },
        });
        chart.render();
    }

    function applyPreset(name) {
        const today = localDate(root.dataset.today);
        let currentStart;
        let currentEnd;
        let previousStart;
        let previousEnd;
        if (name === 'month') {
            currentStart = new Date(today.getFullYear(), today.getMonth(), 1);
            currentEnd = today;
            previousStart = new Date(today.getFullYear(), today.getMonth() - 1, 1);
            previousEnd = new Date(today.getFullYear(), today.getMonth(), 0);
        } else {
            const days = Number(name);
            currentEnd = today;
            currentStart = new Date(today); currentStart.setDate(currentStart.getDate() - days + 1);
            previousEnd = new Date(currentStart); previousEnd.setDate(previousEnd.getDate() - 1);
            previousStart = new Date(previousEnd); previousStart.setDate(previousStart.getDate() - days + 1);
        }
        rangesEl.innerHTML = '';
        addRange({ label: 'Current', start: dateText(currentStart), end: dateText(currentEnd) });
        addRange({ label: 'Previous', start: dateText(previousStart), end: dateText(previousEnd) });
        loadComparison();
    }

    addButton.addEventListener('click', () => addRange());
    rangesEl.addEventListener('click', event => {
        const button = event.target.closest('.comparison-remove');
        if (!button || rows().length <= 1) return;
        button.closest('.comparison-range').remove();
        syncAddButton();
    });
    document.querySelectorAll('.comparison-preset').forEach(button => button.addEventListener('click', () => applyPreset(button.dataset.preset)));
    document.getElementById('comparison-apply').addEventListener('click', loadComparison);
    document.getElementById('comparison-reset').addEventListener('click', () => {
        rangesEl.innerHTML = initialMarkup;
        metricEl.value = 'events';
        syncAddButton();
        loadComparison();
    });
    metricEl.addEventListener('change', loadComparison);
    syncAddButton();
    loadComparison();
})();
