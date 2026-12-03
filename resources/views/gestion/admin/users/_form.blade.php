{{-- USR-01, USR-02, USR-06. Branches and the cash permission only apply to staff. --}}
@php
    $field = 'mt-2 block w-full rounded-lg border border-slate-300 bg-white px-4 py-3 text-lg text-slate-900 focus:outline-none focus:ring-2 focus:ring-buza-blue';
    $role = old('role', $user->role?->value ?? \App\Enums\Role::Staff->value);
    $assigned = collect(old('branch_ids', $user->exists ? $user->branches->pluck('id')->all() : []))->map(fn ($id) => (int) $id);
@endphp

<div class="space-y-6 rounded-2xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
    <div class="grid gap-5 sm:grid-cols-2">
        <x-form.input name="name" label="Nombre (aparece en el ticket)" :value="old('name', $user->name)" required maxlength="100" />
        <x-form.input name="username" label="Usuario" :value="old('username', $user->username)" required maxlength="50"
            autocapitalize="none" autocorrect="off" spellcheck="false" />
        <x-form.input name="email" label="Correo (opcional)" type="email" :value="old('email', $user->email)" maxlength="150" />

        <div>
            <label for="role" class="block text-base font-medium text-slate-700">Rol</label>
            <select id="role" name="role" class="{{ $field }}">
                @foreach (\App\Enums\Role::cases() as $case)
                    <option value="{{ $case->value }}" @selected($role === $case->value)>{{ $case->label() }}</option>
                @endforeach
            </select>
            @error('role') <p class="mt-2 text-sm text-red-700">{{ $message }}</p> @enderror
        </div>
    </div>

    <fieldset>
        <legend class="text-base font-medium text-slate-700">Sucursales (solo staff; los administradores pueden elegir cualquiera)</legend>
        <div class="mt-2 grid gap-2 sm:grid-cols-2">
            @foreach ($branches as $branch)
                <label class="flex min-h-11 items-center gap-3 rounded-lg border border-slate-200 px-4 text-base text-slate-700">
                    <input type="checkbox" name="branch_ids[]" value="{{ $branch->id }}" @checked($assigned->contains($branch->id))
                        class="size-5 rounded border-slate-300 text-buza-blue focus:ring-buza-blue">
                    {{ $branch->name }}
                    @unless ($branch->is_active) <span class="text-sm text-slate-500">(inactiva)</span> @endunless
                </label>
            @endforeach
        </div>
        @error('branch_ids') <p class="mt-2 text-sm text-red-700">{{ $message }}</p> @enderror
        @error('branch_ids.*') <p class="mt-2 text-sm text-red-700">{{ $message }}</p> @enderror
    </fieldset>

    <label class="flex items-center gap-3 text-base text-slate-700">
        <input type="hidden" name="can_record_cash_movements" value="0">
        <input type="checkbox" name="can_record_cash_movements" value="1"
            @checked(old('can_record_cash_movements', $user->can_record_cash_movements))
            class="size-5 rounded border-slate-300 text-buza-blue focus:ring-buza-blue">
        Puede registrar movimientos de efectivo (solo staff; los administradores siempre pueden)
    </label>

    <div class="flex flex-wrap gap-3">
        <x-form.button class="w-auto px-8">Guardar</x-form.button>
        <a href="{{ route('admin.users.index') }}"
            class="inline-flex min-h-11 items-center rounded-lg border border-slate-300 px-6 text-base font-medium text-slate-700 hover:bg-slate-50">
            Cancelar
        </a>
    </div>
</div>
