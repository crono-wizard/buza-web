/**
 * Matriz de precios base (P-42): si se desmarca "Se vende" en una modalidad
 * que ya se vendía, pide confirmación (se borran sus precios por sucursal).
 * Mensaje en data-confirm del formulario.
 */
export default () => ({
    confirmRemovals(event) {
        const removed = this.$el.querySelectorAll('input[data-was-sold]:not(:checked)').length;

        if (removed > 0 && !window.confirm(this.$el.dataset.confirm)) {
            event.preventDefault();
        }
    },
});
