import './dms.js';

// UI-REDESIGN START: persistent light/dark theme controller
const THEME_KEY = 'dms_theme';

function applyTheme(theme) {
    const nextTheme = theme === 'dark' ? 'dark' : 'light';
    document.documentElement.dataset.theme = nextTheme;
    document.documentElement.style.colorScheme = nextTheme;

    document.querySelectorAll('[data-theme-toggle]').forEach((button) => {
        const icon = button.querySelector('i');
        const label = button.querySelector('[data-theme-label]');
        const isDark = nextTheme === 'dark';
        button.setAttribute('aria-pressed', String(isDark));
        button.setAttribute('title', isDark ? 'Switch to light theme' : 'Switch to dark theme');
        if (icon) icon.className = isDark ? 'bi bi-sun-fill' : 'bi bi-moon-stars';
        if (label) label.textContent = isDark ? 'Light mode' : 'Dark mode';
    });
}

window.setDmsTheme = (theme) => {
    localStorage.setItem(THEME_KEY, theme);
    applyTheme(theme);
};

window.toggleDmsTheme = () => {
    const nextTheme = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
    window.setDmsTheme(nextTheme);
};

document.addEventListener('DOMContentLoaded', () => {
    applyTheme(localStorage.getItem(THEME_KEY) || 'light');
    document.querySelectorAll('[data-theme-toggle]').forEach((button) => {
        button.addEventListener('click', window.toggleDmsTheme);
    });

    document.querySelectorAll('[data-auto-dismiss]').forEach((alert) => {
        window.setTimeout(() => alert.classList.add('is-leaving'), 4500);
        window.setTimeout(() => alert.remove(), 4850);
    });
});
// UI-REDESIGN END
