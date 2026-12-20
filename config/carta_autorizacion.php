<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Datos por defecto de la Carta de Autorización de Retiro de Encomienda
    |--------------------------------------------------------------------------
    |
    | Estos valores se usan cuando no existen ajustes guardados en la base de
    | datos (tabla `ajustes`) con las claves `agencia_mrw_*`. Se pueden
    | sobrescribir con variables de entorno.
    |
    */

    'zona_horaria' => env('CARTA_ZONA_HORARIA', 'America/Caracas'),

    'nacionalidad_cliente' => env('CARTA_NACIONALIDAD_CLIENTE', 'venezolana'),

    'agencia' => [
        'ciudad' => env('MRW_AGENCIA_CIUDAD', 'Caracas'),
        'estado' => env('MRW_AGENCIA_ESTADO', 'Distrito Capital'),
        'codigo' => env('MRW_AGENCIA_CODIGO', ''),
        'nombre' => env('MRW_AGENCIA_NOMBRE', 'MRW'),
    ],

];
