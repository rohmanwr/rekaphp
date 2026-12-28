<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCurrentUser;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Keuangan extends Model
{
    use HasFactory;
    use BelongsToCurrentUser;

    protected $table = 'keuangans';

    protected $fillable = [
        'user_id',
        'tanggal_input',
        'tempat_aset',
        'hutang',
        'total_bersih_aset',
        'total_modal_aset_hp',
        'total_unit_aset_hp',
    ];

    protected $casts = [
        'tempat_aset' => 'array',
        'hutang' => 'array',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
