<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('strip_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('slug', 120)->unique();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('strip_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained('strip_categories')->restrictOnDelete();
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->string('source_type', 20);
            $table->boolean('is_active')->default(false)->index();
            $table->boolean('is_default')->default(false)->index();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['category_id', 'is_active', 'sort_order']);
        });

        Schema::create('strip_assets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('template_id')->constrained('strip_templates')->restrictOnDelete();
            $table->string('asset_type', 30);
            $table->string('disk', 50)->default('local');
            $table->string('path', 1024);
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('size_bytes');
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->char('sha256', 64)->nullable()->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['disk', 'path']);
            $table->index(['template_id', 'asset_type']);
        });

        Schema::create('strip_elements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('template_id')->constrained('strip_templates')->restrictOnDelete();
            $table->foreignId('asset_id')->nullable()->constrained('strip_assets')->nullOnDelete();
            $table->string('element_type', 30);
            $table->string('name', 150)->nullable();
            $table->unsignedInteger('layer_order')->default(0);
            $table->json('config_json');
            $table->timestamps();
            $table->index(['template_id', 'layer_order']);
        });

        Schema::create('strip_template_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('template_id')->constrained('strip_templates')->restrictOnDelete();
            $table->unsignedInteger('version_number');
            $table->string('name_snapshot', 150);
            $table->string('category_name_snapshot', 100);
            $table->string('source_type_snapshot', 20);
            $table->json('design_json');
            $table->foreignId('overlay_asset_id')->nullable()->constrained('strip_assets')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['template_id', 'version_number']);
        });

        Schema::create('photobooth_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('template_version_id')->nullable()
                ->constrained('strip_template_versions')->restrictOnDelete();
            $table->foreignId('operator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 30)->default('created')->index();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['operator_id', 'created_at']);
        });

        Schema::create('photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('session_id')->constrained('photobooth_sessions')->restrictOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('status', 30)->default('captured')->index();
            $table->string('original_disk', 50)->default('local');
            $table->string('original_path', 1024);
            $table->string('rendered_disk', 50)->nullable();
            $table->string('rendered_path', 1024)->nullable();
            $table->timestamp('captured_at')->nullable();
            $table->timestamps();
            $table->unique(['session_id', 'position']);
        });

        Schema::create('application_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 150)->unique();
            $table->json('value_json');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('application_settings');
        Schema::dropIfExists('photos');
        Schema::dropIfExists('photobooth_sessions');
        Schema::dropIfExists('strip_template_versions');
        Schema::dropIfExists('strip_elements');
        Schema::dropIfExists('strip_assets');
        Schema::dropIfExists('strip_templates');
        Schema::dropIfExists('strip_categories');
    }
};
