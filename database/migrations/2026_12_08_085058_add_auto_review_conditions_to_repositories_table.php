<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('repositories', function (Blueprint $table) {
            $table->json('auto_review_conditions')->nullable()->after('auto_review_enabled');
        });

        Schema::table('organizations', function (Blueprint $table) {
            $table->json('auto_review_conditions')->nullable()->after('auto_review_default');
        });
    }

    public function down(): void
    {
        Schema::table('repositories', function (Blueprint $table) {
            $table->dropColumn('auto_review_conditions');
        });

        Schema::table('organizations', function (Blueprint $table) {
            $table->dropColumn('auto_review_conditions');
        });
    }
};
