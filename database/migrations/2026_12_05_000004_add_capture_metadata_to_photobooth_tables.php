<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('photobooth_sessions', function (Blueprint $table) {
            $table->unsignedSmallInteger('photo_count')->nullable()->after('status');
            $table->unsignedSmallInteger('countdown_seconds')->nullable()->after('photo_count');
            $table->string('composition_disk', 50)->nullable()->after('completed_at');
            $table->string('composition_path', 1024)->nullable()->after('composition_disk');
            $table->json('metadata_json')->nullable()->after('composition_path');
        });

        Schema::table('photos', function (Blueprint $table) {
            $table->json('metadata_json')->nullable()->after('captured_at');
        });
    }

    public function down(): void
    {
        Schema::table('photos', function (Blueprint $table) {
            $table->dropColumn('metadata_json');
        });

        Schema::table('photobooth_sessions', function (Blueprint $table) {
            $table->dropColumn([
                'photo_count',
                'countdown_seconds',
                'composition_disk',
                'composition_path',
                'metadata_json',
            ]);
        });
    }
};
