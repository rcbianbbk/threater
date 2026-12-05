(() => {
    document.querySelectorAll('[data-password-toggle]').forEach((button) => {
        button.addEventListener('click', () => {
            const input = document.getElementById(button.dataset.passwordToggle);
            if (!input) return;
            const showingPassword = input.type === 'password';
            input.type = showingPassword ? 'text' : 'password';
            button.setAttribute('aria-label', showingPassword ? 'Hide password' : 'Show password');
            button.innerHTML = `<i class="fa-solid ${showingPassword ? 'fa-eye-slash' : 'fa-eye'}" aria-hidden="true"></i>`;
        });
    });

    const password = document.getElementById('newPassword');
    const confirmation = document.getElementById('confirmPassword');
    const strength = document.getElementById('passwordStrength');
    const strengthLabel = document.getElementById('passwordStrengthLabel');
    const matchMessage = document.getElementById('passwordMatchMessage');
    const form = document.getElementById('passwordResetForm');

    if (!password || !confirmation || !strength || !form) return;

    function updateStrength() {
        const value = password.value;
        const checks = [
            value.length >= 8,
            /[a-z]/.test(value),
            /[A-Z]/.test(value),
            /\d/.test(value),
            /[^A-Za-z0-9]/.test(value)
        ];
        const score = value ? Math.min(4, checks.filter(Boolean).length) : 0;
        strength.dataset.strength = String(score);
        strengthLabel.textContent = score === 0 ? 'Use at least 8 characters.'
            : score <= 1 ? 'Weak'
            : score === 2 ? 'Fair'
            : score === 3 ? 'Good'
            : 'Strong';
        updateMatch();
    }

    function updateMatch() {
        if (!confirmation.value) {
            matchMessage.textContent = '';
            confirmation.setCustomValidity('');
            return;
        }
        const matches = confirmation.value === password.value;
        matchMessage.textContent = matches ? 'Passwords match.' : 'Passwords do not match.';
        matchMessage.style.color = matches ? '#6ee7b7' : '#fca5a5';
        confirmation.setCustomValidity(matches ? '' : 'Passwords do not match.');
    }

    password.addEventListener('input', updateStrength);
    confirmation.addEventListener('input', updateMatch);
    form.addEventListener('submit', (event) => {
        updateMatch();
        if (password.value.length < 8 || password.value !== confirmation.value) {
            event.preventDefault();
            if (password.value.length < 8) {
                password.setCustomValidity('Use at least 8 characters.');
                password.reportValidity();
                password.setCustomValidity('');
            } else {
                confirmation.reportValidity();
            }
        }
    });
})();
