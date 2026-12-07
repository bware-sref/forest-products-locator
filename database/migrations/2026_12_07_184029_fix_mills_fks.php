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
        Schema::table('mills', function (Blueprint $table) {
            // drop foreign keys, one at a time
            $table->dropForeign(['state_id']);
            $table->dropForeign(['county_id']);
            $table->dropForeign(['mailing_state_id']);
        });

        /**
         * Use separate closures to add the foreign key relations back to avoid order of execution issues.
         */
        Schema::table('mills', function (Blueprint $table) {
            $table->foreign('state_id')
                ->references('id')
                ->on('states')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
            $table->foreign('county_id')
                ->references('id')
                ->on('counties')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
            $table->foreign('mailing_state_id')
                ->references('id')
                ->on('states')
                ->cascadeOnUpdate()
                ->nullOnDelete();
        });

        Schema::table('counties', function (Blueprint $table) {
            $table->dropForeign(['state_id']);
        });

        Schema::table('counties', function (Blueprint $table) {
            $table->foreign('state_id')
                ->references('id')
                ->on('states')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('mills', function (Blueprint $table) {
            // drop foreign keys, one at a time
            $table->dropForeign(['state_id']);
            $table->dropForeign(['county_id']);
            $table->dropForeign(['mailing_state_id']);
        });

        /**
         * Use separate closures to add the foreign key relations back to avoid order of execution issues.
         */
        Schema::table('mills', function (Blueprint $table) {
            $table->foreign('state_id')
                ->references('id')
                ->on('states')
                ->cascadeOnUpdate()
                ->cascadeOnDelete();
            $table->foreign('county_id')
                ->references('id')
                ->on('counties')
                ->cascadeOnUpdate()
                ->cascadeOnDelete();
            $table->foreign('mailing_state_id')
                ->references('id')
                ->on('states')
                ->cascadeOnUpdate()
                ->cascadeOnDelete();
        });

        Schema::table('counties', function (Blueprint $table) {
            $table->dropForeign(['state_id']);
        });

        Schema::table('counties', function (Blueprint $table) {
            $table->foreign('state_id')
                ->references('id')
                ->on('states')
                ->cascadeOnUpdate();
        });
    }
};
