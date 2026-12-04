<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Revenue Dashboard — Ofijan</title>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
            background: #0f172a;
            color: #e2e8f0;
            min-height: 100vh;
        }
        .dashboard { max-width: 1400px; margin: 0 auto; padding: 2rem; }
        .header {
            display: flex; justify-content: space-between; align-items: center;
            margin-bottom: 2.5rem; padding-bottom: 1.5rem;
            border-bottom: 1px solid #1e293b;
        }
        .header h1 {
            font-size: 1.75rem; font-weight: 700;
            background: linear-gradient(135deg, #60a5fa, #a78bfa);
            -webkit-background-clip: text; -webkit-text-fill-color: transparent;
        }
        .header .subtitle { font-size: 0.875rem; color: #94a3b8; }
        .last-updated { font-size: 0.8rem; color: #64748b; }
        .kpi-grid {
            display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem; margin-bottom: 2rem;
        }
        .kpi-card {
            background: linear-gradient(135deg, #1e293b, #1a2133);
            border: 1px solid #334155; border-radius: 12px;
            padding: 1.25rem; transition: transform 0.2s, border-color 0.2s;
        }
        .kpi-card:hover { transform: translateY(-2px); border-color: #60a5fa; }
        .kpi-card .label {
            font-size: 0.75rem; text-transform: uppercase; letter-spacing: 0.05em;
            color: #94a3b8; margin-bottom: 0.5rem;
        }
        .kpi-card .value { font-size: 1.75rem; font-weight: 700; color: #f1f5f9; }
        .kpi-card .value.positive { color: #34d399; }
        .kpi-card .value.warning { color: #fbbf24; }
        .kpi-card .value.danger { color: #f87171; }
        .chart-grid {
            display: grid; grid-template-columns: 2fr 1fr;
            gap: 1.25rem; margin-bottom: 2rem;
        }
        .chart-card {
            background: #1e293b; border: 1px solid #334155;
            border-radius: 12px; padding: 1.5rem;
        }
        .chart-card.full { grid-column: 1 / -1; }
        .chart-card h3 { font-size: 1rem; font-weight: 600; color: #e2e8f0; margin-bottom: 1rem; }
        .chart-card .chart-container { position: relative; height: 300px; }
        .chart-card .chart-container.tall { height: 250px; }
        .no-data-msg {
            display: flex; justify-content: center; align-items: center;
            height: 250px; color: #64748b; font-size: 0.9rem;
        }
        .detail-grid {
            display: grid; grid-template-columns: 1fr 1fr;
            gap: 1.25rem; margin-bottom: 2rem;
        }
        .detail-table {
            background: #1e293b; border: 1px solid #334155;
            border-radius: 12px; overflow: hidden;
        }
        .detail-table h3 {
            font-size: 1rem; font-weight: 600; padding: 1rem 1.5rem;
            border-bottom: 1px solid #334155; color: #e2e8f0;
        }
        .detail-table table { width: 100%; border-collapse: collapse; }
        .detail-table th, .detail-table td {
            padding: 0.75rem 1.5rem; text-align: left; font-size: 0.875rem;
        }
        .detail-table th {
            color: #94a3b8; font-weight: 500; text-transform: uppercase;
            font-size: 0.75rem; letter-spacing: 0.05em; background: #1a2133;
        }
        .detail-table td { border-bottom: 1px solid #1e293b; color: #e2e8f0; }
        .detail-table tr:last-child td { border-bottom: none; }
        @media (max-width: 768px) {
            .dashboard { padding: 1rem; }
            .chart-grid, .detail-grid { grid-template-columns: 1fr; }
            .kpi-grid { grid-template-columns: repeat(2, 1fr); }
            .header { flex-direction: column; gap: 0.5rem; align-items: flex-start; }
        }
    </style>
</head>
<body>
    <div class="dashboard">
        <div class="header">
            <div>
                <h1>Revenue Dashboard</h1>
                <div class="subtitle">Real-time revenue intelligence &amp; analytics</div>
            </div>
            <div class="last-updated">Last updated: {{ now()->format('M j, Y g:i A') }}</div>
        </div>

        @php $d = $revenueData; @endphp

        @if(empty($d))
            <div style="display:flex;justify-content:center;align-items:center;min-height:60vh;flex-direction:column;gap:1rem;color:#f87171;">
                <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                <span>Failed to load revenue data. Check server logs for details.</span>
            </div>
        @else

        <!-- KPI Cards -->
        <div class="kpi-grid">
            <div class="kpi-card">
                <div class="label">Monthly Recurring Revenue (MRR)</div>
                <div class="value positive">ETB {{ number_format($d['current_mrr'] ?? 0, 2) }}</div>
            </div>
            <div class="kpi-card">
                <div class="label">Lifetime Revenue</div>
                <div class="value positive">ETB {{ number_format($d['lifetime_revenue'] ?? 0, 2) }}</div>
            </div>
            <div class="kpi-card">
                <div class="label">Pending Revenue</div>
                <div class="value warning">ETB {{ number_format($d['pending_revenue'] ?? 0, 2) }}</div>
            </div>
            <div class="kpi-card">
                <div class="label">Premium Users</div>
                <div class="value">{{ $d['premium_users'] ?? 0 }}</div>
            </div>
            <div class="kpi-card">
                <div class="label">Conversion Rate</div>
                <div class="value">{{ $d['conversion_rate'] ?? 0 }}%</div>
            </div>
            <div class="kpi-card">
                <div class="label">Avg Subscription Price</div>
                <div class="value">ETB {{ number_format($d['avg_subscription_price'] ?? 0, 2) }}</div>
            </div>
            <div class="kpi-card">
                <div class="label">Monthly ARPU</div>
                <div class="value">ETB {{ number_format($d['arpu']['monthly'] ?? 0, 2) }}</div>
            </div>
            <div class="kpi-card">
                <div class="label">Lifetime ARPU</div>
                <div class="value">ETB {{ number_format($d['arpu']['lifetime'] ?? 0, 2) }}</div>
            </div>
            <div class="kpi-card">
                <div class="label">Monthly Churn Rate</div>
                <div class="value {{ ($d['churn']['monthly_rate_percent'] ?? 0) > 5 ? 'danger' : 'positive' }}">
                    {{ $d['churn']['monthly_rate_percent'] ?? 0 }}%
                </div>
            </div>
            <div class="kpi-card">
                <div class="label">Active Subscriptions</div>
                <div class="value positive">{{ $d['churn']['active_subscriptions'] ?? 0 }}</div>
            </div>
            <div class="kpi-card">
                <div class="label">Projected Annual Revenue</div>
                <div class="value positive">ETB {{ number_format($d['projected']['projected_annual_revenue'] ?? 0, 2) }}</div>
            </div>
            <div class="kpi-card">
                <div class="label">Customer Lifetime Value</div>
                <div class="value">ETB {{ number_format($d['customer_lifetime_value'] ?? 0, 2) }}</div>
            </div>
        </div>

        <!-- Charts Row 1 -->
        <div class="chart-grid">
            <div class="chart-card">
                <h3>Monthly Recurring Revenue (MRR) — 12 Months</h3>
                <div class="chart-container"><canvas id="mrrChart"></canvas></div>
            </div>
            <div class="chart-card">
                <h3>Revenue by Plan</h3>
                <div class="chart-container"><canvas id="planChart"></canvas></div>
            </div>
        </div>

        <!-- Charts Row 2 -->
        <div class="chart-grid">
            <div class="chart-card">
                <h3>ARPU Comparison</h3>
                <div class="chart-container tall"><canvas id="arpuChart"></canvas></div>
            </div>
            <div class="chart-card">
                <h3>Churn &amp; Retention</h3>
                <div class="chart-container tall"><canvas id="churnChart"></canvas></div>
            </div>
        </div>

        <!-- Detail Tables -->
        <div class="detail-grid">
            <div class="detail-table">
                <h3>Revenue by Plan</h3>
                <table>
                    <thead><tr><th>Plan</th><th>Subscribers</th><th>Total Revenue</th></tr></thead>
                    <tbody>
                        @forelse(($d['revenue_by_plan'] ?? []) as $plan)
                            <tr>
                                <td>{{ $plan['plan_name'] }}</td>
                                <td>{{ $plan['count'] }}</td>
                                <td>ETB {{ number_format($plan['total'], 2) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" style="text-align:center;color:#64748b;">No payment data yet</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="detail-table">
                <h3>Monthly Revenue Breakdown</h3>
                <table>
                    <thead><tr><th>Month</th><th>Revenue</th><th>Change vs Prev</th></tr></thead>
                    <tbody>
                        @php
                            $months = $d['monthly_revenue'] ?? [];
                            $reversedMonths = array_reverse($months);
                        @endphp
                        @forelse($reversedMonths as $i => $m)
                            @php
                                $prev = $reversedMonths[$i - 1]['revenue'] ?? null;
                                if ($prev && $prev > 0) {
                                    $change = (($m['revenue'] - $prev) / $prev) * 100;
                                    $changeStr = ($change >= 0 ? '+' : '') . number_format($change, 1) . '%';
                                    $changeColor = $change >= 0 ? '#34d399' : '#f87171';
                                } else {
                                    $changeStr = $i === 0 ? '—' : 'N/A';
                                    $changeColor = '#94a3b8';
                                }
                            @endphp
                            <tr>
                                <td>{{ $m['label'] }}</td>
                                <td>ETB {{ number_format($m['revenue'], 2) }}</td>
                                <td style="color: {{ $changeColor }}">{{ $changeStr }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" style="text-align:center;color:#64748b;">No data</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @endif
    </div>

    <script>
        // Pass server-side data to JS
        const revenueData = @json($revenueData);

        function renderDashboard(d) {
            if (!d || Object.keys(d).length === 0) return;
            renderMrrChart(d);
            renderPlanChart(d);
            renderArpuChart(d);
            renderChurnChart(d);
        }

        function renderMrrChart(d) {
            const months = d.monthly_revenue ?? [];
            if (!months.length) return;
            const labels = months.map(m => m.label);
            const values = months.map(m => m.revenue);
            const ctx = document.getElementById('mrrChart').getContext('2d');
            new Chart(ctx, {
                type: 'bar',
                data: {
                    labels,
                    datasets: [{
                        label: 'Revenue (ETB)',
                        data: values,
                        backgroundColor: values.map(v => v > 0 ? 'rgba(52, 211, 153, 0.8)' : 'rgba(96, 165, 250, 0.6)'),
                        borderColor: values.map(v => v > 0 ? '#34d399' : '#60a5fa'),
                        borderWidth: 2,
                        borderRadius: 4,
                    }]
                },
                options: {
                    responsive: true, maintainAspectRatio: false,
                    plugins: { legend: { display: false } },
                    scales: {
                        x: { ticks: { color: '#94a3b8', maxRotation: 45 }, grid: { color: '#1e293b' } },
                        y: { ticks: { color: '#94a3b8', callback: v => 'ETB ' + v.toLocaleString() }, grid: { color: '#1e293b' } }
                    }
                }
            });
        }

        function renderPlanChart(d) {
            const plans = d.revenue_by_plan ?? [];
            if (!plans.length) {
                document.getElementById('planChart').parentElement.innerHTML = '<div class="no-data-msg">No payment data yet</div>';
                return;
            }
            const colors = ['#60a5fa', '#34d399', '#fbbf24', '#f87171', '#a78bfa'];
            const ctx = document.getElementById('planChart').getContext('2d');
            new Chart(ctx, {
                type: 'doughnut',
                data: {
                    labels: plans.map(p => p.plan_name),
                    datasets: [{
                        data: plans.map(p => p.total),
                        backgroundColor: colors.slice(0, plans.length),
                        borderColor: '#1e293b', borderWidth: 2,
                    }]
                },
                options: {
                    responsive: true, maintainAspectRatio: false,
                    plugins: { legend: { position: 'bottom', labels: { color: '#94a3b8', padding: 16 } } }
                }
            });
        }

        function renderArpuChart(d) {
            const arpu = d.arpu ?? {};
            const ctx = document.getElementById('arpuChart').getContext('2d');
            new Chart(ctx, {
                type: 'bar',
                data: {
                    labels: ['Monthly ARPU', 'Lifetime ARPU', 'Per Paying User'],
                    datasets: [{
                        label: 'ARPU (ETB)',
                        data: [arpu.monthly ?? 0, arpu.lifetime ?? 0, arpu.per_paying_user ?? 0],
                        backgroundColor: ['rgba(96, 165, 250, 0.8)', 'rgba(52, 211, 153, 0.8)', 'rgba(167, 139, 250, 0.8)'],
                        borderColor: ['#60a5fa', '#34d399', '#a78bfa'],
                        borderWidth: 2, borderRadius: 4,
                    }]
                },
                options: {
                    indexAxis: 'y', responsive: true, maintainAspectRatio: false,
                    plugins: { legend: { display: false } },
                    scales: {
                        x: { ticks: { color: '#94a3b8' }, grid: { color: '#1e293b' } },
                        y: { ticks: { color: '#94a3b8' }, grid: { display: false } }
                    }
                }
            });
        }

        function renderChurnChart(d) {
            const churn = d.churn ?? {};
            const ctx = document.getElementById('churnChart').getContext('2d');
            new Chart(ctx, {
                type: 'doughnut',
                data: {
                    labels: ['Active Subscriptions', 'Churned (30d)'],
                    datasets: [{
                        data: [churn.active_subscriptions ?? 0, churn.churned_last_30_days ?? 0],
                        backgroundColor: ['rgba(52, 211, 153, 0.8)', 'rgba(248, 113, 113, 0.8)'],
                        borderColor: '#1e293b', borderWidth: 2,
                    }]
                },
                options: {
                    responsive: true, maintainAspectRatio: false,
                    plugins: { legend: { position: 'bottom', labels: { color: '#94a3b8', padding: 16 } } }
                }
            });
        }

        document.addEventListener('DOMContentLoaded', () => renderDashboard(revenueData));
    </script>
</body>
</html>
