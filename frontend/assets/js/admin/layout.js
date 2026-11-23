import { Auth } from '../utils/auth.js';
import { apiRequest } from '../utils/fetchClient.js';
import { Formatter } from '../utils/formatter.js';

export function initAdminLayout(activeMenuKey, pageTitle) {
    const user = Auth.requireRole('admin', '../../login.html');
    if (!user) return null;

    const sidebarEl = document.getElementById('adminSidebar');
    const headerEl = document.getElementById('adminHeader');

    const navItems = [
        { key: 'dashboard', label: 'Dashboard Keuangan', href: './dashboard.html' },
        { key: 'warga', label: 'Manajemen Warga', href: './warga.html' },
        { key: 'kode-undangan', label: 'Kode Undangan RT', href: './kode-undangan.html' },
        { key: 'kas', label: 'Buku Kas RT', href: './kas.html' },
        { key: 'iuran', label: 'Jenis Iuran & Tagihan', href: './iuran.html' },
        { key: 'verifikasi', label: 'Verifikasi Pembayaran', href: './verifikasi-pembayaran.html' },
        { key: 'aspirasi', label: 'Manajemen Aspirasi', href: './aspirasi.html' },
        { key: 'pengaturan', label: 'Pengaturan Sistem', href: './pengaturan.html' },
    ];

    if (sidebarEl) {
        sidebarEl.innerHTML = `
            <div class="sidebar-brand">
                <span>SILATKAS-RT</span>
                <span class="brand-badge">ADMIN</span>
            </div>
            <nav class="sidebar-nav">
                ${navItems.map(item => `
                    <a href="${item.href}" class="nav-link ${item.key === activeMenuKey ? 'active' : ''}">
                        <span>${item.label}</span>
                    </a>
                `).join('')}
            </nav>
            <div style="padding: 16px; border-top: 1px solid rgba(255,255,255,0.08); font-size: 0.82rem;">
                <div style="font-weight: 700; color: #fff;">${Formatter.escapeHtml(user.name)}</div>
                <div style="color: #94a3b8; margin-bottom: 10px;">${Formatter.escapeHtml(user.admin_title || 'Pengurus RT')}</div>
                <button id="btnAdminLogout" class="btn btn-danger btn-sm" style="width: 100%;">Keluar (Logout)</button>
            </div>
        `;
    }

    if (headerEl) {
        headerEl.innerHTML = `
            <div style="display: flex; align-items: center; gap: 12px;">
                <button id="btnMobileMenu" class="mobile-menu-btn">☰</button>
                <h1 style="font-size: 1.15rem; font-weight: 800;">${Formatter.escapeHtml(pageTitle)}</h1>
            </div>
            <div style="display: flex; align-items: center; gap: 12px; font-size: 0.88rem;">
                <span class="badge badge-info">${Formatter.escapeHtml(user.admin_title || 'Admin RT')}</span>
            </div>
        `;
    }

    document.getElementById('btnMobileMenu')?.addEventListener('click', () => {
        sidebarEl?.classList.toggle('open');
    });

    document.getElementById('btnAdminLogout')?.addEventListener('click', async () => {
        try {
            await apiRequest('/auth/logout', { method: 'POST' });
        } catch {
            // Abaikan error jaringan saat logout
        } finally {
            Auth.clearSession();
            window.location.href = '../../login.html';
        }
    });

    return user;
}
