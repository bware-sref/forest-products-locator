<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SEO overrides for a state's page, like page_seos for the static pages. On state_pages, so the State Agents who
 * edit their state's page (state_pages.edit) can edit its SEO too, without access to every page's SEO.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('state_pages', function (Blueprint $table) {
            $table->string('seo_title')->nullable()->after('contacts_copy');
            $table->text('seo_description')->nullable()->after('seo_title');
            $table->string('seo_image')->nullable()->after('seo_description');
        });
    }

    public function down(): void
    {
        Schema::table('state_pages', function (Blueprint $table) {
            $table->dropColumn(['seo_title', 'seo_description', 'seo_image']);
        });
    }
};
