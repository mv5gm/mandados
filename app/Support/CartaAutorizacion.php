<?php

namespace App\Support;

use App\Models\Ajuste;
use App\Models\Pedido;
use App\Models\Viaje;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DocumentoPdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Construye los datos y el PDF de la Carta de Autorización y Mandato de
 * Retiro de Encomienda que firma el cliente para que un conductor retire
 * un pedido en una agencia MRW.
 */
final class CartaAutorizacion
{
    /**
     * Reúne los datos necesarios para renderizar la carta de un pedido.
     *
     * @return array<string, mixed>
     */
    public static function datos(Pedido $pedido, Request $request): array
    {
        $pedido->loadMissing([
            'cliente.direcciones',
            'viaje.conductor.user',
        ]);

        $cliente = $pedido->cliente;
        $conductor = $pedido->viaje?->conductor;
        $conductorUser = $conductor?->user;

        if ($cliente === null) {
            throw new HttpException(422, 'El pedido no tiene un cliente asociado.');
        }

        if ($conductorUser === null) {
            throw new HttpException(422, 'El pedido no tiene un conductor asignado.');
        }

        $zonaHoraria = (string) config('carta_autorizacion.zona_horaria', 'America/Caracas');
        $generadoEl = Carbon::now($zonaHoraria);
        $agencia = self::agencia();
        $nombreApp = (string) config('app.name', 'Mandados');

        $datos = [
            'app_nombre' => $nombreApp,
            'logo_url' => self::logoUrl(),
            'ciudad_agencia' => $agencia['ciudad'],
            'estado_agencia' => $agencia['estado'],
            'agencia_codigo' => $agencia['codigo'],
            'agencia_nombre' => $agencia['nombre'],
            'fecha' => $generadoEl->format('d/m/Y'),
            'hora' => $generadoEl->format('h:i A'),
            'orden_id' => $pedido->code,
            'cliente_nombre' => $cliente->name,
            'cliente_nacionalidad' => (string) config('carta_autorizacion.nacionalidad_cliente', 'venezolana'),
            'cliente_cedula' => $cliente->cedula,
            'cliente_rif' => self::rif($cliente->cedula),
            'cliente_domicilio' => self::domicilioCliente($pedido),
            'cliente_telefono' => $cliente->phone,
            'cliente_correo' => $cliente->email,
            'conductor_nombre' => $conductorUser->name,
            'conductor_cedula' => $conductorUser->cedula,
            'conductor_telefono' => $conductorUser->phone,
            'tracking_mrw' => $pedido->tracking_mrw,
            'remitente' => $pedido->remitente,
            'firma_url' => self::imagen($cliente->firma),
            'cedula_url' => self::imagen($cliente->cedula_foto),
            'ip_origen' => (string) ($request->ip() ?? 'No disponible'),
            'transaccion_id' => self::transaccionId($pedido),
            'timestamp_utc' => $generadoEl->copy()->utc()->format('Y-m-d H:i:s').' UTC',
        ];

        $datos['hash_integridad'] = hash('sha256', self::cadenaFirma($datos));

        return $datos;
    }

    /**
     * Genera el PDF de la carta de autorización del pedido.
     */
    public static function generar(Pedido $pedido, Request $request): DocumentoPdf
    {
        return self::generarDocumento([self::datos($pedido, $request)]);
    }

    /**
     * Genera un único PDF con la carta de autorización de todos los pedidos
     * válidos del viaje (uno por página).
     */
    public static function generarViaje(Viaje $viaje, Request $request): DocumentoPdf
    {
        $viaje->loadMissing([
            'conductor.user',
            'pedidos.cliente.direcciones',
            'pedidos.viaje.conductor.user',
        ]);

        $cartas = $viaje->pedidos
            ->filter(fn (Pedido $pedido): bool => $pedido->cliente !== null)
            ->map(fn (Pedido $pedido): array => self::datos($pedido, $request))
            ->values()
            ->all();

        if ($cartas === []) {
            throw new HttpException(422, 'El viaje no tiene pedidos con cliente asociado.');
        }

        return self::generarDocumento($cartas);
    }

    /**
     * @param  array<int, array<string, mixed>>  $cartas
     */
    private static function generarDocumento(array $cartas): DocumentoPdf
    {
        return Pdf::loadView('pdfs.carta-autorizacion', ['cartas' => $cartas])
            ->setPaper('letter')
            ->setOption([
                'defaultFont' => 'DejaVu Sans',
                'isHtml5ParserEnabled' => true,
                'isRemoteEnabled' => true,
                'chroot' => public_path(),
            ]);
    }

    /**
     * Datos de la agencia MRW configurados en ajustes o en el archivo de configuración.
     *
     * @return array{codigo: string, nombre: string, ciudad: string, estado: string}
     */
    private static function agencia(): array
    {
        return [
            'codigo' => (string) (Ajuste::get('agencia_mrw_codigo') ?? config('carta_autorizacion.agencia.codigo', '')),
            'nombre' => (string) (Ajuste::get('agencia_mrw_nombre') ?? config('carta_autorizacion.agencia.nombre', 'MRW')),
            'ciudad' => (string) (Ajuste::get('agencia_mrw_ciudad') ?? config('carta_autorizacion.agencia.ciudad', '')),
            'estado' => (string) (Ajuste::get('agencia_mrw_estado') ?? config('carta_autorizacion.agencia.estado', '')),
        ];
    }

    /**
     * Domicilio del cliente, tomando su dirección predeterminada o la del pedido.
     */
    private static function domicilioCliente(Pedido $pedido): string
    {
        $direccion = $pedido->cliente?->direcciones
            ?->sortByDesc('predeterminada')
            ->first();

        $partes = array_filter([
            $direccion?->calle,
            $direccion?->sector,
            $pedido->sector_entrega,
            $pedido->calle_entrega,
        ]);

        return $partes === []
            ? 'No indicado'
            : implode(', ', array_unique($partes));
    }

    /**
     * Devuelve el RIF del cliente cuando la cédula corresponde a una persona jurídica.
     */
    private static function rif(?string $cedula): ?string
    {
        if ($cedula === null) {
            return null;
        }

        return preg_match('/^[JGEP]$/i', substr(trim($cedula), 0, 1)) === 1
            ? $cedula
            : null;
    }

    /**
     * Identificador de transacción estable (UUID v5) para el pedido.
     */
    private static function transaccionId(Pedido $pedido): string
    {
        return (string) Uuid::uuid5(
            Uuid::NAMESPACE_URL,
            (string) config('app.url').'/pedidos/'.$pedido->getKey(),
        );
    }

    /**
     * Cadena canónica que se firma con el hash SHA-256 de integridad.
     *
     * @param  array<string, mixed>  $datos
     */
    private static function cadenaFirma(array $datos): string
    {
        return implode('|', [
            $datos['transaccion_id'],
            $datos['orden_id'],
            $datos['tracking_mrw'],
            $datos['cliente_cedula'],
            $datos['conductor_cedula'],
            $datos['timestamp_utc'],
        ]);
    }

    /**
     * Logo de la aplicación para la cabecera del documento.
     */
    private static function logoUrl(): ?string
    {
        return self::imagen('img/logo/logo-pequenio.png')
            ?? self::imagen('img/logo/logo-grande.png');
    }

    /**
     * Resuelve una imagen del cliente a una URI embebible en el PDF. Los
     * archivos locales se incrustan en base64 para no depender de la URL de
     * la aplicación; los almacenados en un disco remoto usan su URL pública.
     */
    private static function imagen(?string $ruta): ?string
    {
        $path = ltrim((string) $ruta, '/');

        if ($path === '') {
            return null;
        }

        foreach ([public_path($path), public_path('uploads/'.$path)] as $archivo) {
            if (! is_file($archivo)) {
                continue;
            }

            $contenido = @file_get_contents($archivo);

            if ($contenido === false) {
                continue;
            }

            $mime = @mime_content_type($archivo) ?: 'image/png';

            return 'data:'.$mime.';base64,'.base64_encode($contenido);
        }

        return ArchivosFotos::url($ruta);
    }
}
