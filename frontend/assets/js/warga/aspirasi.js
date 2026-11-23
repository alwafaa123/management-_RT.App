import { initWargaLayout } from './layout.js';
import { apiRequest, openProtectedFile } from '../utils/fetchClient.js';
import { Formatter } from '../utils/formatter.js';
import { showAlert, clearAlert } from '../utils/alert.js';

initWargaLayout('aspirasi', 'Layanan Aspirasi & Pengaduan Masyarakat RT');

const catSelect = document.getElementById('category_id');
const feedEl = document.getElementById('aspirationsFeed');
const filterMine = document.getElementById('filterMine');

filterMine.addEventListener('change', () => loadAspirations());

async function loadCategories() {
    const res = await apiRequest('/warga/aspiration-categories');
    const items = res.data || [];
    catSelect.innerHTML = items.map(c => `<option value="${c.id}">${Formatter.escapeHtml(c.name)}</option>`).join('');
}

async function loadAspirations() {
    const mineOnly = filterMine.value === '1' ? '?mine_only=1' : '';
    try {
        const res = await apiRequest(`/warga/aspirations${mineOnly}`);
        const items = res.data.data || [];

        if (!items.length) {
            feedEl.innerHTML = '<p style="color:var(--text-muted);">Belum ada laporan aspirasi yang tercatat.</p>';
            return;
        }

        feedEl.innerHTML = items.map(a => `
            <div style="border:1px solid var(--border-color); border-radius:var(--radius-md); padding:14px;">
                <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:8px;">
                    <div>
                        <span class="badge badge-info">${Formatter.escapeHtml(a.submission_type)}</span>
                        <small style="font-weight:700; color:var(--primary);">${Formatter.escapeHtml(a.category?.name || '-')}</small>
                        <h3 style="font-size:1rem; margin-top:4px;">${Formatter.escapeHtml(a.title)}</h3>
                    </div>
                    ${Formatter.statusBadge(a.status)}
                </div>
                <p style="font-size:0.88rem; color:var(--text-secondary); margin:8px 0;">
                    ${Formatter.escapeHtml(a.description)}
                </p>
                <div style="font-size:0.8rem; color:var(--text-muted); display:flex; justify-content:space-between; flex-wrap:wrap; gap:8px;">
                    <span>Pelapor: <strong>${Formatter.escapeHtml(a.reporter?.name || '-')}</strong> (Rumah ${Formatter.escapeHtml(a.household?.house_number || '-')})</span>
                    <span>${Formatter.dateTime(a.created_at)}</span>
                </div>
                ${a.photo_file_path ? `<div style="margin-top:8px;"><button class="btn btn-outline btn-sm" data-photo="${a.id}">Lihat Foto Pendukung</button></div>` : ''}
                ${a.latest_admin_response ? `
                    <div class="timeline-list">
                        <div class="timeline-item">
                            <strong>Tanggapan Pengurus RT (${Formatter.escapeHtml(a.handler?.name || 'Admin')}):</strong><br>
                            ${Formatter.escapeHtml(a.latest_admin_response)}
                        </div>
                    </div>
                ` : ''}
            </div>
        `).join('');
    } catch (err) {
        showAlert('wAspAlert', err.message, 'danger');
    }
}

feedEl.addEventListener('click', async (e) => {
    const btn = e.target.closest('button[data-photo]');
    if (!btn) return;
    try {
        await openProtectedFile(`/files/aspiration-photos/${btn.dataset.photo}`);
    } catch (err) {
        showAlert('wAspAlert', err.message, 'danger');
    }
});

document.getElementById('wAspForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    clearAlert('wAspAlert');
    const btn = document.getElementById('btnSendAsp');
    btn.disabled = true;

    try {
        const fd = new FormData();
        fd.append('submission_type', document.getElementById('submission_type').value);
        fd.append('category_id', catSelect.value);
        fd.append('title', document.getElementById('title').value.trim());
        fd.append('location_detail', document.getElementById('location_detail').value.trim());
        fd.append('description', document.getElementById('description').value.trim());

        const photoFile = document.getElementById('photo').files[0];
        if (photoFile) {
            fd.append('photo', photoFile);
        }

        const res = await apiRequest('/warga/aspirations', {
            method: 'POST',
            body: fd,
        });

        showAlert('wAspAlert', res.message, 'success');
        e.target.reset();
        loadAspirations();
    } catch (err) {
        showAlert('wAspAlert', err.message, 'danger');
    } finally {
        btn.disabled = false;
    }
});

loadCategories();
loadAspirations();
