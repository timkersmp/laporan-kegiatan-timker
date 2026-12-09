<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Laporan extends Model
{
    public const STATUS_MENUNGGU = 'Menunggu Verifikasi';
    public const STATUS_LENGKAP = 'Lengkap';
    public const STATUS_PERLU_DIPERBAIKI = 'Perlu Diperbaiki';
    public const STATUS_DITOLAK = 'Ditolak';

    /**
     * Satu-satunya daftar status yang dipakai aplikasi. Nilai lama dari
     * sistem sebelumnya tetap dibaca lewat alias di bawah agar tidak hilang.
     */
    public const STATUSES = [
        self::STATUS_MENUNGGU,
        self::STATUS_LENGKAP,
        self::STATUS_PERLU_DIPERBAIKI,
        self::STATUS_DITOLAK,
    ];

    /**
     * Alias status lama (huruf kecil, pakai garis bawah, dsb.) yang mungkin
     * masih tersimpan di database hasil migrasi dari sistem sebelumnya.
     */
    private const STATUS_ALIASES = [
        'menunggu_verifikasi' => self::STATUS_MENUNGGU,
        'belum diverifikasi' => self::STATUS_MENUNGGU,
        'belum_diverifikasi' => self::STATUS_MENUNGGU,
        'disetujui' => self::STATUS_LENGKAP,
        'perlu_diperbaiki' => self::STATUS_PERLU_DIPERBAIKI,
        'ditolak' => self::STATUS_DITOLAK,
    ];

    protected $table = 'laporan';

    protected $guarded = ['id'];

    protected $casts = ['dibuat_pada' => 'datetime'];

    public static function normalizeStatus($status): ?string
    {
        if (!is_string($status) || trim($status) === '') {
            return null;
        }

        $trimmed = trim($status);

        return self::STATUS_ALIASES[strtolower($trimmed)] ?? $trimmed;
    }

    /**
     * Simpan selalu dalam bentuk baku, apa pun gaya penulisan yang dikirim.
     */
    public function setStatusAttribute($value): void
    {
        $this->attributes['status'] = self::normalizeStatus($value);
    }

    /**
     * Data lama yang belum dimigrasi tetap tampil dan dibandingkan dengan benar.
     */
    public function getStatusAttribute($value): ?string
    {
        return self::normalizeStatus($value);
    }

    public function getBadgeClassAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_LENGKAP => 'badge-success',
            self::STATUS_PERLU_DIPERBAIKI => 'badge-warning',
            self::STATUS_DITOLAK => 'badge-danger',
            default => 'badge-info',
        };
    }

    /**
     * Semua variasi penulisan yang mengarah ke satu status baku. Dipakai untuk
     * query agar laporan lama tetap ikut terbaca.
     */
    public static function statusVariants(string $status): array
    {
        $canonical = self::normalizeStatus($status);
        $variants = [$canonical];

        foreach (self::STATUS_ALIASES as $alias => $mapped) {
            if ($mapped === $canonical) {
                $variants[] = $alias;
            }
        }

        return array_values(array_unique($variants));
    }

    public static function variantsFor(array $statuses): array
    {
        $variants = [];

        foreach ($statuses as $status) {
            $variants = array_merge($variants, self::statusVariants($status));
        }

        return array_values(array_unique($variants));
    }

    /**
     * Laporan yang masih menunggu verifikasi.
     */
    public static function pendingStatuses(): array
    {
        return self::statusVariants(self::STATUS_MENUNGGU);
    }

    /**
     * Laporan yang masih perlu ditangani admin: baru masuk, perlu diperbaiki,
     * atau ditolak. Inilah yang sebelumnya menghilang dari daftar admin.
     */
    public static function openStatuses(): array
    {
        return self::variantsFor([
            self::STATUS_MENUNGGU,
            self::STATUS_PERLU_DIPERBAIKI,
            self::STATUS_DITOLAK,
        ]);
    }

    public function scopePending($query)
    {
        return $query->whereIn('status', self::pendingStatuses());
    }

    public function scopeOpen($query)
    {
        return $query->whereIn('status', self::openStatuses());
    }

    public function petugas()
    {
        return $this->belongsTo(Petugas::class);
    }

    public function kegiatan()
    {
        return $this->belongsTo(Kegiatan::class);
    }

    public function riwayat()
    {
        return $this->hasMany(LaporanRiwayat::class)->latest('id');
    }
}
