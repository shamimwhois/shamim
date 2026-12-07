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
            $table->string('mode', 32)->default('general')->after('project_type');
            $table->string('locale', 12)->default('en')->after('mode');
            $table->string('intake_stage', 40)->default('idle')->after('locale');
            $table->json('intake_data')->nullable()->after('intake_stage');
            $table->unsignedTinyInteger('lead_score')->default(0)->after('intake_data');
            $table->string('support_topic', 60)->nullable()->after('lead_score');

            $table->index(['mode', 'intake_stage', 'last_message_at'], 'ai_conversations_mode_stage_idx');
        });
    }

    public function down(): void
    {
        Schema::table('ai_conversations', function (Blueprint $table): void {
            $table->dropIndex('ai_conversations_mode_stage_idx');
            $table->dropColumn([
                'mode',
                'locale',
                'intake_stage',
                'intake_data',
                'lead_score',
                'support_topic',
            ]);
        });
    }
};
