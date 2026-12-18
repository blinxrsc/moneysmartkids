/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './resources/views/**/*.blade.php',
        './resources/js/**/*.jsx',
    ],
    theme: {
        extend: {
            fontFamily: {
                display: ['"Baloo 2"', 'ui-rounded', 'system-ui', 'sans-serif'],
                body: ['Nunito', 'ui-rounded', 'system-ui', 'sans-serif'],
            },
            colors: {
                brand: { 50: '#ecfdf5', 100: '#d1fae5', 200: '#a7f3d0', 300: '#6ee7b7', 400: '#34d399', 500: '#10b981', 600: '#059669', 700: '#047857', 800: '#065f46', 900: '#064e3b' },
                coin: { 100: '#fef3c7', 200: '#fde68a', 300: '#fcd34d', 400: '#fbbf24', 500: '#f59e0b', 600: '#d97706' },
                sky2: { 100: '#e0f2fe', 400: '#38bdf8', 500: '#0ea5e9', 600: '#0284c7' },
                berry: { 100: '#fce7f3', 400: '#f472b6', 500: '#ec4899', 600: '#db2777' },
                grape: { 100: '#ede9fe', 400: '#a78bfa', 500: '#8b5cf6', 600: '#7c3aed' },
            },
            boxShadow: {
                pop: '0 6px 0 0 rgba(0,0,0,0.12)',
                soft: '0 10px 30px -10px rgba(15, 23, 42, 0.25)',
            },
            keyframes: {
                floaty: { '0%,100%': { transform: 'translateY(0) rotate(0deg)' }, '50%': { transform: 'translateY(-14px) rotate(6deg)' } },
                wiggle: { '0%,100%': { transform: 'rotate(-4deg)' }, '50%': { transform: 'rotate(4deg)' } },
            },
            animation: {
                floaty: 'floaty 6s ease-in-out infinite',
                wiggle: 'wiggle 1.2s ease-in-out infinite',
            },
        },
    },
    plugins: [],
};
