<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LaporanRiwayat extends Model
{
    protected $table = 'laporan_riwayat';

    protected $guarded = ['id'];

    public function laporan()
    {
        return $this->belongsTo(Laporan::class);
    }
}
