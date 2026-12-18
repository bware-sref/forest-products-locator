<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What each queue alert has already reported or seen. In the database, not the cache, so clearing the cache on a deploy
     * doesn't make an alert repeat everything.
     */
    public function up(): void
    {
        Schema::create('alert_markers', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->unsignedBigInteger('last_failed_job_id')->default(0);
            $table->timestamp('last_sent_at')->nullable();
            $table->unsignedBigInteger('watched_job_id')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('alert_markers');
    }
};
