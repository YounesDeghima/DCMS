<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Only plain new columns and a new table: SQLite does not rebuild anything
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('treatments', fn (Blueprint $t) => $t->string('billing_note')->nullable());
        Schema::table('appointments', function (Blueprint $t) {
            $t->dateTime('started_at')->nullable();
            $t->dateTime('finished_at')->nullable();
        });
        Schema::create('clinical_notes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $t->foreignId('dentist_id')->constrained()->restrictOnDelete();
            $t->foreignId('appointment_id')->nullable()->constrained()->nullOnDelete();
            $t->text('body');
            $t->boolean('is_shared')->default(false);
            $t->timestamps();
            $t->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clinical_notes');
        Schema::table('appointments', fn (Blueprint $t) => $t->dropColumn(['started_at', 'finished_at']));
        Schema::table('treatments', fn (Blueprint $t) => $t->dropColumn('billing_note'));
    }
};
