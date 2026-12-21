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
        if (!Schema::hasTable('mail_emails')) {
            Schema::create('mail_emails', function (Blueprint $table) {
                $table->id();
                $table->string('folder', 50)->default('inbox')->index(); // inbox, sent, drafts, archive, junk, trash
                $table->string('sender_name', 150);
                $table->string('sender_email', 150)->index();
                $table->string('recipient_name', 150);
                $table->string('recipient_email', 150)->index();
                $table->string('cc', 255)->nullable();
                $table->string('bcc', 255)->nullable();
                $table->string('subject', 255);
                $table->longText('body_html')->nullable();
                $table->longText('body_text')->nullable();
                $table->boolean('is_read')->default(false)->index();
                $table->boolean('is_flagged')->default(false)->index();
                $table->boolean('has_attachments')->default(false);
                $table->json('attachments_json')->nullable();
                $table->string('priority', 20)->default('normal'); // low, normal, high
                $table->dateTime('sent_at')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('mail_tags')) {
            Schema::create('mail_tags', function (Blueprint $table) {
                $table->id();
                $table->string('tag_name', 100)->unique();
                $table->string('tag_color', 50)->default('#4f46e5');
                $table->string('tag_bg', 50)->default('#eef2ff');
                $table->string('icon', 50)->default('fa-tag');
                $table->boolean('is_notify_alert')->default(false)->index();
                $table->string('description', 255)->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('mail_email_tags')) {
            Schema::create('mail_email_tags', function (Blueprint $table) {
                $table->unsignedBigInteger('email_id');
                $table->unsignedBigInteger('tag_id');
                $table->primary(['email_id', 'tag_id']);
                $table->foreign('email_id')->references('id')->on('mail_emails')->cascadeOnDelete();
                $table->foreign('tag_id')->references('id')->on('mail_tags')->cascadeOnDelete();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('mail_email_tags');
        Schema::dropIfExists('mail_tags');
        Schema::dropIfExists('mail_emails');
    }
};
