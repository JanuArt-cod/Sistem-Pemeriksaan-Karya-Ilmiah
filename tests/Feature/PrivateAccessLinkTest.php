<?php

namespace Tests\Feature;

use App\Enums\JuknisVersionStatus;
use App\Enums\SubmissionStatus;
use App\Models\JuknisVersion;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PrivateAccessLinkTest extends TestCase
{
    use RefreshDatabase;

    public function test_reference_number_is_rejected_and_always_redirects_to_access_page(): void
    {
        $response = $this
            ->withSession(['_previous' => ['url' => route('admin.login')]])
            ->post(route('submissions.access.store'), [
                'access_input' => 'PKL-2026-TV7H8UY5',
            ]);

        $response->assertRedirect(route('submissions.access.create'));
        $response->assertSessionHasErrors([
            'access_input' => 'Nomor referensi tidak dapat digunakan untuk membuka laporan. Gunakan token atau tautan privat dari pengajuan pertama Anda. Jika hilang, hubungi pembimbing PKL untuk menerbitkan ulang tautan baru.',
        ]);
    }

    public function test_valid_token_and_full_url_redirect_to_private_portal(): void
    {
        $plainToken = str_repeat('a', 43);
        $this->createSubmission(['access_token_hash' => Submission::hashAccessToken($plainToken)]);

        $fromToken = $this->post(route('submissions.access.store'), [
            'access_input' => $plainToken,
        ]);

        $fromToken->assertRedirect(route('submissions.portal', ['token' => $plainToken]));
        $fromToken->assertHeader('Referrer-Policy', 'no-referrer');
        $fromToken->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');

        $fromUrl = $this->post(route('submissions.access.store'), [
            'access_input' => route('submissions.portal', ['token' => $plainToken]),
        ]);

        $fromUrl->assertRedirect(route('submissions.portal', ['token' => $plainToken]));
    }

    public function test_guest_cannot_access_admin_access_links_page_or_regenerate(): void
    {
        $submission = $this->createSubmission();

        $this->get(route('admin.access-links.index'))
            ->assertRedirect(route('admin.login'));

        $this->post(route('admin.access-links.regenerate', $submission))
            ->assertRedirect(route('admin.login'));
    }

    public function test_admin_can_regenerate_token_invalidating_old_link_and_showing_banner_once(): void
    {
        $admin = $this->createAdmin();
        $oldToken = str_repeat('b', 43);
        $submission = $this->createSubmission([
            'access_token_hash' => Submission::hashAccessToken($oldToken),
        ]);

        $response = $this->actingAs($admin)->post(route('admin.access-links.regenerate', $submission));

        $response->assertRedirect(route('admin.access-links.index'));
        $response->assertSessionHas('issued_access_link');

        $issued = session('issued_access_link');
        $newToken = (string) ($issued['plain_token'] ?? '');

        $this->assertNotEmpty($newToken);
        $this->assertNotSame($oldToken, $newToken);

        $submission->refresh();
        $this->assertSame(Submission::hashAccessToken($newToken), $submission->access_token_hash);

        // Banner token baru tampil sekali setelah redirect
        $firstView = $this->actingAs($admin)->get(route('admin.access-links.index'));
        $firstView->assertOk();
        $firstView->assertSee($newToken);
        $firstView->assertHeader('Referrer-Policy', 'no-referrer');
        $firstView->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');

        // Muat ulang berikutnya tidak lagi menampilkan token satu kali
        $secondView = $this->actingAs($admin)->get(route('admin.access-links.index'));
        $secondView->assertOk();
        $secondView->assertDontSee($newToken);

        // Token lama hangus, token baru aktif
        $this->get(route('submissions.portal', ['token' => $oldToken]))->assertNotFound();
        $this->get(route('submissions.portal', ['token' => $newToken]))->assertOk();
    }

    public function test_admin_regenerate_from_show_redirects_back_to_show_with_privacy_headers(): void
    {
        $admin = $this->createAdmin();
        $submission = $this->createSubmission();

        $response = $this->actingAs($admin)->post(route('admin.access-links.regenerate', $submission), [
            'redirect_to' => 'show',
        ]);

        $response->assertRedirect(route('admin.submissions.show', $submission));
        $response->assertSessionHas('issued_access_link');

        $showResponse = $this->actingAs($admin)->get(route('admin.submissions.show', $submission));
        $showResponse->assertOk();
        $showResponse->assertHeader('Referrer-Policy', 'no-referrer');
        $showResponse->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
        $this->assertStringContainsString('no-store', (string) $showResponse->headers->get('Cache-Control'));
    }

    public function test_regenerate_is_rejected_for_deleting_submission(): void
    {
        $admin = $this->createAdmin();
        $oldHash = Submission::hashAccessToken(str_repeat('c', 43));
        $submission = $this->createSubmission([
            'status' => SubmissionStatus::Deleting,
            'access_token_hash' => $oldHash,
        ]);

        $response = $this->actingAs($admin)->post(route('admin.access-links.regenerate', $submission));

        $response->assertRedirect(route('admin.access-links.index'));
        $response->assertSessionHas('error');
        $response->assertSessionMissing('issued_access_link');
        $this->assertSame($oldHash, $submission->fresh()->access_token_hash);
    }

    private function createAdmin(): User
    {
        return User::query()->create([
            'name' => 'Pembimbing PKL',
            'email' => 'admin@sirapi.test',
            'password' => Hash::make('password-aman-123'),
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createSubmission(array $overrides = []): Submission
    {
        $juknis = JuknisVersion::query()->first() ?? JuknisVersion::query()->create([
            'version_number' => '1.0',
            'title' => 'Pedoman PKL Uji',
            'source_filename' => 'pedoman-uji.pdf',
            'storage_disk' => 'private',
            'document_path' => 'juknis/pedoman-uji.pdf',
            'mime_type' => 'application/pdf',
            'file_size_bytes' => 1024,
            'sha256' => hash('sha256', 'pedoman-uji'),
            'status' => JuknisVersionStatus::Active,
            'published_at' => now(),
        ]);

        return Submission::query()->create(array_merge([
            'juknis_version_id' => $juknis->getKey(),
            'reference_number' => 'PKL-2026-'.strtoupper(substr(md5((string) uniqid('', true)), 0, 8)),
            'access_token_hash' => Submission::hashAccessToken(str_repeat('z', 43)),
            'student_name' => 'Siswa Uji',
            'class_name' => 'XII RPL 1',
            'nis' => '123456',
            'internship_place' => 'PT Uji Coba',
            'whatsapp' => '081234567890',
            'status' => SubmissionStatus::Active,
        ], $overrides));
    }
}