<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_requests', function (Blueprint $t) {
            $t->id();
            $t->string('first_name');
            $t->string('last_name');
            $t->string('phone_number', 20);
            $t->foreignId('service_id')->constrained()->cascadeOnDelete();
            $t->foreignId('requested_dentist_id')->nullable()->constrained('dentists')->nullOnDelete();
            $t->date('preferred_date');
            $t->string('notes', 500)->nullable();
            $t->string('status')->default('pending')->index(); // pending, approved, rejected
            $t->string('reject_reason')->nullable();
            $t->foreignId('appointment_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('appointment_treatment', function (Blueprint $t) {
            $t->foreignId('appointment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('treatment_id')->constrained()->cascadeOnDelete();
            $t->primary(['appointment_id', 'treatment_id']);
        });

        Schema::table('treatments', function (Blueprint $t) {
            $t->string('status')->default('in_progress'); // in_progress, done
            $t->boolean('is_urgent')->default(false);
            $t->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
        });

        Schema::create('patient_files', function (Blueprint $t) {
            $t->id();
            $t->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $t->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('name');
            $t->string('path');
            $t->timestamps();
        });

        // Link treatments that already point to a visit
        DB::table('appointment_treatment')->insertUsing(
            ['appointment_id', 'treatment_id'],
            DB::table('treatments')->whereNotNull('appointment_id')->select('appointment_id', 'id')
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_files');
        Schema::table('treatments', function (Blueprint $t) {
            $t->dropConstrainedForeignId('invoice_id');
            $t->dropColumn(['status', 'is_urgent']);
        });
        Schema::dropIfExists('appointment_treatment');
        Schema::dropIfExists('booking_requests');
    }
};
