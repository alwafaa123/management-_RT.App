import { initWargaLayout } from './layout.js';
import { apiRequest, openProtectedFile } from '../utils/fetchClient.js';
import { Formatter } from '../utils/formatter.js';
import { showAlert } from '../utils/alert.js';

initWargaLayout('transparansi', 'Transparansi Keuangan & Buku Kas RT');

const tbody = document.getElementById('trTableBody');
document.getElementById('trYear').value = new Date().getFullYear();

document.getElementById('btnFilterTr').addEventListener('click', () => loadTransparency());

async function loadTransparency() {
    const year = document.getElementById('trYear').value;
    const month = document.getElementById('trMonth').value;
    const type = document.getElementById('trType').value;

    const params = new URLSearchParams({ year });
    if (month) params.set('month', month);
    if (type) params.set('transaction_type', type);

    try {
        const res = await apiRequest(`/warga/cash-transparency?${params.toString()}`);
        const sum = res.summary;
        const items = res.data.data || [];

        document.getElementById('trBalance').textContent = Formatter.rupiah(sum.current_balance);
        document.getElementById('trPeriodIncome').textContent = Formatter.rupiah(sum.period_filter.income);
        document.getElementById('trPeriodExpense').textContent = Formatter.rupiah(sum.period_filter.expense);
        document.getElementById('trNetCashflow').textContent = Formatter.rupiah(sum.period_filter.net_cashflow);

        if (!items.length) {
            tbody.innerHTML = '<tr><td colspan="5" style="text-align:center;">Tidak ada transaksi kas pada periode ini.</td></tr>';
            return;
        }

        tbody.innerHTML = items.map(tx => {
            const isIncome = tx.transaction_type === 'income';
            const color = isIncome ? 'var(--success)' : 'var(--danger)';
            const sign = isIncome ? '+' : '-';

            // Warga dapat membuka nota pengeluaran kas RT demi transparansi
            const canViewNota = tx.transaction_type === 'expense' && tx.attachment_file_path;
            const notaBtn = canViewNota
                ? `<button class="btn btn-outline btn-sm" data-nota="${tx.id}">Lihat Foto Nota</button>`
                : '<span style="color:var(--text-muted); font-size:0.8rem;">Tercatat Sistem</span>';

            return `
                <tr>
                    <td>
                        <strong>${Formatter.date(tx.transaction_date)}</strong><br>
                        <small style="color:var(--text-muted);">${Formatter.escapeHtml(tx.reference_number)}</small>
                    </td>
                    <td><span class="badge ${isIncome ? 'badge-success' : 'badge-danger'}">${Formatter.escapeHtml(tx.category?.name || '-')}</span></td>
                    <td>
                        <strong>${Formatter.escapeHtml(tx.title)}</strong>
                        ${tx.description ? `<br><small style="color:var(--text-secondary);">${Formatter.escapeHtml(tx.description)}</small>` : ''}
                    </td>
                    <td style="font-weight:700; color:${color}; white-space:nowrap;">${sign} ${Formatter.rupiah(tx.amount)}</td>
                    <td>${notaBtn}</td>
                </tr>
            `;
        }).join('');
    } catch (err) {
        showAlert('transAlert', err.message, 'danger');
    }
}

tbody.addEventListener('click', async (e) => {
    const btn = e.target.closest('button[data-nota]');
    if (!btn) return;
    try {
        await openProtectedFile(`/files/cash-attachments/${btn.dataset.nota}`);
    } catch (err) {
        showAlert('transAlert', err.message, 'danger');
    }
});

loadTransparency();
