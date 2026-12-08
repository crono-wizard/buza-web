/**
 * Ajustes de impresión por dispositivo (TIC-08, P-48): pausa por driver con
 * su valor por defecto y avance de papel de 0 a 10 (4 por defecto), en
 * localStorage; y lo que se manda al servidor al imprimir.
 * Ejecutar: npm run test:js
 */
import assert from 'node:assert/strict';
import { afterEach, beforeEach, describe, it } from 'node:test';

import {
    FEED_DEFAULT,
    feedLines,
    parseFeed,
    pauseBetweenCopies,
    print,
    recordCashCopy,
    setDriver,
    setFeed,
    setPause,
} from '../../resources/js/printing/index.js';

const originalWindow = globalThis.window;
const originalFetch = globalThis.fetch;
let store;

function memoryStorage() {
    store = new Map();
    return { getItem: (key) => (store.has(key) ? store.get(key) : null), setItem: (key, value) => store.set(key, String(value)) };
}

beforeEach(() => {
    globalThis.window = { location: { href: '' }, localStorage: memoryStorage() };
});

afterEach(() => {
    globalThis.window = originalWindow;
    globalThis.fetch = originalFetch;
});

describe('pause between ticket and copy', () => {
    it('is on by default with RawBT and off with the browser', () => {
        assert.equal(pauseBetweenCopies('rawbt'), true);
        assert.equal(pauseBetweenCopies('browser'), false);
    });

    it('follows the current driver', () => {
        assert.equal(pauseBetweenCopies(), false);
        setDriver('rawbt');
        assert.equal(pauseBetweenCopies(), true);
    });

    it('keeps one value per driver', () => {
        assert.equal(setPause('rawbt', false), true);
        assert.equal(setPause('browser', true), true);

        assert.equal(pauseBetweenCopies('rawbt'), false);
        assert.equal(pauseBetweenCopies('browser'), true);
        assert.equal(setPause('qztray', true), false);
    });

    it('uses the default when localStorage fails', () => {
        globalThis.window = { get localStorage() { throw new Error('blocked'); } };

        assert.equal(pauseBetweenCopies('rawbt'), true);
        assert.equal(setPause('rawbt', false), false);
    });
});

describe('paper feed', () => {
    it('is 4 lines by default', () => {
        assert.equal(FEED_DEFAULT, 4);
        assert.equal(feedLines(), 4);
    });

    it('accepts whole numbers from 0 to 10', () => {
        assert.deepEqual(['0', '7', 10, ' 3 '].map(parseFeed), [0, 7, 10, 3]);
        assert.deepEqual(['11', '-1', '2.5', 'x', '', null, '100'].map(parseFeed), [null, null, null, null, null, null, null]);
    });

    it('saves a valid feed and refuses the rest', () => {
        assert.equal(setFeed('7'), true);
        assert.equal(feedLines(), 7);
        assert.equal(setFeed('11'), false);
        assert.equal(feedLines(), 7);
    });

    it('falls back to the default for a broken stored value', () => {
        window.localStorage.setItem('buza.printer.feed', 'abc');
        assert.equal(feedLines(), 4);
    });
});

describe('requests', () => {
    it('sends the job, driver and feed and returns the payload with the copy', async () => {
        setDriver('rawbt');
        setFeed('6');
        const sent = [];
        globalThis.fetch = async (url, options) => {
            sent.push({ url, body: JSON.parse(options.body), csrf: options.headers['X-CSRF-TOKEN'] });
            return { ok: true, status: 200, json: async () => ({ driver: 'rawbt', escpos: 'VElDS0VU', copy: { driver: 'rawbt', escpos: 'Q0FKQQ==' } }) };
        };

        const payload = await print('/ventas/1/impresiones', 'customer', 'token');

        assert.deepEqual(sent, [{ url: '/ventas/1/impresiones', body: { job: 'customer', driver: 'rawbt', feed: 6 }, csrf: 'token' }]);
        assert.equal(window.location.href, 'intent:base64,VElDS0VU#Intent;scheme=rawbt;package=ru.a402d.rawbtprinter;end;');
        assert.deepEqual(payload.copy, { driver: 'rawbt', escpos: 'Q0FKQQ==' });
    });

    it('records the copy outcome and reports failures', async () => {
        const sent = [];
        globalThis.fetch = async (url, options) => {
            sent.push({ url, body: JSON.parse(options.body) });
            return { ok: sent.length === 1, status: sent.length === 1 ? 200 : 500 };
        };

        await recordCashCopy('/ventas/1/impresiones/copia', 'skipped', 'rawbt', 'token');
        await assert.rejects(recordCashCopy('/ventas/1/impresiones/copia', 'printed', 'rawbt', 'token'), /No se pudo registrar la copia de caja\./);

        assert.deepEqual(sent[0], { url: '/ventas/1/impresiones/copia', body: { outcome: 'skipped', driver: 'rawbt' } });
    });
});
