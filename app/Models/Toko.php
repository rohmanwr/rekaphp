<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAdminMaster;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Toko extends Model
{
    use HasFactory;
    use BelongsToAdminMaster;

    protected $fillable = [
        'user_id',
        'kode_toko',
        'nama_toko',
        'lokasi_toko',
        'link_toko',
    ];
}
