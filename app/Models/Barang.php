<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAdminMaster;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Barang extends Model
{
    use HasFactory;
    use BelongsToAdminMaster;

    protected $fillable = [
        'user_id',
        'kode_barang',
        'nama_barang',
        'harga_jual', // <-- Pastikan ini ada di dalam fillable
    ];
}
