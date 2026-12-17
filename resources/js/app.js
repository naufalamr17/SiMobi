import Alpine from 'alpinejs';

import trip from './trip';
Alpine.data('trip', trip);
window.Alpine = Alpine;

Alpine.start();
