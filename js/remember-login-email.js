document.querySelectorAll('[data-remember-email-key]').forEach(form => {
    const emailInput = form.querySelector('input[name="email"]');
    const rememberCheckbox = form.querySelector('[data-remember-email-checkbox]');

    if (!emailInput || !rememberCheckbox) return;

    const storageKey = form.dataset.rememberEmailKey;

    try {
        const savedEmail = localStorage.getItem(storageKey);
        if (savedEmail) {
            if (!emailInput.value) emailInput.value = savedEmail;
            rememberCheckbox.checked = true;
        }

        rememberCheckbox.addEventListener('change', () => {
            if (!rememberCheckbox.checked) localStorage.removeItem(storageKey);
        });

        form.addEventListener('submit', () => {
            if (rememberCheckbox.checked && emailInput.value.trim()) {
                localStorage.setItem(storageKey, emailInput.value.trim());
            } else {
                localStorage.removeItem(storageKey);
            }
        });
    } catch (error) {
        // Keep the login form usable if browser storage is unavailable.
    }
});
