export const Formatter = {
    rupiah(amount) {
        const num = Number(amount || 0);
        return new Intl.NumberFormat('id-ID', {
            style: 'currency',
            currency: 'IDR',
            minimumFractionDigits: 0,
            maximumFractionDigits: 0,
        }).format(num);
    },

    date(dateStr) {
        if (!dateStr) return '-';
        const d = new Date(dateStr);
        if (Number.isNaN(d.getTime())) return dateStr;
        return d.toLocaleDateString('id-ID', {
            day: '2-digit',
            month: 'short',
            year: 'numeric',
        });
    },

    dateTime(dateStr) {
        if (!dateStr) return '-';
        const d = new Date(dateStr);
        if (Number.isNaN(d.getTime())) return dateStr;
        return d.toLocaleDateString('id-ID', {
            day: '2-digit',
            month: 'short',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
        });
    },

    periodLabel(year, month, eventCode = 'REGULAR') {
        const monthNames = [
            'Tahunan/Sekali Bayar', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
            'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
        ];
        const mLabel = month > 0 ? `${monthNames[month]} ${year}` : `Tahun ${year}`;
        return eventCode && eventCode !== 'REGULAR' ? `${mLabel} (${eventCode})` : mLabel;
    },

    statusBadge(status) {
        const map = {
            // Status Akun & Pembayaran & Tagihan
            active: ['badge-success', 'Aktif'],
            approved: ['badge-success', 'Disetujui'],
            paid: ['badge-success', 'Lunas'],
            posted: ['badge-success', 'Sah (Posted)'],
            selesai: ['badge-success', 'Selesai'],

            pending: ['badge-warning', 'Menunggu Verifikasi'],
            pending_verification: ['badge-warning', 'Menunggu Verifikasi'],
            unpaid: ['badge-warning', 'Belum Dibayar'],
            diajukan: ['badge-warning', 'Diajukan'],
            diproses: ['badge-info', 'Sedang Diproses'],

            rejected: ['badge-danger', 'Ditolak'],
            overdue: ['badge-danger', 'Tunggakan (Jatuh Tempo)'],
            ditolak: ['badge-danger', 'Ditolak'],
            inactive: ['badge-danger', 'Nonaktif'],
            voided: ['badge-danger', 'Dibatalkan (Void)'],
        };

        const [cls, label] = map[status] || ['badge-info', status];
        return `<span class="badge ${cls}">${label}</span>`;
    },

    escapeHtml(str) {
        if (str === null || str === undefined) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }
};
