/**
 * Componente de prueba para verificar que Alpine (build CSP) está activo.
 * Con @alpinejs/csp las vistas solo pueden referenciar propiedades y métodos
 * de componentes registrados con Alpine.data(); no se permiten expresiones inline.
 */
export default () => ({
    checked: false,

    get statusText() {
        return this.checked ? 'Alpine activo' : 'Sin verificar';
    },

    check() {
        this.checked = true;
    },
});
