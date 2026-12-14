<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ProfileUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed(): void
    {
        $this->actingAs($user = User::factory()->create());

        $this->get(route('profile.edit'))->assertOk();
    }

    public function test_profile_information_can_be_updated(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        $response = Livewire::test('pages::settings.profile')
            ->set('name', 'Test User')
            ->set('email', 'test@example.com')
            ->call('updateProfileInformation');

        $response->assertHasNoErrors();

        $user->refresh();

        $this->assertEquals('Test User', $user->name);
        $this->assertEquals('test@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
    }

    public function test_email_verification_status_is_unchanged_when_email_address_is_unchanged(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        $response = Livewire::test('pages::settings.profile')
            ->set('name', 'Test User')
            ->set('email', $user->email)
            ->call('updateProfileInformation');

        $response->assertHasNoErrors();

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_user_can_delete_their_account(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        $response = Livewire::test('pages::settings.delete-user-modal')
            ->set('password', 'password')
            ->call('deleteUser');

        $response
            ->assertHasNoErrors()
            ->assertRedirect('/');

        $this->assertNull($user->fresh());
        $this->assertFalse(auth()->check());
    }

    public function test_deleting_the_account_removes_its_photo(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('avatars/maria.jpg', 'photo');
        $user = User::factory()->create();
        $user->forceFill(['avatar' => 'avatars/maria.jpg'])->save();

        $this->actingAs($user);

        Livewire::test('pages::settings.delete-user-modal')
            ->set('password', 'password')
            ->call('deleteUser')
            ->assertHasNoErrors();

        Storage::disk('public')->assertMissing('avatars/maria.jpg');
    }

    public function test_a_new_photo_replaces_the_old_one(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('avatars/old.jpg', 'photo');
        $user = User::factory()->create();
        $user->forceFill(['avatar' => 'avatars/old.jpg'])->save();

        Livewire::actingAs($user)
            ->test('pages::settings.profile')
            ->set('photo', UploadedFile::fake()->createWithContent('avatar.png', $this->png(256, 256)))
            ->assertHasNoErrors()
            ->assertRedirect(route('profile.edit'));

        $avatar = $user->fresh()->avatar;
        $this->assertStringStartsWith('avatars/', (string) $avatar);
        Storage::disk('public')->assertExists((string) $avatar);
        Storage::disk('public')->assertMissing('avatars/old.jpg');
    }

    public function test_a_photo_that_skipped_the_crop_or_is_not_an_image_is_refused(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();

        foreach ([
            UploadedFile::fake()->createWithContent('avatar.png', $this->png(1200, 900)),
            UploadedFile::fake()->createWithContent('avatar.txt', 'not an image'),
        ] as $file) {
            Livewire::actingAs($user)
                ->test('pages::settings.profile')
                ->set('photo', $file)
                ->assertHasErrors('photo');
        }

        $this->assertNull($user->fresh()->avatar);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_the_photo_can_be_removed(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('avatars/maria.jpg', 'photo');
        $user = User::factory()->create();
        $user->forceFill(['avatar' => 'avatars/maria.jpg'])->save();

        Livewire::actingAs($user)
            ->test('pages::settings.profile')
            ->assertSeeHtml('data-test="avatar-remove"')
            ->call('removePhoto')
            ->assertRedirect(route('profile.edit'));

        $this->assertNull($user->fresh()->avatar);
        Storage::disk('public')->assertMissing('avatars/maria.jpg');
    }

    public function test_correct_password_must_be_provided_to_delete_account(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        $response = Livewire::test('pages::settings.delete-user-modal')
            ->set('password', 'wrong-password')
            ->call('deleteUser');

        $response->assertHasErrors(['password']);

        $this->assertNotNull($user->fresh());
    }

    private function png(int $width, int $height): string
    {
        $chunk = fn (string $type, string $data) => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
        $rows = str_repeat("\0".str_repeat("\0\0\0", $width), $height);

        return "\x89PNG\r\n\x1a\n"
            .$chunk('IHDR', pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0))
            .$chunk('IDAT', (string) gzcompress($rows))
            .$chunk('IEND', '');
    }
}
