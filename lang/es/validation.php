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
    'required' => 'El campo :attribute es obligatorio.',
    'string' => 'El campo :attribute debe ser texto.',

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
