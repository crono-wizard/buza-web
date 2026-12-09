/**
 * Impresión por dispositivo (TIC-07, TIC-08, P-48). En /impresion se eligen y
 * se guardan en localStorage de este dispositivo:
 * - el driver (sin elección o si localStorage falla: navegador);
 * - la pausa entre ticket y copia de caja, un valor por driver (sin elección:
 *   activada con RawBT, desactivada con navegador);
 * - el avance de papel en líneas al final de cada parte (solo ESC/POS).
 *
 * print() pide al servidor la impresión (que la registra, TIC-04), le pasa al
 * driver lo que responde (URLs HTML o ESC/POS en base64) y devuelve esa
 * respuesta: con job "customer" trae además la copia de caja ("copy"), que el
 * POS imprime después con printPayload() y registra con recordCashCopy().
 * Tras una recarga en la pausa, fetchCashCopy() la pide de nuevo. Si la copia
 * ya quedó registrada (otra pestaña), el servidor responde 409: el error lleva
 * alreadyRecorded.
 */
import browserDriver from './browser-driver.js';
import rawbtDriver from './rawbt-driver.js';

const STORAGE_KEY = 'buza.printer.driver';
const PAUSE_KEY = 'buza.printer.pause.';
const FEED_KEY = 'buza.printer.feed';

/** Avance de papel en líneas (P-48): unos 17 mm por defecto, para la barra de corte de la MP210. */
export const FEED_DEFAULT = 4;
export const FEED_MAX = 10;

/** Tope de la petición al servidor: sin respuesta, la impresión falla en vez de quedarse esperando. */
export const REQUEST_TIMEOUT_MS = 20000;

export const DRIVERS = {
    browser: { label: 'Navegador', driver: browserDriver, pause: false },
    rawbt: { label: 'RawBT', driver: rawbtDriver, pause: true },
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

/** ¿Este dispositivo hace pausa entre ticket y copia de caja con ese driver? */
export function pauseBetweenCopies(driver = currentDriver()) {
    try {
        const value = window.localStorage.getItem(PAUSE_KEY + driver);
        if (value === '1' || value === '0') {
            return value === '1';
        }
    } catch {
        // Sin localStorage: el valor por defecto del driver.
    }
    return DRIVERS[driver]?.pause ?? false;
}

export function setPause(driver, enabled) {
    if (!(driver in DRIVERS)) {
        return false;
    }
    try {
        window.localStorage.setItem(PAUSE_KEY + driver, enabled ? '1' : '0');
        return true;
    } catch {
        return false;
    }
}

/** Entero de 0 a FEED_MAX; cualquier otra cosa → null. */
export function parseFeed(value) {
    const text = String(value ?? '').trim();
    if (!/^\d{1,2}$/.test(text) || Number(text) > FEED_MAX) {
        return null;
    }
    return Number(text);
}

export function feedLines() {
    try {
        return parseFeed(window.localStorage.getItem(FEED_KEY)) ?? FEED_DEFAULT;
    } catch {
        return FEED_DEFAULT;
    }
}

export function setFeed(value) {
    const lines = parseFeed(value);
    if (lines === null) {
        return false;
    }
    try {
        window.localStorage.setItem(FEED_KEY, String(lines));
        return true;
    } catch {
        return false;
    }
}

/**
 * Entrega al driver un payload ya obtenido ({urls} o {escpos}). Con RawBT el
 * intent se lanza antes de volver (síncrono): se puede llamar en un click.
 */
export function printPayload(payload) {
    const name = payload.driver in DRIVERS ? payload.driver : currentDriver();
    return DRIVERS[name].driver.print(payload);
}

/** Petición JSON al servidor con tope de tiempo (POST con body, GET sin él); devuelve la respuesta ok o lanza un error para el usuario. */
async function send(url, body, csrf, failure) {
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), REQUEST_TIMEOUT_MS);
    let response;

    try {
        response = await fetch(url, {
            method: body === null ? 'GET' : 'POST',
            headers: {
                ...(body === null ? {} : { 'Content-Type': 'application/json' }),
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrf,
                'X-Requested-With': 'XMLHttpRequest',
            },
            ...(body === null ? {} : { body: JSON.stringify(body) }),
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
    if (response.status === 409) {
        throw Object.assign(new Error('La copia de caja de esta venta ya quedó registrada.'), { alreadyRecorded: true });
    }
    if (!response.ok) {
        throw new Error(failure);
    }

    return response;
}

/**
 * @param {string} url  POST /…/impresiones
 * @param {string} job  original | customer | reprint | cash_report
 * @param {string} csrf token CSRF
 * @returns la respuesta del servidor (con "copy" si job es customer)
 */
export async function print(url, job, csrf) {
    const response = await send(url, { job, driver: currentDriver(), feed: feedLines() }, csrf, 'No se pudo preparar la impresión. Inténtalo de nuevo.');
    const payload = await response.json();
    await printPayload(payload);
    return payload;
}

/**
 * Registra la copia de caja (P-48) ya impresa ("printed") u omitida ("skipped").
 * @param {string} url POST /ventas/{venta}/impresiones/copia
 */
export async function recordCashCopy(url, outcome, driver, csrf) {
    await send(url, { outcome, driver }, csrf, 'No se pudo registrar la copia de caja.');
}

/**
 * La copia de caja pendiente tras una recarga (P-48), con el driver y el
 * avance de papel de este dispositivo. No la registra ni la imprime.
 * @param {string} url GET /ventas/{venta}/impresiones/copia
 */
export async function fetchCashCopy(url, csrf) {
    const query = new URLSearchParams({ driver: currentDriver(), feed: String(feedLines()) });
    const response = await send(`${url}?${query}`, null, csrf, 'No se pudo preparar la copia de caja.');
    return response.json();
}
