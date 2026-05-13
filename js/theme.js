// 1. THEME ENGINE ───────────────────────────────────────

/**
 * Applies the theme to the <html> tag and saves it to localStorage.
 */
function applyTheme(theme) {
    document.documentElement.setAttribute('data-theme', theme);
    localStorage.setItem('tt-theme', theme);
    
    // If there is a theme picker on this specific page, update the active button UI
    const buttons = document.querySelectorAll('.theme-btn');
    if (buttons.length > 0) {
        buttons.forEach(btn => {
            btn.classList.toggle('active', btn.dataset.theme === theme);
        });
    }
}

/**
 * Reads the saved theme and applies it immediately.
 * Called immediately to prevent "white flash" during page loads.
 */
function initTheme() {
    const saved = localStorage.getItem('tt-theme') || 'light';
    applyTheme(saved);
}

/**
 * Initializes listeners for the theme picker. 
 * Only runs if the picker element exists (e.g., on index.html).
 */
function setupThemePicker() {
    const picker = document.getElementById('theme-picker');
    if (picker) {
        picker.addEventListener('click', e => {
            const btn = e.target.closest('.theme-btn');
            if (btn) applyTheme(btn.dataset.theme);
        });
    }
}

// EXECUTION ──────────────────────────────────────────

// Step A: Run theme initialization IMMEDIATELY.
// This ensures analytics.html gets the correct colors before the body even renders.
initTheme();

// Step B: Wait for DOM to be ready to attach listeners.
document.addEventListener('DOMContentLoaded', () => {
    setupThemePicker();
});