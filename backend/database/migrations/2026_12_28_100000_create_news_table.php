<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('news', function (Blueprint $table) {
            $table->id();
            $table->char('uuid', 36)->unique('news_uuid_unique');
            $table->string('title', 200);
            $table->longText('content');
            $table->string('status', 30)->default('DRAFT');
            $table->timestamp('published_at')->nullable();
            $table->timestamp('announced_at')->nullable();
            $table->foreignId('created_by')->constrained('users', indexName: 'news_created_by_foreign')->restrictOnDelete();
            $table->timestamps();

            $table->index(['status', 'published_at'], 'news_status_published_index');
        });

        DB::statement("ALTER TABLE news ADD CONSTRAINT news_status_check CHECK (status IN ('DRAFT','PUBLISHED','ARCHIVED'))");

        Schema::table('email_logs', function (Blueprint $table) {
            $table->foreignId('news_id')->nullable()->after('user_id')
                ->constrained('news', indexName: 'email_logs_news_id_foreign')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('email_logs', function (Blueprint $table) {
            $table->dropForeign('email_logs_news_id_foreign');
            $table->dropColumn('news_id');
        });
        Schema::dropIfExists('news');
    }
};
