<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('strip_templates', function (Blueprint $table) {
            $table->softDeletes();
        });

        DB::statement('CREATE UNIQUE INDEX strip_templates_single_default ON strip_templates (is_default) WHERE is_default = TRUE AND deleted_at IS NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX strip_templates_single_default');

        Schema::table('strip_templates', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
    }
};
