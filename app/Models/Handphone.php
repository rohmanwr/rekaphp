<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAdminMaster;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Handphone extends Model
{
    use HasFactory;
    use BelongsToAdminMaster;

    protected $fillable = ['user_id', 'brand', 'tipe', 'harga_beli', 'harga_jual', 'stok'];
}
