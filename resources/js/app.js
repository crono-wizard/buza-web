import './bootstrap';
import Alpine from '@alpinejs/csp';

import confirmSubmit from './components/confirmSubmit';
import posOrder from './components/posOrder';
import printPage from './components/printPage';
import twoFactorChallenge from './components/twoFactorChallenge';

Alpine.data('confirmSubmit', confirmSubmit);
Alpine.data('posOrder', posOrder);
Alpine.data('printPage', printPage);
Alpine.data('twoFactorChallenge', twoFactorChallenge);

Alpine.start();
