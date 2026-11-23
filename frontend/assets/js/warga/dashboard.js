import { initWargaLayout } from './layout.js';
import { apiRequest } from '../utils/fetchClient.js';
import { Formatter } from '../utils/formatter.js';
import { showAlert } from '../utils/alert.js';

initWargaLayout('dashboard', 'Dashboard Transparansi & Layanan Warga');

async function loadWargaDashboard() {
    try {
        const res = await apiRequest('/warga/dashboard');
        const {
            cash_summary,
            monthly_chart,
            latest_expenses,
            my_unpaid_bills,
            my_aspirations,
            notifications,
        } = res.data;

        document.getElementById('wStatBalance').textContent = Formatter.rupiah(cash_summary.current_balance);
        document.getElementById('wStatMonthIncome').textContent = Formatter.rupiah(cash_summary.period_filter.income);
        document.getElementById('wStatTotalIncome').textContent = `Total Semua: ${Formatter.rupiah(cash_summary.total_income_all_time)}`;
        document.getElementById('wStatMonthExpense').textContent = Formatter.rupiah(cash_summary.period_filter.expense);
        document.getElementById('wStatTotalExpense').textContent = `Total Semua: ${Formatter.rupiah(cash_summary.total_expense_all_time)}`;
        document.getElementById('wStatMyUnpaid').textContent = `${(my_unpaid_bills || []).length} Tagihan`;

        renderChart(monthly_chart || []);
        renderLatestExpenses(latest_expenses || []);
        renderMyAspirations(my_aspirations || []);
        renderNotifications(notifications || []);
    } catch (err) {
        showAlert('wargaDashboardAlert', err.message, 'danger');
    }
}

function renderChart(chartData) {
    const container = document.getElementById('wMonthlyChart');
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
        const entry = mapByMonth[idx + 1] || { inc: 0, exp: 0 };
        const incH = Math.max(Math.round((entry.inc / maxVal) * 150), 4);
        const expH = Math.max(Math.round((entry.exp / maxVal) * 150), 4);
        return `
            <div class="chart-col" title="${mName}: Masuk ${Formatter.rupiah(entry.inc)} | Keluar ${Formatter.rupiah(entry.exp)}">
                <div class="bar-pair">
                    <div class="bar-income" style="height:${incH}px;"></div>
                    <div class="bar-expense" style="height:${expH}px;"></div>
                </div>
                <span class="chart-label">${mName}</span>
            </div>
        `;
    }).join('');
}

function renderLatestExpenses(items) {
    const tbody = document.getElementById('wLatestExpensesBody');
    if (!items.length) {
        tbody.innerHTML = '<tr><td colspan="3" style="text-align:center;">Belum ada pengeluaran kas tercatat.</td></tr>';
        return;
    }
    tbody.innerHTML = items.map(tx => `
        <tr>
            <td>${Formatter.date(tx.transaction_date)}</td>
            <td>
                <strong>${Formatter.escapeHtml(tx.title)}</strong><br>
                <small style="color:var(--text-muted);">${Formatter.escapeHtml(tx.category?.name || '')}</small>
            </td>
            <td style="font-weight:700; color:var(--danger);">- ${Formatter.rupiah(tx.amount)}</td>
        </tr>
    `).join('');
}

function renderMyAspirations(items) {
    const el = document.getElementById('wMyAspirationsList');
    if (!items.length) {
        el.innerHTML = '<p style="font-size:0.88rem; color:var(--text-muted);">Anda belum pernah mengirim laporan aspirasi.</p>';
        return;
    }
    el.innerHTML = items.map(a => `
        <div style="padding:10px 12px; border:1px solid var(--border-color); border-radius:var(--radius-md);">
            <div style="display:flex; justify-content:space-between; align-items:center;">
                <strong>${Formatter.escapeHtml(a.title)}</strong>
                ${Formatter.statusBadge(a.status)}
            </div>
            <div style="font-size:0.8rem; color:var(--text-muted); margin-top:4px;">
                Tiket: ${Formatter.escapeHtml(a.ticket_number)} • ${Formatter.date(a.created_at)}
            </div>
            ${a.latest_admin_response ? `<div style="font-size:0.82rem; margin-top:6px; color:var(--primary);"><strong>Tanggapan RT:</strong> ${Formatter.escapeHtml(a.latest_admin_response)}</div>` : ''}
        </div>
    `).join('');
}

function renderNotifications(items) {
    const el = document.getElementById('wNotificationsList');
    if (!items.length) {
        el.innerHTML = '<p style="font-size:0.88rem; color:var(--text-muted);">Belum ada notifikasi.</p>';
        return;
    }
    el.innerHTML = items.map(n => `
        <div style="padding:10px 12px; border:1px solid var(--border-color); border-radius:var(--radius-md); background:${n.is_read ? '#fff' : 'var(--primary-light)'};">
            <div style="font-size:0.85rem; font-weight:700;">${Formatter.escapeHtml(n.title)}</div>
            <div style="font-size:0.83rem; color:var(--text-secondary); margin-top:3px;">${Formatter.escapeHtml(n.message)}</div>
        </div>
    `).join('');
}

loadWargaDashboard();
