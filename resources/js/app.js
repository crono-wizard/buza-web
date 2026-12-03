import './bootstrap';
import Alpine from '@alpinejs/csp';

import confirmSubmit from './components/confirmSubmit';
import twoFactorChallenge from './components/twoFactorChallenge';

Alpine.data('confirmSubmit', confirmSubmit);
Alpine.data('twoFactorChallenge', twoFactorChallenge);

Alpine.start();
