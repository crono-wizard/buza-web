/**
 * Reactividad real de Alpine (@alpinejs/csp) para las pruebas en Node, sin
 * jsdom: el módulo solo necesita estos globales al cargarse. Envolver un
 * componente con reactive() reproduce lo que pasa en el navegador: "this" es
 * un proxy y las propiedades que guardan objetos se leen como proxies (un
 * objeto guardado nunca es === al que se lee de vuelta).
 */
globalThis.window ??= globalThis;
globalThis.document ??= {
    addEventListener() {},
    removeEventListener() {},
    querySelectorAll: () => [],
    createElement: () => ({}),
};
globalThis.Element ??= class {};
globalThis.HTMLElement ??= globalThis.Element;
globalThis.Node ??= class {};
globalThis.MutationObserver ??= class {
    observe() {}
    disconnect() {}
    takeRecords() {
        return [];
    }
};

const { default: Alpine } = await import('@alpinejs/csp/dist/module.esm.js'); // el build que usa Vite ("module")

/** El componente tal como lo ve Blade: dentro del proxy reactivo de Alpine. */
export function reactive(component) {
    return Alpine.reactive(component);
}
