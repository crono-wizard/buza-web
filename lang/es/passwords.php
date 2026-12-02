<?php

/*
 * Password broker statuses. 'token' and 'user' share one message so the reset
 * screen does not reveal whether an email belongs to an active admin (P-14).
 * 'sent' and 'throttled' are not shown: the link request always answers with
 * PasswordResetLinkRequestedResponse.
 */

return [

    'reset' => 'Tu contraseña se restableció. Ya puedes iniciar sesión.',
    'sent' => 'Si el correo pertenece a un administrador, te enviamos un enlace.',
    'throttled' => 'Si el correo pertenece a un administrador, te enviamos un enlace.',
    'token' => 'El enlace para restablecer la contraseña no es válido o ya venció.',
    'user' => 'El enlace para restablecer la contraseña no es válido o ya venció.',

];
