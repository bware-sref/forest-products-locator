<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // v4 to v5 upgrade migration
        Schema::table('activity_log', function (Blueprint $table) {
            $table->json('attribute_changes')
                ->nullable()
                ->after('causer_id');
            $table->dropColumn('batch_uuid');
        });

        // Migrate existing data to move 'properties.attributes' and 'properties.old' to 'attribute_changes.attributes' and 'attribute_changes.old'
        DB::table('activity_log')
            ->where(function ($query) {
                $query->whereNotNull('properties->attributes')
                    ->orWhereNotNull('properties->old');
            })
            ->eachById(function ($row) {
                $properties = json_decode($row->properties, true);
                $changes = array_intersect_key($properties, array_flip(['attributes', 'old']));
                $remaining = array_diff_key($properties, array_flip(['attributes', 'old']));

                DB::table('activity_log')->where('id', $row->id)->update([
                    'attribute_changes' => empty($changes) ? null : json_encode($changes),
                    'properties' => empty($remaining) ? null : json_encode($remaining),
                ]);
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // move attribute_changes
        DB::table('activity_log')
            ->where(function ($query) {
                $query->whereNotNull('attribute_changes');
            })
            ->eachById(function ($row) {
                // decode properties, falling back to an empty object if it's empty, and, just to be sure, fallback to an empty array if json_decode() returns null
                $properties = json_decode($row->properties ?? '{}', true) ?? [];
                // decode attribute_changes, falling back to an empty object if it's empty, and, just to be sure, fallback to an empty array if json_decode() returns null
                $atChanges = json_decode($row->attribute_changes ?? '{}', true) ?? [];
                // add them back to properties
                $rollBack = [...$properties, ...$atChanges];

                DB::table('activity_log')->where('id', $row->id)->update([
                    'properties' => empty($rollBack) ? null : json_encode($rollBack),
                ]);
            });

        Schema::table('activity_log', function (Blueprint $table) {
            // drop attribute_changes
            $table->dropColumn('attribute_changes');
            // add batch_uuid back
            $table->uuid('batch_uuid')->nullable()->after('properties');
        });
    }
};
