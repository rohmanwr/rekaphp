<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['barangs', 'tokos', 'devices', 'handphones', 'penjualans', 'invoices'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->foreignId('user_id')->nullable()->after('id')->constrained()->nullOnDelete();
            });
        }

        Schema::table('keuangans', function (Blueprint $table) {
            $table->dropUnique(['tanggal_input']);
            $table->foreignId('user_id')->nullable()->after('id')->constrained()->nullOnDelete();
            $table->unique(['user_id', 'tanggal_input']);
        });

        $adminId = DB::table('users')
            ->whereRaw('LOWER(role) = ?', ['admin'])
            ->orderBy('id')
            ->value('id');

        if ($adminId) {
            foreach (['barangs', 'tokos', 'devices', 'handphones'] as $tableName) {
                DB::table($tableName)->whereNull('user_id')->update(['user_id' => $adminId]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('keuangans', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'tanggal_input']);
            $table->dropForeign(['user_id']);
            $table->dropColumn('user_id');
            $table->unique('tanggal_input');
        });

        foreach (['barangs', 'tokos', 'devices', 'handphones', 'penjualans', 'invoices'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropForeign(['user_id']);
                $table->dropColumn('user_id');
            });
        }
    }
};
