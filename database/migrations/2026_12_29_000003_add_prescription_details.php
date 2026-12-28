<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prescriptions', function (Blueprint $t) {
            foreach (['medicine', 'dose', 'frequency', 'duration'] as $column) {
                $t->string($column)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('prescriptions', fn (Blueprint $t) => $t->dropColumn(['medicine', 'dose', 'frequency', 'duration']));
    }
};
