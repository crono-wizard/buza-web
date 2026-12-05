/**
 * Toppings sueltos en el POS (P-47): pestaña Toppings con secciones plegables
 * por categoría, contador e importe en el encabezado, tocar agrega o suma
 * (máx. 99), sección sin precio deshabilitada, lo que se envía y el reinicio.
 * Ejecutar: npm run test:js
 */
import assert from 'node:assert/strict';
import { describe, it } from 'node:test';

import posOrder, { MAX_QUANTITY, standaloneLine } from '../../resources/js/components/posOrder.js';

function pos({ healthyPrice = '15.00', healthySellable = true } = {}) {
    const component = posOrder();
    Object.assign(component, {
        tabs: [
            { id: 1, name: 'Helados', kind: 'ice_cream', products: [] },
            { id: 'toppings', name: 'Toppings', kind: 'toppings', products: [] },
            { id: 2, name: 'Panadería', kind: 'fixed', products: [{ id: 10, name: 'Brownie', price: '35.00' }] },
        ],
        tabId: 'toppings',
        products: [{ id: 1, name: 'Natural' }],
        sizes: [{ id: 5, name: 'Grande', prices: { none: { price: '80.00', included: 0 } } }],
        modes: [{ value: 'none', label: 'Sin toppings', categories: [], extras: [] }],
        categories: [
            { code: 'sweet', name: 'Endulzados', extraPrice: '10.00', standalone: true, extraLabel: 'extra endulzado' },
            { code: 'healthy', name: 'Sanísimos', extraPrice: healthyPrice, standalone: healthySellable, extraLabel: 'extra sanísimo' },
        ],
        toppings: [
            { id: 20, name: 'Chocolate Turin', categories: ['sweet'] },
            { id: 21, name: 'Kiwi', categories: ['sweet', 'healthy'] },
            { id: 22, name: 'Granola', categories: ['healthy'] },
        ],
    });
    component.resetDraft();
    return component;
}

function section(component, code) {
    return component.standaloneSections.find((item) => item.code === code);
}

/** Ejecuta un método con la variable del ciclo x-for (como lo hace Alpine). */
function inSection(component, code, method, topping = null) {
    component.section = section(component, code);
    if (topping !== null) {
        component.topping = component.toppings.find((item) => item.id === topping);
    }
    const result = component[method]();
    delete component.section;
    delete component.topping;
    return result;
}

function tap(component, code, toppingId) {
    inSection(component, code, 'addStandalone', toppingId);
}

describe('pestaña y secciones', () => {
    it('muestra la pestaña Toppings con Endulzados y Sanísimos y sus toppings', () => {
        const component = pos();
        assert.equal(component.isToppingsTab, true);
        assert.equal(component.isIceCreamTab, false);
        assert.deepEqual(component.standaloneSections.map((item) => [item.code, item.toppings.map((t) => t.name)]), [
            ['sweet', ['Chocolate Turin', 'Kiwi']],
            ['healthy', ['Kiwi', 'Granola']],
        ]);
    });

    it('arrancan plegadas y se despliegan y pliegan cada una por su lado', () => {
        const component = pos();
        assert.equal(inSection(component, 'sweet', 'standaloneOpen'), false);
        assert.equal(inSection(component, 'sweet', 'standaloneExpanded'), 'false');

        inSection(component, 'sweet', 'toggleStandalone');
        assert.equal(inSection(component, 'sweet', 'standaloneOpen'), true);
        assert.equal(inSection(component, 'healthy', 'standaloneOpen'), false);
        assert.equal(inSection(component, 'sweet', 'standaloneChevronClass'), 'rotate-180');

        inSection(component, 'sweet', 'toggleStandalone');
        assert.equal(inSection(component, 'sweet', 'standaloneOpen'), false);
    });

    it('una categoría con precio de extra $0 aparece "Sin precio", deshabilitada, y no se vende', () => {
        const component = pos({ healthyPrice: '0.00', healthySellable: false });

        assert.equal(inSection(component, 'healthy', 'standaloneHeader'), 'Sanísimos · Sin precio');
        assert.equal(inSection(component, 'healthy', 'standaloneDisabled'), true);
        inSection(component, 'healthy', 'toggleStandalone');
        assert.equal(inSection(component, 'healthy', 'standaloneOpen'), false);
        tap(component, 'healthy', 22);
        assert.equal(component.lines.length, 0);
        assert.equal(inSection(component, 'sweet', 'standaloneDisabled'), false);
    });
});

describe('agregar toppings', () => {
    it('tocar agrega una línea y tocar de nuevo suma cantidad, con el importe en vivo', () => {
        const component = pos();
        tap(component, 'sweet', 20);
        tap(component, 'sweet', 20);
        tap(component, 'sweet', 21);

        assert.deepEqual(component.lines.map((line) => [line.title, line.quantity, line.cents, line.details]), [
            ['Chocolate Turin (extra endulzado)', 2, 2000, '2 x $10.00'],
            ['Kiwi (extra endulzado)', 1, 1000, ''],
        ]);
        assert.equal(component.subtotalCents, 3000);
    });

    it('un topping de ambas categorías se cobra según la sección donde se tocó', () => {
        const component = pos();
        tap(component, 'sweet', 21);
        tap(component, 'healthy', 21);

        assert.deepEqual(component.lines.map((line) => [line.title, line.category, line.cents]), [
            ['Kiwi (extra endulzado)', 'sweet', 1000],
            ['Kiwi (extra sanísimo)', 'healthy', 1500],
        ]);
    });

    it('la cantidad va de 1 a 99 con los botones de la orden', () => {
        const component = pos();
        tap(component, 'sweet', 20);
        const [line] = component.lines;

        component.line = line;
        assert.equal(component.isQuantityLine(), true);
        assert.equal(component.cannotDecrement(), true);
        component.setQuantity(line.uid, 150);
        assert.equal(component.lines[0].quantity, MAX_QUANTITY);
        assert.equal(component.lines[0].cents, MAX_QUANTITY * 1000);
        tap(component, 'sweet', 20);
        assert.equal(component.lines[0].quantity, MAX_QUANTITY);
        component.setQuantity(line.uid, 0);
        assert.equal(component.lines[0].quantity, 1);
        delete component.line;
    });

    it('el encabezado muestra cuántos lleva la orden y su importe, también plegado', () => {
        const component = pos();
        assert.equal(inSection(component, 'sweet', 'standaloneHeader'), 'Endulzados · +$10.00 c/u');

        tap(component, 'sweet', 20);
        tap(component, 'sweet', 20);
        tap(component, 'sweet', 21);
        tap(component, 'healthy', 22);

        assert.equal(inSection(component, 'sweet', 'standaloneOpen'), false);
        assert.equal(inSection(component, 'sweet', 'standaloneHeader'), 'Endulzados · 3 · +$30.00');
        assert.equal(inSection(component, 'healthy', 'standaloneHeader'), 'Sanísimos · 1 · +$15.00');
    });
});

describe('orden mixta y envío', () => {
    it('se mezcla con helados y productos fijos y envía cada línea con su tipo', () => {
        const component = pos();
        tap(component, 'healthy', 21);
        tap(component, 'healthy', 21);
        component.tabId = 2;
        withFixed(component, 10);
        component.tabId = 1;
        component.addLine();

        const { lines } = component.payload();
        assert.deepEqual(lines[0], { kind: 'topping', topping_id: 21, category: 'healthy', quantity: 2, note: null });
        assert.deepEqual(lines[1], { kind: 'fixed', product_id: 10, quantity: 1, note: null });
        assert.equal(lines[2].kind, 'ice_cream');
        assert.equal(component.subtotalCents, 3000 + 3500 + 8000);
    });

    it('al iniciar una orden nueva se repliegan las secciones y se vacía la orden', () => {
        const component = pos();
        inSection(component, 'sweet', 'toggleStandalone');
        inSection(component, 'healthy', 'toggleStandalone');
        tap(component, 'sweet', 20);

        component.resetOrder();

        assert.deepEqual(component.openStandalone, []);
        assert.deepEqual(component.lines, []);
        assert.equal(inSection(component, 'sweet', 'standaloneHeader'), 'Endulzados · +$10.00 c/u');
    });

    it('standaloneLine calcula importe y detalle', () => {
        assert.deepEqual(standaloneLine({ uid: 1, toppingId: 21, category: 'sweet', name: 'Kiwi', extraLabel: 'extra endulzado', unitCents: 1000, quantity: 3 }), {
            uid: 1, kind: 'topping', toppingId: 21, category: 'sweet', name: 'Kiwi', extraLabel: 'extra endulzado',
            unitCents: 1000, quantity: 3, cents: 3000, title: 'Kiwi (extra endulzado)', details: '3 x $10.00',
        });
    });
});

function withFixed(component, productId) {
    component.fixedProduct = component.currentTab.products.find((product) => product.id === productId);
    component.addFixed();
    delete component.fixedProduct;
}
