import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './app/**/*.php',
    ],

    theme: {
        extend: {
            fontFamily: {
                sans: ['Inter', 'Figtree', ...defaultTheme.fontFamily.sans],
            },
            colors: {
                brand: {
                    50: '#eff6ff', 100: '#dbeafe', 200: '#bfdbfe', 300: '#93c5fd', 400: '#60a5fa',
                    500: '#3b82f6', 600: '#1d4ed8', 700: '#1e40af', 800: '#1e3a8a', 900: '#172554',
                },
                accent: {
                    500: '#06b6d4', 600: '#0891b2', 700: '#0e7490',
                },
            },
            boxShadow: {
                card: '0 1px 2px rgba(15, 23, 42, 0.04), 0 4px 16px -4px rgba(15, 23, 42, 0.08)',
            },
        },
    },

    safelist: [
        { pattern: /(bg|text|border|ring)-(slate|gray|sky|blue|violet|emerald|amber|orange|red|cyan|rose|indigo|teal)-(50|100|200|300|400|500|600|700|800)/ },
    ],

    plugins: [forms],
};
