<?php

namespace Tests\Feature;

use App\Models\Conductor;
use App\Models\DireccionCliente;
use App\Models\DocumentoConductor;
use App\Models\MetodoPago;
use App\Models\Pedido;
use App\Models\User;
use App\Support\ArchivosFotos;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class RegistroApiTest extends TestCase
{
    use RefreshDatabase;

    /** PNG 1x1 válido usado como firma dibujada. */
    private const FIRMA_PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    /** @var array<int, string> */
    private array $archivosCreados = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    protected function tearDown(): void
    {
        foreach ($this->archivosCreados as $ruta) {
            ArchivosFotos::eliminar($ruta);
        }

        parent::tearDown();
    }

    public function test_un_cliente_puede_registrarse_con_fotos_firma_y_direccion(): void
    {
        $response = $this->post('/api/auth/register', $this->payloadCliente(), [
            'Accept' => 'application/json',
        ]);

        $response->assertCreated()->assertJsonStructure([
            'token',
            'user' => ['id', 'email', 'roles', 'direccion'],
        ]);

        $user = User::query()->where('email', 'nuevo@example.com')->firstOrFail();

        $this->assertTrue($user->hasRole('cliente'));
        $this->assertSame('12345678', $user->cedula);
        $this->assertNotNull($user->foto_perfil);
        $this->assertNotNull($user->cedula_foto);
        $this->assertNotNull($user->firma);
        $this->assertNotNull($user->terminos_aceptados_el);
        $this->assertFileExists(public_path($user->foto_perfil));
        $this->assertFileExists(public_path($user->cedula_foto));
        $this->assertFileExists(public_path($user->firma));

        $this->archivosCreados = [$user->foto_perfil, $user->cedula_foto, $user->firma];

        $direccion = DireccionCliente::query()->where('cliente_id', $user->id)->firstOrFail();

        $this->assertSame('Centro, Carúpano', $direccion->sector);
        $this->assertTrue($direccion->predeterminada);
        $this->assertSame(10.4917, (float) $direccion->lat);
    }

    public function test_un_conductor_puede_registrarse_con_sus_documentos_y_vehiculo(): void
    {
        $response = $this->post('/api/auth/register', $this->payloadConductor(), [
            'Accept' => 'application/json',
        ]);

        $response->assertCreated();

        $user = User::query()->where('email', 'conductor@example.com')->firstOrFail();
        $this->assertTrue($user->hasRole('conductor'));
        $this->assertSame(User::STATUS_PENDING, $user->status);

        $conductor = Conductor::query()->where('usuario_id', $user->id)->firstOrFail();

        $this->assertSame(Conductor::ESTATUS_PENDIENTE, $conductor->estatus);
        $this->assertSame('AB123CD', $conductor->placa);
        $this->assertSame('Toyota', $conductor->marca);
        $this->assertFalse($conductor->disponible);

        $documentos = $conductor->documentos()->get();
        $this->assertCount(7, $documentos);

        $metodos = MetodoPago::query()
            ->where('conductor_id', $conductor->id)
            ->orderBy('nombre')
            ->get();

        $this->assertCount(2, $metodos);
        $this->assertSame(
            ['Efectivo Bs', 'Efectivo USD'],
            $metodos->pluck('nombre')->all(),
        );
        $this->assertSame(
            [Pedido::PAYMENT_CASH_VES, Pedido::PAYMENT_CASH_USD],
            $metodos->pluck('tipo')->all(),
        );
        $this->assertTrue($metodos->every(fn (MetodoPago $metodo): bool => $metodo->activo));

        foreach ($documentos as $documento) {
            $this->assertSame(DocumentoConductor::ESTADO_PENDIENTE, $documento->estado);
            $this->assertFileExists(public_path($documento->path));
            $this->archivosCreados[] = $documento->path;
        }

        $this->archivosCreados[] = $user->foto_perfil;
        $this->archivosCreados[] = $user->cedula_foto;
        $this->archivosCreados[] = $user->firma;
    }

    public function test_un_conductor_pendiente_puede_iniciar_sesion_pero_no_usar_los_modulos_de_conductor(): void
    {
        $user = User::factory()->create([
            'email' => 'pendiente@example.com',
            'password' => 'password',
            'status' => User::STATUS_PENDING,
        ]);
        $user->syncRoles(['conductor']);

        Conductor::factory()->create([
            'usuario_id' => $user->id,
            'estatus' => Conductor::ESTATUS_PENDIENTE,
        ]);

        $response = $this->postJson('/api/auth/login', [
            'email' => 'pendiente@example.com',
            'password' => 'password',
        ]);

        $response->assertOk()
            ->assertJsonPath('user.status', User::STATUS_PENDING)
            ->assertJsonPath('user.conductor.estatus', Conductor::ESTATUS_PENDIENTE);

        $this->withHeader('Authorization', 'Bearer '.$response->json('token'))
            ->getJson('/api/viajes')
            ->assertForbidden()
            ->assertJsonPath(
                'message',
                'Tu cuenta de conductor está esperando por la aprobación del administrador.',
            );
    }

    public function test_no_se_puede_registrar_sin_aceptar_los_terminos(): void
    {
        $payload = $this->payloadCliente();
        unset($payload['acepta_terminos']);

        $this->post('/api/auth/register', $payload, ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('acepta_terminos');

        $this->assertDatabaseMissing('users', ['email' => 'nuevo@example.com']);
    }

    public function test_no_se_puede_registrar_un_correo_o_cedula_duplicados(): void
    {
        User::factory()->create([
            'email' => 'nuevo@example.com',
            'cedula' => '12345678',
        ]);

        $this->post('/api/auth/register', $this->payloadCliente(), ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email', 'cedula']);
    }

    public function test_un_conductor_debe_cargar_los_documentos_obligatorios(): void
    {
        $payload = $this->payloadConductor();
        unset($payload['licencia']);

        $this->post('/api/auth/register', $payload, ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('licencia');

        $this->assertDatabaseMissing('users', ['email' => 'conductor@example.com']);
    }

    public function test_una_foto_de_mas_de_5_mb_devuelve_un_mensaje_claro(): void
    {
        $payload = $this->payloadCliente();
        $payload['foto_perfil'] = UploadedFile::fake()->image('selfie.jpg')->size(6000);

        $this->post('/api/auth/register', $payload, ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('foto_perfil')
            ->assertJsonPath('errors.foto_perfil.0', 'La selfie debe pesar menos de 5 MB.');
    }

    public function test_el_413_explica_en_espanol_que_las_fotos_son_demasiado_grandes(): void
    {
        // Simula un cuerpo mayor que `post_max_size`, que es lo que Laravel
        // detecta antes de entrar al controlador.
        $response = $this->withServerVariables([
            'CONTENT_LENGTH' => (string) (512 * 1024 * 1024),
        ])->postJson('/api/auth/register', []);

        $response->assertStatus(413)->assertJsonPath(
            'message',
            'Las fotos son demasiado grandes para enviarlas juntas. Intenta de nuevo con fotos más livianas.',
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function payloadCliente(): array
    {
        return [
            'name' => 'Ana María Pérez',
            'email' => 'nuevo@example.com',
            'cedula' => '12345678',
            'phone' => '04141234567',
            'password' => 'secreto123',
            'password_confirmation' => 'secreto123',
            'role' => 'cliente',
            'foto_perfil' => UploadedFile::fake()->image('selfie.jpg'),
            'cedula_foto' => UploadedFile::fake()->image('cedula.jpg'),
            'firma_base64' => 'data:image/png;base64,'.self::FIRMA_PNG,
            'sector' => 'Centro, Carúpano',
            'calle' => 'Calle Bolívar',
            'referencia' => 'Frente a la plaza',
            'lat' => '10.4917',
            'lon' => '-63.1944',
            'acepta_terminos' => '1',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function payloadConductor(): array
    {
        return [
            ...$this->payloadCliente(),
            'email' => 'conductor@example.com',
            'cedula' => '87654321',
            'role' => 'conductor',
            'placa' => 'AB123CD',
            'marca' => 'Toyota',
            'modelo' => 'Corolla',
            'color' => 'Blanco',
            'rif' => UploadedFile::fake()->image('rif.jpg'),
            'antecedentes_penales' => UploadedFile::fake()->image('antecedentes.jpg'),
            'licencia' => UploadedFile::fake()->image('licencia.jpg'),
            'certificado_medico' => UploadedFile::fake()->image('medico.jpg'),
            'registro_vehiculo' => UploadedFile::fake()->image('registro.jpg'),
            'poliza_seguro' => UploadedFile::fake()->image('poliza.jpg'),
            'foto_vehiculo' => UploadedFile::fake()->image('vehiculo.jpg'),
        ];
    }
}
