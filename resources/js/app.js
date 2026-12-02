import './bootstrap';
import Alpine from '@alpinejs/csp';

import twoFactorChallenge from './components/twoFactorChallenge';

Alpine.data('twoFactorChallenge', twoFactorChallenge);

Alpine.start();
