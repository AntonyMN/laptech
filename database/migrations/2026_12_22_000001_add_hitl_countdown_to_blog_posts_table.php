<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('blog_posts', function (Blueprint $table) {
            $table->timestamp('auto_publish_at')->nullable()->after('published_at')->index();
            $table->boolean('auto_publish_cancelled')->default(false)->after('auto_publish_at');
        });
    }

    public function down(): void
    {
        Schema::table('blog_posts', function (Blueprint $table) {
            $table->dropIndex(['auto_publish_at']);
            $table->dropColumn(['auto_publish_at', 'auto_publish_cancelled']);
        });
    }
};
