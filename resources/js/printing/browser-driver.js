/**
 * Driver "Navegador" (TIC-07, PC con Chrome o Edge e impresora USB): abre cada
 * página HTML del ticket en un iframe oculto del mismo origen y llama a
 * print(). Los documentos se imprimen uno tras otro: ticket cliente y luego
 * copia de caja.
 *
 * Cada impresión termina siempre (nunca deja el POS en "Imprimiendo…"):
 * - En Chrome y Edge, print() bloquea hasta que se cierra el diálogo; al
 *   volver, la impresión está terminada. No se espera "afterprint": Edge no
 *   siempre lo dispara en un iframe.
 * - Si la página no carga a tiempo, falla con un error.
 * - El iframe se quita en todos los casos.
 */

export const LOAD_TIMEOUT_MS = 15000;

/** Pausa tras cerrar un diálogo, antes de quitar el iframe y abrir el siguiente. */
export const SETTLE_MS = 300;

/**
 * Imprime una URL en un iframe oculto. Resuelve al cerrarse el diálogo; rechaza
 * si la página no carga en loadTimeoutMs o si el navegador no puede imprimir.
 */
export function printFrame(url, { doc = document, loadTimeoutMs = LOAD_TIMEOUT_MS, settleMs = SETTLE_MS } = {}) {
    return new Promise((resolve, reject) => {
        const frame = doc.createElement('iframe');
        frame.className = 'print-frame';
        frame.setAttribute('aria-hidden', 'true');
        frame.tabIndex = -1;

        let done = false;
        let loadTimer = null;
        const finish = (error) => {
            if (done) {
                return;
            }
            done = true;
            clearTimeout(loadTimer);
            setTimeout(() => {
                frame.remove();
                if (error) {
                    reject(error);
                } else {
                    resolve();
                }
            }, settleMs);
        };

        loadTimer = setTimeout(
            () => finish(new Error('El ticket tardó demasiado en cargar.')),
            loadTimeoutMs,
        );

        frame.addEventListener('load', () => {
            if (done) {
                return;
            }
            clearTimeout(loadTimer);
            try {
                frame.contentWindow.focus();
                frame.contentWindow.print();
                finish();
            } catch {
                finish(new Error('El navegador no pudo abrir el diálogo de impresión.'));
            }
        });
        frame.addEventListener('error', () => finish(new Error('No se pudo cargar el ticket.')));

        frame.src = url;
        doc.body.appendChild(frame);
    });
}

export function createBrowserDriver(options = {}) {
    return {
        async print(payload) {
            for (const url of payload.urls ?? []) {
                await printFrame(url, options);
            }
        },
    };
}

export default createBrowserDriver();
