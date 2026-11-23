export function showAlert(containerId, message, type = 'danger') {
    const el = document.getElementById(containerId);
    if (!el) return;

    el.innerHTML = `
        <div class="alert alert-${type}">
            ${message}
        </div>
    `;
    el.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}

export function clearAlert(containerId) {
    const el = document.getElementById(containerId);
    if (el) el.innerHTML = '';
}
