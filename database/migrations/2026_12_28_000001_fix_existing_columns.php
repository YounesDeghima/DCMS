<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // SQLite rebuilds a table to change it. Foreign keys must be off and outside a
    // transaction, otherwise the rebuild would cascade-delete related rows.
    public $withinTransaction = false;

    public function up(): void
    {
        Schema::withoutForeignKeyConstraints(function () {
            Schema::table('users', fn (Blueprint $t) => $t->string('phone_number', 20)->change());
            Schema::table('dentists', fn (Blueprint $t) => $t->string('specialty')->change());
            Schema::table('patients', function (Blueprint $t) {
                $t->unsignedBigInteger('user_id')->nullable()->change();
                $t->date('birth_date')->nullable()->change();
                $t->enum('gender', ['Male', 'Female'])->nullable()->change();
                foreach (['address', 'allergies', 'medical_notes', 'email'] as $column) {
                    $t->string($column)->nullable()->change();
                }
            });
            Schema::table('appointments', fn (Blueprint $t) => $t->string('notes')->nullable()->change());
            Schema::table('treatments', function (Blueprint $t) {
                $t->string('notes')->nullable()->change();
                $t->dateTime('preformed_at')->nullable()->change();
            });
        });

        // Numbers saved as integers lost their leading 0
        foreach (DB::table('users')->get(['id', 'phone_number']) as $user) {
            if (strlen($user->phone_number) === 9) {
                DB::table('users')->where('id', $user->id)->update(['phone_number' => '0'.$user->phone_number]);
            }
        }
    }

    public function down(): void {} // widening columns is safe to keep
};
