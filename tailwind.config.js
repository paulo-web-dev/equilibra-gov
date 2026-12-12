/**
 * Design tokens of Equilibra.gov (guide: docs/design.md).
 *
 * Built only in development (`npm run build:css`); the compiled CSS is
 * committed in public/css/app.css, so production needs no Node.
 *
 * Palette inspired by digital.unyflex.com.br (navy surfaces, cyan→blue
 * gradient, Inter + Sora), adapted to a light workspace with AA contrast:
 * text colors below were checked against white and the surface (#F5F7FB).
 */
const defaultTheme = require('tailwindcss/defaultTheme');

module.exports = {
    content: [
        './resources/views/**/*.blade.php',
        './app/Livewire/**/*.php',
        './app/View/**/*.php',
        './app/Support/Icon.php',
        './public/js/**/*.js',
    ],
    // Classes built at runtime (verdict, confidence, alert level, badge tone).
    safelist: [
        { pattern: /^verdict-(reduzir_de_oficio|aguardar_pedido|sem_efeito|faltam_dados)$/ },
        { pattern: /^conf-(alta|media|baixa|none)$/ },
        { pattern: /^deadline-(vencido|urgente|proximo|futuro|sem_data)$/ },
        { pattern: /^doc-(justify|left|right|center)$/ },
        'neutral',
        'ok', 'warn', 'bad', 'info', 'atencao', 'impeditivo', 'informativo', 'error',
    ],
    theme: {
        extend: {
            colors: {
                // Primary action blue: white text on 600 = 5.2:1 (AA).
                brand: {
                    50: '#EFF6FF',
                    100: '#DBEAFE',
                    200: '#BFDBFE',
                    300: '#93C5FD',
                    400: '#60A5FA',
                    500: '#3B82F6',
                    600: '#2563EB',
                    700: '#1D4ED8',
                    800: '#1E40AF',
                    900: '#1E3A8A',
                },
                // Cyan highlight (from the reference): decorative on light
                // backgrounds; as text only 700+ (5:1 on white) or on ink.
                accent: {
                    50: '#E6F7FF',
                    100: '#BCE9FF',
                    300: '#3DC0FF',
                    400: '#16AEFF',
                    500: '#00A3FF',
                    600: '#0089E0',
                    700: '#006FB8',
                    800: '#004F85',
                },
                // Navy surfaces (sidebar, login art).
                ink: {
                    950: '#05080F',
                    900: '#0A0F1C',
                    850: '#0B1B3F',
                    800: '#0F1726',
                    700: '#16203A',
                    600: '#1E2B4A',
                    300: '#97A3B8',
                    200: '#DCE3F0',
                },
                surface: '#F5F7FB',
                line: '#E3E8F0',
            },
            fontFamily: {
                sans: ['"Inter Variable"', 'Inter', ...defaultTheme.fontFamily.sans],
                display: ['"Sora Variable"', 'Sora', '"Inter Variable"', ...defaultTheme.fontFamily.sans],
            },
            boxShadow: {
                card: '0 1px 2px rgba(15, 23, 42, 0.04), 0 8px 24px -12px rgba(15, 23, 42, 0.14)',
                lift: '0 2px 4px rgba(15, 23, 42, 0.06), 0 16px 40px -16px rgba(15, 23, 42, 0.22)',
                glow: '0 0 0 1px rgba(0, 163, 255, 0.35), 0 8px 28px -8px rgba(0, 163, 255, 0.45)',
            },
            backgroundImage: {
                'brand-gradient': 'linear-gradient(135deg, #00C2FF 0%, #0072FF 100%)',
                'brand-gradient-deep': 'linear-gradient(135deg, #0369A1 0%, #1D4ED8 100%)',
                'hero': 'radial-gradient(120% 90% at 0% 0%, rgba(0, 163, 255, 0.28) 0%, rgba(5, 8, 15, 0) 55%), radial-gradient(90% 70% at 100% 100%, rgba(37, 99, 235, 0.35) 0%, rgba(5, 8, 15, 0) 60%), linear-gradient(160deg, #05080F 0%, #0B1B3F 60%, #0F2A5F 100%)',
            },
            borderRadius: {
                xl: '0.875rem',
                '2xl': '1.125rem',
                '3xl': '1.5rem',
            },
        },
    },
    plugins: [require('@tailwindcss/forms')],
};
