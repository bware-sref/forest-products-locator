<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Kept apart from last_sent_at (the email), so an email that fails is retried without repeating the panel notice.
     */
    public function up(): void
    {
        Schema::table('alert_markers', function (Blueprint $table) {
            $table->timestamp('panel_notified_at')->nullable()->after('last_sent_at');
        });
    }

    public function down(): void
    {
        Schema::table('alert_markers', function (Blueprint $table) {
            $table->dropColumn('panel_notified_at');
        });
    }
};
