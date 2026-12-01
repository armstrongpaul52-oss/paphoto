<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('ratings', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->change();
            $table->string('visitor_token', 64)->nullable()->after('user_id');

            $table->unique(['photo_id', 'visitor_token']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ratings', function (Blueprint $table) {
            $table->dropUnique(['photo_id', 'visitor_token']);
            $table->dropColumn('visitor_token');
        });
    }
};
