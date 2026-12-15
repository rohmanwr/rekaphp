<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('keuangans', function (Blueprint $table) {
            $table->decimal('total_modal_aset_hp', 15, 2)->nullable();
            $table->unsignedInteger('total_unit_aset_hp')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('keuangans', function (Blueprint $table) {
            $table->dropColumn(['total_modal_aset_hp', 'total_unit_aset_hp']);
        });
    }
};
