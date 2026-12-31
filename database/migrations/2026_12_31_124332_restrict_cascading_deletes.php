<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // SQLite rebuilds a table to change it. Foreign keys must be off and outside a
    // transaction, otherwise the rebuild would cascade-delete related rows.
    public $withinTransaction = false;

    // table => [column => referenced table]
    private array $keys = [
        'dentists' => ['user_id' => 'users'],
        'appointments' => ['patient_id' => 'patients', 'dentist_id' => 'dentists', 'service_id' => 'services', 'created_by' => 'users'],
        'treatments' => ['patient_id' => 'patients', 'dentist_id' => 'dentists', 'appointment_id' => 'appointments', 'service_id' => 'services'],
        'prescriptions' => ['patient_id' => 'patients', 'dentist_id' => 'dentists', 'appointment_id' => 'appointments'],
        'invoices' => ['patient_id' => 'patients'],
        'payments' => ['invoice_id' => 'invoices', 'received_by' => 'users'],
        'stock_movements' => ['inventory_item_id' => 'inventory_items', 'user_id' => 'users'],
        'booking_requests' => ['service_id' => 'services'],
        'patient_files' => ['patient_id' => 'patients'],
        'tooth_records' => ['patient_id' => 'patients'],
        'clinical_notes' => ['patient_id' => 'patients'],
    ];

    public function up(): void
    {
        $this->apply('restrict');
    }

    public function down(): void
    {
        $this->apply('cascade');
    }

    private function apply(string $onDelete): void
    {
        Schema::withoutForeignKeyConstraints(function () use ($onDelete) {
            foreach ($this->keys as $name => $columns) {
                Schema::table($name, function (Blueprint $table) use ($columns, $onDelete) {
                    foreach ($columns as $column => $on) {
                        $table->dropForeign([$column]);
                        $table->foreign($column)->references('id')->on($on)->onDelete($onDelete);
                    }
                });
            }

            $this->restoreEnums();
        });
    }

    // SQLite loses the enum checks when it rebuilds a table, so state them again
    private function restoreEnums(): void
    {
        Schema::table('appointments', function (Blueprint $t) {
            $t->enum('status', ['pending', 'confirmed', 'checked_in', 'completed', 'cancelled', 'no_show'])->default('pending')->change();
            $t->enum('source', ['online', 'desk', 'dentist'])->default('online')->change();
        });
        Schema::table('invoices', fn (Blueprint $t) => $t->enum('status', ['unpaid', 'partial', 'void', 'paid'])->default('unpaid')->change());
        Schema::table('payments', fn (Blueprint $t) => $t->enum('method', ['cash', 'card', 'transfer'])->default('cash')->change());
        Schema::table('stock_movements', fn (Blueprint $t) => $t->enum('change', ['+', '-'])->default('+')->change());
    }
};
