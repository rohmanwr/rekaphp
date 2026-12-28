<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCurrentUser;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Pembelian extends Model
{
    use HasFactory;
    use BelongsToCurrentUser;

    protected $fillable = [
        'user_id',
        'kode_manual',
        'nama_alamat',
        'kode_otomatis',
        'nama_barang',
        'nama_device',
        'nama_toko',
        'via',
        'nama_trader',
        'tanggal_beli',
        'total_modal',
        'titipan',
        'status',
        'deskripsi_imei',
        'detail_imei',
        'file_lampiran',
        'is_checked', // Ditambahkan untuk menyimpan status checkbox ringkasan pesanan
    ];

    protected $casts = [
        'file_lampiran' => 'array',
        'is_checked'    => 'boolean', // Memastikan nilai tersimpan sebagai true/false
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
