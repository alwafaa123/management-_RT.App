import { API_CONFIG } from '../config/api.js';

export const Auth = {
    saveSession(token, user) {
        localStorage.setItem(API_CONFIG.STORAGE_TOKEN_KEY, token);
        localStorage.setItem(API_CONFIG.STORAGE_USER_KEY, JSON.stringify(user));
    },

    getToken() {
        return localStorage.getItem(API_CONFIG.STORAGE_TOKEN_KEY);
    },

    getUser() {
        const raw = localStorage.getItem(API_CONFIG.STORAGE_USER_KEY);
        if (!raw) return null;
        try {
            return JSON.parse(raw);
        } catch {
            return null;
        }
    },

    clearSession() {
        localStorage.removeItem(API_CONFIG.STORAGE_TOKEN_KEY);
        localStorage.removeItem(API_CONFIG.STORAGE_USER_KEY);
    },

    /**
     * Memastikan pengguna sudah login dan memiliki role yang sesuai ('admin' atau 'warga').
     */
    requireRole(expectedRole, loginRedirectUrl = '../../login.html') {
        const token = this.getToken();
        const user = this.getUser();

        if (!token || !user) {
            window.location.href = loginRedirectUrl;
            return null;
        }

        if (expectedRole && user.role !== expectedRole) {
            window.location.href = user.role === 'admin'
                ? '../admin/dashboard.html'
                : '../warga/dashboard.html';
            return null;
        }

        return user;
    },
};
