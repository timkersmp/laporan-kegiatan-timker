<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Petugas;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_login_and_is_redirected_to_dashboard(): void
    {
        $admin = Admin::create([
            'nama' => 'Administrator',
            'username' => 'admin',
            'password' => Hash::make('rahasia123'),
            'role' => 'admin_biasa',
            'status' => 'aktif',
        ]);

        $response = $this->post('/login', [
            'role' => 'admin',
            'username' => 'admin',
            'password' => 'rahasia123',
        ]);

        $response->assertRedirect(route('dashboard'));
        $this->assertSame($admin->id, session('user_id'));
        $this->assertSame('admin_biasa', session('role'));
    }

    public function test_verifikator_can_login_as_verifikator_and_open_report_pages(): void
    {
        $verifikator = Admin::create([
            'nama' => 'Verifikator',
            'username' => 'verifikator',
            'password' => Hash::make('rahasia123'),
            'role' => 'verifikator',
            'status' => 'aktif',
        ]);

        $response = $this->post('/login', [
            'role' => 'verifikator',
            'username' => 'verifikator',
            'password' => 'rahasia123',
        ]);

        $response->assertRedirect(route('reports.index'));
        $this->assertSame($verifikator->id, session('user_id'));
        $this->assertSame('verifikator', session('role'));

        $this->get(route('reports.index'))->assertOk();
        $this->get(route('reports.archive'))->assertOk();
    }

    public function test_karyawan_can_login_as_petugas(): void
    {
        $petugas = Petugas::create([
            'nama' => 'Siti Rahmawati',
            'nip' => '198812342019032001',
            'jabatan' => 'Staf Administrasi',
            'username' => 'siti',
            'password' => Hash::make('rahasia123'),
        ]);

        $response = $this->post('/login', [
            'role' => 'karyawan',
            'username' => 'siti',
            'password' => 'rahasia123',
        ]);

        $response->assertRedirect(route('employee.dashboard'));
        $this->assertSame($petugas->id, session('user_id'));
        $this->assertSame('petugas', session('role'));
    }

    public function test_plaintext_legacy_password_is_rehashed_after_successful_login(): void
    {
        $admin = Admin::create([
            'nama' => 'Administrator Lama',
            'username' => 'adminlama',
            'password' => 'admin123',
            'role' => 'admin_biasa',
            'status' => 'aktif',
        ]);

        $this->post('/login', [
            'role' => 'admin',
            'username' => 'adminlama',
            'password' => 'admin123',
        ])->assertRedirect(route('dashboard'));

        $stored = $admin->fresh()->password;

        $this->assertNotSame('admin123', $stored);
        $this->assertTrue(Hash::check('admin123', $stored));
    }

    public function test_wrong_role_is_rejected(): void
    {
        Admin::create([
            'nama' => 'Verifikator',
            'username' => 'verifikator',
            'password' => Hash::make('rahasia123'),
            'role' => 'verifikator',
            'status' => 'aktif',
        ]);

        $this->from('/login')->post('/login', [
            'role' => 'admin',
            'username' => 'verifikator',
            'password' => 'rahasia123',
        ])->assertRedirect('/login');

        $this->assertNull(session('user_id'));
    }
}
