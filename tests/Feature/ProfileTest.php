<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->get('/profile');

        $response->assertOk();
    }

    public function test_profile_information_can_be_updated(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => 'test@example.com',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $user->refresh();

        $this->assertSame('Test User', $user->name);
        $this->assertSame('test@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
    }

    public function test_email_verification_status_is_unchanged_when_the_email_address_is_unchanged(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => $user->email,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_user_can_upload_a_profile_photo(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => $user->name,
                'email' => $user->email,
                'foto_perfil' => UploadedFile::fake()->image('perfil.jpg'),
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $user->refresh();

        $this->assertNotNull($user->foto_perfil);
        $this->assertFileExists(public_path($user->foto_perfil));
        $this->assertStringContainsString($user->foto_perfil, $user->foto_perfil_url);

        @unlink(public_path($user->foto_perfil));
    }

    public function test_user_can_replace_their_profile_photo(): void
    {
        $dir = public_path('fotos-perfil');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        file_put_contents($dir.'/anterior.jpg', 'contenido');

        $user = User::factory()->create(['foto_perfil' => 'fotos-perfil/anterior.jpg']);

        $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => $user->name,
                'email' => $user->email,
                'foto_perfil' => UploadedFile::fake()->image('nueva.png'),
            ])
            ->assertSessionHasNoErrors();

        $user->refresh();

        $this->assertFileDoesNotExist(public_path('fotos-perfil/anterior.jpg'));
        $this->assertFileExists(public_path($user->foto_perfil));

        @unlink(public_path($user->foto_perfil));
    }

    public function test_user_can_delete_their_profile_photo(): void
    {
        $dir = public_path('fotos-perfil');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        file_put_contents($dir.'/actual.jpg', 'contenido');

        $user = User::factory()->create(['foto_perfil' => 'fotos-perfil/actual.jpg']);

        $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => $user->name,
                'email' => $user->email,
                'eliminar_foto' => true,
            ])
            ->assertSessionHasNoErrors();

        $user->refresh();

        $this->assertNull($user->foto_perfil);
        $this->assertNull($user->foto_perfil_url);
        $this->assertFileDoesNotExist(public_path('fotos-perfil/actual.jpg'));
    }

    public function test_profile_photo_must_be_a_valid_image(): void
    {
        $user = User::factory()->create();

        $this
            ->actingAs($user)
            ->from('/profile')
            ->patch('/profile', [
                'name' => $user->name,
                'email' => $user->email,
                'foto_perfil' => UploadedFile::fake()->create('documento.pdf', 100),
            ])
            ->assertSessionHasErrors('foto_perfil')
            ->assertRedirect('/profile');

        $this->assertNull($user->fresh()->foto_perfil);
    }

    public function test_uploaded_profile_photo_is_compressed_to_at_most_500_kb(): void
    {
        $user = User::factory()->create();
        $temporary = $this->createNoisyJpeg();

        $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => $user->name,
                'email' => $user->email,
                'foto_perfil' => new UploadedFile($temporary, 'grande.jpg', 'image/jpeg', null, true),
            ])
            ->assertSessionHasNoErrors();

        $user->refresh();

        $this->assertNotNull($user->foto_perfil);
        $this->assertLessThanOrEqual(512000, filesize(public_path($user->foto_perfil)));

        @unlink(public_path($user->foto_perfil));
        @unlink($temporary);
    }

    private function createNoisyJpeg(): string
    {
        $width = 1400;
        $height = 1400;
        $block = 8;

        $image = imagecreatetruecolor($width, $height);
        $colors = [];

        for ($i = 0; $i < 256; $i++) {
            $colors[] = imagecolorallocate(
                $image,
                random_int(0, 255),
                random_int(0, 255),
                random_int(0, 255),
            );
        }

        for ($y = 0; $y < $height; $y += $block) {
            for ($x = 0; $x < $width; $x += $block) {
                imagefilledrectangle(
                    $image,
                    $x,
                    $y,
                    min($x + $block - 1, $width - 1),
                    min($y + $block - 1, $height - 1),
                    $colors[array_rand($colors)],
                );
            }
        }

        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.uniqid('foto-perfil-', true).'.jpg';
        imagejpeg($image, $path, 100);
        imagedestroy($image);

        return $path;
    }

    public function test_user_can_delete_their_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->delete('/profile', [
                'password' => 'password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/');

        $this->assertGuest();
        $this->assertNull($user->fresh());
    }

    public function test_correct_password_must_be_provided_to_delete_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/profile')
            ->delete('/profile', [
                'password' => 'wrong-password',
            ]);

        $response
            ->assertSessionHasErrors('password')
            ->assertRedirect('/profile');

        $this->assertNotNull($user->fresh());
    }
}
