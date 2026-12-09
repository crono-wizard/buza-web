@extends('layouts.app')

@section('title', 'Vender · BUZA Gestión')
@section('wide', true)

@section('page')
    <script type="application/json" id="pos-data">@json($posData)</script>

    @php
        $chip = 'inline-flex min-h-12 items-center justify-center rounded-xl border px-4 text-base font-semibold';
        $panel = 'rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200';
        $heading = 'text-sm font-semibold uppercase tracking-wide text-slate-500';
    @endphp

    <div x-data="posOrder" data-csrf="{{ csrf_token() }}" class="grid gap-6 lg:grid-cols-5">
        {{-- Pestañas por categoría (POS-12) y línea en armado (POS-02, POS-03) --}}
        <section class="space-y-4 lg:col-span-3" aria-label="Agregar a la orden">
            <div class="flex gap-2 overflow-x-auto pb-1" role="tablist" aria-label="Categorías" x-show="hasTabs" x-cloak>
                <template x-for="tabOption in tabs" :key="tabOption.id">
                    <button type="button" role="tab" class="{{ $chip }} shrink-0" x-bind:class="tabClass" x-bind:aria-selected="tabSelected"
                        x-on:click="selectTab" x-text="tabOption.name"></button>
                </template>
            </div>

            <div class="{{ $panel }}" x-show="isFixedTab" x-cloak>
                <h2 class="{{ $heading }}">Productos</h2>
                <div class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-3">
                    <template x-for="fixedProduct in fixedProducts" :key="fixedProduct.id">
                        <button type="button" class="{{ $chip }} min-h-16 flex-col py-2 text-center" x-bind:class="fixedClass"
                            x-bind:disabled="fixedUnavailable" x-on:click="addFixed">
                            <span class="break-words" x-text="fixedProduct.name"></span>
                            <span class="text-sm font-normal" x-text="fixedPriceText"></span>
                        </button>
                    </template>
                </div>
                <p class="mt-3 text-sm text-slate-600">Toca un producto para agregar una pieza; la cantidad se ajusta en la orden.</p>
            </div>

            {{-- P-47: toppings sueltos al precio de extra de la categoría; secciones plegables como las de extras (P-46). --}}
            <div class="{{ $panel }}" x-show="isToppingsTab" x-cloak>
                <h2 class="{{ $heading }}">Toppings sueltos</h2>
                <template x-for="section in standaloneSections" :key="section.code">
                    <div class="mt-3 rounded-xl border border-slate-200">
                        <button type="button" class="flex min-h-14 w-full items-center justify-between gap-3 rounded-xl px-4 text-left text-base font-semibold text-slate-800 hover:bg-slate-50 disabled:cursor-not-allowed disabled:text-slate-400 disabled:hover:bg-white"
                            x-on:click="toggleStandalone" x-bind:disabled="standaloneDisabled" x-bind:aria-expanded="standaloneExpanded" x-bind:aria-controls="standalonePanelId">
                            <span x-text="standaloneHeader"></span>
                            <svg class="size-5 shrink-0 text-slate-500 transition-transform" x-bind:class="standaloneChevronClass" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                <path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 0 1 1.06.02L10 11.17l3.71-3.94a.75.75 0 1 1 1.08 1.04l-4.25 4.5a.75.75 0 0 1-1.08 0l-4.25-4.5a.75.75 0 0 1 .02-1.06Z" clip-rule="evenodd"/>
                            </svg>
                        </button>
                        <div class="flex flex-wrap gap-2 px-4 pb-4" x-bind:id="standalonePanelId" x-show="standaloneOpen" x-cloak>
                            <template x-for="topping in section.toppings" :key="topping.id">
                                <button type="button" class="{{ $chip }} border-slate-300 bg-white text-slate-800 hover:bg-slate-50" x-on:click="addStandalone" x-text="topping.name"></button>
                            </template>
                        </div>
                    </div>
                </template>
                <p class="mt-3 text-sm text-slate-600">Toca un topping para agregar una pieza; la cantidad se ajusta en la orden.</p>
            </div>

            <div class="space-y-4" x-show="isIceCreamTab">
                <div class="{{ $panel }}">
                    <h2 class="{{ $heading }}">Producto</h2>
                    <div class="mt-2 flex flex-wrap gap-2">
                        <template x-for="product in products" :key="product.id">
                            <button type="button" class="{{ $chip }}" x-bind:class="productClass" x-on:click="selectProduct" x-text="product.name"></button>
                        </template>
                    </div>

                    <h2 class="{{ $heading }} mt-4">Tamaño</h2>
                    <div class="mt-2 flex flex-wrap gap-2">
                        <template x-for="sizeOption in sizes" :key="sizeOption.id">
                            <button type="button" class="{{ $chip }} flex-col py-1" x-bind:class="sizeClass" x-on:click="selectSize">
                                <span x-text="sizeOption.name"></span>
                                <span class="text-sm font-normal" x-text="sizePriceText"></span>
                            </button>
                        </template>
                    </div>

                    <h2 class="{{ $heading }} mt-4">Modalidad</h2>
                    <div class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-4">
                        <template x-for="modeOption in modes" :key="modeOption.value">
                            <button type="button" class="{{ $chip }}" x-bind:class="modeClass" x-on:click="selectMode" x-text="modeOption.label"></button>
                        </template>
                    </div>
                    <p class="mt-3 rounded-lg bg-amber-50 px-4 py-2 text-base text-amber-900" role="status" x-show="hasModeNotice" x-text="modeNotice" x-cloak></p>
                </div>

                <div class="{{ $panel }}" x-show="allowsToppings" x-cloak>
                    <div class="flex items-center justify-between">
                        <h2 class="{{ $heading }}">Toppings incluidos</h2>
                        <span class="text-sm font-semibold text-slate-700" x-text="includedText"></span>
                    </div>
                    <div class="mt-2 flex flex-wrap gap-2">
                        <template x-for="topping in modeToppings" :key="topping.id">
                            <button type="button" class="{{ $chip }}" x-bind:class="includedClass" x-on:click="toggleIncluded" x-text="topping.name"></button>
                        </template>
                    </div>

                    {{-- Extras por categoría, plegados por defecto (P-46); el encabezado dice cuántos lleva y su importe. --}}
                    <template x-for="category in extraCategories" :key="category.code">
                        <div class="mt-4 rounded-xl border border-slate-200">
                            <button type="button" class="flex min-h-14 w-full items-center justify-between gap-3 rounded-xl px-4 text-left text-base font-semibold text-slate-800 hover:bg-slate-50"
                                x-on:click="toggleExtras" x-bind:aria-expanded="extrasExpanded" x-bind:aria-controls="extrasPanelId">
                                <span x-text="extraHeader"></span>
                                <svg class="size-5 shrink-0 text-slate-500 transition-transform" x-bind:class="extrasChevronClass" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                    <path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 0 1 1.06.02L10 11.17l3.71-3.94a.75.75 0 1 1 1.08 1.04l-4.25 4.5a.75.75 0 0 1-1.08 0l-4.25-4.5a.75.75 0 0 1 .02-1.06Z" clip-rule="evenodd"/>
                                </svg>
                            </button>
                            <div class="flex flex-wrap gap-2 px-4 pb-4" x-bind:id="extrasPanelId" x-show="extrasOpen" x-cloak>
                                <template x-for="topping in category.toppings" :key="topping.id">
                                    <button type="button" class="{{ $chip }} border-dashed border-slate-400 bg-white text-slate-800 hover:bg-slate-50"
                                        x-on:click="addExtra" x-text="topping.name"></button>
                                </template>
                            </div>
                        </div>
                    </template>

                    <ul class="mt-3 flex flex-wrap gap-2" aria-label="Extras cobrados">
                        <template x-for="extra in extrasList" :key="extra.index">
                            <li>
                                <button type="button" class="{{ $chip }} border-amber-300 bg-amber-50 text-amber-900" x-on:click="removeExtra">
                                    <span x-text="extra.label"></span>
                                    <span class="ml-2" aria-hidden="true">×</span>
                                    <span class="sr-only">Quitar extra</span>
                                </button>
                            </li>
                        </template>
                    </ul>
                </div>

                <div class="{{ $panel }} flex flex-wrap items-end gap-4">
                    <div class="min-w-48 flex-1">
                        <label for="line-note" class="{{ $heading }}">Nota</label>
                        <input id="line-note" type="text" maxlength="255" x-model="note" autocomplete="off"
                            class="mt-2 block w-full rounded-lg border border-slate-300 px-4 py-3 text-lg">
                    </div>
                    <button type="button" x-on:click="addLine" x-bind:disabled="cannotAddLine"
                        class="inline-flex min-h-14 items-center rounded-xl bg-buza-blue px-6 text-lg font-semibold text-white disabled:opacity-50">
                        <span>Agregar&nbsp;</span><span x-text="draftText"></span>
                    </button>
                </div>
            </div>
        </section>

        {{-- Orden, descuento y pago (POS-04..06) --}}
        <section class="space-y-4 lg:col-span-2" aria-label="Orden">
            <div class="{{ $panel }}">
                <div class="flex items-center justify-between">
                    <h2 class="text-lg font-semibold text-slate-900">Orden</h2>
                    <span class="text-sm text-slate-600">Próximo folio: <span x-text="nextFolio"></span></span>
                </div>

                <p class="mt-3 text-base text-slate-600" x-show="emptyOrder">Agrega un producto.</p>
                <ul class="mt-2 divide-y divide-slate-100">
                    <template x-for="line in lines" :key="line.uid">
                        <li class="flex flex-wrap items-start justify-between gap-3 py-2">
                            <div class="min-w-0 flex-1">
                                <p class="font-semibold break-words text-slate-900" x-text="line.title"></p>
                                <p class="text-sm text-slate-600" x-text="line.details"></p>
                            </div>
                            <div class="flex items-center gap-2">
                                <div class="flex items-center gap-1" x-show="isQuantityLine">
                                    <button type="button" x-on:click="decrementLine" x-bind:disabled="cannotDecrement"
                                        class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-lg border border-slate-300 text-lg text-slate-700 disabled:opacity-40">
                                        <span aria-hidden="true">−</span><span class="sr-only">Una pieza menos</span>
                                    </button>
                                    <span class="min-w-8 text-center text-lg font-semibold" x-text="lineQuantityText" aria-live="polite"></span>
                                    <button type="button" x-on:click="incrementLine" x-bind:disabled="cannotIncrement"
                                        class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-lg border border-slate-300 text-lg text-slate-700 disabled:opacity-40">
                                        <span aria-hidden="true">+</span><span class="sr-only">Una pieza más</span>
                                    </button>
                                </div>
                                <span class="font-semibold" x-text="lineText"></span>
                                <button type="button" x-on:click="removeLine"
                                    class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-lg border border-slate-300 text-slate-700">
                                    <span aria-hidden="true">×</span><span class="sr-only">Quitar</span>
                                </button>
                            </div>
                        </li>
                    </template>
                </ul>

                <dl class="mt-3 space-y-1 border-t border-slate-200 pt-3 text-base">
                    <div class="flex justify-between"><dt>Subtotal</dt><dd x-text="subtotalText"></dd></div>
                    <div class="flex justify-between" x-show="hasDiscount"><dt>Descuento</dt><dd x-text="discountText"></dd></div>
                    <div class="flex justify-between text-2xl font-bold"><dt>Total</dt><dd x-text="totalText"></dd></div>
                </dl>
            </div>

            <div class="{{ $panel }}">
                <h2 class="{{ $heading }}">Descuento</h2>
                <div class="mt-2 grid grid-cols-3 gap-2">
                    <template x-for="option in discountOptions" :key="option.value">
                        <button type="button" class="{{ $chip }} px-2 text-sm" x-bind:class="discountClass" x-on:click="selectDiscount" x-text="option.label"></button>
                    </template>
                </div>
                <div class="mt-3 grid grid-cols-2 gap-3" x-show="hasDiscount" x-cloak>
                    <div>
                        <label for="discount-value" class="text-sm font-medium text-slate-700">Valor</label>
                        <input id="discount-value" type="text" inputmode="decimal" x-model="discountValue" autocomplete="off"
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-3 text-lg">
                    </div>
                    <div>
                        <label for="discount-reason" class="text-sm font-medium text-slate-700">Motivo</label>
                        <input id="discount-reason" type="text" maxlength="255" x-model="discountReason" autocomplete="off"
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-3 text-lg">
                    </div>
                    <p class="col-span-2 text-sm text-red-700" x-text="discountProblem"></p>
                </div>
            </div>

            <div class="{{ $panel }}">
                <h2 class="{{ $heading }}">Pago</h2>
                <div class="mt-2 grid grid-cols-3 gap-2">
                    <template x-for="option in paymentOptions" :key="option.value">
                        <button type="button" class="{{ $chip }} px-2 text-sm" x-bind:class="paymentClass" x-on:click="selectPayment" x-text="option.label"></button>
                    </template>
                </div>
                <div class="mt-3 grid grid-cols-2 gap-3">
                    <div x-show="isMixed" x-cloak>
                        <label for="mixed-cash" class="text-sm font-medium text-slate-700">Efectivo</label>
                        <input id="mixed-cash" type="text" inputmode="decimal" x-model="mixedCash" autocomplete="off"
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-3 text-lg">
                        <p class="mt-1 text-sm text-slate-600"><span>Tarjeta: </span><span x-text="cardText"></span></p>
                    </div>
                    <div x-show="takesCash">
                        <label for="cash-received" class="text-sm font-medium text-slate-700">Recibido (opcional)</label>
                        <input id="cash-received" type="text" inputmode="decimal" x-model="cashReceived" autocomplete="off"
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-3 text-lg">
                        <p class="mt-1 text-base font-semibold text-slate-900" x-text="changeText"></p>
                    </div>
                </div>
                <p class="mt-2 text-sm text-red-700" x-text="paymentProblem"></p>
            </div>

            {{-- Última venta: folio, total y cambio; si la impresión falló, el aviso (no bloquea la venta siguiente). --}}
            <div class="rounded-lg bg-slate-100 px-4 py-3 text-base text-slate-800" x-show="hasLastSale" x-cloak role="status">
                <div class="flex items-start justify-between gap-3">
                    <p class="font-semibold" x-text="lastSaleText"></p>
                    <button type="button" x-on:click="dismissLastSale" class="text-sm text-slate-600 underline">Ocultar</button>
                </div>
                <p class="mt-2 text-red-800" x-show="hasPrintError" x-cloak x-text="printError" role="alert"></p>
                <a href="{{ route('pos.sales.index') }}" class="mt-1 inline-block text-sm text-buza-blue underline" x-show="hasPrintError" x-cloak>Ir a Ventas</a>
            </div>

            <ul class="space-y-1 rounded-lg bg-red-50 px-4 py-3 text-base text-red-900" role="alert" x-show="hasErrors" x-cloak>
                <template x-for="message in errors" :key="message">
                    <li x-text="message"></li>
                </template>
            </ul>

            <div class="flex gap-3">
                <button type="button" x-on:click="cancelOrder"
                    class="inline-flex min-h-14 items-center rounded-xl border border-slate-300 bg-white px-5 text-base font-medium text-slate-700">
                    Cancelar orden
                </button>
                <button type="button" x-on:click="charge" x-bind:disabled="cannotCharge" x-text="chargeText"
                    class="inline-flex min-h-14 flex-1 items-center justify-center rounded-xl bg-emerald-700 px-5 text-xl font-bold text-white disabled:opacity-50">
                </button>
            </div>
        </section>

        {{-- Venta registrada (POS-08: la impresión puede fallar, la venta ya quedó) --}}
        <div class="fixed inset-0 z-10 flex items-center justify-center bg-slate-900/50 p-4" x-show="hasResult" x-cloak role="dialog" aria-modal="true" aria-labelledby="sale-done">
            <div class="w-full max-w-md rounded-2xl bg-white p-6 text-center shadow-xl">
                <p id="sale-done" class="text-lg text-slate-600">Venta registrada</p>
                <p class="mt-1 text-3xl font-bold text-slate-900" x-text="resultFolio"></p>
                <p class="mt-2 text-2xl font-semibold" x-text="resultTotalText"></p>
                <p class="mt-2 text-2xl font-bold text-emerald-700" x-text="resultChangeText"></p>
                <p class="mt-3 text-base text-slate-600" x-text="resultStatusText" aria-live="polite"></p>
                {{-- P-48: pause between ticket and copia de caja (cut the ticket first). --}}
                <p class="mt-4 rounded-lg bg-red-50 px-4 py-3 text-base text-red-900" role="alert" x-show="hasCopyError" x-cloak x-text="copyError"></p>
                <div x-show="awaitingCopy" x-cloak>
                    <button type="button" x-on:click="printCopy" x-bind:disabled="copyBusy" x-text="copyButtonText"
                        class="mt-6 inline-flex min-h-20 w-full items-center justify-center rounded-xl bg-buza-blue text-2xl font-bold text-white disabled:opacity-60">Imprimir copia</button>
                    <button type="button" x-on:click="skipCopy" x-bind:disabled="copyBusy"
                        class="mt-3 inline-flex min-h-14 w-full items-center justify-center rounded-xl border border-slate-300 bg-white text-lg font-medium text-slate-700 disabled:opacity-60">Omitir copia</button>
                </div>
                {{-- P-48: after a reload the copy is asked again; it may fail. --}}
                <div x-show="copyLoadFailed" x-cloak>
                    <p class="mt-4 rounded-lg bg-red-50 px-4 py-3 text-base text-red-900" role="alert" x-text="copyLoadError"></p>
                    <button type="button" x-on:click="retryCopy" x-bind:disabled="copyBusy"
                        class="mt-6 inline-flex min-h-20 w-full items-center justify-center rounded-xl bg-buza-blue text-2xl font-bold text-white disabled:opacity-60">Reintentar</button>
                    <button type="button" x-on:click="skipCopy" x-bind:disabled="copyBusy"
                        class="mt-3 inline-flex min-h-14 w-full items-center justify-center rounded-xl border border-slate-300 bg-white text-lg font-medium text-slate-700 disabled:opacity-60">Omitir copia</button>
                </div>
                <button type="button" x-on:click="newSale" x-show="canCloseResult" class="mt-6 inline-flex min-h-14 w-full items-center justify-center rounded-xl bg-buza-blue text-lg font-semibold text-white">Nueva venta</button>
            </div>
        </div>
    </div>
@endsection
