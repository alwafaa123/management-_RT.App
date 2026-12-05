import { initAdminLayout } from './layout.js';
import { apiRequest, openProtectedFile } from '../utils/fetchClient.js';
import { Formatter } from '../utils/formatter.js';
import { showAlert, clearAlert } from '../utils/alert.js';

initAdminLayout('kas', 'Manajemen Buku Kas RT');

// Kategori sesuai CashCategorySeeder (ID 2-4 untuk income manual, ID 5-9 untuk expense)
const MANUAL_CATEGORIES = {
    expense: [
        { id: 5, name: 'Kebersihan & Pengangkutan Sampah' },
        { id: 6, name: 'Keamanan & Operasional Pos Ronda' },
        { id: 7, name: 'Perbaikan Infrastruktur & Lampu Jalan' },
        { id: 8, name: 'Kegiatan Sosial & Kemasyarakatan' },
        { id: 9, name: 'Administrasi & Kesekretariatan RT' },
    ],
    income: [
        { id: 2, name: 'Donasi & Sumbangan Warga' },
        { id: 3, name: 'Bantuan Operasional Desa/Kelurahan' },
        { id: 4, name: 'Pemasukan Lainnya' },
    ],
};

const typeSelect = document.getElementById('transaction_type');
const categorySelect = document.getElementById('category_id');
const attachmentInput = document.getElementById('attachment');
const attachmentLabel = document.getElementById('attachmentLabel');
const tbody = document.getElementById('cashTableBody');
const trashToggle = document.getElementById('toggleCashTrash');
const trashInfo = document.getElementById('cashTrashInfo');
let showingTrash = false;

document.getElementById('transaction_date').valueAsDate = new Date();

function syncCategoryOptions() {
    const t = typeSelect.value;
    const list = MANUAL_CATEGORIES[t] || [];
    categorySelect.innerHTML = list.map(c => `<option value="${c.id}">${c.name}</option>`).join('');

    if (t === 'expense') {
        attachmentInput.required = true;
        attachmentLabel.textContent = 'Unggah Foto Nota / Struk Bukti (WAJIB untuk Pengeluaran) *';
    } else {
        attachmentInput.required = false;
        attachmentLabel.textContent = 'Unggah Bukti Pemasukan Manual (Opsional)';
    }
}

typeSelect.addEventListener('change', syncCategoryOptions);
syncCategoryOptions();

document.getElementById('filterType')?.addEventListener('change', () => loadCashTransactions());

trashToggle.addEventListener('click', () => {
    showingTrash = !showingTrash;
    trashToggle.textContent = showingTrash ? 'Kembali ke Buku Kas' : 'Lihat Sampah';
    document.getElementById('filterType').hidden = showingTrash;
    trashInfo.style.display = showingTrash ? 'block' : 'none';
    loadCashTransactions();
});

async function loadCashTransactions() {
    const filterType = document.getElementById('filterType').value;
    const query = filterType ? `?transaction_type=${filterType}` : '';

    try {
        const res = await apiRequest(showingTrash ? '/admin/cash-transactions/trash' : `/admin/cash-transactions${query}`);
        const items = res.data.data || [];

        if (res.summary) {
            document.getElementById('kasCurrentBalance').textContent = Formatter.rupiah(res.summary.current_balance);
            document.getElementById('kasTotalIncome').textContent = Formatter.rupiah(res.summary.total_income_all_time);
            document.getElementById('kasTotalExpense').textContent = Formatter.rupiah(res.summary.total_expense_all_time);
        }

        if (!items.length) {
            tbody.innerHTML = `<tr><td colspan="4" style="text-align:center;">${showingTrash ? 'Sampah kosong. Semua transaksi masih aman.' : 'Belum ada transaksi kas.'}</td></tr>`;
            return;
        }

        tbody.innerHTML = items.map(tx => {
            const isIncome = tx.transaction_type === 'income';
            const color = isIncome ? 'var(--success)' : 'var(--danger)';
            const sign = isIncome ? '+' : '-';

            let actionBtns = '';
            if (tx.attachment_file_path && !showingTrash) {
                actionBtns += `<button class="btn btn-outline btn-sm" data-view-proof="${tx.id}">Lihat Bukti</button> `;
            }
            if (showingTrash) {
                if (tx.status === 'posted') {
                    actionBtns += `<button class="btn btn-danger btn-sm" data-void-id="${tx.id}">Void</button> `;
                }
                actionBtns += `<button class="btn btn-primary btn-sm" data-restore-id="${tx.id}">Pulihkan</button>`;
            } else if (tx.source_type === 'manual_income' || tx.source_type === 'manual_expense') {
                actionBtns += `<button class="btn btn-danger btn-sm" data-delete-id="${tx.id}">Pindahkan ke Sampah</button> `;
                if (tx.status === 'posted') {
                    actionBtns += `<button class="btn btn-danger btn-sm" data-void-id="${tx.id}">Void</button>`;
                }
            }
            if (tx.status === 'voided') {
                actionBtns += `<br><small style="color:var(--danger);">Void: ${Formatter.escapeHtml(tx.voided_reason || 'Tanpa keterangan')}</small>`;
            }

            return `
                <tr>
                    <td>
                        <strong>${Formatter.date(tx.transaction_date)}</strong><br>
                        <small style="color:var(--text-muted);">${Formatter.escapeHtml(tx.reference_number)}</small>
                        ${showingTrash ? `<br><small style="color:var(--text-muted);">Dihapus ${Formatter.date(tx.deleted_at)}</small>` : ''}
                    </td>
                    <td>
                        <strong>${Formatter.escapeHtml(tx.title)}</strong><br>
                        <small style="color:var(--text-secondary);">${Formatter.escapeHtml(tx.category?.name || '-')} (${tx.source_type})</small>
                    </td>
                    <td style="font-weight:700; color:${color}; white-space:nowrap;">
                        ${sign} ${Formatter.rupiah(tx.amount)}
                    </td>
                    <td style="white-space:nowrap;">${actionBtns || '-'}</td>
                </tr>
            `;
        }).join('');
    } catch (err) {
        showAlert('kasAlert', err.message, 'danger');
    }
}

document.getElementById('cashForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    clearAlert('kasAlert');
    const btn = document.getElementById('btnSaveCash');
    btn.disabled = true;

    try {
        const fd = new FormData();
        fd.append('transaction_type', typeSelect.value);
        fd.append('category_id', categorySelect.value);
        fd.append('transaction_date', document.getElementById('transaction_date').value);
        fd.append('amount', document.getElementById('amount').value);
        fd.append('title', document.getElementById('title').value.trim());
        fd.append('description', document.getElementById('description').value.trim());

        if (attachmentInput.files[0]) {
            fd.append('attachment', attachmentInput.files[0]);
        }

        const res = await apiRequest('/admin/cash-transactions', {
            method: 'POST',
            body: fd,
        });

        showAlert('kasAlert', res.message, 'success');
        e.target.reset();
        document.getElementById('transaction_date').valueAsDate = new Date();
        syncCategoryOptions();
        loadCashTransactions();
    } catch (err) {
        showAlert('kasAlert', err.message, 'danger');
    } finally {
        btn.disabled = false;
    }
});

tbody.addEventListener('click', async (e) => {
    const proofBtn = e.target.closest('button[data-view-proof]');
    if (proofBtn) {
        try {
            await openProtectedFile(`/files/cash-attachments/${proofBtn.dataset.viewProof}`);
        } catch (err) {
            showAlert('kasAlert', err.message, 'danger');
        }
        return;
    }

    const voidBtn = e.target.closest('button[data-void-id]');
    if (voidBtn) {
        const reason = prompt(`Masukkan alasan pembatalan (void) transaksi kas manual${showingTrash ? ' di Sampah' : ''} ini:`);
        if (!reason) return;
        try {
            const res = await apiRequest(`/admin/cash-transactions/${voidBtn.dataset.voidId}/void`, {
                method: 'PATCH',
                body: { voided_reason: reason },
            });
            showAlert('kasAlert', res.message, 'warning');
            loadCashTransactions();
        } catch (err) {
            showAlert('kasAlert', err.message, 'danger');
        }
        return;
    }

    const deleteBtn = e.target.closest('button[data-delete-id]');
    if (deleteBtn) {
        if (!confirm('Pindahkan transaksi ini ke Sampah? Saldo kas akan disesuaikan dan transaksi dapat dipulihkan kapan saja.')) return;
        try {
            const res = await apiRequest(`/admin/cash-transactions/${deleteBtn.dataset.deleteId}`, { method: 'DELETE' });
            showAlert('kasAlert', res.message, 'success');
            loadCashTransactions();
        } catch (err) {
            showAlert('kasAlert', err.message, 'danger');
        }
        return;
    }

    const restoreBtn = e.target.closest('button[data-restore-id]');
    if (restoreBtn) {
        try {
            const res = await apiRequest(`/admin/cash-transactions/${restoreBtn.dataset.restoreId}/restore`, { method: 'PATCH' });
            showAlert('kasAlert', res.message, 'success');
            loadCashTransactions();
        } catch (err) {
            showAlert('kasAlert', err.message, 'danger');
        }
    }
});

loadCashTransactions();
