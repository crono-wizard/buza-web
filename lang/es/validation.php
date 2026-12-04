<?php

/*
 * Only the rules used by the application. Add keys as new rules are used.
 */

return [

    'after_or_equal' => 'El campo :attribute debe ser igual o posterior a :date.',
    'array' => 'El campo :attribute no es válido.',
    'between' => [
        'numeric' => 'El campo :attribute debe estar entre :min y :max.',
    ],
    'boolean' => 'El campo :attribute debe ser sí o no.',
    'confirmed' => 'La confirmación de :attribute no coincide.',
    'current_password' => 'La contraseña es incorrecta.',
    'date_format' => 'El campo :attribute debe tener el formato :format.',
    'different' => 'El campo :attribute debe ser distinto de :other.',
    'email' => 'El campo :attribute debe ser un correo electrónico válido.',
    'enum' => 'El valor del campo :attribute no es válido.',
    'exists' => 'El valor del campo :attribute no existe.',
    'in' => 'El valor del campo :attribute no es válido.',
    'integer' => 'El campo :attribute debe ser un número entero.',
    'max' => [
        'array' => 'El campo :attribute no debe tener más de :max elementos.',
        'string' => 'El campo :attribute no debe tener más de :max caracteres.',
    ],
    'min' => [
        'array' => 'El campo :attribute debe tener al menos :min elementos.',
        'string' => 'El campo :attribute debe tener al menos :min caracteres.',
    ],
    'numeric' => 'El campo :attribute debe ser un número.',
    'prohibits' => 'El campo :attribute no puede enviarse junto con :other.',
    'regex' => 'El formato del campo :attribute no es válido.',
    'required' => 'El campo :attribute es obligatorio.',
    'string' => 'El campo :attribute debe ser texto.',
    'present' => 'El campo :attribute debe enviarse.',
    'unique' => 'El valor del campo :attribute ya está en uso.',
    'uuid' => 'El campo :attribute no es válido.',
    'url' => 'El campo :attribute debe ser una URL válida.',

    'custom' => [
        'username' => [
            'regex' => 'El usuario solo puede tener minúsculas, números, punto, guion o guion bajo (de 3 a 50 caracteres).',
        ],
    ],

    'attributes' => [
        'address' => 'dirección',
        'branch_id' => 'sucursal',
        'branch_ids' => 'sucursales',
        'branch_ids.*' => 'sucursal',
        'category_ids' => 'categorías',
        'category_ids.*' => 'categoría',
        'code' => 'código',
        'description' => 'descripción',
        'current_password' => 'contraseña actual',
        'email' => 'correo',
        'latitude' => 'latitud',
        'longitude' => 'longitud',
        'manual_folio_series' => 'serie de folio manual',
        'map_url' => 'URL del mapa',
        'name' => 'nombre',
        'opening_hours' => 'horario',
        'password' => 'contraseña',
        'phone' => 'teléfono',
        'recovery_code' => 'código de recuperación',
        'role' => 'rol',
        'sort_order' => 'orden',
        'ticket_paper_width' => 'ancho del ticket',
        'username' => 'usuario',
        'whatsapp' => 'WhatsApp',
    ],

];
