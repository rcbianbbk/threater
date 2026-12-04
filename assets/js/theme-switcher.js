(function () {
    const storageKey = 'theater-theme';
    const validThemes = ['system', 'light', 'dark'];
    const mediaQuery = window.matchMedia('(prefers-color-scheme: dark)');

    function currentPreference() {
        let preference = 'system';
        try {
            const stored = localStorage.getItem(storageKey);
            if (validThemes.includes(stored)) {
                preference = stored;
            }
        } catch (error) {
            preference = document.documentElement.dataset.themePreference || 'system';
        }
        return preference;
    }

    function applyTheme(preference) {
        const resolvedTheme = preference === 'system'
            ? (mediaQuery.matches ? 'dark' : 'light')
            : preference;
        document.documentElement.dataset.themePreference = preference;
        document.documentElement.dataset.theme = resolvedTheme;

        document.querySelectorAll('[data-theme-select]').forEach((select) => {
            select.value = preference;
        });
    }

    let preference = currentPreference();
    applyTheme(preference);

    document.querySelectorAll('[data-theme-select]').forEach((select) => {
        select.addEventListener('change', () => {
            preference = validThemes.includes(select.value) ? select.value : 'system';
            try {
                localStorage.setItem(storageKey, preference);
            } catch (error) {
                // The selected theme remains applied for this page if storage is unavailable.
            }
            applyTheme(preference);
        });
    });

    const onSystemThemeChange = () => {
        if (preference === 'system') {
            applyTheme('system');
        }
    };

    if (typeof mediaQuery.addEventListener === 'function') {
        mediaQuery.addEventListener('change', onSystemThemeChange);
    } else if (typeof mediaQuery.addListener === 'function') {
        mediaQuery.addListener(onSystemThemeChange);
    }
})();
