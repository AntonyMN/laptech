<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quotes', function (Blueprint $table) {
            $table->text('response_notes')->nullable()->after('status');
            $table->decimal('estimated_amount', 12, 2)->nullable()->after('response_notes');
            $table->timestamp('responded_at')->nullable()->after('estimated_amount');
            $table->foreignId('responded_by')->nullable()->after('responded_at')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('quotes', function (Blueprint $table) {
            $table->dropForeign(['responded_by']);
            $table->dropColumn(['response_notes', 'estimated_amount', 'responded_at', 'responded_by']);
        });
    }
};
