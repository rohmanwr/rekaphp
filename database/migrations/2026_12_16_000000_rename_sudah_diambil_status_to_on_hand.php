<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('pembelians')
            ->where('status', 'Sudah Diambil')
            ->update(['status' => 'On Hand']);
    }

    public function down(): void
    {
        DB::table('pembelians')
            ->where('status', 'On Hand')
            ->update(['status' => 'Sudah Diambil']);
    }
};
