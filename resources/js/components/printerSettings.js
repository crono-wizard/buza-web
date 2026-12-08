/**
 * Configuración de impresión de este dispositivo (TIC-08, P-48): elegir driver,
 * la pausa entre ticket y copia de caja (un valor por driver) y el avance de
 * papel (solo RawBT), todo en localStorage; e imprimir la página de prueba con
 * ese avance. URLs de la página de prueba en data-test-html y data-test-escpos.
 */
import {
    DRIVERS,
    FEED_MAX,
    currentDriver,
    feedLines,
    parseFeed,
    pauseBetweenCopies,
    printPayload,
    setDriver,
    setFeed,
    setPause,
} from '../printing/index.js';

const SELECTED = 'border-buza-blue bg-buza-blue text-white';
const IDLE = 'border-slate-300 bg-white text-slate-800 hover:bg-slate-50';

export default () => ({
    driver: 'browser',
    pause: false,
    feed: '',
    feedMax: FEED_MAX,
    options: Object.entries(DRIVERS).map(([value, { label }]) => ({ value, label })),
    message: '',
    error: '',
    testing: false,

    init() {
        this.driver = currentDriver();
        this.pause = pauseBetweenCopies(this.driver);
        this.feed = String(feedLines());
    },

    select() {
        if (setDriver(this.option.value)) {
            this.driver = this.option.value;
            this.pause = pauseBetweenCopies(this.driver);
            this.message = `Guardado: este dispositivo imprime con ${this.option.label}.`;
            this.error = '';
        } else {
            this.error = 'Este navegador no permite guardar la elección (localStorage). Se usará el navegador.';
        }
    },

    togglePause() {
        const enabled = !this.pause;
        if (setPause(this.driver, enabled)) {
            this.pause = enabled;
            this.message = enabled
                ? 'Guardado: al cobrar sale el ticket del cliente y la copia de caja espera a que la pidas.'
                : 'Guardado: al cobrar salen el ticket del cliente y la copia de caja seguidos.';
            this.error = '';
        } else {
            this.error = 'Este navegador no permite guardar la elección (localStorage).';
        }
    },

    get pauseText() {
        return this.pause ? 'Activada' : 'Desactivada';
    },

    get pauseClass() {
        return this.pause ? SELECTED : IDLE;
    },

    get pausePressed() {
        return this.pause ? 'true' : 'false';
    },

    get isRawbt() {
        return this.driver === 'rawbt';
    },

    saveFeed() {
        if (parseFeed(this.feed) === null) {
            this.error = `El avance de papel debe ser un número entero de 0 a ${FEED_MAX}.`;
            return;
        }
        if (setFeed(this.feed)) {
            this.feed = String(feedLines());
            this.message = `Guardado: avance de papel de ${this.feed} líneas al final de cada parte.`;
            this.error = '';
        } else {
            this.error = 'Este navegador no permite guardar la elección (localStorage).';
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
                const url = new URL(this.$root.dataset.testEscpos, window.location.href);
                url.searchParams.set('avance', String(feedLines()));
                const response = await fetch(url, { headers: { Accept: 'application/json' } });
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
