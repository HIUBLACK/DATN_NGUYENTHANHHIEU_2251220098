<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversations', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');
            $table->id();
            $table->foreignId('application_id')->unique()->constrained()->restrictOnDelete()->restrictOnUpdate();
            $table->foreignId('recruiter_id')->constrained('users')->restrictOnDelete()->restrictOnUpdate();
            $table->dateTime('last_message_at', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->index(['recruiter_id', 'last_message_at', 'id'], 'conversation_recent_idx');
        });
        Schema::create('messages', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');
            $table->id();
            $table->foreignId('conversation_id')->constrained()->restrictOnDelete()->restrictOnUpdate();
            $table->foreignId('sender_id')->constrained('users')->restrictOnDelete()->restrictOnUpdate();
            $table->char('client_message_id', 36)->charset('ascii')->collation('ascii_bin');
            $table->string('content', 2000);
            $table->dateTime('read_at', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->index(['conversation_id', 'id'], 'message_history_idx');
            $table->index(['conversation_id', 'sender_id', 'read_at', 'id'], 'message_unread_idx');
            $table->index('sender_id', 'message_sender_idx');
            $table->unique(['conversation_id', 'sender_id', 'client_message_id'], 'message_client_uuid_unique');
        });
        DB::statement('ALTER TABLE messages ADD CONSTRAINT message_content_check CHECK (CHAR_LENGTH(TRIM(content)) BETWEEN 1 AND 2000)');
    }

    public function down(): void
    {
        if (DB::table('messages')->exists() || DB::table('conversations')->exists()) {
            throw new RuntimeException('Cannot remove private conversations with retained data.');
        }
        Schema::drop('messages');
        Schema::drop('conversations');
    }
};
