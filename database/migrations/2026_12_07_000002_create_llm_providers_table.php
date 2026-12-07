<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('llm_providers', function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 80)->unique();
            $table->string('name', 120);
            $table->string('driver', 40);
            $table->string('model', 160);
            $table->json('recommended_models')->nullable();
            $table->string('base_url', 255)->nullable();
            $table->text('api_key_encrypted')->nullable();
            $table->boolean('requires_api_key')->default(true);
            $table->decimal('temperature', 3, 2)->nullable()->default(0.40);
            $table->unsignedInteger('max_tokens')->nullable()->default(2048);
            $table->unsignedInteger('timeout_seconds')->default(45);
            $table->text('extra_headers_encrypted')->nullable();
            $table->string('notes', 500)->nullable();
            $table->boolean('is_builtin')->default(false);
            $table->boolean('is_active')->default(false);
            $table->boolean('is_default')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(50);
            $table->timestamps();

            $table->index(['is_default', 'is_active', 'sort_order'], 'llm_providers_default_active_sort_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('llm_providers');
    }
};
