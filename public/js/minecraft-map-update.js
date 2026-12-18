document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('map-update-form');
    if (!form) return;
    const buttons = form.querySelectorAll('button[type="submit"]');
    const spinner = document.getElementById('map-update-spinner');
    const mode = document.getElementById('map-update-mode');
    let busy = false;
    form.addEventListener('submit', event => {
        if (busy) { event.preventDefault(); return; }
        const action = event.submitter?.value ?? 'update';
        if (action === 'force' && !window.confirm('Alle Kartenbilder dieser Welt komplett neu erstellen?')) {
            event.preventDefault(); return;
        }
        mode.value = action;
        busy = true;
        buttons.forEach(button => button.disabled = true);
        spinner.classList.remove('d-none');
    });
    window.addEventListener('pageshow', () => {
        busy = false;
        buttons.forEach(button => button.disabled = false);
        spinner.classList.add('d-none');
        mode.value = 'update';
    });
});
