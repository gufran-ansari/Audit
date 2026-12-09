/**
 * Tailwind (CDN) theme for Audit withGufran, following the gufran-portfolio
 * design system.
 *
 * Markup (including HTML built in JS) uses Tailwind's indigo, purple and gray
 * utilities. Remapping those scales here re-skins every screen at once:
 *   indigo / brand / purple -> portfolio teal (#134e4a, mint #f2fbf8)
 *   gray / slate            -> zinc neutrals
 * Fonts: Inter for body text, Bricolage Grotesque for headings (font-display).
 * Load immediately after the Tailwind CDN script.
 */
(function () {
    var teal = {
        50: '#f2fbf8', 100: '#dcf3ec', 200: '#b8e6d8', 300: '#86cfba', 400: '#4ea993',
        500: '#2E6B5C', 600: '#134e4a', 700: '#0e3b38', 800: '#0b2f2d', 900: '#082523', 950: '#041514'
    };
    var zinc = {
        50: '#FAFAFA', 100: '#F4F4F5', 200: '#E4E4E7', 300: '#D4D4D8', 400: '#A1A1AA',
        500: '#71717A', 600: '#52525B', 700: '#3F3F46', 800: '#27272A', 900: '#18181B', 950: '#09090B'
    };
    var body = ['Inter', 'system-ui', '-apple-system', 'Segoe UI', 'sans-serif'];
    window.tailwind = window.tailwind || {};
    window.tailwind.config = {
        darkMode: 'class',
        theme: {
            extend: {
                colors: {
                    indigo: teal,
                    brand: teal,
                    purple: teal,
                    gray: zinc,
                    slate: zinc,
                    ink: '#18181B',
                    paper: '#fdfdfd',
                    rule: '#E4E4E7',
                    accent: teal,
                    // Semantic scales used by the security dashboard
                    danger: { 50: '#fef2f2', 100: '#fee2e2', 200: '#fecaca', 300: '#fca5a5', 400: '#f87171', 500: '#ef4444', 600: '#dc2626', 700: '#b91c1c', 800: '#991b1b' },
                    warning: { 50: '#fffbeb', 100: '#fef3c7', 200: '#fde68a', 300: '#fcd34d', 400: '#fbbf24', 500: '#f59e0b', 600: '#d97706', 700: '#b45309', 800: '#92400e' },
                    success: { 50: '#f0fdf4', 100: '#dcfce7', 200: '#bbf7d0', 300: '#86efac', 400: '#4ade80', 500: '#22c55e', 600: '#16a34a', 700: '#15803d', 800: '#166534' }
                },
                fontFamily: {
                    sans: body,
                    display: ['"Bricolage Grotesque"', 'Inter', 'system-ui', 'sans-serif'],
                    mono: body // no monospace face in the app
                }
            }
        }
    };
})();
