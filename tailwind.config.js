/**
 * Tailwind compilat (în loc de cdn.tailwindcss.com, care încetinea fiecare pagină).
 * După ce adaugi clase noi în PHP/JS, rulează:  npm install && npm run build:css
 * Rezultatul (assets/css/tailwind.css) se urcă pe server împreună cu restul fișierelor.
 */
module.exports = {
  content: [
    './index.php',
    './includes/**/*.php',
    './pages/**/*.php',
    './assets/js/**/*.js',
  ],
  theme: {
    extend: {
      colors: {
        cream: '#FBF6EE',
        gold: '#C9A96E',
        ink: '#1A1410',
        'ink-soft': '#3D342C',
        'ink-muted': '#6B5F54',
        'gold-light': '#E8DCC4',
      },
      fontFamily: {
        serif: ['"Cormorant Garamond"', 'Georgia', 'serif'],
        sans: ['Jost', 'system-ui', 'sans-serif'],
      },
      letterSpacing: {
        boutique: '0.18em',
      },
    },
  },
  plugins: [],
};
