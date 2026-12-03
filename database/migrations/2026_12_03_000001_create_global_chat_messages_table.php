<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('collaboration_replies');
        Schema::dropIfExists('collaboration_threads');

        Schema::create('global_chat_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reply_to_id')
                ->nullable()
                ->constrained('global_chat_messages')
                ->nullOnDelete();
            $table->text('body');
            $table->jsonb('mentions')->default('[]');
            $table->timestamps();

            $table->index('user_id');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('global_chat_messages');
    }
};
