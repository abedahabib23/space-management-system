<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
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

    public function test_user_can_not_delete_their_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->delete('/profile', [
                'password' => 'password',
            ]);

        $response->assertMethodNotAllowed();
        $this->assertModelExists($user);
    }

    public function test_profile_update_ignores_role_and_active_status(): void
    {
        $user = User::factory()->employee()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => $user->email,
                'role' => 'admin',
                'is_active' => '0',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $user->refresh();

        $this->assertSame('Test User', $user->name);
        $this->assertSame(UserRole::Employee, $user->role);
        $this->assertTrue($user->is_active);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function patchProfile(User $user, array $extra = []): TestResponse
    {
        return $this->actingAs($user)->from('/profile')->patch('/profile', array_merge([
            'name' => $user->name,
            'email' => $user->email,
        ], $extra));
    }

    public function test_user_uploads_a_photo_to_the_public_disk(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();

        $this->patchProfile($user, ['photo' => UploadedFile::fake()->image('me.jpg', 400, 400)])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $user->refresh();
        $this->assertNotNull($user->photo_path);
        $this->assertStringStartsWith('users/photos/', $user->photo_path);
        $this->assertStringNotContainsString('me.jpg', $user->photo_path);
        Storage::disk('public')->assertExists($user->photo_path);

        // Shown in the menu and on the profile page.
        $this->actingAs($user)->get('/profile')->assertOk()->assertSee($user->photoUrl(), false);
    }

    public function test_a_new_photo_replaces_and_deletes_the_old_file(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();
        $this->patchProfile($user, ['photo' => UploadedFile::fake()->image('one.png')]);
        $old = $user->refresh()->photo_path;

        $this->patchProfile($user, ['photo' => UploadedFile::fake()->image('two.webp')])->assertSessionHasNoErrors();

        $new = $user->refresh()->photo_path;
        $this->assertNotSame($old, $new);
        Storage::disk('public')->assertMissing($old);
        Storage::disk('public')->assertExists($new);
    }

    public function test_saving_without_a_photo_keeps_it_and_remove_deletes_it(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();
        $this->patchProfile($user, ['photo' => UploadedFile::fake()->image('me.jpg')]);
        $path = $user->refresh()->photo_path;

        $this->patchProfile($user, ['name' => 'New Name'])->assertSessionHasNoErrors();
        $this->assertSame($path, $user->refresh()->photo_path);
        Storage::disk('public')->assertExists($path);

        $this->patchProfile($user, ['remove_photo' => '1'])->assertSessionHasNoErrors();
        $this->assertNull($user->refresh()->photo_path);
        Storage::disk('public')->assertMissing($path);
    }

    /**
     * @return array<string, array{0: Closure(): UploadedFile}>
     */
    public static function badPhotos(): array
    {
        return [
            'pdf' => [fn () => UploadedFile::fake()->create('cv.pdf', 100, 'application/pdf')],
            'svg' => [fn () => UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>')],
            'gif' => [fn () => UploadedFile::fake()->image('anim.gif')],
            'over 2 MB' => [fn () => UploadedFile::fake()->image('big.jpg')->size(2049)],
            'too wide' => [fn () => UploadedFile::fake()->image('wide.jpg', 4001, 10)],
        ];
    }

    #[DataProvider('badPhotos')]
    public function test_bad_photos_are_refused(Closure $file): void
    {
        Storage::fake('public');
        $user = User::factory()->create();

        $this->patchProfile($user, ['photo' => $file()])
            ->assertRedirect('/profile')
            ->assertSessionHasErrors('photo');

        $this->assertNull($user->refresh()->photo_path);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_photo_path_cannot_be_posted_directly(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();

        $this->patchProfile($user, ['photo_path' => '../../.env'])->assertSessionHasNoErrors();

        $this->assertNull($user->refresh()->photo_path);
    }

    public function test_jpeg_metadata_is_stripped_and_orientation_applied(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();

        // A 40×20 JPEG with an EXIF block: Orientation = 6 (rotate 90° clockwise) plus marker text.
        $file = UploadedFile::fake()->createWithContent('phone.jpg', $this->jpegWithExif(40, 20, orientation: 6, marker: 'SECRET-GPS-31.5,34.4'));

        $this->patchProfile($user, ['photo' => $file])->assertSessionHasNoErrors();

        $stored = Storage::disk('public')->get($user->refresh()->photo_path);
        $this->assertStringEndsWith('.jpg', $user->photo_path);
        $this->assertStringNotContainsString('SECRET-GPS', $stored);
        $this->assertStringNotContainsString('Exif', $stored);

        // Still a valid image, turned upright: 20 wide and 40 high.
        $size = getimagesizefromstring($stored);
        $this->assertSame([20, 40, IMAGETYPE_JPEG], [$size[0], $size[1], $size[2]]);
    }

    public function test_png_text_chunks_are_stripped(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();

        $file = UploadedFile::fake()->createWithContent('avatar.png', $this->pngWithText('Comment', 'SECRET-DEVICE-ID'));

        $this->patchProfile($user, ['photo' => $file])->assertSessionHasNoErrors();

        $stored = Storage::disk('public')->get($user->refresh()->photo_path);
        $this->assertStringEndsWith('.png', $user->photo_path);
        $this->assertStringNotContainsString('SECRET-DEVICE-ID', $stored);
        $this->assertSame(IMAGETYPE_PNG, getimagesizefromstring($stored)[2]);
    }

    /**
     * A GD-made JPEG with an APP1 EXIF segment (little-endian TIFF, one Orientation entry)
     * followed by marker text, inserted right after the start-of-image marker.
     */
    private function jpegWithExif(int $width, int $height, int $orientation, string $marker): string
    {
        $image = imagecreatetruecolor($width, $height);
        ob_start();
        imagejpeg($image);
        $jpeg = (string) ob_get_clean();

        $tiff = "II\x2a\x00\x08\x00\x00\x00"
            ."\x01\x00"
            ."\x12\x01\x03\x00\x01\x00\x00\x00".pack('v', $orientation)."\x00\x00"
            ."\x00\x00\x00\x00";
        $payload = "Exif\x00\x00".$tiff.$marker;
        $app1 = "\xFF\xE1".pack('n', strlen($payload) + 2).$payload;

        return substr($jpeg, 0, 2).$app1.substr($jpeg, 2);
    }

    /**
     * A GD-made PNG with a tEXt chunk inserted before IEND.
     */
    private function pngWithText(string $keyword, string $text): string
    {
        $image = imagecreatetruecolor(10, 10);
        ob_start();
        imagepng($image);
        $png = (string) ob_get_clean();

        $data = $keyword."\x00".$text;
        $chunk = pack('N', strlen($data)).'tEXt'.$data.pack('N', crc32('tEXt'.$data));
        $iend = strrpos($png, 'IEND') - 4;

        return substr($png, 0, $iend).$chunk.substr($png, $iend);
    }

    public function test_staff_list_shows_photos_and_initials(): void
    {
        Storage::fake('public');
        $admin = User::factory()->admin()->create(['name' => 'Admin Person']);
        $employee = User::factory()->employee()->create(['name' => 'Omar Saleh']);
        $this->patchProfile($employee, ['photo' => UploadedFile::fake()->image('omar.jpg')]);

        $this->actingAs($admin)->get(route('staff.index'))
            ->assertOk()
            ->assertSee($employee->refresh()->photoUrl(), false)
            ->assertSee('alt="Omar Saleh"', false)
            ->assertSee('>A</span>', false);
    }
}
