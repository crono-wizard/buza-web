/**
 * POS con pausa entre ticket y copia de caja (P-48): al cobrar sale solo el
 * ticket cliente; el panel espera "Imprimir copia" (el intent sale en el mismo
 * click, antes de cualquier await) u "Omitir copia"; luego, orden nueva.
 * El componente corre dentro del proxy reactivo real de Alpine, como en el
 * navegador (support/alpine.js). Tras una recarga en la pausa, el servidor
 * manda la venta pendiente y el POS vuelve a pedir la copia.
 * Ejecutar: npm run test:js
 */
import assert from 'node:assert/strict';
import { afterEach, beforeEach, describe, it } from 'node:test';

import posOrder from '../../resources/js/components/posOrder.js';
import { reactive } from './support/alpine.js';

const originalFetch = globalThis.fetch;
const originalWindow = globalThis.window;
let folio = 0;

function deferred() {
    let resolve;
    let reject;
    const promise = new Promise((res, rej) => {
        resolve = res;
        reject = rej;
    });
    return { promise, resolve, reject };
}

const COPY = { driver: 'rawbt', escpos: 'Q0FKQQ==' };

/** Componente con pausa, dentro del proxy de Alpine; ticket cliente en jobs, copias en copies, registros en records. */
function pos({ pause = true } = {}) {
    const component = posOrder();
    component.csrf = 'token';
    component.storeUrl = '/ventas';
    component.idempotencyKey = 'k0';
    component.jobs = [];
    component.copies = [];
    component.records = [];
    component.pauseEnabled = () => pause;
    component.sendToPrinter = (url, job, csrf) => {
        const pending = deferred();
        component.jobs.push({ url, job, csrf, ...pending });
        return pending.promise;
    };
    component.sendCopy = (payload) => {
        const pending = deferred();
        component.copies.push({ payload, ...pending });
        return pending.promise;
    };
    component.recordCopy = (url, outcome, driver, csrf) => {
        const pending = deferred();
        component.records.push({ url, outcome, driver, csrf, ...pending });
        return pending.promise;
    };
    return reactive(component);
}

function addLine(component) {
    component.lines = [{ uid: 1, productId: 1, sizeId: 1, mode: 'none', included: [], extras: [], note: '', cents: 8000 }];
}

const settle = () => new Promise((resolve) => setTimeout(resolve, 0));

const intent = (base64) => `intent:base64,${base64}#Intent;scheme=rawbt;package=ru.a402d.rawbtprinter;end;`;

/** Tablet con RawBT (pausa por defecto) y localStorage en memoria. */
function rawbtDevice() {
    const storage = new Map([['buza.printer.driver', 'rawbt']]);
    globalThis.window = {
        location: { href: '' },
        localStorage: { getItem: (key) => storage.get(key) ?? null, setItem: (key, value) => storage.set(key, String(value)) },
    };
}

function json(status, body) {
    return { ok: status >= 200 && status < 300, status, json: async () => body };
}

/** Servidor simulado: cada petición queda en calls; route(method, url, body) responde. */
function server(route) {
    const calls = [];
    globalThis.fetch = async (url, init = {}) => {
        const method = init.method ?? 'GET';
        const body = init.body ? JSON.parse(init.body) : null;
        calls.push({ method, url, body });
        return route(method, url, body);
    };
    return calls;
}

/** Cobra y deja la venta en la pausa (ticket cliente impreso, copia recibida). */
async function chargeAndPause(component) {
    addLine(component);
    await component.charge();
    component.jobs[0].resolve({ driver: 'rawbt', escpos: 'VElDS0VU', copy: COPY });
    await settle();
}

beforeEach(() => {
    globalThis.fetch = async () => {
        folio += 1;
        return {
            ok: true,
            status: 201,
            json: async () => ({
                folio: `PAD-${String(folio).padStart(6, '0')}`,
                total: '80.00',
                change: '20.00',
                printUrl: `/ventas/${folio}/impresiones`,
                copyUrl: `/ventas/${folio}/impresiones/copia`,
                nextKey: `k${folio}`,
                nextFolio: 'PAD-999999',
            }),
        };
    };
});

afterEach(() => {
    globalThis.fetch = originalFetch;
    globalThis.window = originalWindow;
});

describe('pause between ticket and copy', () => {
    it('prints only the customer ticket when charging', async () => {
        const component = pos();
        addLine(component);

        await component.charge();

        assert.equal(component.jobs.length, 1);
        assert.equal(component.jobs[0].job, 'customer');
        assert.equal(component.resultStatusText, 'Imprimiendo ticket…');
        assert.equal(component.canCloseResult, false);
        assert.equal(component.lines.length, 0);
    });

    it('waits for the cashier with the copy in memory, without recording it', async () => {
        const component = pos();
        await chargeAndPause(component);

        assert.equal(component.awaitingCopy, true);
        assert.equal(component.hasResult, true);
        assert.equal(component.printing, false);
        assert.equal(component.resultStatusText, 'Corta el ticket y toca Imprimir copia');
        assert.deepEqual(component.copyPayload, COPY);
        assert.equal(component.records.length, 0);
        assert.equal(component.copies.length, 0);
    });

    it('does not close the panel with "Nueva venta" while the copy waits', async () => {
        const component = pos();
        await chargeAndPause(component);

        component.newSale();

        assert.equal(component.hasResult, true);
        assert.equal(component.awaitingCopy, true);
    });

    it('sends the copy in the same click, before any await', async () => {
        const component = pos();
        await chargeAndPause(component);

        const clicked = component.printCopy();

        assert.equal(component.copies.length, 1);
        assert.deepEqual(component.copies[0].payload, COPY);
        assert.equal(component.records.length, 0);
        assert.equal(component.copyBusy, true);
        component.copies[0].resolve();
        await settle();
        component.records[0].resolve();
        await clicked;
    });

    it('launches the RawBT intent synchronously in the click with the real driver', async () => {
        globalThis.window = { location: { href: '' }, localStorage: { getItem: () => null, setItem() {} } };
        const component = pos();
        component.sendCopy = posOrder().sendCopy;
        await chargeAndPause(component);

        component.printCopy();

        assert.equal(globalThis.window.location.href, `intent:base64,${COPY.escpos}#Intent;scheme=rawbt;package=ru.a402d.rawbtprinter;end;`);
        assert.equal(component.records.length, 0);
        await settle();
        assert.equal(component.records.length, 1);
    });

    it('records the printed copy and goes back to a new order', async () => {
        const component = pos();
        await chargeAndPause(component);
        const soldFolio = component.lastSale.folio;

        const clicked = component.printCopy();
        component.copies[0].resolve();
        await settle();

        assert.deepEqual(
            [component.records[0].url, component.records[0].outcome, component.records[0].driver, component.records[0].csrf],
            [`/ventas/${soldFolio.slice(4).replace(/^0+/, '')}/impresiones/copia`, 'printed', 'rawbt', 'token'],
        );
        component.records[0].resolve();
        await clicked;

        assert.equal(component.hasResult, false);
        assert.equal(component.awaitingCopy, false);
        assert.equal(component.canCloseResult, true);
        assert.equal(component.hasPrintError, false);
        assert.match(component.lastSaleText, /^Última venta PAD-\d{6} · \$80\.00 · Cambio \$20\.00$/);
    });

    it('ignores a second tap while the copy is being sent', async () => {
        const component = pos();
        await chargeAndPause(component);

        component.printCopy();
        component.printCopy();
        await component.skipCopy();

        assert.equal(component.copies.length, 1);
        assert.equal(component.records.length, 0);
    });

    it('keeps the panel with the error when the copy cannot be printed', async () => {
        const component = pos();
        await chargeAndPause(component);

        const clicked = component.printCopy();
        component.copies[0].reject(new Error('Sin papel.'));
        await clicked;

        assert.equal(component.hasResult, true);
        assert.equal(component.awaitingCopy, true);
        assert.equal(component.copyBusy, false);
        assert.equal(component.copyError, 'No se imprimió la copia. Sin papel.');
        assert.equal(component.records.length, 0);
    });

    it('goes back to a new order with a notice when the printed copy cannot be recorded', async () => {
        const component = pos();
        await chargeAndPause(component);
        const soldFolio = component.lastSale.folio;

        const clicked = component.printCopy();
        component.copies[0].resolve();
        await settle();
        component.records[0].reject(new Error('x'));
        await clicked;

        assert.equal(component.hasResult, false);
        assert.equal(component.printError, `La copia de caja de la venta ${soldFolio} se imprimió pero no quedó registrada.`);
    });

    it('records a skipped copy without printing it and goes back to a new order', async () => {
        const component = pos();
        await chargeAndPause(component);

        const skipped = component.skipCopy();
        assert.equal(component.records[0].outcome, 'skipped');
        assert.equal(component.records[0].driver, 'rawbt');
        component.records[0].resolve();
        await skipped;

        assert.equal(component.copies.length, 0);
        assert.equal(component.hasResult, false);
        assert.equal(component.awaitingCopy, false);
    });

    it('keeps the panel to retry when the skip cannot be recorded', async () => {
        const component = pos();
        await chargeAndPause(component);

        const skipped = component.skipCopy();
        component.records[0].reject(new Error('Sin conexión con el servidor para imprimir.'));
        await skipped;

        assert.equal(component.awaitingCopy, true);
        assert.equal(component.copyError, 'Sin conexión con el servidor para imprimir.');
        assert.equal(component.copyBusy, false);
    });

    it('lets the next sale be charged after the copy', async () => {
        const component = pos();
        await chargeAndPause(component);
        const skipped = component.skipCopy();
        component.records[0].resolve();
        await skipped;

        addLine(component);
        assert.equal(component.canCharge, true);
        await component.charge();

        assert.equal(component.jobs.length, 2);
        assert.equal(component.jobs[1].job, 'customer');
        assert.equal(component.hasResult, true);
    });

    it('does not offer the copy when the customer ticket fails', async () => {
        const component = pos();
        addLine(component);
        await component.charge();
        const soldFolio = component.lastSale.folio;

        component.jobs[0].reject(new Error('El ticket tardó demasiado en cargar.'));
        await settle();

        assert.equal(component.awaitingCopy, false);
        assert.equal(component.hasResult, false);
        assert.equal(component.canCloseResult, true);
        assert.match(component.printError, new RegExp(`No se imprimió la venta ${soldFolio}\\.`));
    });
});

describe('without pause', () => {
    it('prints the original (ticket and copy together) and never waits for the copy', async () => {
        const component = pos({ pause: false });
        addLine(component);
        await component.charge();

        assert.equal(component.jobs[0].job, 'original');
        assert.equal(component.resultStatusText, 'Imprimiendo ticket y copia de caja…');
        assert.equal(component.canCloseResult, true);
        component.jobs[0].resolve({ driver: 'rawbt', escpos: 'QU1CT1M=' });
        await settle();

        assert.equal(component.awaitingCopy, false);
        assert.equal(component.hasResult, false);
        assert.equal(component.records.length, 0);
    });
});

describe('real flow in the browser (Alpine proxy, real printing module and RawBT driver)', () => {
    const SALE = {
        folio: 'PAD-000007',
        total: '80.00',
        change: '20.00',
        printUrl: '/ventas/7/impresiones',
        copyUrl: '/ventas/7/impresiones/copia',
        nextKey: 'k8',
        nextFolio: 'PAD-000008',
    };

    function realPos() {
        const component = posOrder();
        component.csrf = 'token';
        component.storeUrl = '/ventas';
        component.idempotencyKey = 'k7';
        component.lines = [{ uid: 1, productId: 1, sizeId: 1, mode: 'none', included: [], extras: [], note: '', cents: 8000 }];
        return reactive(component);
    }

    it('shows the pause panel after the customer ticket intent and prints the copy on tap', async () => {
        rawbtDevice();
        const calls = server((method, url) => {
            if (url === '/ventas') {
                return json(201, SALE);
            }
            if (url === SALE.printUrl) {
                return json(200, { driver: 'rawbt', escpos: 'VElDS0VU', copy: COPY });
            }
            return json(200, { recorded: 'cash_copy' });
        });
        const component = realPos();

        await component.charge();
        await settle();

        assert.deepEqual(calls[1], { method: 'POST', url: SALE.printUrl, body: { job: 'customer', driver: 'rawbt', feed: 4 } });
        assert.equal(globalThis.window.location.href, intent('VElDS0VU'));
        assert.equal(component.hasResult, true);
        assert.equal(component.awaitingCopy, true);
        assert.equal(component.resultStatusText, 'Corta el ticket y toca Imprimir copia');
        assert.equal(component.canCloseResult, false);

        const clicked = component.printCopy();
        assert.equal(globalThis.window.location.href, intent(COPY.escpos));
        await clicked;

        assert.deepEqual(calls[2], { method: 'POST', url: SALE.copyUrl, body: { outcome: 'printed', driver: 'rawbt' } });
        assert.equal(component.hasResult, false);
        assert.equal(component.canCloseResult, true);
        assert.equal(component.hasPrintError, false);
    });

    it('closes the panel quietly when another tab already recorded the copy (409)', async () => {
        rawbtDevice();
        server((method, url) => {
            if (url === '/ventas') {
                return json(201, SALE);
            }
            if (url === SALE.printUrl) {
                return json(200, { driver: 'rawbt', escpos: 'VElDS0VU', copy: COPY });
            }
            return json(409, { message: 'La copia de caja de esta venta ya quedó registrada.' });
        });
        const component = realPos();
        await component.charge();
        await settle();

        await component.printCopy();

        assert.equal(component.hasResult, false);
        assert.equal(component.awaitingCopy, false);
        assert.equal(component.hasPrintError, false);
    });
});

describe('after a reload during the pause', () => {
    const PENDING = {
        folio: 'PAD-000007',
        total: '80.00',
        change: '20.00',
        copyUrl: '/ventas/7/impresiones/copia',
        copyPayloadUrl: '/ventas/7/impresiones/copia',
    };
    const originalDocument = globalThis.document;

    afterEach(() => {
        globalThis.document = originalDocument;
    });

    /** Carga el POS de nuevo, como tras descartar la pestaña: init() con los datos de la página. */
    function reloadPos(pendingCopy) {
        const data = { tabs: [], products: [], sizes: [], modes: [], categories: [], toppings: [], discountCap: null, storeUrl: '/ventas', idempotencyKey: 'k9', nextFolio: 'PAD-000008', pendingCopy };
        globalThis.document = { ...originalDocument, getElementById: (id) => (id === 'pos-data' ? { textContent: JSON.stringify(data) } : null) };
        const component = reactive(posOrder());
        component.$el = { dataset: { csrf: 'token' } };
        component.init();
        return component;
    }

    it('shows the panel again and asks the server for the copy with this device driver and feed', async () => {
        rawbtDevice();
        globalThis.window.localStorage.setItem('buza.printer.feed', '6');
        const calls = server((method) => (method === 'GET' ? json(200, COPY) : json(200, { recorded: 'cash_copy' })));

        const component = reloadPos(PENDING);

        assert.equal(component.hasResult, true);
        assert.equal(component.resultFolio, 'PAD-000007');
        assert.equal(component.resultStatusText, 'Preparando copia de caja…');
        assert.equal(component.canCloseResult, false);
        await settle();

        assert.deepEqual(calls[0], { method: 'GET', url: '/ventas/7/impresiones/copia?driver=rawbt&feed=6', body: null });
        assert.equal(component.awaitingCopy, true);
        assert.equal(component.resultStatusText, 'Corta el ticket y toca Imprimir copia');
        assert.match(component.lastSaleText, /^Última venta PAD-000007 · \$80\.00 · Cambio \$20\.00$/);

        const clicked = component.printCopy();
        assert.equal(globalThis.window.location.href, intent(COPY.escpos));
        await clicked;

        assert.deepEqual(calls[1], { method: 'POST', url: PENDING.copyUrl, body: { outcome: 'printed', driver: 'rawbt' } });
        assert.equal(component.hasResult, false);
    });

    it('offers retry and skip when the copy cannot be prepared', async () => {
        rawbtDevice();
        let status = 500;
        const calls = server((method) => (method === 'GET' ? json(status, COPY) : json(200, { recorded: 'cash_copy_skipped' })));
        const component = reloadPos(PENDING);
        await settle();

        assert.equal(component.copyLoadFailed, true);
        assert.equal(component.copyLoadError, 'No se pudo preparar la copia de caja.');
        assert.equal(component.awaitingCopy, false);
        assert.equal(component.hasResult, true);

        status = 200;
        await component.retryCopy();
        assert.equal(component.copyLoadFailed, false);
        assert.equal(component.awaitingCopy, true);
        assert.equal(calls.filter((call) => call.method === 'GET').length, 2);
    });

    it('records the skip with the device driver when the copy could not be prepared', async () => {
        rawbtDevice();
        const calls = server((method) => (method === 'GET' ? json(500, {}) : json(200, { recorded: 'cash_copy_skipped' })));
        const component = reloadPos(PENDING);
        await settle();

        await component.skipCopy();

        assert.deepEqual(calls[1], { method: 'POST', url: PENDING.copyUrl, body: { outcome: 'skipped', driver: 'rawbt' } });
        assert.equal(component.hasResult, false);
        assert.equal(component.canCloseResult, true);
    });

    it('closes the panel when the copy was already recorded in another tab (409)', async () => {
        rawbtDevice();
        server(() => json(409, { message: 'La copia de caja de esta venta ya quedó registrada.' }));
        const component = reloadPos(PENDING);
        await settle();

        assert.equal(component.hasResult, false);
        assert.equal(component.copyLoadFailed, false);
        assert.equal(component.canCloseResult, true);
    });

    it('opens a clean POS when nothing is pending', () => {
        rawbtDevice();
        const calls = server(() => json(500, {}));

        const component = reloadPos(null);

        assert.equal(component.hasResult, false);
        assert.equal(component.canCloseResult, true);
        assert.equal(calls.length, 0);
    });
});
