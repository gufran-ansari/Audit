/**
 * Tailwind (CDN) theme for Audit withGufran.
 *
 * The app's markup, including HTML built in JS, uses Tailwind's indigo,
 * purple and gray utilities. Remapping those scales here re-skins every
 * screen from one place:
 *   indigo -> Cobalt (actions)   purple -> deep Cobalt   gray -> cool neutrals
 * Load immediately after the Tailwind CDN script.
 */
(function () {
    var cobalt = {
        50: '#EEF1FD', 100: '#DDE3FB', 200: '#BCC7F7', 300: '#93A4F1', 400: '#6178EA',
        500: '#3F5CE5', 600: '#2D4BE0', 700: '#233BB8', 800: '#1C2F8F', 900: '#16246B', 950: '#0F1949'
    };
    var neutral = {
        50: '#F6F7F9', 100: '#EEF1F4', 200: '#DDE2E9', 300: '#C5CCD6', 400: '#97A1AF',
        500: '#6B7686', 600: '#4D5868', 700: '#364152', 800: '#1F2A3A', 900: '#0E1B2C', 950: '#08111D'
    };
    window.tailwind = window.tailwind || {};
    window.tailwind.config = {
        darkMode: 'class',
        theme: {
            extend: {
                colors: {
                    indigo: cobalt,
                    brand: cobalt,
                    purple: { 50: '#EEF0FA', 100: '#DCE0F4', 200: '#B8C0E8', 300: '#8E9AD7', 400: '#6573C2', 500: '#3E4FAE', 600: '#1C2F8F', 700: '#172672', 800: '#121D57', 900: '#0E1640' },
                    gray: neutral,
                    slate: neutral,
                    ink: '#0E1B2C',
                    paper: '#F2F4F7',
                    rule: '#DDE2E9',
                    highlighter: '#FFE45C',
                    // Semantic scales used by the security dashboard
                    danger: { 50: '#fef2f2', 100: '#fee2e2', 200: '#fecaca', 300: '#fca5a5', 400: '#f87171', 500: '#ef4444', 600: '#dc2626', 700: '#b91c1c', 800: '#991b1b' },
                    warning: { 50: '#fffbeb', 100: '#fef3c7', 200: '#fde68a', 300: '#fcd34d', 400: '#fbbf24', 500: '#f59e0b', 600: '#d97706', 700: '#b45309', 800: '#92400e' },
                    success: { 50: '#f0fdf4', 100: '#dcfce7', 200: '#bbf7d0', 300: '#86efac', 400: '#4ade80', 500: '#22c55e', 600: '#16a34a', 700: '#15803d', 800: '#166534' }
                },
                fontFamily: {
                    sans: ['"Bricolage Grotesque"', 'system-ui', '-apple-system', 'Segoe UI', 'sans-serif'],
                    display: ['"Bricolage Grotesque"', 'system-ui', 'sans-serif'],
                    // One typeface everywhere: font-mono classes also use Bricolage
                    mono: ['"Bricolage Grotesque"', 'system-ui', 'sans-serif']
                }
            }
        }
    };
})();
