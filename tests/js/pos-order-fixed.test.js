/**
 * POS por categorías (POS-12, P-42): pestañas, productos de precio fijo con
 * cantidad, "Sin precio" no se vende, orden mixta y lo que se envía.
 * Ejecutar: npm run test:js
 */
import assert from 'node:assert/strict';
import { describe, it } from 'node:test';

import posOrder, { fixedLine, MAX_QUANTITY } from '../../resources/js/components/posOrder.js';

function pos() {
    const component = posOrder();
    Object.assign(component, {
        tabs: [
            { id: 1, name: 'Helados', kind: 'ice_cream', products: [] },
            { id: 2, name: 'Panadería', kind: 'fixed', products: [
                { id: 10, name: 'Brownie', price: '35.00' },
                { id: 11, name: 'Galleta', price: null },
            ] },
        ],
        tabId: 1,
        products: [{ id: 1, name: 'Natural' }],
        sizes: [{ id: 5, name: 'Grande', prices: { none: { price: '80.00', included: 0 } } }],
        modes: [{ value: 'none', label: 'Sin toppings', categories: [] }],
        categories: [],
        toppings: [],
    });
    component.resetDraft();
    return component;
}

/** Ejecuta un método con la variable del ciclo x-for (como lo hace Alpine). */
function withLoop(component, name, value, method) {
    component[name] = value;
    const result = component[method]();
    delete component[name];
    return result;
}

describe('pestañas', () => {
    it('empieza en la primera y cambia de pestaña', () => {
        const component = pos();
        assert.equal(component.isIceCreamTab, true);
        assert.equal(component.hasTabs, true);

        withLoop(component, 'tabOption', component.tabs[1], 'selectTab');
        assert.equal(component.isFixedTab, true);
        assert.equal(component.isIceCreamTab, false);
        assert.deepEqual(component.fixedProducts.map((product) => product.name), ['Brownie', 'Galleta']);
        assert.equal(withLoop(component, 'tabOption', component.tabs[1], 'tabSelected'), 'true');
    });
});

describe('productos de precio fijo', () => {
    it('agrega una pieza y suma si ya está en la orden', () => {
        const component = pos();
        const brownie = component.tabs[1].products[0];

        withLoop(component, 'fixedProduct', brownie, 'addFixed');
        withLoop(component, 'fixedProduct', brownie, 'addFixed');

        assert.equal(component.lines.length, 1);
        assert.equal(component.lines[0].quantity, 2);
        assert.equal(component.lines[0].cents, 7000);
        assert.equal(component.lines[0].details, '2 x $35.00');
        assert.equal(component.subtotalText, '$70.00');
    });

    it('no agrega un producto sin precio', () => {
        const component = pos();
        const cookie = component.tabs[1].products[1];

        withLoop(component, 'fixedProduct', cookie, 'addFixed');

        assert.equal(component.lines.length, 0);
        assert.equal(withLoop(component, 'fixedProduct', cookie, 'fixedPriceText'), 'Sin precio');
        assert.equal(withLoop(component, 'fixedProduct', cookie, 'fixedUnavailable'), true);
    });

    it('ajusta la cantidad entre 1 y 99', () => {
        const component = pos();
        component.lines = [fixedLine({ uid: 1, productId: 10, name: 'Brownie', unitCents: 3500, quantity: 1 })];

        withLoop(component, 'line', component.lines[0], 'decrementLine');
        assert.equal(component.lines[0].quantity, 1);
        assert.equal(withLoop(component, 'line', component.lines[0], 'cannotDecrement'), true);

        component.setQuantity(1, 500);
        assert.equal(component.lines[0].quantity, MAX_QUANTITY);
        assert.equal(withLoop(component, 'line', component.lines[0], 'cannotIncrement'), true);

        withLoop(component, 'line', component.lines[0], 'decrementLine');
        assert.equal(component.lines[0].quantity, 98);
        assert.equal(component.lines[0].cents, 98 * 3500);
    });
});

describe('orden mixta', () => {
    it('suma helados y productos, aplica el descuento al total y envía cada tipo de línea', () => {
        const component = pos();
        component.addLine();
        withLoop(component, 'fixedProduct', component.tabs[1].products[0], 'addFixed');
        withLoop(component, 'fixedProduct', component.tabs[1].products[0], 'addFixed');
        component.discountType = 'amount';
        component.discountValue = '10';
        component.discountReason = 'Amiga';

        assert.equal(component.subtotalText, '$150.00');
        assert.equal(component.totalText, '$140.00');

        const payload = component.payload();
        assert.deepEqual(payload.lines, [
            { kind: 'ice_cream', product_id: 1, size_id: 5, topping_mode: 'none', included: [], extras: [], note: null },
            { kind: 'fixed', product_id: 10, quantity: 2, note: null },
        ]);
    });

    it('no envía importes del cliente en las líneas', () => {
        const component = pos();
        withLoop(component, 'fixedProduct', component.tabs[1].products[0], 'addFixed');

        const [line] = component.payload().lines;
        assert.equal('cents' in line, false);
        assert.equal('price' in line, false);
    });
});
