/**
 * Extras en el POS (POS-02, P-46): las dos categorías en toda modalidad con
 * toppings, secciones plegables con cuántos extras lleva y su importe,
 * cambio de modalidad y reinicio al iniciar una orden nueva.
 * Ejecutar: npm run test:js
 */
import assert from 'node:assert/strict';
import { describe, it } from 'node:test';

import posOrder from '../../resources/js/components/posOrder.js';

const BOTH = ['sweet', 'healthy'];

function pos() {
    const component = posOrder();
    Object.assign(component, {
        tabs: [{ id: 1, name: 'Helados', kind: 'ice_cream', products: [] }],
        tabId: 1,
        products: [{ id: 1, name: 'Natural' }],
        sizes: [{ id: 5, name: 'Grande', prices: {
            none: { price: '80.00', included: 0 },
            sweet: { price: '105.00', included: 3 },
            healthy: { price: '115.00', included: 2 },
            mixed: { price: '115.00', included: 2 },
        } }],
        modes: [
            { value: 'none', label: 'Sin toppings', categories: [], extras: [] },
            { value: 'sweet', label: 'Endulzados', categories: ['sweet'], extras: BOTH },
            { value: 'healthy', label: 'Sanísimos', categories: ['healthy'], extras: BOTH },
            { value: 'mixed', label: 'Mixto', categories: BOTH, extras: BOTH },
        ],
        categories: [
            { code: 'sweet', name: 'Endulzados', extraPrice: '10.00' },
            { code: 'healthy', name: 'Sanísimos', extraPrice: '15.00' },
        ],
        toppings: [
            { id: 20, name: 'Nuez', categories: ['sweet'] },
            { id: 21, name: 'Granola', categories: ['healthy'] },
        ],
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

function category(component, code) {
    return component.extraCategories.find((item) => item.code === code);
}

function selectMode(component, value) {
    withLoop(component, 'modeOption', component.modes.find((mode) => mode.value === value), 'selectMode');
}

function addExtra(component, code, toppingId) {
    component.category = category(component, code);
    component.topping = component.toppings.find((topping) => topping.id === toppingId);
    component.addExtra();
    delete component.category;
    delete component.topping;
}

function header(component, code) {
    return withLoop(component, 'category', category(component, code), 'extraHeader');
}

function isOpen(component, code) {
    return withLoop(component, 'category', category(component, code), 'extrasOpen');
}

function toggle(component, code) {
    withLoop(component, 'category', category(component, code), 'toggleExtras');
}

describe('categorías de extras por modalidad', () => {
    it('muestra las dos categorías en Endulzados, Sanísimos y Mixto', () => {
        const component = pos();
        for (const mode of ['sweet', 'healthy', 'mixed']) {
            selectMode(component, mode);
            assert.deepEqual(component.extraCategories.map((item) => item.code), BOTH, mode);
        }
    });

    it('no muestra extras en Sin toppings', () => {
        const component = pos();
        assert.deepEqual(component.extraCategories, []);
    });
});

describe('secciones plegables', () => {
    it('arrancan plegadas y se despliegan y pliegan cada una por su lado', () => {
        const component = pos();
        selectMode(component, 'sweet');

        assert.equal(isOpen(component, 'sweet'), false);
        assert.equal(isOpen(component, 'healthy'), false);
        assert.equal(withLoop(component, 'category', category(component, 'sweet'), 'extrasExpanded'), 'false');

        toggle(component, 'sweet');
        assert.equal(isOpen(component, 'sweet'), true);
        assert.equal(isOpen(component, 'healthy'), false);
        assert.equal(withLoop(component, 'category', category(component, 'sweet'), 'extrasExpanded'), 'true');
        assert.equal(withLoop(component, 'category', category(component, 'sweet'), 'extrasChevronClass'), 'rotate-180');

        toggle(component, 'healthy');
        toggle(component, 'sweet');
        assert.equal(isOpen(component, 'sweet'), false);
        assert.equal(isOpen(component, 'healthy'), true);
    });

    it('el encabezado muestra cuántos extras lleva y su importe, también plegado', () => {
        const component = pos();
        selectMode(component, 'sweet');

        assert.equal(header(component, 'sweet'), 'Extra endulzados · +$10.00 c/u');
        assert.equal(header(component, 'healthy'), 'Extra sanísimos · +$15.00 c/u');

        addExtra(component, 'sweet', 20);
        addExtra(component, 'sweet', 20);
        addExtra(component, 'healthy', 21);

        assert.equal(isOpen(component, 'sweet'), false);
        assert.equal(header(component, 'sweet'), 'Extra endulzados · 2 · +$20.00');
        assert.equal(header(component, 'healthy'), 'Extra sanísimos · 1 · +$15.00');
        assert.equal(component.draftCents, 10500 + 2000 + 1500);

        withLoop(component, 'extra', component.extrasList[0], 'removeExtra');
        assert.equal(header(component, 'sweet'), 'Extra endulzados · 1 · +$10.00');
    });

    it('se repliegan al iniciar una orden nueva', () => {
        const component = pos();
        selectMode(component, 'mixed');
        toggle(component, 'sweet');
        toggle(component, 'healthy');
        addExtra(component, 'sweet', 20);

        component.resetOrder();

        assert.deepEqual(component.openExtras, []);
        assert.deepEqual(component.extras, []);
        selectMode(component, 'sweet');
        assert.equal(isOpen(component, 'sweet'), false);
        assert.equal(isOpen(component, 'healthy'), false);
    });

    it('agregar una línea no cambia lo que está desplegado', () => {
        const component = pos();
        selectMode(component, 'sweet');
        toggle(component, 'healthy');
        addExtra(component, 'healthy', 21);

        component.addLine();

        assert.equal(component.lines.length, 1);
        assert.deepEqual(component.openExtras, ['healthy']);
    });
});

describe('cambio de modalidad', () => {
    it('conserva los extras entre modalidades con toppings, sin aviso', () => {
        const component = pos();
        selectMode(component, 'sweet');
        addExtra(component, 'sweet', 20);
        addExtra(component, 'healthy', 21);
        component.included = [20];

        selectMode(component, 'healthy');
        assert.deepEqual(component.extras, [{ toppingId: 20, category: 'sweet' }, { toppingId: 21, category: 'healthy' }]);
        assert.deepEqual(component.included, []);
        assert.equal(component.hasModeNotice, false);

        selectMode(component, 'mixed');
        assert.equal(component.extras.length, 2);
        assert.equal(component.draftCents, 11500 + 1000 + 1500);
    });

    it('quita los extras al pasar a Sin toppings y avisa', () => {
        const component = pos();
        selectMode(component, 'mixed');
        addExtra(component, 'sweet', 20);

        selectMode(component, 'none');
        assert.deepEqual(component.extras, []);
        assert.equal(component.hasModeNotice, true);
        assert.equal(component.modeNotice, 'Se quitaron los extras: Sin toppings no lleva extras');
        assert.equal(component.draftCents, 8000);

        // El aviso desaparece al volver a elegir modalidad o al agregar la línea.
        selectMode(component, 'sweet');
        assert.equal(component.hasModeNotice, false);
        selectMode(component, 'none');
        assert.equal(component.hasModeNotice, false, 'sin extras que quitar no hay aviso');
    });

    it('el aviso se limpia al agregar la línea', () => {
        const component = pos();
        selectMode(component, 'sweet');
        addExtra(component, 'sweet', 20);
        selectMode(component, 'none');

        component.addLine();
        assert.equal(component.hasModeNotice, false);
    });
});
