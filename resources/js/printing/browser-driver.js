/**
 * Driver "Navegador" (TIC-07, PC con impresora USB): abre cada página HTML
 * del ticket en un iframe oculto del mismo origen y llama a print(). Los
 * documentos se imprimen uno tras otro: el siguiente diálogo se abre cuando
 * el anterior termina (afterprint), así salen el ticket cliente y luego la copia de caja.
 */

/** Si el navegador no avisa el fin de la impresión, sigue tras este tiempo. */
const AFTERPRINT_TIMEOUT_MS = 120000;

function printFrame(url) {
    return new Promise((resolve, reject) => {
        const frame = document.createElement('iframe');
        frame.className = 'print-frame';
        frame.setAttribute('aria-hidden', 'true');
        frame.tabIndex = -1;

        frame.addEventListener('load', () => {
            const win = frame.contentWindow;
            let finished = false;
            const finish = () => {
                if (!finished) {
                    finished = true;
                    setTimeout(() => frame.remove(), 500);
                    resolve();
                }
            };

            win.addEventListener('afterprint', finish);
            setTimeout(finish, AFTERPRINT_TIMEOUT_MS);

            try {
                win.focus();
                win.print();
            } catch (error) {
                frame.remove();
                reject(error);
            }
        });
        frame.addEventListener('error', () => {
            frame.remove();
            reject(new Error('No se pudo cargar el ticket.'));
        });

        frame.src = url;
        document.body.appendChild(frame);
    });
}

export default {
    async print(payload) {
        for (const url of payload.urls ?? []) {
            await printFrame(url);
        }
    },
};
