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
        Schema::table('task_activities', function (Blueprint $table): void {
            $table->foreignId('from_assignee_id')->nullable()->after('user_id')->constrained('users')->nullOnDelete();
            $table->foreignId('to_assignee_id')->nullable()->after('from_assignee_id')->constrained('users')->nullOnDelete();
            $table->json('metadata')->nullable()->after('description');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('task_activities', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('from_assignee_id');
            $table->dropConstrainedForeignId('to_assignee_id');
            $table->dropColumn('metadata');
        });
    }
};
