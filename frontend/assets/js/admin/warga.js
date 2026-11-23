import { initAdminLayout } from './layout.js';
import { apiRequest } from '../utils/fetchClient.js';
import { Formatter } from '../utils/formatter.js';
import { showAlert, clearAlert } from '../utils/alert.js';

initAdminLayout('warga', 'Manajemen & Verifikasi Warga RT');

const tbody = document.getElementById('residentsTableBody');
const modal = document.getElementById('detailModal');
const modalContent = document.getElementById('detailModalContent');

document.getElementById('btnCloseModal')?.addEventListener('click', () => {
    modal.classList.remove('active');
});

document.getElementById('btnFilter')?.addEventListener('click', () => loadResidents());

async function loadResidents() {
    clearAlert('wargaAlert');
    const status = document.getElementById('statusFilter').value;
    const search = document.getElementById('searchInput').value.trim();

    const params = new URLSearchParams();
    if (status) params.set('account_status', status);
    if (search) params.set('search', search);

    try {
        const res = await apiRequest(`/admin/residents?${params.toString()}`);
        const items = res.data.data || [];

        if (!items.length) {
            tbody.innerHTML = `<tr><td colspan="6" style="text-align:center;">Tidak ada data warga yang ditemukan.</td></tr>`;
            return;
        }

        tbody.innerHTML = items.map(u => {
            const h = u.household || {};
            let actions = `<button class="btn btn-outline btn-sm" data-action="detail" data-id="${u.id}">Detail NIK/KK</button> `;

            if (u.account_status === 'pending') {
                actions += `
                    <button class="btn btn-success btn-sm" data-action="approve" data-id="${u.id}">Setujui</button>
                    <button class="btn btn-danger btn-sm" data-action="reject" data-id="${u.id}">Tolak</button>
                `;
            } else if (u.account_status === 'active') {
                actions += `<button class="btn btn-danger btn-sm" data-action="deactivate" data-id="${u.id}">Nonaktifkan</button>`;
            } else if (u.account_status === 'inactive' || u.account_status === 'rejected') {
                actions += `<button class="btn btn-primary btn-sm" data-action="activate" data-id="${u.id}">Aktifkan</button>`;
            }

            return `
                <tr>
                    <td><strong>${Formatter.escapeHtml(h.house_number || '-')}</strong><br><small style="color:var(--text-muted);">${Formatter.escapeHtml(h.block_rt_note || '')}</small></td>
                    <td>
                        <strong>${Formatter.escapeHtml(u.name)}</strong><br>
                        <small style="color:var(--text-secondary);">KK: ${Formatter.escapeHtml(h.head_of_family_name || '-')}</small>
                    </td>
                    <td>${Formatter.escapeHtml(u.email)}<br><small>${Formatter.escapeHtml(u.phone_number)}</small></td>
                    <td><span class="badge badge-info">${Formatter.escapeHtml(h.residence_status || '-')}</span></td>
                    <td>${Formatter.statusBadge(u.account_status)}</td>
                    <td style="white-space: nowrap;">${actions}</td>
                </tr>
            `;
        }).join('');
    } catch (err) {
        showAlert('wargaAlert', err.message, 'danger');
    }
}

tbody.addEventListener('click', async (e) => {
    const btn = e.target.closest('button[data-action]');
    if (!btn) return;

    const id = btn.dataset.id;
    const action = btn.dataset.action;

    try {
        if (action === 'detail') {
            const res = await apiRequest(`/admin/residents/${id}`);
            const { user, household_verified_detail: hd } = res.data;
            modalContent.innerHTML = `
                <div><strong>Nama Pemegang Akun:</strong> ${Formatter.escapeHtml(user.name)}</div>
                <div><strong>Nomor Rumah:</strong> ${Formatter.escapeHtml(hd?.house_number || '-')} (${Formatter.escapeHtml(hd?.block_rt_note || '-')})</div>
                <div><strong>Kepala Keluarga:</strong> ${Formatter.escapeHtml(hd?.head_of_family_name || '-')}</div>
                <div><strong>Nomor KK (Terdekripsi):</strong> <code>${Formatter.escapeHtml(hd?.kk_number_decrypted || '-')}</code></div>
                <div><strong>NIK Kepala Keluarga:</strong> <code>${Formatter.escapeHtml(hd?.nik_head_decrypted || '-')}</code></div>
                <div><strong>Kode Undangan Saat Daftar:</strong> ${Formatter.escapeHtml(user.invitation_code?.code || '-')}</div>
                <div><strong>Status Akun:</strong> ${Formatter.statusBadge(user.account_status)}</div>
            `;
            modal.classList.add('active');
        } else if (action === 'approve') {
            if (!confirm('Setujui dan aktifkan akun warga ini?')) return;
            const res = await apiRequest(`/admin/residents/${id}/approve`, { method: 'PATCH' });
            showAlert('wargaAlert', res.message, 'success');
            loadResidents();
        } else if (action === 'reject') {
            const reason = prompt('Masukkan alasan penolakan pendaftaran warga (minimal 5 karakter):');
            if (!reason) return;
            const res = await apiRequest(`/admin/residents/${id}/reject`, {
                method: 'PATCH',
                body: { rejection_reason: reason },
            });
            showAlert('wargaAlert', res.message, 'warning');
            loadResidents();
        } else if (action === 'deactivate') {
            if (!confirm('Nonaktifkan akun warga ini?')) return;
            const res = await apiRequest(`/admin/residents/${id}/status`, {
                method: 'PATCH',
                body: { account_status: 'inactive' },
            });
            showAlert('wargaAlert', res.message, 'info');
            loadResidents();
        } else if (action === 'activate') {
            const res = await apiRequest(`/admin/residents/${id}/approve`, { method: 'PATCH' });
            showAlert('wargaAlert', res.message, 'success');
            loadResidents();
        }
    } catch (err) {
        showAlert('wargaAlert', err.message, 'danger');
    }
});

loadResidents();
