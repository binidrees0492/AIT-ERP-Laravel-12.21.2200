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
        if (!Schema::hasTable('sys_app_activity_logs')) {
            Schema::create('sys_app_activity_logs', function (Blueprint $table) {
                $table->bigIncrements('pk_activity_id');
                $table->unsignedBigInteger('fk_employee_id')->nullable()->index();
                $table->string('employee_name', 150)->nullable();
                $table->string('email_address', 150)->nullable();
                $table->string('role_name', 100)->nullable();
                $table->string('event_type', 40)->default('page_view')->index();
                $table->string('module_key', 80)->nullable()->index();
                $table->string('http_method', 10)->default('GET');
                $table->string('route_name', 150)->nullable();
                $table->text('url');
                $table->smallInteger('status_code')->default(200);
                $table->string('ip_address', 45)->nullable()->index();
                $table->string('location', 180)->nullable();
                $table->text('user_agent')->nullable();
                $table->string('browser', 64)->nullable();
                $table->string('platform', 64)->nullable();
                $table->string('device_type', 32)->nullable();
                $table->text('description')->nullable();
                $table->json('metadata')->nullable();
                $table->timestamp('created_at')->useCurrent()->index();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sys_app_activity_logs');
    }
};
