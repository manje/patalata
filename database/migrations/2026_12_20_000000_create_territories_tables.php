<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('territories', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->string('kind', 32)->default('custom');
            $table->foreignId('parent_id')->nullable()->constrained('territories')->nullOnDelete();
            $table->string('external_code')->nullable();
            $table->string('country_code', 2)->nullable();
            $table->longText('geometry')->nullable();
            $table->decimal('centroid_lat', 10, 7)->nullable();
            $table->decimal('centroid_lng', 10, 7)->nullable();
            $table->json('bbox')->nullable();
            $table->unsignedInteger('radius_km')->nullable();
            $table->string('uri')->nullable();
            $table->string('origin_domain')->nullable();
            $table->string('visibility', 16)->default('public');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('kind');
            $table->index('parent_id');
        });

        Schema::create('territory_subjects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('territory_id')->constrained()->cascadeOnDelete();
            $table->string('subject_type');
            $table->unsignedBigInteger('subject_id');
            $table->string('relation', 32)->default('coverage');
            $table->boolean('is_primary')->default(false);
            $table->string('source', 32)->default('selected');
            $table->timestamps();

            $table->unique(['territory_id', 'subject_type', 'subject_id', 'relation'], 'territory_subject_unique');
            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('territory_subjects');
        Schema::dropIfExists('territories');
    }
};
