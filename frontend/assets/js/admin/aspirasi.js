import { initAdminLayout } from './layout.js';
import { apiRequest, openProtectedFile } from '../utils/fetchClient.js';
import { Formatter } from '../utils/formatter.js';
import { showAlert, clearAlert } from '../utils/alert.js';

initAdminLayout('aspirasi', 'Manajemen Aspirasi & Pengaduan Masyarakat');

const tbody = document.getElementById('aspirationsTableBody');
const statusFilter = document.getElementById('aspStatusFilter');
const modal = document.getElementById('aspModal');
const form = document.getElementById('aspUpdateForm');

statusFilter.addEventListener('change', () => loadAspirations());
document.getElementById('btnCloseAspModal').addEventListener('click', () => modal.classList.remove('active'));

async function loadAspirations() {
    const st = statusFilter.value;
    const query = st ? `?status=${st}` : '';

    try {
        const res = await apiRequest(`/admin/aspirations${query}`);
        const items = res.data.data || [];

        if (!items.length) {
            tbody.innerHTML = '<tr><td colspan="6" style="text-align:center;">Belum ada laporan aspirasi warga.</td></tr>';
            return;
        }

        tbody.innerHTML = items.map(a => `
            <tr>
                <td>
                    <strong>${Formatter.escapeHtml(a.ticket_number)}</strong><br>
                    <small style="color:var(--text-muted);">${Formatter.dateTime(a.created_at)}</small>
                </td>
                <td>
                    <strong>${Formatter.escapeHtml(a.reporter?.name || '-')}</strong><br>
                    <small>Rumah ${Formatter.escapeHtml(a.household?.house_number || '-')}</small>
                </td>
                <td>
                    <span class="badge badge-info">${Formatter.escapeHtml(a.submission_type)}</span>
                    <small style="font-weight:700;">${Formatter.escapeHtml(a.category?.name || '-')}</small><br>
                    <strong>${Formatter.escapeHtml(a.title)}</strong>
                    <p style="font-size:0.84rem; color:var(--text-secondary); margin-top:4px;">${Formatter.escapeHtml(a.description)}</p>
                    ${a.location_detail ? `<small style="color:var(--text-muted);">Lokasi: ${Formatter.escapeHtml(a.location_detail)}</small>` : ''}
                </td>
                <td>
                    ${a.photo_file_path ? `<button class="btn btn-outline btn-sm" data-photo="${a.id}">Lihat Foto</button>` : '-'}
                </td>
                <td>
                    ${Formatter.statusBadge(a.status)}
                    ${a.latest_admin_response ? `<p style="font-size:0.8rem; margin-top:6px; color:var(--text-secondary);"><strong>Tanggapan:</strong> ${Formatter.escapeHtml(a.latest_admin_response)}</p>` : ''}
                </td>
                <td>
                    <button class="btn btn-primary btn-sm" data-manage="${a.id}" data-current-status="${a.status}">Tindak Lanjuti</button>
                </td>
            </tr>
        `).join('');
    } catch (err) {
        showAlert('aspirasiAlert', err.message, 'danger');
    }
}

tbody.addEventListener('click', async (e) => {
    const photoBtn = e.target.closest('button[data-photo]');
    if (photoBtn) {
        try {
            await openProtectedFile(`/files/aspiration-photos/${photoBtn.dataset.photo}`);
        } catch (err) {
            showAlert('aspirasiAlert', err.message, 'danger');
        }
        return;
    }

    const manageBtn = e.target.closest('button[data-manage]');
    if (manageBtn) {
        document.getElementById('asp_id').value = manageBtn.dataset.manage;
        document.getElementById('asp_response').value = '';
        modal.classList.add('active');
    }
});

form.addEventListener('submit', async (e) => {
    e.preventDefault();
    clearAlert('aspirasiAlert');
    const id = document.getElementById('asp_id').value;
    const status = document.getElementById('asp_status').value;
    const responseNote = document.getElementById('asp_response').value.trim();

    try {
        const res = await apiRequest(`/admin/aspirations/${id}/status`, {
            method: 'PATCH',
            body: {
                status,
                response_note: responseNote,
                rejection_reason: status === 'ditolak' ? responseNote : null,
            },
        });
        modal.classList.remove('active');
        showAlert('aspirasiAlert', res.message, 'success');
        loadAspirations();
    } catch (err) {
        showAlert('aspirasiAlert', err.message, 'danger');
    }
});

loadAspirations();
