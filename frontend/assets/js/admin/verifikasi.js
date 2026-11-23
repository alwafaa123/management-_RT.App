import { initAdminLayout } from './layout.js';
import { apiRequest, openProtectedFile } from '../utils/fetchClient.js';
import { Formatter } from '../utils/formatter.js';
import { showAlert, clearAlert } from '../utils/alert.js';

initAdminLayout('verifikasi', 'Verifikasi Pembayaran Iuran & Penerbitan Kwitansi');

const tbody = document.getElementById('verifikasiTableBody');
const statusFilter = document.getElementById('statusFilter');

statusFilter.addEventListener('change', () => loadPayments());

async function loadPayments() {
    const status = statusFilter.value;
    const query = status ? `?verification_status=${status}` : '';

    try {
        const res = await apiRequest(`/admin/payment-verifications${query}`);
        const items = res.data.data || [];

        if (!items.length) {
            tbody.innerHTML = '<tr><td colspan="6" style="text-align:center;">Tidak ada data pembayaran pada filter ini.</td></tr>';
            return;
        }

        tbody.innerHTML = items.map(p => {
            const bill = p.bill || {};
            const house = bill.household || {};

            let actionHtml = '-';
            if (p.verification_status === 'pending') {
                actionHtml = `
                    <button class="btn btn-success btn-sm" data-approve="${p.id}">Setujui & Terbitkan Kwitansi</button>
                    <button class="btn btn-danger btn-sm" data-reject="${p.id}">Tolak</button>
                `;
            } else if (p.settlement) {
                actionHtml = `<button class="btn btn-outline btn-sm" data-receipt="${p.settlement.id}">Unduh Kwitansi PDF</button>`;
            }

            return `
                <tr>
                    <td>
                        <strong>${Formatter.escapeHtml(bill.bill_number || '-')}</strong><br>
                        <span>Rumah ${Formatter.escapeHtml(house.house_number || '-')} (${Formatter.escapeHtml(house.head_of_family_name || '-')})</span><br>
                        <small style="color:var(--text-muted);">${Formatter.escapeHtml(bill.dues_type?.name || '')}</small>
                    </td>
                    <td>
                        <strong>${Formatter.escapeHtml(p.submitter?.name || '-')}</strong><br>
                        <small>${Formatter.escapeHtml(p.payment_channel || '-')} a.n. ${Formatter.escapeHtml(p.sender_account_name || '-')}</small><br>
                        <span class="badge badge-info">Percobaan #${p.attempt_number}</span>
                    </td>
                    <td>
                        Tagihan: <strong>${Formatter.rupiah(bill.amount)}</strong><br>
                        Transfer: <strong style="color:var(--primary);">${Formatter.rupiah(p.paid_amount)}</strong><br>
                        <small>Tgl: ${Formatter.date(p.payment_date)}</small>
                    </td>
                    <td>
                        <button class="btn btn-outline btn-sm" data-proof="${p.id}">Lihat Bukti Transfer</button>
                    </td>
                    <td>
                        ${Formatter.statusBadge(p.verification_status)}<br>
                        ${p.verifier ? `<small>Oleh: ${Formatter.escapeHtml(p.verifier.name)}</small>` : ''}
                        ${p.rejection_reason ? `<br><small style="color:var(--danger);">Alasan: ${Formatter.escapeHtml(p.rejection_reason)}</small>` : ''}
                    </td>
                    <td style="white-space:nowrap;">${actionHtml}</td>
                </tr>
            `;
        }).join('');
    } catch (err) {
        showAlert('verifikasiAlert', err.message, 'danger');
    }
}

tbody.addEventListener('click', async (e) => {
    const proofBtn = e.target.closest('button[data-proof]');
    if (proofBtn) {
        try {
            await openProtectedFile(`/files/payment-proofs/${proofBtn.dataset.proof}`);
        } catch (err) {
            showAlert('verifikasiAlert', err.message, 'danger');
        }
        return;
    }

    const receiptBtn = e.target.closest('button[data-receipt]');
    if (receiptBtn) {
        try {
            await openProtectedFile(`/files/receipts/${receiptBtn.dataset.receipt}`, `Kwitansi_${receiptBtn.dataset.receipt}.pdf`);
        } catch (err) {
            showAlert('verifikasiAlert', err.message, 'danger');
        }
        return;
    }

    const approveBtn = e.target.closest('button[data-approve]');
    if (approveBtn) {
        if (!confirm('Setujui pembayaran ini? Sistem akan otomatis menerbitkan Kwitansi Digital PDF dan mencatat pemasukan ke Buku Kas RT.')) return;
        clearAlert('verifikasiAlert');
        approveBtn.disabled = true;
        try {
            const res = await apiRequest(`/admin/payment-verifications/${approveBtn.dataset.approve}/approve`, {
                method: 'PATCH',
            });
            showAlert('verifikasiAlert', res.message, 'success');
            loadPayments();
        } catch (err) {
            showAlert('verifikasiAlert', err.message, 'danger');
            approveBtn.disabled = false;
        }
        return;
    }

    const rejectBtn = e.target.closest('button[data-reject]');
    if (rejectBtn) {
        const reason = prompt('Masukkan alasan penolakan bukti pembayaran (wajib diisi):');
        if (!reason) return;
        clearAlert('verifikasiAlert');
        try {
            const res = await apiRequest(`/admin/payment-verifications/${rejectBtn.dataset.reject}/reject`, {
                method: 'PATCH',
                body: { rejection_reason: reason },
            });
            showAlert('verifikasiAlert', res.message, 'warning');
            loadPayments();
        } catch (err) {
            showAlert('verifikasiAlert', err.message, 'danger');
        }
    }
});

loadPayments();
