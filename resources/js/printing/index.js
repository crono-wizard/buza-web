/**
 * Impresión por dispositivo (TIC-07, TIC-08). El driver se elige en
 * /impresion y se guarda en localStorage de este dispositivo; si no hay
 * elección o localStorage falla, se usa el navegador.
 *
 * print() pide al servidor la impresión (que la registra, TIC-04) y le pasa
 * al driver lo que responde: URLs HTML (navegador) o ESC/POS en base64 (RawBT).
 */
import browserDriver from './browser-driver.js';
import rawbtDriver from './rawbt-driver.js';

const STORAGE_KEY = 'buza.printer.driver';

/** Tope de la petición al servidor: sin respuesta, la impresión falla en vez de quedarse esperando. */
export const REQUEST_TIMEOUT_MS = 20000;

export const DRIVERS = {
    browser: { label: 'Navegador', driver: browserDriver },
    rawbt: { label: 'RawBT', driver: rawbtDriver },
};

export function currentDriver() {
    try {
        const value = window.localStorage.getItem(STORAGE_KEY);
        return value in DRIVERS ? value : 'browser';
    } catch {
        return 'browser';
    }
}

export function setDriver(value) {
    if (!(value in DRIVERS)) {
        return false;
    }
    try {
        window.localStorage.setItem(STORAGE_KEY, value);
        return true;
    } catch {
        return false;
    }
}

/** Entrega al driver un payload ya obtenido ({urls} o {escpos}). */
export function printPayload(payload) {
    const name = payload.driver in DRIVERS ? payload.driver : currentDriver();
    return DRIVERS[name].driver.print(payload);
}

/**
 * @param {string} url  POST /…/impresiones
 * @param {string} job  original | reprint | cash_report
 * @param {string} csrf token CSRF
 */
export async function print(url, job, csrf) {
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), REQUEST_TIMEOUT_MS);
    let response;

    try {
        response = await fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrf,
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify({ job, driver: currentDriver() }),
            signal: controller.signal,
        });
    } catch {
        throw new Error('Sin conexión con el servidor para imprimir.');
    } finally {
        clearTimeout(timer);
    }

    if (response.status === 419) {
        throw new Error('La sesión expiró. Recarga la página para imprimir.');
    }
    if (!response.ok) {
        throw new Error('No se pudo preparar la impresión. Inténtalo de nuevo.');
    }

    await printPayload(await response.json());
}
