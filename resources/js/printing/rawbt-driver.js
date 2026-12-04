/**
 * Driver "RawBT" (TIC-07, tablet Android con impresora Bluetooth): entrega los
 * bytes ESC/POS (base64, generados por el servidor) a la app RawBT con un
 * intent de Android; imprime sin diálogo. La impresión doble llega en un solo
 * payload (cliente, corte de papel, caja).
 */
export function rawbtUrl(base64) {
    return `intent:base64,${base64}#Intent;scheme=rawbt;package=ru.a402d.rawbtprinter;end;`;
}

export default {
    async print(payload) {
        if (!payload.escpos) {
            throw new Error('El servidor no envió el ticket.');
        }
        window.location.href = rawbtUrl(payload.escpos);
    },
};
