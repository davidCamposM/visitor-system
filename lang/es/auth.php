<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Mensajes de autenticación
    |--------------------------------------------------------------------------
    |
    | Mensajes que se muestran durante el inicio de sesión.
    |
    */

    'failed' => 'Estas credenciales no coinciden con nuestros registros.',
    'attempts_left' => '{1} Te queda 1 intento.|[2,*] Te quedan :count intentos.',
    'throttle' => 'Demasiados intentos fallidos. Vuelve a intentarlo en :wait. Si olvidaste tu contraseña, pide una nueva a la administración del sistema.',
    'throttle_address' => 'Demasiados intentos fallidos desde tu red. Vuelve a intentarlo en :wait.',
    'inactive' => 'Tu cuenta está desactivada. Si crees que es un error, contacta a la administración del sistema.',

    // Cuánto falta, dentro de los mensajes de espera.
    'wait' => [
        'seconds' => '{1} 1 segundo|[2,*] :count segundos',
        'minutes' => '{1} 1 minuto|[2,*] :count minutos',
        'hours' => '{1} 1 hora|[2,*] :count horas',
    ],

];
