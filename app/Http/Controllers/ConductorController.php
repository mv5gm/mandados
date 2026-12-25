<?php

namespace App\Http\Controllers;

use App\Models\Conductor;
use App\Models\DocumentoConductor;
use App\Models\User;
use App\Notifications\ConductorAprobado;
use App\Support\ArchivosFotos;
use App\Services\ExpoPushService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Verificación de conductores desde el panel de administración.
 *
 * Los usuarios que se registran desde la app como conductores quedan con la
 * cuenta en estado "pending" y su perfil de conductor "pendiente" hasta que un
 * administrador revise los documentos y apruebe la cuenta.
 */
class ConductorController extends Controller
{
    /**
     * Etiquetas legibles de los documentos que carga un conductor.
     *
     * @var array<string, string>
     */
    private const DOCUMENTOS = [
        DocumentoConductor::TIPO_RIF => 'RIF',
        DocumentoConductor::TIPO_ANTECEDENTES_PENALES => 'Antecedentes penales',
        DocumentoConductor::TIPO_LICENCIA => 'Licencia de conducir',
        DocumentoConductor::TIPO_CERTIFICADO_MEDICO => 'Certificado médico',
        DocumentoConductor::TIPO_REGISTRO_VEHICULO => 'Registro del vehículo',
        DocumentoConductor::TIPO_POLIZA_SEGURO => 'Póliza de seguro',
        DocumentoConductor::TIPO_FOTO_VEHICULO => 'Foto del vehículo',
        DocumentoConductor::TIPO_CEDULA_FRENTE => 'Cédula (frente)',
        DocumentoConductor::TIPO_CARNET_CIRCULACION => 'Carnet de circulación',
        DocumentoConductor::TIPO_MOTO_ACTUAL => 'Foto actual del vehículo',
        DocumentoConductor::TIPO_SELFIE => 'Selfie con cédula',
    ];

    /**
     * Display the list of drivers with their verification data.
     */
    public function index(Request $request): Response
    {
        $search = $request->string('search')->trim()->toString();
        $estatus = $request->string('estatus')->trim()->toString();

        $conductores = Conductor::query()
            ->with([
                'user:id,name,email,phone,cedula,status,foto_perfil,cedula_foto,firma',
                'documentos',
                'aprobadoPor:id,name',
            ])
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('placa', 'like', "%{$search}%")
                        ->orWhereHas('user', fn (Builder $query) => $query
                            ->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%")
                            ->orWhere('cedula', 'like', "%{$search}%"));
                });
            })
            ->when($estatus !== '', fn (Builder $query) => $query->where('estatus', $estatus))
            ->orderByRaw('CASE WHEN estatus = ? THEN 0 ELSE 1 END', [Conductor::ESTATUS_PENDIENTE])
            ->latest('id')
            ->paginate(10)
            ->withQueryString()
            ->through(fn (Conductor $conductor): array => $this->payload($conductor));

        $stats = [
            'total' => Conductor::query()->count(),
            'pendientes' => Conductor::query()->where('estatus', Conductor::ESTATUS_PENDIENTE)->count(),
            'aprobados' => Conductor::query()->where('estatus', Conductor::ESTATUS_APROBADO)->count(),
            'rechazados' => Conductor::query()->where('estatus', Conductor::ESTATUS_RECHAZADO)->count(),
        ];

        return Inertia::render('Conductores/Index', [
            'conductores' => $conductores,
            'stats' => $stats,
            'filters' => [
                'search' => $search,
                'estatus' => $estatus,
            ],
            'estatusOpciones' => [
                ['value' => Conductor::ESTATUS_PENDIENTE, 'label' => 'Pendiente'],
                ['value' => Conductor::ESTATUS_APROBADO, 'label' => 'Aprobado'],
                ['value' => Conductor::ESTATUS_RECHAZADO, 'label' => 'Rechazado'],
                ['value' => Conductor::ESTATUS_SUSPENDIDO, 'label' => 'Suspendido'],
            ],
        ]);
    }

    /**
     * Approve a driver account so it can start using the mobile app.
     */
    public function aprobar(Request $request, Conductor $conductor): RedirectResponse
    {
        DB::transaction(function () use ($request, $conductor): void {
            $conductor->update([
                'estatus' => Conductor::ESTATUS_APROBADO,
                'aprobado_el' => now(),
                'aprobado_por' => $request->user()->id,
                'motivo_rechazo' => null,
                'disponible' => false,
            ]);

            // El administrador revisó los documentos al aprobar la cuenta.
            $conductor->documentos()
                ->where('estado', DocumentoConductor::ESTADO_PENDIENTE)
                ->update([
                    'estado' => DocumentoConductor::ESTADO_APROBADO,
                    'revision_el' => now(),
                    'revision_por' => $request->user()->id,
                ]);

            $conductor->user?->update([
                'status' => User::STATUS_ACTIVE,
            ]);
        });

        $conductor->loadMissing('user');
        $user = $conductor->user;
        $user?->notify(new ConductorAprobado($conductor));

        if ($user) {
            $tokens = $user->tokensDispositivo()->get(['id', 'token', 'plataforma']);
            app(ExpoPushService::class)->send(
                $tokens,
                'Cuenta aprobada',
                'Tu cuenta de conductor fue aprobada. Ya puedes usar Mandados Paria.',
                [
                    'type' => 'conductor_aprobado',
                    'conductor_id' => $conductor->id,
                    'action' => [
                        'route' => '/home',
                        'params' => [],
                    ],
                ],
            );
        }

        return back()->with(
            'success',
            "Cuenta de conductor de {$user?->name} aprobada correctamente.",
        );
    }

    /**
     * Reject a driver account, keeping the reason for the applicant.
     */
    public function rechazar(Request $request, Conductor $conductor): RedirectResponse
    {
        $validated = $request->validate([
            'motivo' => [
                'required',
                'string',
                'max:1000',
                Rule::notIn(['']),
            ],
        ], [
            'motivo.required' => 'Indica el motivo del rechazo.',
            'motivo.max' => 'El motivo no puede superar los 1000 caracteres.',
        ]);

        DB::transaction(function () use ($validated, $conductor): void {
            $conductor->update([
                'estatus' => Conductor::ESTATUS_RECHAZADO,
                'aprobado_el' => null,
                'aprobado_por' => null,
                'motivo_rechazo' => $validated['motivo'],
                'disponible' => false,
            ]);

            $conductor->user?->update([
                'status' => User::STATUS_SUSPENDED,
            ]);
        });

        return back()->with(
            'success',
            "Cuenta de conductor de {$conductor->user?->name} rechazada.",
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Conductor $conductor): array
    {
        $user = $conductor->user;

        return [
            'id' => $conductor->id,
            'estatus' => $conductor->estatus,
            'motivo_rechazo' => $conductor->motivo_rechazo,
            'aprobado_el' => $conductor->aprobado_el?->toIso8601String(),
            'aprobado_por' => $conductor->aprobadoPor?->name,
            'disponible' => $conductor->disponible,
            'created_at' => $conductor->created_at?->toIso8601String(),
            'vehiculo' => [
                'placa' => $conductor->placa,
                'marca' => $conductor->marca,
                'modelo' => $conductor->modelo,
                'anio' => $conductor->anio,
                'color' => $conductor->color,
                'peso_maximo_kg' => $conductor->peso_maximo_kg,
            ],
            'user' => $user ? [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'cedula' => $user->cedula,
                'status' => $user->status,
                'foto_perfil_url' => $user->foto_perfil_url,
                'cedula_foto_url' => $user->cedula_foto_url,
                'firma_url' => $user->firma_url,
            ] : null,
            'documentos' => $conductor->documentos
                ->map(fn (DocumentoConductor $documento): array => [
                    'id' => $documento->id,
                    'tipo' => $documento->tipo,
                    'label' => self::DOCUMENTOS[$documento->tipo] ?? ucfirst(str_replace('_', ' ', $documento->tipo)),
                    'estado' => $documento->estado,
                    'url' => ArchivosFotos::url($documento->path),
                ])
                ->sortBy('label')
                ->values(),
        ];
    }
}
