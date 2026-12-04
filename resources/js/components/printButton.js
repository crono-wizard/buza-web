/**
 * Botón "Imprimir" de ticket, reimpresión o corte (TIC-03..05) con el driver
 * de este dispositivo (resources/js/printing). Datos en el elemento raíz:
 * data-url (POST de impresiones), data-job (original | reprint | cash_report),
 * data-csrf y data-label (texto del botón).
 */
import { print } from '../printing/index.js';

export default () => ({
    printing: false,
    error: '',
    label: 'Imprimir',

    init() {
        this.label = this.$root.dataset.label || 'Imprimir';
    },

    get buttonText() {
        return this.printing ? 'Imprimiendo…' : this.label;
    },

    get hasError() {
        return this.error !== '';
    },

    async print() {
        if (this.printing) {
            return;
        }
        const { url, job, csrf } = this.$root.dataset;
        this.printing = true;
        this.error = '';
        try {
            await print(url, job, csrf);
        } catch (error) {
            this.error = error.message || 'No se pudo imprimir. Inténtalo de nuevo.';
        } finally {
            this.printing = false;
        }
    },
});
