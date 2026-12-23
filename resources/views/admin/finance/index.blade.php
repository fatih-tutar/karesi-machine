@extends('admin.layouts.admin')

@section('title', 'Bakiye ve Malzeme Analizi')

@push('head')
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        .chart-container { width:95%; margin:auto; background:white; padding:20px; border-radius:10px; box-shadow:0 0 10px rgba(0,0,0,0.1); margin-bottom:40px; }
        .range-buttons, .currency-buttons { text-align:center; margin-bottom:18px; }
        .range-buttons a, .currency-buttons a { padding:7px 15px; text-decoration:none; background:#ddd; margin:0 5px; border-radius:5px; color:black; font-weight:600; display:inline-block; }
        .currency-buttons a.active { background:#007bff !important; color:white !important; }
        .range-buttons a.active { background:#cd1f21 !important; color:white !important; }
        .tabs { display:flex; justify-content:center; margin-bottom:20px; }
        .tabs button { border:none; padding:10px 20px; font-weight:600; background:#ddd; cursor:pointer; margin:0 5px; border-radius:6px; }
        .tabs button.active { background:#0d6efd; color:white; }
        .tab-content { display:none; }
        .tab-content.active { display:block; }
        #productCompareTooltip {
            position: absolute;
            pointer-events: none;
            background: #fff;
            border: 1px solid #dee2e6;
            border-radius: 8px;
            box-shadow: 0 6px 18px rgba(0,0,0,0.12);
            padding: 8px 10px;
            font-size: 12px;
            z-index: 20;
            min-width: 280px;
            opacity: 0;
            transition: opacity 0.08s ease;
        }
        #productCompareTooltip table { width: 100%; border-collapse: collapse; }
        #productCompareTooltip th, #productCompareTooltip td { padding: 3px 8px; text-align: right; white-space: nowrap; }
        #productCompareTooltip th:first-child, #productCompareTooltip td:first-child { text-align: left; }
        #productCompareTooltip thead th { color: #6c757d; font-weight: 600; border-bottom: 1px solid #eee; }
        #productCompareTooltip .diff-plus { color: #198754; font-weight: 600; }
        #productCompareTooltip .diff-minus { color: #dc3545; font-weight: 600; }
    </style>
@endpush

@section('content')
<div class="tabs">
    <button class="tab-btn active" data-tab="balance">📈 Bakiye Grafiği</button>
    <button class="tab-btn" data-tab="products">📊 Malzeme Analizi</button>
</div>

<div id="balance" class="tab-content active">
    <div class="chart-container">
        <div class="currency-buttons">
            <a href="{{ route('finance.index', ['currency' => 'try', 'range' => $range]) }}" class="{{ $currency == 'try' ? 'active' : '' }}">TRY</a>
            <a href="{{ route('finance.index', ['currency' => 'usd', 'range' => $range]) }}" class="{{ $currency == 'usd' ? 'active' : '' }}">USD</a>
        </div>
        <div class="range-buttons">
            @foreach (['1y' => '1 Yıl', '3y' => '3 Yıl', '5y' => '5 Yıl', 'all' => 'Tümü'] as $key => $label)
                <a href="{{ route('finance.index', ['currency' => $currency, 'range' => $key]) }}" class="{{ $range == $key ? 'active' : '' }}">{{ $label }}</a>
            @endforeach
        </div>
        <canvas id="financeChart" height="110"></canvas>
    </div>
</div>

<div id="products" class="tab-content">
    <div class="chart-container" style="position:relative;">
        <canvas id="productCompareChart" height="110"></canvas>
        <div id="productCompareTooltip"></div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    document.querySelectorAll('.tab-btn').forEach(function (btn) {
        btn.onclick = function () {
            document.querySelectorAll('.tab-btn').forEach(function (b) { b.classList.remove('active'); });
            document.querySelectorAll('.tab-content').forEach(function (c) { c.classList.remove('active'); });
            btn.classList.add('active');
            document.getElementById(btn.dataset.tab).classList.add('active');
        };
    });

    new Chart(document.getElementById('financeChart'), {
        data: {
            labels: {!! json_encode($months) !!},
            datasets: [
                { type: 'line', label: 'Bakiye', data: {!! json_encode($balanceData) !!}, borderColor: '#007bff', backgroundColor: 'rgba(0,123,255,0.15)', tension: 0.25, fill: true, yAxisID: 'y' },
                { type: 'bar', label: 'Aylık Gelir', data: {!! json_encode($incomeData) !!}, backgroundColor: 'rgba(40,167,69,0.6)', yAxisID: 'y1' },
                { type: 'bar', label: 'Aylık Kâr', data: {!! json_encode($profitData) !!}, backgroundColor: 'rgba(255,193,7,0.7)', yAxisID: 'y1' }
            ]
        },
        options: {
            responsive: true,
            interaction: { mode: 'index', intersect: false },
            scales: {
                y: { type: 'linear', position: 'left', beginAtZero: true },
                y1: { type: 'linear', position: 'right', beginAtZero: true, grid: { drawOnChartArea: false } }
            }
        }
    });

    (function () {
        const labels = {!! json_encode($projectLabels, JSON_UNESCAPED_UNICODE) !!};
        const datasets = {!! json_encode($productDatasets, JSON_UNESCAPED_UNICODE) !!};
        const tooltipEl = document.getElementById('productCompareTooltip');

        const formatPct = (value) => '%' + Number(value).toLocaleString('tr-TR', { maximumFractionDigits: 2 });
        const formatDiff = (value) => {
            const rounded = Math.round(value * 100) / 100;
            const abs = Math.abs(rounded).toLocaleString('tr-TR', { maximumFractionDigits: 2 });
            if (rounded > 0) return '+' + abs;
            if (rounded < 0) return '-' + abs;
            return '0';
        };
        const escapeHtml = (value) => String(value)
            .replaceAll('&', '&amp;')
            .replaceAll('<', '&lt;')
            .replaceAll('>', '&gt;')
            .replaceAll('"', '&quot;');

        new Chart(document.getElementById('productCompareChart'), {
            type: 'line',
            data: { labels: labels, datasets: datasets },
            options: {
                responsive: true,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    tooltip: {
                        enabled: false,
                        external: function (context) {
                            const tooltip = context.tooltip;
                            if (!tooltipEl || tooltip.opacity === 0) {
                                tooltipEl.style.opacity = 0;
                                return;
                            }

                            const rows = (tooltip.dataPoints || [])
                                .slice()
                                .sort(function (a, b) {
                                    return Number(b.parsed.y) - Number(a.parsed.y);
                                })
                                .map(function (point) {
                                    const projectPct = Number(point.parsed.y);
                                    const averagePct = Number(point.dataset.average ?? 0);
                                    const diff = projectPct - averagePct;
                                    const diffClass = diff > 0 ? 'diff-plus' : (diff < 0 ? 'diff-minus' : '');
                                    return '<tr>'
                                        + '<td>' + escapeHtml(point.dataset.label) + '</td>'
                                        + '<td>' + formatPct(projectPct) + '</td>'
                                        + '<td>' + formatPct(averagePct) + '</td>'
                                        + '<td class="' + diffClass + '">' + formatDiff(diff) + '</td>'
                                        + '</tr>';
                                }).join('');

                            tooltipEl.innerHTML = '<div style="font-weight:600;margin-bottom:6px;">' + escapeHtml(tooltip.title?.[0] || '') + '</div>'
                                + '<table><thead><tr><th>Malzeme</th><th>Proje</th><th>Ortalama</th><th>Fark</th></tr></thead><tbody>'
                                + rows + '</tbody></table>';

                            const canvasRect = context.chart.canvas.getBoundingClientRect();
                            const containerRect = tooltipEl.parentElement.getBoundingClientRect();
                            const gap = 12;
                            const pad = 8;
                            tooltipEl.style.opacity = 1;

                            const tooltipWidth = tooltipEl.offsetWidth;
                            const tooltipHeight = tooltipEl.offsetHeight;
                            let pageLeft = canvasRect.left + tooltip.caretX + gap;
                            if (pageLeft + tooltipWidth > window.innerWidth - pad) {
                                pageLeft = canvasRect.left + tooltip.caretX - tooltipWidth - gap;
                            }
                            if (pageLeft < pad) {
                                pageLeft = pad;
                            }

                            let pageTop = canvasRect.top + tooltip.caretY + gap;
                            if (pageTop + tooltipHeight > window.innerHeight - pad) {
                                pageTop = canvasRect.top + tooltip.caretY - tooltipHeight - gap;
                            }
                            if (pageTop < pad) {
                                pageTop = pad;
                            }

                            tooltipEl.style.left = (pageLeft - containerRect.left) + 'px';
                            tooltipEl.style.top = (pageTop - containerRect.top) + 'px';
                        }
                    }
                },
                scales: {
                    y: { beginAtZero: true, ticks: { callback: function (v) { return v + '%'; } } }
                }
            }
        });
    })();
</script>
@endpush
