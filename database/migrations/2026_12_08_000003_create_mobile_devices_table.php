<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mobile_devices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('platform', 16)->default('android');
            $table->string('device_name', 120);
            $table->string('app_version', 32)->default('3.9.0');
            $table->text('push_token')->nullable();
            $table->string('push_token_hash', 64)->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'push_token_hash'], 'mobile_devices_user_token_unique');
            $table->index(['user_id', 'platform'], 'mobile_devices_user_platform_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mobile_devices');
    }
};
