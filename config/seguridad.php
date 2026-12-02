<?php

// Parametros de seguridad de autenticacion. En el paso 3.6 pasaran a la tabla
// `parametros` (editables sin despliegue); por ahora se leen del entorno.
return [
    'max_intentos' => (int) env('AUTH_MAX_INTENTOS', 5),
    'bloqueo_minutos' => (int) env('AUTH_BLOQUEO_MINUTOS', 15),
    'inactividad_minutos' => (int) env('AUTH_INACTIVIDAD_MINUTOS', 15),
    'token_expira_minutos' => (int) env('AUTH_TOKEN_EXPIRA_MINUTOS', 480),
    'otp_minutos' => (int) env('AUTH_OTP_MINUTOS', 5),
    'otp_max_intentos' => (int) env('AUTH_OTP_MAX_INTENTOS', 5),
    // false = el token viaja solo en cookie HttpOnly. true solo para clientes no navegador (y las pruebas).
    'token_en_respuesta' => (bool) env('AUTH_TOKEN_EN_RESPUESTA', false),
];
