/**
 * Configuración de impresión de este dispositivo (TIC-08): elegir driver
 * (guardado en localStorage) e imprimir la página de prueba.
 * URLs de la página de prueba en data-test-html y data-test-escpos.
 */
import { DRIVERS, currentDriver, printPayload, setDriver } from '../printing/index.js';

const SELECTED = 'border-buza-blue bg-buza-blue text-white';
const IDLE = 'border-slate-300 bg-white text-slate-800 hover:bg-slate-50';

export default () => ({
    driver: 'browser',
    options: Object.entries(DRIVERS).map(([value, { label }]) => ({ value, label })),
    message: '',
    error: '',
    testing: false,

    init() {
        this.driver = currentDriver();
    },

    select() {
        if (setDriver(this.option.value)) {
            this.driver = this.option.value;
            this.message = `Guardado: este dispositivo imprime con ${this.option.label}.`;
            this.error = '';
        } else {
            this.error = 'Este navegador no permite guardar la elección (localStorage). Se usará el navegador.';
        }
    },

    optionClass() {
        return this.option.value === this.driver ? SELECTED : IDLE;
    },

    isSelected() {
        return this.option.value === this.driver ? 'true' : 'false';
    },

    get driverLabel() {
        return DRIVERS[this.driver].label;
    },

    get hasMessage() {
        return this.message !== '';
    },

    get hasError() {
        return this.error !== '';
    },

    get testText() {
        return this.testing ? 'Imprimiendo…' : 'Imprimir página de prueba';
    },

    async printTest() {
        if (this.testing) {
            return;
        }
        this.testing = true;
        this.error = '';
        try {
            if (this.driver === 'rawbt') {
                const response = await fetch(this.$root.dataset.testEscpos, { headers: { Accept: 'application/json' } });
                if (!response.ok) {
                    throw new Error('No se pudo preparar la página de prueba.');
                }
                await printPayload(await response.json());
            } else {
                await printPayload({ driver: 'browser', urls: [this.$root.dataset.testHtml] });
            }
        } catch (error) {
            this.error = error.message || 'No se pudo imprimir la página de prueba.';
        } finally {
            this.testing = false;
        }
    },
});
