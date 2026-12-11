<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('review_runs', function (Blueprint $table) {
            $table->unsignedBigInteger('trigger_comment_id')->nullable()->after('triggered_by');
            $table->unsignedBigInteger('trigger_thread_comment_id')->nullable()->after('trigger_comment_id');
        });
    }

    public function down(): void
    {
        Schema::table('review_runs', function (Blueprint $table) {
            $table->dropColumn(['trigger_comment_id', 'trigger_thread_comment_id']);
        });
    }
};
