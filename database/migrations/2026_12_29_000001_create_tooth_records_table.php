<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tooth_records', function (Blueprint $t) {
            $t->id();
            $t->foreignId('patient_id')->constrained()->cascadeOnDelete();
            // A dentist with medical records cannot be deleted
            $t->foreignId('dentist_id')->constrained()->restrictOnDelete();
            $t->unsignedTinyInteger('tooth'); // FDI: 11-48 adult, 51-85 child
            $t->string('condition', 20);
            $t->text('note')->nullable();
            $t->timestamps();
            $t->softDeletes();
            $t->index(['patient_id', 'tooth']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tooth_records');
    }
};
