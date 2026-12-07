document.querySelectorAll('[data-password-toggle]').forEach((button) => {
    button.addEventListener('click', () => {
        const input = document.getElementById(button.dataset.passwordToggle);
        if (!input) return;
        const showingPassword = input.type === 'password';
        input.type = showingPassword ? 'text' : 'password';
        button.setAttribute('aria-label', showingPassword ? 'Hide password' : 'Show password');
        button.innerHTML = `<i class="fa-regular ${showingPassword ? 'fa-eye-slash' : 'fa-eye'}" aria-hidden="true"></i>`;
    });
});
