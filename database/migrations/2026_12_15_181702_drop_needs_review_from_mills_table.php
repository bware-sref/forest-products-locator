<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * mills.needs_review was meant to flag mills for a closer look, but nothing ever set or cleared it.
 * "Mills needing attention" (App\Enums\MillAttention) covers that job with conditions computed from the data.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mills', function (Blueprint $table) {
            $table->dropColumn('needs_review');
        });
    }

    /**
     * Back as it was, all false: nothing set it, so there's nothing to restore.
     */
    public function down(): void
    {
        Schema::table('mills', function (Blueprint $table) {
            // Internal flag for records that warrant a closer look.
            $table->boolean('needs_review')
                ->default(false)
                ->after('email_2');
        });
    }
};
