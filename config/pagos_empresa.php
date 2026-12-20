<?php

use App\Models\Pedido;

return [

    /*
    |--------------------------------------------------------------------------
    | Métodos de pago de la empresa
    |--------------------------------------------------------------------------
    |
    | Catálogo único de cuentas destino. El conductor nunca aporta sus propios
    | datos: solo elige el método, ingresa el monto y la referencia de la
    | transacción. Los valores se pueden sobreescribir desde .env sin tocar
    | el código.
    |
    */

    'titular' => env('PAGOS_EMPRESA_TITULAR', 'Mandados Paria'),

    'rif' => env('PAGOS_EMPRESA_RIF', 'J-000000000-0'),

    'telefono' => env('PAGOS_EMPRESA_TELEFONO', '0424-0000000'),

    'email' => env('PAGOS_EMPRESA_EMAIL', 'pagos@mandadosparia.com'),

    'banco' => env('PAGOS_EMPRESA_BANCO', 'Banco de Venezuela'),

    'cuenta' => env('PAGOS_EMPRESA_CUENTA', '0000 0000 0000 0000 0000'),

    'metodos' => [
        Pedido::PAYMENT_CASH_USD => [
            'label' => 'Efectivo USD',
            'moneda' => 'USD',
            'referencia_requerida' => false,
            'datos' => [
                ['label' => 'Recepción', 'value' => 'Pago en efectivo al momento de la entrega.'],
            ],
        ],
        Pedido::PAYMENT_CASH_VES => [
            'label' => 'Efectivo Bs',
            'moneda' => 'VES',
            'referencia_requerida' => false,
            'datos' => [
                ['label' => 'Recepción', 'value' => 'Pago en efectivo al momento de la entrega.'],
            ],
        ],
        Pedido::PAYMENT_TRANSFER_VES => [
            'label' => 'Transferencia Bs',
            'moneda' => 'VES',
            'referencia_requerida' => true,
            'datos' => [
                ['label' => 'Banco', 'value' => env('PAGOS_EMPRESA_BANCO', 'Banco de Venezuela')],
                ['label' => 'Titular', 'value' => env('PAGOS_EMPRESA_TITULAR', 'Mandados Paria')],
                ['label' => 'RIF', 'value' => env('PAGOS_EMPRESA_RIF', 'J-000000000-0')],
                ['label' => 'Cuenta', 'value' => env('PAGOS_EMPRESA_CUENTA', '0000 0000 0000 0000 0000')],
                ['label' => 'Teléfono', 'value' => env('PAGOS_EMPRESA_TELEFONO', '0424-0000000')],
            ],
        ],
        Pedido::PAYMENT_ZINLI => [
            'label' => 'Zinli',
            'moneda' => 'USD',
            'referencia_requerida' => true,
            'datos' => [
                ['label' => 'Titular', 'value' => env('PAGOS_EMPRESA_TITULAR', 'Mandados Paria')],
                ['label' => 'Correo / usuario Zinli', 'value' => env('PAGOS_EMPRESA_ZINLI', 'pagos@mandadosparia.com')],
                ['label' => 'Teléfono', 'value' => env('PAGOS_EMPRESA_TELEFONO', '0424-0000000')],
            ],
        ],
        Pedido::PAYMENT_ZELLE => [
            'label' => 'Zelle',
            'moneda' => 'USD',
            'referencia_requerida' => true,
            'datos' => [
                ['label' => 'Titular', 'value' => env('PAGOS_EMPRESA_TITULAR', 'Mandados Paria')],
                ['label' => 'Correo Zelle', 'value' => env('PAGOS_EMPRESA_ZELLE', 'pagos@mandadosparia.com')],
                ['label' => 'Teléfono', 'value' => env('PAGOS_EMPRESA_TELEFONO', '0424-0000000')],
            ],
        ],
        Pedido::PAYMENT_BINANCE => [
            'label' => 'Binance',
            'moneda' => 'USD',
            'referencia_requerida' => true,
            'datos' => [
                ['label' => 'Titular', 'value' => env('PAGOS_EMPRESA_TITULAR', 'Mandados Paria')],
                ['label' => 'ID de billetera / Pay', 'value' => env('PAGOS_EMPRESA_BINANCE', 'CONFIGURAR')],
            ],
        ],
        Pedido::PAYMENT_BYBIT => [
            'label' => 'Bybit',
            'moneda' => 'USD',
            'referencia_requerida' => true,
            'datos' => [
                ['label' => 'Titular', 'value' => env('PAGOS_EMPRESA_TITULAR', 'Mandados Paria')],
                ['label' => 'ID de billetera / UID', 'value' => env('PAGOS_EMPRESA_BYBIT', 'CONFIGURAR')],
            ],
        ],
        Pedido::PAYMENT_PAYPAL => [
            'label' => 'PayPal',
            'moneda' => 'USD',
            'referencia_requerida' => true,
            'datos' => [
                ['label' => 'Correo', 'value' => env('PAGOS_EMPRESA_PAYPAL', 'pagos@mandadosparia.com')],
            ],
        ],
        Pedido::PAYMENT_AIRTM => [
            'label' => 'Airtm',
            'moneda' => 'USD',
            'referencia_requerida' => true,
            'datos' => [
                ['label' => 'Titular', 'value' => env('PAGOS_EMPRESA_TITULAR', 'Mandados Paria')],
                ['label' => 'Correo / usuario Airtm', 'value' => env('PAGOS_EMPRESA_AIRTM', 'CONFIGURAR')],
            ],
        ],
        Pedido::PAYMENT_WALLY => [
            'label' => 'Wally',
            'moneda' => 'USD',
            'referencia_requerida' => true,
            'datos' => [
                ['label' => 'Titular', 'value' => env('PAGOS_EMPRESA_TITULAR', 'Mandados Paria')],
                ['label' => 'Usuario / teléfono Wally', 'value' => env('PAGOS_EMPRESA_WALLY', 'CONFIGURAR')],
            ],
        ],
    ],

];
