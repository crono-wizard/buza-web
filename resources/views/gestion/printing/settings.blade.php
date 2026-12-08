@extends('layouts.app')

@section('title', 'Configuración de impresión · BUZA Gestión')

@section('page')
    <section class="mx-auto max-w-xl rounded-2xl bg-white p-6 shadow-sm ring-1 ring-slate-200"
        x-data="printerSettings" data-test-html="{{ $testHtmlUrl }}" data-test-escpos="{{ $testEscPosUrl }}">
        <h1 class="text-xl font-semibold text-slate-900">Configuración de impresión</h1>
        <p class="mt-2 text-base text-slate-600">
            La elección se guarda solo en este dispositivo y este navegador. Cada caja (PC o tablet) se configura por separado.
        </p>

        <fieldset class="mt-6">
            <legend class="text-base font-medium text-slate-700">¿Cómo imprime este dispositivo?</legend>
            <div class="mt-3 grid gap-3 sm:grid-cols-2">
                <template x-for="option in options" x-bind:key="option.value">
                    <button type="button" x-on:click="select" x-bind:class="optionClass" x-bind:aria-pressed="isSelected"
                        class="min-h-14 rounded-xl border px-4 text-lg font-semibold" x-text="option.label"></button>
                </template>
            </div>
        </fieldset>

        <div class="mt-6">
            <p class="text-base font-medium text-slate-700" id="pause-label">Pausa entre ticket y copia</p>
            <button type="button" x-on:click="togglePause" x-bind:class="pauseClass" x-bind:aria-pressed="pausePressed" x-text="pauseText"
                aria-labelledby="pause-label" class="mt-3 min-h-14 w-full rounded-xl border px-4 text-lg font-semibold sm:w-auto sm:min-w-48">Desactivada</button>
            <p class="mt-2 text-sm text-slate-600">
                Al cobrar sale solo el ticket del cliente; la copia de caja sale al tocar "Imprimir copia", después de cortar el ticket. Se guarda para el driver elegido: activada por defecto con RawBT, desactivada con navegador.
            </p>
        </div>

        <div class="mt-6" x-show="isRawbt" x-cloak>
            <label for="feed-lines" class="text-base font-medium text-slate-700">Avance de papel (líneas)</label>
            <div class="mt-3 flex gap-3">
                <input id="feed-lines" type="number" inputmode="numeric" min="0" x-bind:max="feedMax" step="1" x-model="feed"
                    class="min-h-11 w-24 rounded-lg border border-slate-300 px-3 text-lg">
                <button type="button" x-on:click="saveFeed"
                    class="inline-flex min-h-11 items-center rounded-lg border border-slate-300 bg-white px-5 text-base font-medium text-slate-700 hover:bg-slate-50">Guardar avance</button>
            </div>
            <p class="mt-2 text-sm text-slate-600">
                Líneas en blanco al final de cada parte para que el corte quede debajo del texto (4 por defecto, de 0 a 10). Revísalo con la página de prueba.
            </p>
        </div>

        <dl class="mt-6 space-y-3 text-base text-slate-700">
            <div>
                <dt class="font-semibold">Navegador</dt>
                <dd>PC con Windows (Chrome o Edge) e impresora USB. Abre el diálogo de impresión; al cobrar salen dos: ticket del cliente y copia de caja (con pausa, el segundo al tocar "Imprimir copia"). Elige la impresora térmica, márgenes "Ninguno" y sin encabezados.</dd>
            </div>
            <div>
                <dt class="font-semibold">RawBT</dt>
                <dd>Tablet Android (Chrome) con impresora Bluetooth. Requiere la app RawBT instalada y la impresora emparejada en ella. Imprime sin diálogo: ticket del cliente y copia de caja, con pausa para cortar entre los dos.</dd>
            </div>
        </dl>

        <p class="mt-6 rounded-lg bg-sky-50 px-4 py-3 text-base text-sky-900" role="status" x-show="hasMessage" x-cloak x-text="message"></p>
        <p class="mt-6 rounded-lg bg-red-50 px-4 py-3 text-base text-red-900" role="alert" x-show="hasError" x-cloak x-text="error"></p>

        <button type="button" x-on:click="printTest" x-bind:disabled="testing" x-text="testText"
            class="mt-6 inline-flex min-h-11 items-center rounded-lg bg-buza-blue px-5 text-base font-semibold text-white hover:bg-buza-blue/90 disabled:opacity-60">Imprimir página de prueba</button>
        <p class="mt-3 text-sm text-slate-600">
            La página de prueba imprime acentos (á, É, Ñ, ¿, ¡), el ancho completo de la línea y el logo. Si los acentos salen mal, avisa al administrador.
            iPad y iPhone no pueden imprimir en esta impresora.
        </p>
    </section>
@endsection
