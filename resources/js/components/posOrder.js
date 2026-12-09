/**
 * Punto de venta (POS-02..12): pestañas por categoría (Helados se arma por
 * tamaño y toppings; las demás agregan productos de precio fijo con cantidad;
 * "Toppings" vende toppings sueltos al precio de extra de su categoría, P-47),
 * desglose en vivo con los precios de la sucursal y envío de la venta.
 * Un producto sin precio en la sucursal se muestra "Sin precio" y no se vende. Los importes que se muestran
 * aquí son solo informativos: el servidor recalcula todo al confirmar.
 *
 * Datos iniciales en <script type="application/json" id="pos-data">; el token
 * CSRF en data-csrf. Dinero siempre en centavos enteros (nunca float).
 * Los métodos usados dentro de x-for leen la variable del ciclo con this
 * (this.product, this.topping...): build CSP de Alpine, sin expresiones inline.
 */

import { currentDriver, fetchCashCopy, pauseBetweenCopies, print, printPayload, recordCashCopy } from '../printing/index.js';

const MONEY = /^\d{1,8}(\.\d{1,2})?$/;

/** "85" / "85.5" / "85.50" → 8550; cualquier otra cosa → null. */
export function parseCents(value) {
    const text = String(value ?? '').trim();
    if (!MONEY.test(text)) {
        return null;
    }
    const [pesos, cents = ''] = text.split('.');
    return Number(pesos) * 100 + Number(cents.padEnd(2, '0'));
}

export function formatCents(cents) {
    const sign = cents < 0 ? '-' : '';
    const abs = Math.abs(cents);
    const pesos = Math.floor(abs / 100).toLocaleString('en-US');
    return `${sign}$${pesos}.${String(abs % 100).padStart(2, '0')}`;
}

/** Misma regla que DiscountCalculator::total (pesos enteros, mitad hacia arriba). */
export function discountCents(type, value, subtotal) {
    if (type === 'none') {
        return 0;
    }
    const parsed = parseCents(value);
    if (parsed === null) {
        return null;
    }
    if (type === 'percent') {
        if (parsed > 10000) {
            return null;
        }
        return Math.min(Math.floor((subtotal * parsed + 500000) / 1000000) * 100, subtotal);
    }
    if (parsed > subtotal) {
        return null;
    }
    return Math.min(Math.floor((parsed + 50) / 100) * 100, subtotal);
}

export const MAX_QUANTITY = 99;

/** Línea de producto fijo: el importe es precio × cantidad (P-42). */
export function fixedLine({ uid, productId, name, unitCents, quantity }) {
    return {
        uid,
        kind: 'fixed',
        productId,
        name,
        unitCents,
        quantity,
        cents: unitCents * quantity,
        title: name,
        details: quantity > 1 ? `${quantity} x ${formatCents(unitCents)}` : '',
    };
}

/**
 * Línea de topping suelto (P-47): precio de extra de la categoría donde se
 * tocó × cantidad. "Kiwi (extra endulzado)".
 */
export function standaloneLine({ uid, toppingId, category, name, extraLabel, unitCents, quantity }) {
    return {
        uid,
        kind: 'topping',
        toppingId,
        category,
        name,
        extraLabel,
        unitCents,
        quantity,
        cents: unitCents * quantity,
        title: `${name} (${extraLabel})`,
        details: quantity > 1 ? `${quantity} x ${formatCents(unitCents)}` : '',
    };
}

/** Recalcula una línea vendida por cantidad (producto fijo o topping suelto). */
function withQuantity(line, quantity) {
    return line.kind === 'topping' ? standaloneLine({ ...line, quantity }) : fixedLine({ ...line, quantity });
}

const SELECTED = 'border-buza-blue bg-buza-blue text-white';
const IDLE = 'border-slate-300 bg-white text-slate-800 hover:bg-slate-50';
const DISABLED = 'border-slate-200 bg-slate-100 text-slate-400';

export default () => ({
    tabs: [],
    tabId: null,
    products: [],
    sizes: [],
    modes: [],
    categories: [],
    toppings: [],
    discountCap: null,
    storeUrl: '',
    csrf: '',
    idempotencyKey: '',
    nextFolio: '',

    productId: null,
    sizeId: null,
    mode: 'none',
    included: [],
    extras: [],
    /** Categorías de extras desplegadas; plegadas por defecto y al iniciar una orden nueva. */
    openExtras: [],
    /** Aviso breve al cambiar de modalidad (p. ej. extras quitados). */
    modeNotice: '',
    /** Secciones desplegadas de la pestaña Toppings (P-47); plegadas por defecto y al iniciar una orden nueva. */
    openStandalone: [],
    note: '',

    lines: [],
    lineSeq: 0,

    discountType: 'none',
    discountValue: '',
    discountReason: '',
    paymentMethod: 'cash',
    cashReceived: '',
    mixedCash: '',

    submitting: false,
    errors: [],
    result: null,
    printing: false,
    printError: '',
    printJob: 0,
    lastSale: null,
    // Pausa entre ticket y copia de caja (P-48): venta en pausa, copia ya recibida del servidor.
    // Las ventas se comparan por folio: Alpine devuelve proxies, nunca el mismo objeto.
    copySale: null,
    copyPayload: null,
    copyBusy: false,
    copyError: '',
    // Copia pendiente tras una recarga: se pide de nuevo al servidor.
    copyLoading: false,
    copyLoadError: '',

    discountOptions: [
        { value: 'none', label: 'Sin descuento' },
        { value: 'percent', label: 'Porcentaje' },
        { value: 'amount', label: 'Monto' },
    ],
    paymentOptions: [
        { value: 'cash', label: 'Efectivo' },
        { value: 'card', label: 'Tarjeta' },
        { value: 'mixed', label: 'Pago mixto' },
    ],

    init() {
        const data = JSON.parse(document.getElementById('pos-data').textContent);
        Object.assign(this, {
            tabs: data.tabs ?? [],
            products: data.products,
            sizes: data.sizes,
            modes: data.modes,
            categories: data.categories,
            toppings: data.toppings,
            discountCap: data.discountCap,
            storeUrl: data.storeUrl,
            idempotencyKey: data.idempotencyKey,
            nextFolio: data.nextFolio,
        });
        this.csrf = this.$el.dataset.csrf;
        this.tabId = this.tabs[0]?.id ?? null;
        this.resetDraft();
        if (data.pendingCopy) {
            this.resumeCopy(data.pendingCopy);
        }
    },

    // ----- Pestañas por categoría (POS-12) -----

    get currentTab() {
        return this.tabs.find((tab) => tab.id === this.tabId) ?? null;
    },

    get isIceCreamTab() {
        return this.currentTab?.kind === 'ice_cream';
    },

    get isFixedTab() {
        return this.currentTab?.kind === 'fixed';
    },

    get isToppingsTab() {
        return this.currentTab?.kind === 'toppings';
    },

    get hasTabs() {
        return this.tabs.length > 1;
    },

    get fixedProducts() {
        return this.isFixedTab ? this.currentTab.products : [];
    },

    selectTab() {
        this.tabId = this.tabOption.id;
    },

    tabClass() {
        return this.tabOption.id === this.tabId ? SELECTED : IDLE;
    },

    tabSelected() {
        return this.tabOption.id === this.tabId ? 'true' : 'false';
    },

    // ----- Productos de precio fijo -----

    fixedPriceText() {
        return this.fixedProduct.price === null ? 'Sin precio' : formatCents(parseCents(this.fixedProduct.price));
    },

    fixedUnavailable() {
        return this.fixedProduct.price === null;
    },

    fixedClass() {
        return this.fixedProduct.price === null ? DISABLED : IDLE;
    },

    /** Agrega una pieza; si el producto ya está en la orden, suma a su cantidad. */
    addFixed() {
        const product = this.fixedProduct;
        if (product.price === null) {
            return;
        }
        const existing = this.lines.find((line) => line.kind === 'fixed' && line.productId === product.id);
        if (existing) {
            this.setQuantity(existing.uid, existing.quantity + 1);
        } else {
            this.lineSeq += 1;
            const unitCents = parseCents(product.price);
            this.lines = [...this.lines, fixedLine({ uid: this.lineSeq, productId: product.id, name: product.name, unitCents, quantity: 1 })];
        }
        this.errors = [];
    },

    setQuantity(uid, quantity) {
        const value = Math.min(Math.max(quantity, 1), MAX_QUANTITY);
        this.lines = this.lines.map((line) => (line.uid === uid ? withQuantity(line, value) : line));
    },

    incrementLine() {
        this.setQuantity(this.line.uid, this.line.quantity + 1);
    },

    decrementLine() {
        this.setQuantity(this.line.uid, this.line.quantity - 1);
    },

    /** Producto fijo o topping suelto: se ajusta la cantidad en la orden. */
    isQuantityLine() {
        return this.line.kind === 'fixed' || this.line.kind === 'topping';
    },

    // ----- Toppings sueltos (P-47), dentro del x-for de standaloneSections -----

    /** Endulzados y Sanísimos con sus toppings; sin precio de extra ($0) no se venden sueltos. */
    get standaloneSections() {
        return this.categories.map((category) => ({
            ...category,
            unitCents: parseCents(category.extraPrice) ?? 0,
            sellable: category.standalone === true,
            toppings: this.toppings.filter((topping) => topping.categories.includes(category.code)),
        }));
    },

    standaloneLinesOf(code) {
        return this.lines.filter((line) => line.kind === 'topping' && line.category === code);
    },

    /** "Endulzados · 3 · +$30.00", "Endulzados · +$10.00 c/u" o "Sanísimos · Sin precio". */
    standaloneHeader() {
        const section = this.section;
        if (!section.sellable) {
            return `${section.name} · Sin precio`;
        }
        const lines = this.standaloneLinesOf(section.code);
        const count = lines.reduce((sum, line) => sum + line.quantity, 0);
        const cents = lines.reduce((sum, line) => sum + line.cents, 0);
        return count === 0 ? `${section.name} · +${formatCents(section.unitCents)} c/u` : `${section.name} · ${count} · +${formatCents(cents)}`;
    },

    standaloneDisabled() {
        return !this.section.sellable;
    },

    toggleStandalone() {
        const code = this.section.code;
        if (!this.section.sellable) {
            return;
        }
        this.openStandalone = this.openStandalone.includes(code)
            ? this.openStandalone.filter((other) => other !== code)
            : [...this.openStandalone, code];
    },

    standaloneOpen() {
        return this.section.sellable && this.openStandalone.includes(this.section.code);
    },

    standaloneExpanded() {
        return this.standaloneOpen() ? 'true' : 'false';
    },

    standalonePanelId() {
        return `standalone-${this.section.code}`;
    },

    standaloneChevronClass() {
        return this.standaloneOpen() ? 'rotate-180' : '';
    },

    /** Agrega una pieza del topping en la categoría de la sección; si ya está, suma (máx. 99). */
    addStandalone() {
        const section = this.section;
        const topping = this.topping;
        if (!section.sellable) {
            return;
        }
        const existing = this.lines.find((line) => line.kind === 'topping' && line.toppingId === topping.id && line.category === section.code);
        if (existing) {
            this.setQuantity(existing.uid, existing.quantity + 1);
        } else {
            this.lineSeq += 1;
            this.lines = [...this.lines, standaloneLine({
                uid: this.lineSeq,
                toppingId: topping.id,
                category: section.code,
                name: topping.name,
                extraLabel: section.extraLabel,
                unitCents: section.unitCents,
                quantity: 1,
            })];
        }
        this.errors = [];
    },

    cannotDecrement() {
        return this.line.quantity <= 1;
    },

    cannotIncrement() {
        return this.line.quantity >= MAX_QUANTITY;
    },

    lineQuantityText() {
        return String(this.line.quantity);
    },

    // ----- Línea en armado -----

    resetDraft() {
        this.productId = this.products[0]?.id ?? null;
        this.sizeId = this.sizes[0]?.id ?? null;
        this.mode = 'none';
        this.included = [];
        this.extras = [];
        this.note = '';
        this.modeNotice = '';
    },

    get size() {
        return this.sizes.find((size) => size.id === this.sizeId) ?? null;
    },

    get modeData() {
        return this.modes.find((mode) => mode.value === this.mode);
    },

    get allowsToppings() {
        return this.mode !== 'none';
    },

    get price() {
        return this.size?.prices[this.mode] ?? null;
    },

    get includedLimit() {
        return this.allowsToppings ? (this.price?.included ?? 0) : 0;
    },

    get includedText() {
        return `${this.included.length} de ${this.includedLimit} incluidos`;
    },

    /** Toppings de la modalidad, una sola vez aunque estén en ambas categorías (HU-05 CA3). */
    get modeToppings() {
        const codes = this.modeData?.categories ?? [];
        return this.toppings.filter((topping) => topping.categories.some((code) => codes.includes(code)));
    },

    /** P-46: las dos categorías de extras en toda modalidad con toppings; "Sin toppings" no lleva extras. */
    get extraCategories() {
        const codes = this.modeData?.extras ?? [];
        return this.categories
            .filter((category) => codes.includes(category.code))
            .map((category) => ({
                ...category,
                toppings: this.toppings.filter((topping) => topping.categories.includes(category.code)),
            }));
    },

    get extrasList() {
        return this.extras.map((extra, index) => ({ ...extra, index, label: `${this.toppingName(extra.toppingId)} (${this.categoryName(extra.category)})` }));
    },

    get draftCents() {
        if (!this.price) {
            return 0;
        }
        return parseCents(this.price.price) + this.extras.reduce((sum, extra) => sum + this.extraPriceCents(extra.category), 0);
    },

    get draftText() {
        return formatCents(this.draftCents);
    },

    get cannotAddLine() {
        return !this.canAddLine;
    },

    get canAddLine() {
        return this.productId !== null && this.price !== null && this.included.length <= this.includedLimit;
    },

    selectProduct() {
        this.productId = this.product.id;
    },

    productClass() {
        return this.product.id === this.productId ? SELECTED : IDLE;
    },

    selectSize() {
        this.sizeId = this.sizeOption.id;
        this.included = this.included.slice(0, this.includedLimit);
    },

    sizeClass() {
        return this.sizeOption.id === this.sizeId ? SELECTED : IDLE;
    },

    sizePriceText() {
        const price = this.sizeOption.prices[this.mode];
        return price ? formatCents(parseCents(price.price)) : '';
    },

    /**
     * Los incluidos dependen de la modalidad y se limpian; los extras se
     * conservan si la nueva modalidad los admite y, si no, se quitan con aviso.
     */
    selectMode() {
        if (this.modeOption.value === this.mode) {
            return;
        }
        this.mode = this.modeOption.value;
        this.included = [];
        const allowed = this.modeData?.extras ?? [];
        const kept = this.extras.filter((extra) => allowed.includes(extra.category));
        this.modeNotice = kept.length < this.extras.length ? `Se quitaron los extras: ${this.modeData.label} no lleva extras` : '';
        this.extras = kept;
    },

    get hasModeNotice() {
        return this.modeNotice !== '';
    },

    modeClass() {
        return this.modeOption.value === this.mode ? SELECTED : IDLE;
    },

    toggleIncluded() {
        const id = this.topping.id;
        if (this.included.includes(id)) {
            this.included = this.included.filter((other) => other !== id);
        } else if (this.included.length < this.includedLimit) {
            this.included = [...this.included, id];
        }
    },

    includedClass() {
        if (this.included.includes(this.topping.id)) {
            return SELECTED;
        }
        return this.included.length >= this.includedLimit ? DISABLED : IDLE;
    },

    /** POS-02: cada extra cobrado lleva su topping. */
    addExtra() {
        const count = this.extras.filter((extra) => extra.category === this.category.code).length;
        if (count < 10) {
            this.extras = [...this.extras, { toppingId: this.topping.id, category: this.category.code }];
        }
    },

    removeExtra() {
        this.extras = this.extras.filter((extra, index) => index !== this.extra.index);
    },

    // ----- Secciones de extras plegables (dentro del x-for de extraCategories) -----

    /** "Extra Endulzados · 2 · +$20.00", o el precio unitario si aún no lleva. */
    extraHeader() {
        const code = this.category.code;
        const unit = this.extraPriceCents(code);
        const count = this.extras.filter((extra) => extra.category === code).length;
        const title = `Extra ${this.category.name.toLowerCase()}`;
        return count === 0 ? `${title} · +${formatCents(unit)} c/u` : `${title} · ${count} · +${formatCents(unit * count)}`;
    },

    toggleExtras() {
        const code = this.category.code;
        this.openExtras = this.openExtras.includes(code) ? this.openExtras.filter((other) => other !== code) : [...this.openExtras, code];
    },

    extrasOpen() {
        return this.openExtras.includes(this.category.code);
    },

    extrasExpanded() {
        return this.extrasOpen() ? 'true' : 'false';
    },

    extrasPanelId() {
        return `extras-${this.category.code}`;
    },

    extrasChevronClass() {
        return this.extrasOpen() ? 'rotate-180' : '';
    },

    addLine() {
        if (!this.canAddLine) {
            return;
        }
        this.lineSeq += 1;
        const product = this.products.find((item) => item.id === this.productId);
        this.lines = [...this.lines, {
            uid: this.lineSeq,
            kind: 'ice_cream',
            quantity: 1,
            productId: this.productId,
            sizeId: this.sizeId,
            mode: this.mode,
            included: [...this.included],
            extras: this.extras.map((extra) => ({ ...extra })),
            note: this.note.trim(),
            cents: this.draftCents,
            title: `${product.name} ${this.size.name} · ${this.modeData.label}`,
            details: this.lineDetails(),
        }];
        this.resetDraft();
        this.errors = [];
    },

    lineDetails() {
        const parts = [];
        if (this.included.length) {
            parts.push(`Incluidos: ${this.included.map((id) => this.toppingName(id)).join(', ')}`);
        }
        this.extras.forEach((extra) => parts.push(`Extra ${this.toppingName(extra.toppingId)}`));
        if (this.note.trim()) {
            parts.push(`Nota: ${this.note.trim()}`);
        }
        return parts.join(' · ');
    },

    // ----- Orden -----

    get hasLines() {
        return this.lines.length > 0;
    },

    get emptyOrder() {
        return this.lines.length === 0;
    },

    lineText() {
        return formatCents(this.line.cents);
    },

    removeLine() {
        this.lines = this.lines.filter((line) => line.uid !== this.line.uid);
    },

    cancelOrder() {
        if (this.hasLines && window.confirm('¿Cancelar la orden? Se quitará todo lo agregado.')) {
            this.resetOrder();
        }
    },

    resetOrder() {
        this.lines = [];
        this.discountType = 'none';
        this.discountValue = '';
        this.discountReason = '';
        this.paymentMethod = 'cash';
        this.cashReceived = '';
        this.mixedCash = '';
        this.errors = [];
        this.openExtras = [];
        this.openStandalone = [];
        this.resetDraft();
    },

    get subtotalCents() {
        return this.lines.reduce((sum, line) => sum + line.cents, 0);
    },

    get discountCentsValue() {
        return discountCents(this.discountType, this.discountValue, this.subtotalCents);
    },

    get capCents() {
        return this.discountCap === null ? null : Math.floor((this.subtotalCents * this.discountCap) / 10000) * 100;
    },

    get discountProblem() {
        if (this.discountType === 'none') {
            return '';
        }
        if (this.discountCentsValue === null) {
            return this.discountType === 'percent' ? 'Escribe un porcentaje de 0 a 100.' : 'Escribe un monto que no pase del subtotal.';
        }
        if (this.capCents !== null && this.discountCentsValue > this.capCents) {
            return `El descuento máximo es ${this.discountCap} % (${formatCents(this.capCents)}).`;
        }
        if (this.discountReason.trim() === '') {
            return 'Escribe el motivo del descuento.';
        }
        return '';
    },

    get hasDiscount() {
        return this.discountType !== 'none';
    },

    get totalCents() {
        return this.subtotalCents - (this.discountCentsValue ?? 0);
    },

    get subtotalText() {
        return formatCents(this.subtotalCents);
    },

    get discountText() {
        return `−${formatCents(this.discountCentsValue ?? 0)}`;
    },

    get totalText() {
        return formatCents(this.totalCents);
    },

    selectDiscount() {
        this.discountType = this.option.value;
    },

    discountClass() {
        return this.option.value === this.discountType ? SELECTED : IDLE;
    },

    selectPayment() {
        this.paymentMethod = this.option.value;
    },

    paymentClass() {
        return this.option.value === this.paymentMethod ? SELECTED : IDLE;
    },

    get isCash() {
        return this.paymentMethod === 'cash';
    },

    get isMixed() {
        return this.paymentMethod === 'mixed';
    },

    get takesCash() {
        return this.paymentMethod !== 'card';
    },

    /** Parte en efectivo: todo el total, o lo tecleado en pago mixto. */
    get cashCents() {
        return this.isMixed ? parseCents(this.mixedCash) : this.totalCents;
    },

    get cardCents() {
        if (this.paymentMethod === 'card') {
            return this.totalCents;
        }
        return this.isMixed && this.cashCents !== null ? this.totalCents - this.cashCents : 0;
    },

    get cardText() {
        return formatCents(this.cardCents);
    },

    get changeText() {
        const received = parseCents(this.cashReceived);
        if (received === null || this.cashCents === null || received < this.cashCents) {
            return '';
        }
        return `Cambio: ${formatCents(received - this.cashCents)}`;
    },

    get paymentProblem() {
        if (this.isMixed && (this.cashCents === null || this.cashCents <= 0 || this.cardCents <= 0)) {
            return 'En pago mixto el efectivo debe ser mayor a 0 y menor al total.';
        }
        const received = this.cashReceived.trim() === '' ? null : parseCents(this.cashReceived);
        if (this.cashReceived.trim() !== '' && (received === null || received < (this.cashCents ?? 0))) {
            return 'El efectivo recibido no alcanza.';
        }
        return '';
    },

    get canCharge() {
        return this.hasLines && !this.submitting && this.discountProblem === '' && this.paymentProblem === '';
    },

    get cannotCharge() {
        return !this.canCharge;
    },

    get chargeText() {
        return this.submitting ? 'Registrando…' : `Cobrar ${this.totalText}`;
    },

    // ----- Envío (POS-07, POS-09) -----

    payload() {
        return {
            idempotency_key: this.idempotencyKey,
            lines: this.lines.map((line) => (line.kind === 'fixed' ? {
                kind: 'fixed',
                product_id: line.productId,
                quantity: line.quantity,
                note: null,
            } : line.kind === 'topping' ? {
                kind: 'topping',
                topping_id: line.toppingId,
                category: line.category,
                quantity: line.quantity,
                note: null,
            } : {
                kind: 'ice_cream',
                product_id: line.productId,
                size_id: line.sizeId,
                topping_mode: line.mode,
                included: line.included,
                extras: line.extras.map((extra) => ({ topping_id: extra.toppingId, category: extra.category })),
                note: line.note || null,
            })),
            discount_type: this.discountType,
            discount_value: this.hasDiscount ? this.discountValue.trim() : null,
            discount_reason: this.hasDiscount ? this.discountReason.trim() : null,
            payment_method: this.paymentMethod,
            cash_amount: this.isMixed ? this.mixedCash.trim() : null,
            card_amount: this.isMixed && this.cashCents !== null ? (this.cardCents / 100).toFixed(2) : null,
            cash_received: this.takesCash && this.cashReceived.trim() !== '' ? this.cashReceived.trim() : null,
        };
    },

    async charge() {
        if (!this.canCharge) {
            return;
        }
        this.submitting = true;
        this.errors = [];

        try {
            const response = await fetch(this.storeUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': this.csrf,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify(this.payload()),
            });
            const data = await response.json().catch(() => ({}));

            if (response.ok) {
                // Solo aquí cambia la clave: un reintento tras un error de red no duplica la venta.
                this.result = data;
                this.lastSale = { folio: data.folio, total: data.total, change: data.change };
                this.idempotencyKey = data.nextKey;
                this.nextFolio = data.nextFolio;
                this.resetOrder();
                // TIC-02: ticket cliente y copia de caja con el driver del dispositivo (POS-08: la venta ya quedó).
                // Sin await: la orden nueva ya está lista y el panel se cierra al terminar o fallar.
                this.printSale(data);
            } else if (response.status === 422) {
                this.errors = Object.values(data.errors ?? { error: [data.message] }).flat();
            } else if (response.status === 419) {
                this.errors = ['La sesión expiró. Recarga la página; la orden se perderá.'];
            } else {
                this.errors = ['No se pudo registrar la venta. Inténtalo de nuevo.'];
            }
        } catch {
            this.errors = ['Sin conexión. Revisa el internet e inténtalo de nuevo (la venta no se duplica).'];
        } finally {
            this.submitting = false;
        }
    },

    get hasErrors() {
        return this.errors.length > 0;
    },

    get resultFolio() {
        return this.result?.folio ?? '';
    },

    // ----- Impresión (TIC-02, HU-08, HU-09, P-48) -----

    /**
     * Imprime el original. Sin pausa: ticket cliente + copia de caja en un solo
     * envío. Con pausa: solo el ticket cliente; el servidor manda también la
     * copia (sin registrarla) y el panel espera "Imprimir copia" u "Omitir copia".
     * Al terminar o fallar cierra el panel: el POS queda listo para la siguiente
     * venta. Un error se muestra en el aviso de la última venta; se reimprime
     * desde Ventas. Cada impresión tiene su número: una anterior que termine
     * tarde no pisa el estado de la más reciente.
     */
    async printSale(sale) {
        const job = ++this.printJob;
        const pause = this.pauseEnabled();
        this.printing = true;
        this.printError = '';
        this.copySale = pause ? sale : null;
        this.copyPayload = null;
        try {
            const payload = await this.sendToPrinter(sale.printUrl, pause ? 'customer' : 'original', this.csrf);
            if (pause && payload?.copy && job === this.printJob) {
                this.copyPayload = payload.copy;
            }
        } catch (error) {
            if (job === this.printJob) {
                this.printError = `No se imprimió la venta ${sale.folio}. ${error.message ?? ''} Reimprímela desde Ventas.`.replace(/\s+/g, ' ');
            }
        } finally {
            if (job === this.printJob) {
                this.printing = false;
            }
            if (this.copyPayload === null) {
                this.endSale(sale);
            }
        }
    },

    /**
     * "Imprimir copia": la copia se manda al driver en este mismo click, antes
     * de cualquier await (Android solo abre el intent de RawBT con el gesto del
     * usuario); después se registra en print_logs.
     */
    printCopy() {
        if (!this.awaitingCopy || this.copyBusy) {
            return Promise.resolve();
        }
        const sale = this.copySale;
        const payload = this.copyPayload;
        this.copyBusy = true;
        this.copyError = '';
        let sent;
        try {
            sent = Promise.resolve(this.sendCopy(payload));
        } catch (error) {
            sent = Promise.reject(error);
        }
        return this.recordCopyAfter(sale, payload, sent);
    },

    async recordCopyAfter(sale, payload, sent) {
        try {
            await sent;
        } catch (error) {
            this.copyError = `No se imprimió la copia. ${error.message ?? ''}`.trim();
            this.copyBusy = false;
            return;
        }
        try {
            await this.recordCopy(sale.copyUrl, 'printed', payload.driver, this.csrf);
        } catch (error) {
            // 409: otra pestaña ya la registró; no hay nada que avisar.
            if (!error?.alreadyRecorded) {
                this.printError = `La copia de caja de la venta ${sale.folio} se imprimió pero no quedó registrada.`;
            }
        }
        this.endSale(sale);
    },

    /**
     * "Omitir copia": se registra la omisión; si falla, el panel sigue para
     * reintentar. También se ofrece si la copia no se pudo preparar tras una recarga.
     */
    async skipCopy() {
        if (!(this.awaitingCopy || this.copyLoadFailed) || this.copyBusy) {
            return;
        }
        const sale = this.copySale;
        this.copyBusy = true;
        this.copyError = '';
        try {
            await this.recordCopy(sale.copyUrl, 'skipped', this.copyPayload?.driver ?? this.deviceDriver(), this.csrf);
            this.endSale(sale);
        } catch (error) {
            if (error?.alreadyRecorded) {
                this.endSale(sale);
                return;
            }
            this.copyError = error.message || 'No se pudo registrar la omisión. Inténtalo de nuevo.';
            this.copyBusy = false;
        }
    },

    /**
     * Tras una recarga en la pausa (Chrome puede descartar la pestaña al abrir
     * RawBT), el servidor manda la venta con la copia pendiente: se vuelve a
     * mostrar el panel y se pide la copia con el driver de este dispositivo.
     */
    resumeCopy(pending) {
        this.result = pending;
        this.lastSale = { folio: pending.folio, total: pending.total, change: pending.change };
        this.copySale = pending;
        return this.loadCopy();
    },

    retryCopy() {
        if (!this.copyLoadFailed || this.copyBusy) {
            return Promise.resolve();
        }
        return this.loadCopy();
    },

    /** Pide la copia pendiente; si ya quedó registrada (409, otra pestaña), cierra el panel. */
    async loadCopy() {
        const job = ++this.printJob;
        const sale = this.copySale;
        this.copyPayload = null;
        this.copyLoading = true;
        this.copyLoadError = '';
        this.copyError = '';
        try {
            const payload = await this.fetchCopy(sale.copyPayloadUrl, this.csrf);
            if (job === this.printJob) {
                this.copyPayload = payload;
            }
        } catch (error) {
            if (job === this.printJob) {
                if (error?.alreadyRecorded) {
                    this.endSale(sale);
                } else {
                    this.copyLoadError = error?.message || 'No se pudo preparar la copia de caja.';
                }
            }
        } finally {
            if (job === this.printJob) {
                this.copyLoading = false;
            }
        }
    },

    isCopySale(sale) {
        return this.copySale !== null && this.copySale.folio === sale.folio;
    },

    /** Termina la impresión de una venta: cierra la pausa y el panel si siguen siendo de ella. */
    endSale(sale) {
        if (this.isCopySale(sale)) {
            this.copySale = null;
            this.copyPayload = null;
            this.copyBusy = false;
            this.copyError = '';
            this.copyLoading = false;
            this.copyLoadError = '';
        }
        if (this.result?.folio === sale.folio) {
            this.result = null;
        }
    },

    // Puntos de entrada de los drivers (resources/js/printing); se sustituyen en las pruebas.
    sendToPrinter(url, job, csrf) {
        return print(url, job, csrf);
    },

    sendCopy(payload) {
        return printPayload(payload);
    },

    recordCopy(url, outcome, driver, csrf) {
        return recordCashCopy(url, outcome, driver, csrf);
    },

    fetchCopy(url, csrf) {
        return fetchCashCopy(url, csrf);
    },

    deviceDriver() {
        return currentDriver();
    },

    pauseEnabled() {
        return pauseBetweenCopies();
    },

    get awaitingCopy() {
        return this.copyPayload !== null;
    },

    /** Con pausa no se cierra el panel a mano: la copia se imprime u omite. */
    get canCloseResult() {
        return this.copySale === null;
    },

    get hasCopyError() {
        return this.copyError !== '';
    },

    get copyLoadFailed() {
        return this.copyLoadError !== '';
    },

    get copyButtonText() {
        return this.copyBusy ? 'Un momento…' : 'Imprimir copia';
    },

    get hasPrintError() {
        return this.printError !== '';
    },

    get hasResult() {
        return this.result !== null;
    },

    get resultChangeText() {
        return this.result?.change ? `Cambio: ${formatCents(parseCents(this.result.change))}` : '';
    },

    get resultTotalText() {
        return this.result ? formatCents(parseCents(this.result.total)) : '';
    },

    get resultStatusText() {
        if (this.copyLoading) {
            return 'Preparando copia de caja…';
        }
        if (this.awaitingCopy) {
            return 'Corta el ticket y toca Imprimir copia';
        }
        if (!this.printing) {
            return '';
        }
        return this.copySale ? 'Imprimiendo ticket…' : 'Imprimiendo ticket y copia de caja…';
    },

    /** Cierra el panel sin esperar a la impresora; la impresión sigue su curso. Con pausa no aplica. */
    newSale() {
        if (this.canCloseResult) {
            this.result = null;
        }
    },

    get hasLastSale() {
        return this.lastSale !== null;
    },

    get lastSaleText() {
        if (!this.lastSale) {
            return '';
        }
        const change = this.lastSale.change ? ` · Cambio ${formatCents(parseCents(this.lastSale.change))}` : '';
        return `Última venta ${this.lastSale.folio} · ${formatCents(parseCents(this.lastSale.total))}${change}`;
    },

    dismissLastSale() {
        this.lastSale = null;
        this.printError = '';
    },

    // ----- Utilidades -----

    toppingName(id) {
        return this.toppings.find((topping) => topping.id === id)?.name ?? '';
    },

    categoryName(code) {
        return this.categories.find((category) => category.code === code)?.name ?? '';
    },

    extraPriceCents(code) {
        return parseCents(this.categories.find((category) => category.code === code)?.extraPrice) ?? 0;
    },
});
