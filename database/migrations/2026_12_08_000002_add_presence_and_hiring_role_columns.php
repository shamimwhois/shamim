<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_conversations', function (Blueprint $table): void {
            $table->boolean('visitor_is_online')->default(true)->after('last_message_at');
            $table->timestamp('visitor_last_seen_at')->nullable()->after('visitor_is_online');
            $table->timestamp('admin_notified_at')->nullable()->after('visitor_last_seen_at');
        });

        Schema::table('contact_inquiries', function (Blueprint $table): void {
            $table->string('hiring_role', 64)->nullable()->after('type');
            $table->string('engagement_model', 40)->nullable()->after('hiring_role');
        });
    }

    public function down(): void
    {
        Schema::table('ai_conversations', function (Blueprint $table): void {
            $table->dropColumn([
                'visitor_is_online',
                'visitor_last_seen_at',
                'admin_notified_at',
            ]);
        });

        Schema::table('contact_inquiries', function (Blueprint $table): void {
            $table->dropColumn([
                'hiring_role',
                'engagement_model',
            ]);
        });
    }
};
