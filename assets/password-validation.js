document.querySelectorAll('[data-password-form]').forEach((form) => {
    const password = form.querySelector('[data-password-input]');
    const confirmation = form.querySelector('[data-password-confirmation]');
    const confirmationStatus = form.querySelector('[data-confirmation-status]');
    const feedback = form.querySelector('[data-password-feedback]');
    const rules = Array.from(form.querySelectorAll('[data-password-rule]'));

    form.querySelectorAll('[data-password-toggle]').forEach((button) => {
        const input = document.getElementById(button.dataset.passwordToggle);
        if (!input) return;

        button.addEventListener('click', () => {
            const showPassword = input.type === 'password';
            input.type = showPassword ? 'text' : 'password';
            button.textContent = showPassword ? 'Sembunyikan' : 'Tampilkan';
            button.setAttribute('aria-label', showPassword
                ? 'Sembunyikan password'
                : 'Tampilkan password');
            button.setAttribute('aria-pressed', String(showPassword));
        });
    });

    if (!password) return;

    const validate = () => {
        const value = password.value;
        const checks = {
            length: Array.from(value).length >= 8,
            uppercase: /[A-Z]/.test(value),
            lowercase: /[a-z]/.test(value),
            special: /[^A-Za-z0-9]/.test(value),
        };
        let satisfied = 0;

        rules.forEach((rule) => {
            const met = checks[rule.dataset.passwordRule] === true;
            const state = rule.querySelector('[data-rule-state]');
            if (met) satisfied++;
            rule.dataset.state = value === '' ? 'unchecked' : (met ? 'valid' : 'invalid');
            rule.style.color = value === ''
                ? '#64748b'
                : (met ? '#15803d' : '#b91c1c');
            if (state) {
                state.textContent = value === ''
                    ? 'Belum dicek'
                    : (met ? 'Terpenuhi' : 'Belum terpenuhi');
            }
        });

        if (feedback) {
            feedback.textContent = value === ''
                ? 'Syarat password akan diperiksa saat Anda mengetik.'
                : (satisfied === rules.length
                    ? 'Semua syarat password terpenuhi.'
                    : (satisfied + ' dari ' + rules.length + ' syarat password terpenuhi.'));
        }

        if (confirmation && confirmationStatus) {
            const matches = confirmation.value !== '' && confirmation.value === value;
            const mismatch = confirmation.value !== '' && confirmation.value !== value;
            confirmation.setCustomValidity(mismatch ? 'Konfirmasi password harus sama.' : '');
            confirmationStatus.dataset.state = confirmation.value === ''
                ? 'unchecked'
                : (matches ? 'valid' : 'invalid');
            confirmationStatus.style.color = confirmation.value === ''
                ? '#64748b'
                : (matches ? '#15803d' : '#b91c1c');
            confirmationStatus.textContent = confirmation.value === ''
                ? 'Belum dicek'
                : (matches ? 'Password cocok' : 'Password belum cocok');
        }
    };

    password.addEventListener('input', validate);
    password.addEventListener('change', validate);
    if (confirmation) {
        confirmation.addEventListener('input', validate);
        confirmation.addEventListener('change', validate);
    }
    form.addEventListener('submit', validate);
    validate();
});
