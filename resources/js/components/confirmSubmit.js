/**
 * Pide confirmación antes de enviar un formulario destructivo
 * (desactivar usuario, restablecer contraseña o 2FA).
 * Mensaje en data-confirm del formulario.
 */
export default () => ({
    confirm(event) {
        if (!window.confirm(this.$el.dataset.confirm)) {
            event.preventDefault();
        }
    },
});
