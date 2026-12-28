<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            // change() drops anything not restated, so keep the default
            $table->enum('source', ['online', 'desk', 'dentist'])->default('online')->change();
        });
    }

    public function down(): void
    {
        // The old column can't hold 'dentist', so move those rows first
        DB::table('appointments')->where('source', 'dentist')->update(['source' => 'desk']);

        Schema::table('appointments', function (Blueprint $table) {
            $table->enum('source', ['online', 'desk'])->default('online')->change();
        });
    }
};
