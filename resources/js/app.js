import { initHome } from './pages/home.js';

// Initialisation par page (attribut data-page du body).
const pages = {
    home: () => {
        const root = document.querySelector('[data-home]');
        if (root) {
            initHome(root);
        }
    },
};

document.addEventListener('DOMContentLoaded', () => pages[document.body.dataset.page]?.());
