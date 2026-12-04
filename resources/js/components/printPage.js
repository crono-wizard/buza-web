/**
 * Botón "Imprimir" de las vistas de ticket y corte: abre el diálogo del navegador.
 * Provisional hasta el módulo de impresión (drivers en resources/js/printing).
 */
export default () => ({
    print() {
        window.print();
    },
});
