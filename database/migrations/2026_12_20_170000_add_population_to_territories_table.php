<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('territories', function (Blueprint $table) {
            $table->unsignedBigInteger('population')->nullable()->after('radius_km');
        });
    }

    public function down(): void
    {
        Schema::table('territories', function (Blueprint $table) {
            $table->dropColumn('population');
        });
    }
};
