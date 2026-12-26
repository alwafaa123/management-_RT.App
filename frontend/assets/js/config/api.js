/**
 * Konfigurasi Endpoint Backend Laravel RESTful API
 * - XAMPP lokal (port 80 atau Live Server 5500): php artisan serve di http://127.0.0.1:8000
 * - Server (Railway): API berada di domain yang sama, di /api
 */
const isXampp = ['localhost', '127.0.0.1'].includes(window.location.hostname)
    && ['', '80', '5500'].includes(window.location.port);

export const API_CONFIG = {
    BASE_URL: window.localStorage.getItem('SILATKAS_API_BASE_URL') || (isXampp ? 'http://127.0.0.1:8000/api' : '/api'),
    STORAGE_TOKEN_KEY: 'SILATKAS_AUTH_TOKEN',
    STORAGE_USER_KEY: 'SILATKAS_AUTH_USER',
};
