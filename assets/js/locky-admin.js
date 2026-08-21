document.addEventListener("DOMContentLoaded", () => {
    const lockCells = document.querySelectorAll('.lk-lock-id');
    if (lockCells.length === 0) return;

    if (typeof lockyAdminData === 'undefined' || !lockyAdminData.lockNames) return;

    const lockNames = lockyAdminData.lockNames;

    lockCells.forEach(cell => {
        const lockId = cell.getAttribute('data-lock-id');
        if (lockNames[lockId]) {
            cell.innerHTML = `<strong>${lockNames[lockId]}</strong><br><small style="color: #94a3b8; font-family: monospace;">${lockId}</small>`;
        }
    });
});
