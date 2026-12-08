/**
 * POS con pausa entre ticket y copia de caja (P-48): al cobrar sale solo el
 * ticket cliente; el panel espera "Imprimir copia" (el intent sale en el mismo
 * click, antes de cualquier await) u "Omitir copia"; luego, orden nueva.
 * Ejecutar: npm run test:js
 */
import assert from 'node:assert/strict';
import { afterEach, beforeEach, describe, it } from 'node:test';

import posOrder from '../../resources/js/components/posOrder.js';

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

/** Componente con pausa; ticket cliente en jobs, copias en copies, registros en records. */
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
    return component;
}

function addLine(component) {
    component.lines = [{ uid: 1, productId: 1, sizeId: 1, mode: 'none', included: [], extras: [], note: '', cents: 8000 }];
}

const settle = () => new Promise((resolve) => setTimeout(resolve, 0));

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
