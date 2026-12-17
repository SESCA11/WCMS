/** @type {import('tailwindcss').Config} */
module.exports = {
    content: [
        './resources/**/*.blade.php',
        './resources/**/*.tsx',
    ],
    theme: {
        extend: {
            fontFamily: {
                sans: ['Inter', '"Segoe UI"', 'Arial', 'sans-serif'],
            },
        },
    },
    plugins: [],
};
