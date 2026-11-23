import { Auth } from '../utils/auth.js';
import { apiRequest } from '../utils/fetchClient.js';
import { Formatter } from '../utils/formatter.js';

export function initWargaLayout(activeMenuKey, pageTitle) {
    const user = Auth.requireRole('warga', '../../login.html');
    if (!user) return null;

    const sidebarEl = document.getElementById('wargaSidebar');
    const headerEl = document.getElementById('wargaHeader');
    const houseNo = user.household?.house_number || '-';

    const navItems = [
        { key: 'dashboard', label: 'Dashboard Warga', href: './dashboard.html' },
        { key: 'pembayaran', label: 'Bayar Iuran & Kwitansi', href: './tagihan-pembayaran.html' },
        { key: 'transparansi', label: 'Transparansi Kas RT', href: './transparansi-kas.html' },
        { key: 'aspirasi', label: 'Layanan Aspirasi Warga', href: './aspirasi.html' },
        { key: 'profil', label: 'Profil Keluarga & Akun', href: './profil.html' },
    ];

    if (sidebarEl) {
        sidebarEl.innerHTML = `
            <div class="sidebar-brand">
                <span>SILATKAS-RT</span>
                <span class="brand-badge">WARGA</span>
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
                <div style="color: #99f6e4; margin-bottom: 10px;">Rumah No. ${Formatter.escapeHtml(houseNo)}</div>
                <button id="btnWargaLogout" class="btn btn-danger btn-sm" style="width: 100%;">Keluar (Logout)</button>
            </div>
        `;
    }

    if (headerEl) {
        headerEl.innerHTML = `
            <div style="display: flex; align-items: center; gap: 12px;">
                <button id="btnMobileMenu" class="mobile-menu-btn">☰</button>
                <h1 style="font-size: 1.12rem; font-weight: 800;">${Formatter.escapeHtml(pageTitle)}</h1>
            </div>
            <div style="display: flex; align-items: center; gap: 10px; font-size: 0.85rem;">
                <span class="badge badge-success">Rumah ${Formatter.escapeHtml(houseNo)}</span>
            </div>
        `;
    }

    document.getElementById('btnMobileMenu')?.addEventListener('click', () => {
        sidebarEl?.classList.toggle('open');
    });

    document.getElementById('btnWargaLogout')?.addEventListener('click', async () => {
        try {
            await apiRequest('/auth/logout', { method: 'POST' });
        } catch {
            // Abaikan error koneksi saat logout
        } finally {
            Auth.clearSession();
            window.location.href = '../../login.html';
        }
    });

    return user;
}
