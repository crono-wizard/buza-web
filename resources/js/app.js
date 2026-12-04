import './bootstrap';
import Alpine from '@alpinejs/csp';

import basePricesForm from './components/basePricesForm';
import confirmSubmit from './components/confirmSubmit';
import posOrder from './components/posOrder';
import printButton from './components/printButton';
import printerSettings from './components/printerSettings';
import twoFactorChallenge from './components/twoFactorChallenge';

Alpine.data('basePricesForm', basePricesForm);
Alpine.data('confirmSubmit', confirmSubmit);
Alpine.data('posOrder', posOrder);
Alpine.data('printButton', printButton);
Alpine.data('printerSettings', printerSettings);
Alpine.data('twoFactorChallenge', twoFactorChallenge);

Alpine.start();
