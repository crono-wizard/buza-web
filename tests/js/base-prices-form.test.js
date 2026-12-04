/**
 * Matriz de precios (P-42): confirma solo si se desmarca "Se vende" en una
 * modalidad que ya se vendía. Ejecutar: npm run test:js
 */
import assert from 'node:assert/strict';
import { afterEach, describe, it } from 'node:test';

import basePricesForm from '../../resources/js/components/basePricesForm.js';

const originalWindow = globalThis.window;

function form(removed, answer) {
    const component = basePricesForm();
    const asked = [];
    globalThis.window = { confirm: (message) => { asked.push(message); return answer; } };
    component.$el = {
        dataset: { confirm: '¿Continuar?' },
        querySelectorAll: () => ({ length: removed }),
    };
    const event = { prevented: false, preventDefault() { this.prevented = true; } };
    component.confirmRemovals(event);
    return { asked, event };
}

afterEach(() => {
    globalThis.window = originalWindow;
});

describe('basePricesForm', () => {
    it('envía sin preguntar si no se quita ninguna modalidad', () => {
        const { asked, event } = form(0, false);
        assert.equal(asked.length, 0);
        assert.equal(event.prevented, false);
    });

    it('pregunta y cancela el envío si no se confirma', () => {
        const { asked, event } = form(2, false);
        assert.deepEqual(asked, ['¿Continuar?']);
        assert.equal(event.prevented, true);
    });

    it('envía si se confirma', () => {
        assert.equal(form(1, true).event.prevented, false);
    });
});
