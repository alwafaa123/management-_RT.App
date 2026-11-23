import { initWargaLayout } from './layout.js';
import { apiRequest, openProtectedFile } from '../utils/fetchClient.js';
import { Formatter } from '../utils/formatter.js';
import { showAlert, clearAlert } from '../utils/alert.js';

initWargaLayout('pembayaran', 'Tagihan Iuran & Kwitansi Pembayaran');

const tbody = document.getElementById('myBillsTableBody');
const modal = document.getElementById('payModal');
const form = document.getElementById('submitPaymentForm');

document.getElementById('payment_date').valueAsDate = new Date();
document.getElementById('btnClosePayModal').addEventListener('click', () => modal.classList.remove('active'));

async function loadMyBills() {
    try {
        const res = await apiRequest('/warga/bills');
        const info = res.payment_instruction || {};
        document.getElementById('bankInfoText').textContent =
            `${info.bank_name || 'Bank'} — No. Rekening: ${info.bank_account_number || '-'} (a.n. ${info.bank_account_holder || 'Kas RT'})`;

        const items = res.data.data || [];
        if (!items.length) {
            tbody.innerHTML = '<tr><td colspan="6" style="text-align:center;">Belum ada tagihan untuk rumah Anda.</td></tr>';
            return;
        }

        tbody.innerHTML = items.map(b => {
            const latestPayment = (b.payments || []).slice(-1)[0];
            let rejectionNote = '';
            if (latestPayment && latestPayment.verification_status === 'rejected') {
                rejectionNote = `<div style="color:var(--danger); font-size:0.78rem; margin-top:4px;"><strong>Ditolak (Percobaan #${latestPayment.attempt_number}):</strong> ${Formatter.escapeHtml(latestPayment.rejection_reason || '-')}</div>`;
            }

            let actionHtml = '-';
            if (b.status === 'unpaid' || b.status === 'overdue') {
                const btnLabel = latestPayment ? 'Unggah Ulang Bukti' : 'Bayar / Unggah Bukti';
                actionHtml = `<button class="btn btn-primary btn-sm" data-pay-id="${b.id}" data-bill-no="${Formatter.escapeHtml(b.bill_number)}" data-amount="${b.amount}">${btnLabel}</button>`;
            } else if (b.status === 'paid' && b.settlement) {
                actionHtml = `<button class="btn btn-success btn-sm" data-receipt-id="${b.settlement.id}">Unduh Kwitansi PDF</button>`;
            } else if (b.status === 'pending_verification') {
                actionHtml = `<span style="font-size:0.8rem; color:var(--text-muted);">Sedang diperiksa Admin</span>`;
            }

            return `
                <tr>
                    <td>
                        <strong>${Formatter.escapeHtml(b.bill_number)}</strong><br>
                        <small style="color:var(--text-muted);">${Formatter.periodLabel(b.period_year, b.period_month, b.billing_event_code)}</small>
                    </td>
                    <td>${Formatter.escapeHtml(b.dues_type?.name || '-')}</td>
                    <td><strong>${Formatter.rupiah(b.amount)}</strong></td>
                    <td>${Formatter.date(b.due_date)}</td>
                    <td>
                        ${Formatter.statusBadge(b.status)}
                        ${b.settlement ? `<br><small style="color:var(--success-text);">No. Kwitansi: <strong>${Formatter.escapeHtml(b.settlement.receipt_number)}</strong></small>` : ''}
                        ${rejectionNote}
                    </td>
                    <td style="white-space:nowrap;">${actionHtml}</td>
                </tr>
            `;
        }).join('');
    } catch (err) {
        showAlert('payAlert', err.message, 'danger');
    }
}

tbody.addEventListener('click', async (e) => {
    const payBtn = e.target.closest('button[data-pay-id]');
    if (payBtn) {
        document.getElementById('pay_bill_id').value = payBtn.dataset.payId;
        document.getElementById('pay_bill_label').value = `${payBtn.dataset.billNo} — ${Formatter.rupiah(payBtn.dataset.amount)}`;
        document.getElementById('paid_amount').value = payBtn.dataset.amount;
        modal.classList.add('active');
        return;
    }

    const receiptBtn = e.target.closest('button[data-receipt-id]');
    if (receiptBtn) {
        try {
            await openProtectedFile(`/files/receipts/${receiptBtn.dataset.receiptId}`, `Kwitansi_RT_${receiptBtn.dataset.receiptId}.pdf`);
        } catch (err) {
            showAlert('payAlert', err.message, 'danger');
        }
    }
});

form.addEventListener('submit', async (e) => {
    e.preventDefault();
    clearAlert('payAlert');
    const billId = document.getElementById('pay_bill_id').value;
    const btn = document.getElementById('btnSubmitPay');
    btn.disabled = true;

    try {
        const fd = new FormData();
        fd.append('paid_amount', document.getElementById('paid_amount').value);
        fd.append('payment_date', document.getElementById('payment_date').value);
        fd.append('payment_channel', document.getElementById('payment_channel').value.trim());
        fd.append('sender_account_name', document.getElementById('sender_account_name').value.trim());
        fd.append('proof_file', document.getElementById('proof_file').files[0]);

        const res = await apiRequest(`/warga/bills/${billId}/pay`, {
            method: 'POST',
            body: fd,
        });

        modal.classList.remove('active');
        form.reset();
        document.getElementById('payment_date').valueAsDate = new Date();
        showAlert('payAlert', res.message, 'success');
        loadMyBills();
    } catch (err) {
        showAlert('payAlert', err.message, 'danger');
    } finally {
        btn.disabled = false;
    }
});

loadMyBills();
