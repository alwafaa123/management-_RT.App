import { initAdminLayout } from './layout.js';
import { apiRequest, openProtectedFile } from '../utils/fetchClient.js';
import { Formatter } from '../utils/formatter.js';
import { showAlert, clearAlert } from '../utils/alert.js';

initAdminLayout('iuran', 'Manajemen Jenis Iuran & Tagihan Warga');

const duesTypeSelect = document.getElementById('mb_dues_type_id');
const billsTbody = document.getElementById('billsTableBody');

const now = new Date();
document.getElementById('mb_year').value = now.getFullYear();
document.getElementById('mb_month').value = now.getMonth() + 1;
document.getElementById('mb_due_date').value = new Date(now.getFullYear(), now.getMonth(), 10).toISOString().split('T')[0];

async function loadDuesTypes() {
    const res = await apiRequest('/admin/dues-types');
    const items = res.data || [];
    duesTypeSelect.innerHTML = items.map(dt => `
        <option value="${dt.id}">${Formatter.escapeHtml(dt.name)} (${Formatter.rupiah(dt.default_amount)} - ${dt.billing_cycle})</option>
    `).join('');
}

async function loadBills() {
    const status = document.getElementById('billStatusFilter').value;
    const query = status ? `?status=${status}` : '';
    const res = await apiRequest(`/admin/dues-bills${query}`);
    const items = res.data.data || [];

    if (!items.length) {
        billsTbody.innerHTML = '<tr><td colspan="6" style="text-align:center;">Belum ada data tagihan.</td></tr>';
        return;
    }

    billsTbody.innerHTML = items.map(b => {
        const receiptBtn = b.settlement
            ? `<br><button class="btn btn-outline btn-sm" style="margin-top:4px;" data-receipt="${b.settlement.id}">Unduh Kwitansi</button>`
            : '';

        return `
            <tr>
                <td><strong>${Formatter.escapeHtml(b.bill_number)}</strong></td>
                <td>Rumah <strong>${Formatter.escapeHtml(b.household?.house_number || '-')}</strong><br><small>${Formatter.escapeHtml(b.household?.head_of_family_name || '')}</small></td>
                <td>${Formatter.escapeHtml(b.dues_type?.name || '-')}<br><small style="color:var(--text-muted);">${Formatter.periodLabel(b.period_year, b.period_month, b.billing_event_code)}</small></td>
                <td><strong>${Formatter.rupiah(b.amount)}</strong></td>
                <td>${Formatter.date(b.due_date)}</td>
                <td>${Formatter.statusBadge(b.status)}${receiptBtn}</td>
            </tr>
        `;
    }).join('');
}

document.getElementById('duesTypeForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    clearAlert('iuranAlert');
    try {
        const res = await apiRequest('/admin/dues-types', {
            method: 'POST',
            body: {
                name: document.getElementById('dt_name').value.trim(),
                default_amount: Number(document.getElementById('dt_amount').value),
                billing_cycle: document.getElementById('dt_cycle').value,
                due_day_of_month: Number(document.getElementById('dt_due_day').value),
                target_scope: 'all_active',
                auto_generate: document.getElementById('dt_auto').value === '1',
                apply_to_new_households: true,
            },
        });
        showAlert('iuranAlert', res.message, 'success');
        e.target.reset();
        await loadDuesTypes();
    } catch (err) {
        showAlert('iuranAlert', err.message, 'danger');
    }
});

document.getElementById('manualBillForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    clearAlert('iuranAlert');
    try {
        const res = await apiRequest('/admin/dues-bills/manual', {
            method: 'POST',
            body: {
                dues_type_id: Number(duesTypeSelect.value),
                period_year: Number(document.getElementById('mb_year').value),
                period_month: Number(document.getElementById('mb_month').value),
                due_date: document.getElementById('mb_due_date').value,
                billing_event_code: document.getElementById('mb_event_code').value.trim() || 'REGULAR',
            },
        });
        showAlert('iuranAlert', res.message, 'success');
        loadBills();
    } catch (err) {
        showAlert('iuranAlert', err.message, 'danger');
    }
});

document.getElementById('btnTriggerAuto').addEventListener('click', async () => {
    clearAlert('iuranAlert');
    try {
        const res = await apiRequest('/admin/dues-bills/trigger-auto', { method: 'POST' });
        showAlert('iuranAlert', `${res.message} (${res.command_output})`, 'success');
        loadBills();
    } catch (err) {
        showAlert('iuranAlert', err.message, 'danger');
    }
});

document.getElementById('btnFilterBills').addEventListener('click', () => loadBills());

billsTbody.addEventListener('click', async (e) => {
    const btn = e.target.closest('button[data-receipt]');
    if (!btn) return;
    try {
        await openProtectedFile(`/files/receipts/${btn.dataset.receipt}`, `Kwitansi_${btn.dataset.receipt}.pdf`);
    } catch (err) {
        showAlert('iuranAlert', err.message, 'danger');
    }
});

loadDuesTypes();
loadBills();
