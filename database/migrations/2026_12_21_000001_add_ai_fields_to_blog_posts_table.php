<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('blog_posts', function (Blueprint $table) {
            if (! Schema::hasColumn('blog_posts', 'ai_generated')) {
                $table->boolean('ai_generated')->default(false)->after('is_published');
            }
            if (! Schema::hasColumn('blog_posts', 'source_url')) {
                $table->string('source_url')->nullable()->index()->after('ai_generated');
            }
            if (! Schema::hasColumn('blog_posts', 'generation_meta')) {
                $table->json('generation_meta')->nullable()->after('source_url');
            }
        });
    }

    public function down(): void
    {
        Schema::table('blog_posts', function (Blueprint $table) {
            foreach (['generation_meta', 'source_url', 'ai_generated'] as $col) {
                if (Schema::hasColumn('blog_posts', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
