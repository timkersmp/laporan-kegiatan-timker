<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Kegiatan;
use App\Models\Laporan;
use App\Models\Petugas;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ReportWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function petugas(string $username = 'siti'): Petugas
    {
        return Petugas::create([
            'nama' => 'Siti Rahmawati',
            'nip' => '198812342019032001',
            'jabatan' => 'Staf Administrasi',
            'username' => $username,
            'password' => Hash::make('rahasia123'),
        ]);
    }

    private function admin(): Admin
    {
        return Admin::create([
            'nama' => 'Administrator',
            'username' => 'admin',
            'password' => Hash::make('rahasia123'),
            'role' => 'admin_biasa',
            'status' => 'aktif',
        ]);
    }

    private function laporan(Petugas $petugas, string $status = Laporan::STATUS_MENUNGGU, ?string $catatan = null): Laporan
    {
        $kegiatan = Kegiatan::create([
            'nama_kegiatan' => 'Sosialisasi Kurikulum Merdeka',
            'tanggal_kegiatan' => '2026-11-10',
            'lokasi_kegiatan' => 'Bandung',
        ]);

        return Laporan::create([
            'kegiatan_id' => $kegiatan->id,
            'petugas_id' => $petugas->id,
            'isi_laporan' => 'Sosialisasi berjalan lancar dan diikuti 45 peserta.',
            'status' => $status,
            'catatan_admin' => $catatan,
            'dibuat_pada' => now(),
        ]);
    }

    public function test_petugas_can_submit_report_with_attachment(): void
    {
        Storage::fake('public');
        $petugas = $this->petugas();

        $response = $this->withSession(['user_id' => $petugas->id, 'role' => 'petugas', 'name' => $petugas->nama])
            ->post(route('reports.store'), [
                'nama_kegiatan' => 'Monitoring Implementasi Kurikulum',
                'tanggal_kegiatan' => '2026-11-17',
                'lokasi_kegiatan' => 'Garut',
                'isi_laporan' => 'Monitoring lapangan selesai dan temuan sudah dicatat.',
                'lampiran_file' => UploadedFile::fake()->create('laporan.pdf', 100, 'application/pdf'),
            ]);

        $response->assertRedirect();

        $laporan = Laporan::where('petugas_id', $petugas->id)->firstOrFail();
        $this->assertSame(Laporan::STATUS_MENUNGGU, $laporan->status);
        $this->assertNotNull($laporan->lampiran);
        Storage::disk('public')->assertExists($laporan->lampiran);
        $this->assertDatabaseHas('laporan_riwayat', [
            'laporan_id' => $laporan->id,
            'status_lama' => null,
            'status_baru' => Laporan::STATUS_MENUNGGU,
        ]);
    }

    public function test_admin_can_approve_report_and_history_is_recorded(): void
    {
        $admin = $this->admin();
        $laporan = $this->laporan($this->petugas());

        $this->withSession(['user_id' => $admin->id, 'role' => 'admin_biasa', 'name' => $admin->nama])
            ->patch(route('reports.review', $laporan), ['status' => Laporan::STATUS_LENGKAP])
            ->assertRedirect();

        $this->assertSame(Laporan::STATUS_LENGKAP, $laporan->fresh()->status);
        $this->assertDatabaseHas('laporan_riwayat', [
            'laporan_id' => $laporan->id,
            'status_lama' => Laporan::STATUS_MENUNGGU,
            'status_baru' => Laporan::STATUS_LENGKAP,
            'diubah_oleh' => 'Administrator',
            'role' => 'admin_biasa',
        ]);
    }

    public function test_rejected_report_stays_visible_in_admin_list(): void
    {
        $admin = $this->admin();
        $laporan = $this->laporan($this->petugas());

        $this->withSession(['user_id' => $admin->id, 'role' => 'admin_biasa', 'name' => $admin->nama])
            ->patch(route('reports.reject', $laporan), ['catatan_admin' => 'Lampiran belum lengkap.'])
            ->assertRedirect(route('reports.index'));

        $this->assertSame(Laporan::STATUS_DITOLAK, $laporan->fresh()->status);

        $this->withSession(['user_id' => $admin->id, 'role' => 'admin_biasa', 'name' => $admin->nama])
            ->get(route('reports.index'))
            ->assertOk()
            ->assertSee('Sosialisasi berjalan lancar')
            ->assertSee(Laporan::STATUS_DITOLAK)
            ->assertSee('Lampiran belum lengkap.');
    }

    public function test_legacy_underscore_status_is_treated_as_pending(): void
    {
        $admin = $this->admin();
        $petugas = $this->petugas();

        $kegiatan = Kegiatan::create([
            'nama_kegiatan' => 'Evaluasi Laporan Kegiatan Sekolah',
            'tanggal_kegiatan' => '2026-11-21',
            'lokasi_kegiatan' => 'Cimahi',
        ]);

        // Simulasi data lama yang masih memakai gaya penulisan garis bawah.
        DB::table('laporan')->insert([
            'kegiatan_id' => $kegiatan->id,
            'petugas_id' => $petugas->id,
            'isi_laporan' => 'Laporan lama dengan status menunggu_verifikasi.',
            'status' => 'menunggu_verifikasi',
            'dibuat_pada' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->withSession(['user_id' => $admin->id, 'role' => 'admin_biasa', 'name' => $admin->nama])
            ->get(route('reports.index'))
            ->assertOk()
            ->assertSee('Laporan lama dengan status menunggu_verifikasi.');
    }

    public function test_verifikator_can_review_report(): void
    {
        $verifikator = Admin::create([
            'nama' => 'Verifikator',
            'username' => 'verifikator',
            'password' => Hash::make('rahasia123'),
            'role' => 'verifikator',
            'status' => 'aktif',
        ]);
        $laporan = $this->laporan($this->petugas());

        $this->withSession(['user_id' => $verifikator->id, 'role' => 'verifikator', 'name' => $verifikator->nama])
            ->patch(route('reports.review', $laporan), ['status' => Laporan::STATUS_LENGKAP])
            ->assertRedirect();

        $this->assertSame(Laporan::STATUS_LENGKAP, $laporan->fresh()->status);
        $this->assertDatabaseHas('laporan_riwayat', [
            'laporan_id' => $laporan->id,
            'status_baru' => Laporan::STATUS_LENGKAP,
            'role' => 'verifikator',
        ]);
    }

    public function test_finalized_report_cannot_be_rejected_directly(): void
    {
        $admin = $this->admin();
        $laporan = $this->laporan($this->petugas(), Laporan::STATUS_LENGKAP);

        $this->withSession(['user_id' => $admin->id, 'role' => 'admin_biasa', 'name' => $admin->nama])
            ->patch(route('reports.reject', $laporan), ['catatan_admin' => 'Ingin ditolak ulang.'])
            ->assertSessionHas('error');

        $this->assertSame(Laporan::STATUS_LENGKAP, $laporan->fresh()->status);
    }

    public function test_petugas_cannot_delete_another_petugas_report(): void
    {
        $pemilik = $this->petugas('pemilik');
        $lain = $this->petugas('lain');
        $laporan = $this->laporan($pemilik);

        $this->withSession(['user_id' => $lain->id, 'role' => 'petugas', 'name' => $lain->nama])
            ->delete(route('employee.reports.destroy', $laporan))
            ->assertForbidden();

        $this->assertDatabaseHas('laporan', ['id' => $laporan->id]);
    }
}
