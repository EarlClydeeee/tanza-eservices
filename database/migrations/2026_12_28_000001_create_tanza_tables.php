<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('barangays', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
        });

        Schema::create('offices', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->string('email')->nullable();
            $t->string('phone')->nullable();
            $t->string('location')->nullable();
            $t->timestamps();
        });

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('email')->unique();
            $t->string('mobile', 20)->nullable();
            $t->timestamp('email_verified_at')->nullable();
            $t->timestamp('mobile_verified_at')->nullable();
            $t->string('password');
            $t->string('role', 20)->default('resident')->index();
            $t->foreignId('office_id')->nullable()->constrained()->restrictOnDelete();
            $t->boolean('is_active')->default(true);
            $t->text('two_factor_secret')->nullable();
            $t->timestamp('two_factor_confirmed_at')->nullable();
            $t->unsignedBigInteger('two_factor_last_step')->nullable();
            $t->rememberToken();
            $t->timestamps();
        });

        Schema::create('password_reset_tokens', function (Blueprint $t) {
            $t->string('email')->primary();
            $t->string('token');
            $t->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $t) {
            $t->string('id')->primary();
            $t->foreignId('user_id')->nullable()->index();
            $t->string('ip_address', 45)->nullable();
            $t->text('user_agent')->nullable();
            $t->longText('payload');
            $t->integer('last_activity')->index();
        });

        Schema::create('residents', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $t->string('first_name');
            $t->string('last_name');
            $t->date('birth_date');
            $t->foreignId('barangay_id')->constrained()->restrictOnDelete();
            $t->string('street');
            $t->timestamp('verified_at')->nullable()->index();
            $t->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('consented_at');
            $t->string('consent_version', 40);
            $t->boolean('notify_email')->default(true);
            $t->boolean('notify_sms')->default(true);
            $t->timestamps();
        });

        Schema::create('verification_codes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $t->string('channel', 10);
            $t->string('code_hash');
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->timestamp('expires_at');
            $t->timestamps();
        });

        Schema::create('services', function (Blueprint $t) {
            $t->id();
            $t->string('slug')->unique();
            $t->string('name');
            $t->string('category', 20)->index();
            $t->string('icon', 40);
            $t->string('kind', 10);
            $t->text('description');
            $t->foreignId('office_id')->constrained()->restrictOnDelete();
            $t->unsignedSmallInteger('processing_days')->default(0);
            $t->string('fee_type', 10)->default('free');
            $t->unsignedBigInteger('fee_centavos')->default(0);
            $t->jsonb('requirements');
            $t->jsonb('fields');
            $t->string('account_label')->nullable();
            $t->boolean('online')->default(false);
            $t->timestamps();
        });

        Schema::create('requests', function (Blueprint $t) {
            $t->id();
            $t->string('reference', 12)->unique();
            $t->uuid('submission_key')->unique();
            $t->foreignId('service_id')->constrained()->restrictOnDelete();
            $t->foreignId('office_id')->constrained()->restrictOnDelete();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->string('status', 20);
            $t->jsonb('answers');
            $t->jsonb('snapshot');
            $t->decimal('latitude', 9, 6)->nullable();
            $t->decimal('longitude', 9, 6)->nullable();
            $t->date('due_on');
            $t->timestamp('closed_at')->nullable();
            $t->timestamps();
            $t->index(['office_id', 'status', 'due_on']);
            $t->index(['user_id', 'created_at']);
        });

        Schema::create('request_history', function (Blueprint $t) {
            $t->id();
            $t->foreignId('request_id')->constrained()->cascadeOnDelete();
            $t->string('status', 20);
            $t->text('note')->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamp('created_at');
        });

        Schema::create('documents', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->foreignId('request_id')->index()->constrained()->cascadeOnDelete();
            $t->string('type');
            $t->string('disk', 20);
            $t->string('path');
            $t->string('original_name');
            $t->string('mime', 60);
            $t->unsignedInteger('size');
            $t->timestamp('replaced_at')->nullable();
            $t->timestamp('purged_at')->nullable();
            $t->timestamps();
        });

        Schema::create('bills', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('service_id')->constrained()->restrictOnDelete();
            $t->foreignId('request_id')->nullable()->index()->constrained()->restrictOnDelete();
            $t->foreignId('user_id')->nullable()->index()->constrained()->restrictOnDelete();
            $t->string('account_number', 60)->nullable();
            $t->string('period', 40)->nullable();
            $t->string('label');
            $t->unsignedBigInteger('amount_centavos');
            $t->date('due_on');
            $t->string('status', 10)->default('unpaid')->index();
            $t->timestamp('paid_at')->nullable();
            $t->timestamps();
            $t->unique(['service_id', 'account_number', 'period']);
        });

        Schema::create('payments', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('bill_id')->constrained()->restrictOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $t->string('gateway', 20);
            $t->string('gateway_reference')->nullable();
            $t->string('method', 40)->nullable();
            $t->unsignedBigInteger('amount_centavos');
            $t->char('currency', 3)->default('PHP');
            $t->string('status', 10)->default('pending')->index();
            $t->string('reason')->nullable();
            $t->string('or_number', 40)->nullable()->unique();
            $t->foreignId('recorded_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamp('paid_at')->nullable()->index();
            $t->timestamps();
            $t->unique(['gateway', 'gateway_reference']);
        });

        Schema::create('webhook_events', function (Blueprint $t) {
            $t->id();
            $t->string('gateway', 20);
            $t->string('event_id');
            $t->jsonb('payload');
            $t->string('result')->nullable();
            $t->timestamps();
            $t->unique(['gateway', 'event_id']);
        });

        Schema::create('notifications', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('channel', 10);
            $t->text('message');
            $t->string('path')->nullable();
            $t->timestamp('sent_at')->nullable();
            $t->timestamp('read_at')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'channel', 'read_at']);
        });

        Schema::create('announcements', function (Blueprint $t) {
            $t->id();
            $t->string('title');
            $t->string('topic', 40);
            $t->text('body');
            $t->timestamp('published_at')->nullable()->index();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
        });

        // No foreign key on user_id: the log must never change, even if an account goes away.
        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->nullable()->index();
            $t->string('action', 60)->index();
            $t->string('subject')->nullable();
            $t->jsonb('details')->nullable();
            $t->string('ip', 45)->nullable();
            $t->timestamp('created_at')->index();
        });

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION audit_logs_append_only() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN RAISE EXCEPTION 'audit_logs is append only'; END $$;
            CREATE TRIGGER audit_logs_no_change BEFORE UPDATE OR DELETE ON audit_logs
            FOR EACH ROW EXECUTE FUNCTION audit_logs_append_only();
        SQL);
    }

    public function down(): void
    {
        foreach (['audit_logs', 'announcements', 'notifications', 'webhook_events', 'payments', 'bills', 'documents', 'request_history', 'requests', 'services', 'verification_codes', 'residents', 'sessions', 'password_reset_tokens', 'users', 'offices', 'barangays'] as $table) {
            Schema::dropIfExists($table);
        }
        DB::unprepared('DROP FUNCTION IF EXISTS audit_logs_append_only()');
    }
};
