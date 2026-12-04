{{-- SUC-01 fields. Code and manual series are read-only once the branch issued folios. --}}
@php
    $frozen = $branch->exists && $branch->hasIssuedFolios();
    $hours = old('opening_hours', $branch->opening_hours ?? []);
    $field = 'mt-2 block w-full rounded-lg border border-slate-300 bg-white px-4 py-3 text-lg text-slate-900 focus:outline-none focus:ring-2 focus:ring-buza-blue';
@endphp

<div class="space-y-6 rounded-2xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
    <div class="grid gap-5 sm:grid-cols-2">
        <x-form.input name="name" label="Nombre" :value="old('name', $branch->name)" required maxlength="100" />
        <x-form.input name="code" label="Código de folio (3 letras)" :value="old('code', $branch->code)" required
            maxlength="3" autocapitalize="characters" :readonly="$frozen" />
        <x-form.input name="manual_folio_series" label="Serie de folio manual" :value="old('manual_folio_series', $branch->manual_folio_series)"
            maxlength="10" placeholder="Vacío: código-M" :readonly="$frozen" />

        <div>
            <label for="ticket_paper_width" class="block text-base font-medium text-slate-700">Ancho del ticket</label>
            <select id="ticket_paper_width" name="ticket_paper_width" class="{{ $field }}">
                @foreach (\App\Models\Branch::PAPER_WIDTHS as $width)
                    <option value="{{ $width }}" @selected((int) old('ticket_paper_width', $branch->ticket_paper_width ?? 58) === $width)>{{ $width }} mm</option>
                @endforeach
            </select>
            @error('ticket_paper_width') <p class="mt-2 text-sm text-red-700">{{ $message }}</p> @enderror
        </div>
    </div>

    @if ($frozen)
        <p class="rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">
            El código y la serie manual ya no se pueden cambiar: la sucursal ya emitió folios.
        </p>
    @endif

    <div class="grid gap-5 sm:grid-cols-2">
        <x-form.input name="address" label="Dirección" :value="old('address', $branch->address)" maxlength="255" />
        <x-form.input name="phone" label="Teléfono" type="tel" :value="old('phone', $branch->phone)" maxlength="20" />
        <x-form.input name="whatsapp" label="WhatsApp" type="tel" :value="old('whatsapp', $branch->whatsapp)" maxlength="20" />
        <x-form.input name="map_url" label="URL del mapa" type="url" :value="old('map_url', $branch->map_url)" maxlength="500" />
        <x-form.input name="latitude" label="Latitud (opcional)" inputmode="decimal" :value="old('latitude', $branch->latitude)" />
        <x-form.input name="longitude" label="Longitud (opcional)" inputmode="decimal" :value="old('longitude', $branch->longitude)" />
        <x-form.input name="sort_order" label="Orden" type="number" min="0" max="65535"
            :value="old('sort_order', $branch->sort_order ?? 0)" required />
    </div>

    <fieldset>
        <legend class="text-base font-medium text-slate-700">Horario (deja vacías las filas que no uses)</legend>
        <div class="mt-2 space-y-3">
            @for ($i = 0; $i < \App\Http\Requests\Admin\BranchRequest::OPENING_HOURS_ROWS; $i++)
                <div class="grid grid-cols-3 gap-3">
                    <input name="opening_hours[{{ $i }}][days]" value="{{ $hours[$i]['days'] ?? '' }}" placeholder="Lun-Vie"
                        aria-label="Días, fila {{ $i + 1 }}" maxlength="30" class="{{ $field }}">
                    <input type="time" name="opening_hours[{{ $i }}][from]" value="{{ $hours[$i]['from'] ?? '' }}"
                        aria-label="Abre, fila {{ $i + 1 }}" class="{{ $field }}">
                    <input type="time" name="opening_hours[{{ $i }}][to]" value="{{ $hours[$i]['to'] ?? '' }}"
                        aria-label="Cierra, fila {{ $i + 1 }}" class="{{ $field }}">
                </div>
                @foreach (['days', 'from', 'to'] as $part)
                    @error("opening_hours.$i.$part") <p class="text-sm text-red-700">{{ $message }}</p> @enderror
                @endforeach
            @endfor
        </div>
        @error('opening_hours') <p class="mt-2 text-sm text-red-700">{{ $message }}</p> @enderror
    </fieldset>

    <div class="space-y-3">
        <label class="flex items-center gap-3 text-base text-slate-700">
            <input type="hidden" name="is_active" value="0">
            <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $branch->is_active ?? true))
                class="size-5 rounded border-slate-300 text-buza-blue focus:ring-buza-blue">
            Activa (desactivada no se puede elegir para operar; su historial se conserva)
        </label>
        <label class="flex items-center gap-3 text-base text-slate-700">
            <input type="hidden" name="show_on_website" value="0">
            <input type="checkbox" name="show_on_website" value="1" @checked(old('show_on_website', $branch->show_on_website ?? true))
                class="size-5 rounded border-slate-300 text-buza-blue focus:ring-buza-blue">
            Visible en el sitio
        </label>
    </div>

    <div class="flex flex-wrap gap-3">
        <x-form.button class="w-auto px-8">Guardar</x-form.button>
        <a href="{{ route('admin.branches.index') }}"
            class="inline-flex min-h-11 items-center rounded-lg border border-slate-300 px-6 text-base font-medium text-slate-700 hover:bg-slate-50">
            Cancelar
        </a>
    </div>
</div>
