<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('territories', function (Blueprint $table) {
            $table->unsignedBigInteger('geoname_id')->nullable()->unique()->after('id');
            $table->string('location_source')->nullable()->after('radius_km');
            $table->string('source_url')->nullable()->after('location_source');
            $table->string('license')->nullable()->after('source_url');
            $table->string('attribution')->nullable()->after('license');
        });
    }

    public function down(): void
    {
        Schema::table('territories', function (Blueprint $table) {
            $table->dropUnique(['geoname_id']);
            $table->dropColumn(['geoname_id', 'location_source', 'source_url', 'license', 'attribution']);
        });
    }
};
