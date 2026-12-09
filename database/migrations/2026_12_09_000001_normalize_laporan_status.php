<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Merapikan penulisan status lama agar seragam dengan status baku aplikasi.
 *
 * Contoh: "menunggu_verifikasi" -> "Menunggu Verifikasi",
 *         "disetujui"           -> "Lengkap",
 *         "perlu_diperbaiki"    -> "Perlu Diperbaiki".
 */
return new class extends Migration {
    private const MAP = [
        'menunggu_verifikasi' => 'Menunggu Verifikasi',
        'belum diverifikasi' => 'Menunggu Verifikasi',
        'belum_diverifikasi' => 'Menunggu Verifikasi',
        'disetujui' => 'Lengkap',
        'perlu_diperbaiki' => 'Perlu Diperbaiki',
        'ditolak' => 'Ditolak',
    ];

    public function up(): void
    {
        DB::table('laporan')->select('id', 'status')->orderBy('id')->each(function ($row) {
            $normalized = self::MAP[strtolower(trim((string) $row->status))] ?? null;

            if ($normalized !== null && $normalized !== $row->status) {
                DB::table('laporan')->where('id', $row->id)->update(['status' => $normalized]);
            }
        });
    }

    public function down(): void
    {
        // Tidak dikembalikan: status baku tetap dipakai agar data konsisten.
    }
};
