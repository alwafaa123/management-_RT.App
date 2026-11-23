/**
 * Konfigurasi Endpoint Backend Laravel RESTful API (XAMPP Local Environment)
 * Pastikan server Laravel berjalan di http://127.0.0.1:8000 (php artisan serve)
 */
export const API_CONFIG = {
    BASE_URL: window.localStorage.getItem('SILATKAS_API_BASE_URL') || 'http://127.0.0.1:8000/api',
    STORAGE_TOKEN_KEY: 'SILATKAS_AUTH_TOKEN',
    STORAGE_USER_KEY: 'SILATKAS_AUTH_USER',
};
