/**
 * Driver "Navegador": cada impresión termina siempre (resuelve o falla) y el
 * iframe se quita, aunque el navegador no dispare afterprint ni load.
 * Ejecutar: npm run test:js
 */
import assert from 'node:assert/strict';
import { describe, it } from 'node:test';

import { createBrowserDriver, printFrame } from '../../resources/js/printing/browser-driver.js';

const FAST = { loadTimeoutMs: 30, settleMs: 0 };

/** document mínimo: iframes que cargan (o no) y cuyo print() se puede observar. */
function fakeDocument({ loads = true, printThrows = false, failsToLoad = false } = {}) {
    const frames = [];
    const printed = [];

    return {
        frames,
        printed,
        createElement() {
            const listeners = {};
            const frame = {
                className: '',
                tabIndex: 0,
                src: '',
                removed: false,
                attributes: {},
                setAttribute(name, value) {
                    this.attributes[name] = value;
                },
                addEventListener(type, listener) {
                    listeners[type] = listener;
                },
                remove() {
                    this.removed = true;
                },
                fire(type) {
                    listeners[type]?.();
                },
                contentWindow: {
                    focus() {},
                    print() {
                        if (printThrows) {
                            throw new Error('print blocked');
                        }
                        // Como Chrome y Edge: print() vuelve al cerrarse el diálogo. Nunca hay afterprint.
                        printed.push(frame.src);
                    },
                },
            };
            frames.push(frame);
            return frame;
        },
        body: {
            appendChild(frame) {
                if (failsToLoad) {
                    setTimeout(() => frame.fire('error'), 0);
                } else if (loads) {
                    setTimeout(() => frame.fire('load'), 0);
                }
            },
        },
    };
}

describe('printFrame', () => {
    it('resolves when print() returns, without waiting for afterprint, and removes the iframe', async () => {
        const doc = fakeDocument();

        await printFrame('/ventas/1/ticket?tipo=cliente', { doc, ...FAST });

        assert.deepEqual(doc.printed, ['/ventas/1/ticket?tipo=cliente']);
        assert.equal(doc.frames[0].className, 'print-frame');
        assert.equal(doc.frames[0].attributes['aria-hidden'], 'true');
        assert.equal(doc.frames[0].removed, true);
    });

    it('fails after the timeout when the page never loads, and removes the iframe', async () => {
        const doc = fakeDocument({ loads: false });

        await assert.rejects(printFrame('/ventas/1/ticket', { doc, ...FAST }), /tardó demasiado en cargar/);
        assert.equal(doc.frames[0].removed, true);
        assert.deepEqual(doc.printed, []);
    });

    it('does not print a page that loads after the timeout', async () => {
        const doc = fakeDocument({ loads: false });

        await assert.rejects(printFrame('/ventas/1/ticket', { doc, ...FAST }));
        doc.frames[0].fire('load');

        assert.deepEqual(doc.printed, []);
    });

    it('fails when the browser cannot open the dialog', async () => {
        const doc = fakeDocument({ printThrows: true });

        await assert.rejects(printFrame('/ventas/1/ticket', { doc, ...FAST }), /diálogo de impresión/);
        assert.equal(doc.frames[0].removed, true);
    });

    it('fails when the page cannot be loaded', async () => {
        const doc = fakeDocument({ failsToLoad: true });

        await assert.rejects(printFrame('/ventas/1/ticket', { doc, ...FAST }), /No se pudo cargar/);
        assert.equal(doc.frames[0].removed, true);
    });
});

describe('browser driver (impresión doble)', () => {
    it('prints the customer ticket, then the copia de caja, and finishes', async () => {
        const doc = fakeDocument();
        const driver = createBrowserDriver({ doc, ...FAST });

        await driver.print({ driver: 'browser', urls: ['/t?tipo=cliente', '/t?tipo=caja'] });

        assert.deepEqual(doc.printed, ['/t?tipo=cliente', '/t?tipo=caja']);
        assert.equal(doc.frames.length, 2);
        assert.ok(doc.frames.every((frame) => frame.removed));
    });

    it('stops at the first failure instead of hanging', async () => {
        const doc = fakeDocument({ loads: false });
        const driver = createBrowserDriver({ doc, ...FAST });

        await assert.rejects(driver.print({ urls: ['/t?tipo=cliente', '/t?tipo=caja'] }));
        assert.equal(doc.frames.length, 1);
    });
});
