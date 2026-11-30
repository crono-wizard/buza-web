import './bootstrap';
import Alpine from '@alpinejs/csp';

import healthCheck from './components/healthCheck';

Alpine.data('healthCheck', healthCheck);

Alpine.start();
