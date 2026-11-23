import { initAdminLayout } from './layout.js';
import { apiRequest } from '../utils/fetchClient.js';
import { Formatter } from '../utils/formatter.js';
import { showAlert } from '../utils/alert.js';

initAdminLayout('dashboard', 'Dashboard Keuangan & Operasional RT');

async function loadDashboard() {
    try {
        const res = await apiRequest('/admin/dashboard');
        const { cash_summary, monthly_chart, metrics, recent_notifications } = res.data;

        document.getElementById('statCurrentBalance').textContent = Formatter.rupiah(cash_summary.current_balance);
        document.getElementById('statTotalIncome').textContent = Formatter.rupiah(cash_summary.total_income_all_time);
        document.getElementById('statMonthIncome').textContent = `Bulan Ini: ${Formatter.rupiah(cash_summary.period_filter.income)}`;
        document.getElementById('statTotalExpense').textContent = Formatter.rupiah(cash_summary.total_expense_all_time);
        document.getElementById('statMonthExpense').textContent = `Bulan Ini: ${Formatter.rupiah(cash_summary.period_filter.expense)}`;

        document.getElementById('statActiveResidents').textContent = `${metrics.active_residents_count} KK`;
        document.getElementById('statPendingResidents').textContent = `${metrics.pending_residents_count} Menunggu Persetujuan`;
        document.getElementById('statPendingPayments').textContent = `${metrics.pending_verifications_count} Bukti`;
        document.getElementById('statUnpaidBills').textContent = `${metrics.unpaid_bills_count} Tagihan`;
        document.getElementById('statUnpaidAmount').textContent = `Total: ${Formatter.rupiah(metrics.unpaid_bills_total_amount)}`;
        document.getElementById('statUnhandledAspirations').textContent = `${metrics.unhandled_aspirations_count} Laporan`;

        renderMonthlyChart(monthly_chart || []);
        renderNotifications(recent_notifications || []);
    } catch (err) {
        showAlert('dashboardAlert', err.message, 'danger');
    }
}

function renderMonthlyChart(chartData) {
    const container = document.getElementById('monthlyChartContainer');
    const monthsShort = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    const mapByMonth = {};
    let maxVal = 1;

    chartData.forEach(item => {
        const inc = Number(item.total_income || 0);
        const exp = Number(item.total_expense || 0);
        mapByMonth[item.month] = { inc, exp };
        if (inc > maxVal) maxVal = inc;
        if (exp > maxVal) maxVal = exp;
    });

    container.innerHTML = monthsShort.map((mName, idx) => {
        const mNum = idx + 1;
        const entry = mapByMonth[mNum] || { inc: 0, exp: 0 };
        const incHeight = Math.max(Math.round((entry.inc / maxVal) * 155), 4);
        const expHeight = Math.max(Math.round((entry.exp / maxVal) * 155), 4);

        return `
            <div class="chart-col" title="${mName} — Masuk: ${Formatter.rupiah(entry.inc)} | Keluar: ${Formatter.rupiah(entry.exp)}">
                <div class="bar-pair">
                    <div class="bar-income" style="height: ${incHeight}px;"></div>
                    <div class="bar-expense" style="height: ${expHeight}px;"></div>
                </div>
                <span class="chart-label">${mName}</span>
            </div>
        `;
    }).join('');
}

function renderNotifications(items) {
    const listEl = document.getElementById('notificationsList');
    if (!items.length) {
        listEl.innerHTML = `<p style="color: var(--text-muted); font-size: 0.9rem;">Belum ada notifikasi aktivitas terbaru.</p>`;
        return;
    }

    listEl.innerHTML = items.map(n => `
        <div style="padding: 10px 12px; border: 1px solid var(--border-color); border-radius: var(--radius-md); background: ${n.is_read ? '#fff' : 'var(--primary-light)'};">
            <div style="display: flex; justify-content: space-between; font-size: 0.82rem; font-weight: 700;">
                <span>${Formatter.escapeHtml(n.title)}</span>
                <span style="color: var(--text-muted); font-weight: 400;">${Formatter.dateTime(n.created_at)}</span>
            </div>
            <div style="font-size: 0.85rem; color: var(--text-secondary); margin-top: 4px;">
                ${Formatter.escapeHtml(n.message)}
            </div>
        </div>
    `).join('');
}

loadDashboard();
