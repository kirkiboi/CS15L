<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->string('payment_status')->default('unpaid')->after('status');
            $table->timestamp('payment_deadline_at')->nullable()->after('payment_status');
            $table->timestamp('renter_handover_confirmed_at')->nullable()->after('payment_deadline_at');
            $table->timestamp('owner_handover_confirmed_at')->nullable()->after('renter_handover_confirmed_at');
            $table->timestamp('returned_at')->nullable()->after('owner_handover_confirmed_at');

            $table->index(['status', 'payment_deadline_at']);
            $table->index('payment_status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropIndex(['status', 'payment_deadline_at']);
            $table->dropIndex(['payment_status']);

            $table->dropColumn([
                'payment_status',
                'payment_deadline_at',
                'renter_handover_confirmed_at',
                'owner_handover_confirmed_at',
                'returned_at',
            ]);
        });
    }
};
