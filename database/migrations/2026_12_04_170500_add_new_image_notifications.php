<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('notify_new_photos')->default(false)->after('is_admin');
        });

        Schema::table('photos', function (Blueprint $table) {
            $table->timestamp('announced_at')->nullable()->after('views_count')->index();
        });

        // Images that exist already must never be announced as new.
        DB::table('photos')->update(['announced_at' => now()]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('photos', function (Blueprint $table) {
            $table->dropColumn('announced_at');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('notify_new_photos');
        });
    }
};
