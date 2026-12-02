<?php

/*
 * Only the rules used by the application. Add keys as new rules are used.
 */

return [

    'confirmed' => 'La confirmación de :attribute no coincide.',
    'current_password' => 'La contraseña es incorrecta.',
    'different' => 'El campo :attribute debe ser distinto de :other.',
    'email' => 'El campo :attribute debe ser un correo electrónico válido.',
    'max' => [
        'string' => 'El campo :attribute no debe tener más de :max caracteres.',
    ],
    'min' => [
        'string' => 'El campo :attribute debe tener al menos :min caracteres.',
    ],
    'regex' => 'El formato del campo :attribute no es válido.',
    'required' => 'El campo :attribute es obligatorio.',
    'string' => 'El campo :attribute debe ser texto.',
    'unique' => 'El valor del campo :attribute ya está en uso.',

    'custom' => [
        'username' => [
            'regex' => 'El usuario solo puede tener minúsculas, números, punto, guion o guion bajo (de 3 a 50 caracteres).',
        ],
    ],

    'attributes' => [
        'code' => 'código',
        'current_password' => 'contraseña actual',
        'email' => 'correo',
        'name' => 'nombre',
        'password' => 'contraseña',
        'recovery_code' => 'código de recuperación',
        'username' => 'usuario',
    ],

];
