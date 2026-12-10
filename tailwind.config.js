import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
    darkMode: 'class',

    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
    ],

    theme: {
        extend: {
            fontFamily: {
                sans: ['Manrope', ...defaultTheme.fontFamily.sans],
                display: ['Manrope', ...defaultTheme.fontFamily.sans],
            },
            colors: {
                brand: {
                    navy: '#0B1F3A',
                    'navy-light': '#1D3A66',
                    teal: '#2563EB',
                    'teal-soft': '#EAF1FD',
                    gold: '#1D4ED8',
                    bg: '#F5F7FB',
                    text: '#0B1F3A',
                    muted: '#5B6B82',
                    success: '#16A34A',
                    error: '#DC2626',
                },
            },
        },
    },

    plugins: [forms],
};
