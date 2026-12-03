/**
 * Reto 2FA: alterna entre el código TOTP y un código de recuperación.
 * El campo oculto se deshabilita para que no se envíe (Fortify decide por el
 * campo presente) ni bloquee el envío.
 * Estado inicial por data-recovery (true si el último intento fue con código de recuperación).
 */
export default () => ({
    usingRecovery: false,

    init() {
        this.usingRecovery = this.$el.dataset.recovery === 'true';
    },

    get usingCode() {
        return !this.usingRecovery;
    },

    useRecoveryCode() {
        this.usingRecovery = true;
        this.$nextTick(() => this.$refs.recoveryCode.focus());
    },

    useCode() {
        this.usingRecovery = false;
        this.$nextTick(() => this.$refs.code.focus());
    },
});
