<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('moderation_rules', function (Blueprint $table) {
            $table->id();
            $table->string('action', 16)->default('block');
            $table->string('target_type', 16)->default('profile');
            $table->string('target', 2048);
            $table->text('reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['action', 'target_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('moderation_rules');
    }
};
