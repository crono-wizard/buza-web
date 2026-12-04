/**
 * POS tras cobrar (TIC-02, POS-08): imprime el original sin bloquear la
 * siguiente venta, vuelve solo a una orden nueva al terminar o fallar, y
 * muestra el error con el folio para reimprimir desde Ventas.
 * Ejecutar: npm run test:js
 */
import assert from 'node:assert/strict';
import { afterEach, beforeEach, describe, it } from 'node:test';

import posOrder from '../../resources/js/components/posOrder.js';

const originalFetch = globalThis.fetch;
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

/** Componente con una orden de un helado lista para cobrar; las impresiones quedan en jobs. */
function pos() {
    const component = posOrder();
    component.csrf = 'token';
    component.storeUrl = '/ventas';
    component.idempotencyKey = 'k0';
    component.jobs = [];
    component.sendToPrinter = (url, job, csrf) => {
        const pending = deferred();
        component.jobs.push({ url, job, csrf, ...pending });
        return pending.promise;
    };
    return component;
}

function addLine(component) {
    component.lines = [{ uid: 1, productId: 1, sizeId: 1, mode: 'none', included: [], extras: [], note: '', cents: 8000 }];
}

const settle = () => new Promise((resolve) => setTimeout(resolve, 0));

beforeEach(() => {
    globalThis.fetch = async () => {
        folio += 1;
        const code = `PAD-${String(folio).padStart(6, '0')}`;
        return {
            ok: true,
            status: 201,
            json: async () => ({ folio: code, total: '80.00', change: '20.00', printUrl: `/ventas/${folio}/impresiones`, nextKey: `k${folio}`, nextFolio: 'PAD-999999' }),
        };
    };
});

afterEach(() => {
    globalThis.fetch = originalFetch;
});

describe('after charging', () => {
    it('prints the original and leaves a new order ready while printing', async () => {
        const component = pos();
        addLine(component);

        await component.charge();

        assert.equal(component.jobs.length, 1);
        assert.deepEqual([component.jobs[0].job, component.jobs[0].csrf], ['original', 'token']);
        assert.equal(component.printing, true);
        assert.equal(component.resultStatusText, 'Imprimiendo ticket y copia de caja…');
        assert.equal(component.hasResult, true);
        assert.equal(component.lines.length, 0);
        assert.equal(component.submitting, false);
    });

    it('goes back to a new order by itself when printing ends', async () => {
        const component = pos();
        addLine(component);
        await component.charge();

        component.jobs[0].resolve();
        await settle();

        assert.equal(component.printing, false);
        assert.equal(component.hasResult, false);
        assert.equal(component.hasPrintError, false);
        assert.match(component.lastSaleText, /^Última venta PAD-\d{6} · \$80\.00 · Cambio \$20\.00$/);
    });

    it('shows the error with the folio and still goes back to a new order when printing fails', async () => {
        const component = pos();
        addLine(component);
        await component.charge();
        const { folio: soldFolio } = component.lastSale;

        component.jobs[0].reject(new Error('El ticket tardó demasiado en cargar.'));
        await settle();

        assert.equal(component.printing, false);
        assert.equal(component.hasResult, false);
        assert.equal(component.hasPrintError, true);
        assert.match(component.printError, new RegExp(`No se imprimió la venta ${soldFolio}\\. El ticket tardó demasiado en cargar\\. Reimprímela desde Ventas\\.`));
    });

    it('does not block the next sale after a failure', async () => {
        const component = pos();
        addLine(component);
        await component.charge();
        component.jobs[0].reject(new Error('x'));
        await settle();

        addLine(component);
        assert.equal(component.canCharge, true);
        await component.charge();

        assert.equal(component.jobs.length, 2);
        assert.equal(component.hasPrintError, false);
        assert.equal(component.printing, true);
    });

    it('lets "Nueva venta" close the panel without waiting for the printer', async () => {
        const component = pos();
        addLine(component);
        await component.charge();

        component.newSale();
        addLine(component);

        assert.equal(component.hasResult, false);
        assert.equal(component.canCharge, true);
    });

    it('does not let a late print of a previous sale change the state of the current one', async () => {
        const component = pos();
        addLine(component);
        await component.charge();
        component.newSale();
        addLine(component);
        await component.charge();

        component.jobs[0].reject(new Error('tarde'));
        await settle();

        assert.equal(component.printing, true);
        assert.equal(component.hasPrintError, false);
        assert.equal(component.hasResult, true);
    });
});
