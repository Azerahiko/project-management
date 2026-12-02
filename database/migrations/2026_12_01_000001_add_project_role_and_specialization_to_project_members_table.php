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
        Schema::table('project_members', function (Blueprint $table): void {
            $table->string('project_role', 20)->default('developer')->after('role');
            $table->string('specialization', 20)->nullable()->after('project_role');
            $table->index(['project_id', 'project_role'], 'project_members_project_id_project_role_index');
        });

        // Backfill per baris agar portabel di PostgreSQL maupun SQLite.
        DB::table('project_members')->orderBy('id')->chunkById(200, function ($rows): void {
            foreach ($rows as $row) {
                [$projectRole, $specialization] = match ($row->role) {
                    'owner' => ['owner', null],
                    'manager' => ['manager', null],
                    'reviewer' => ['reviewer', null],
                    'client' => ['client', null],
                    'frontend' => ['developer', 'frontend'],
                    'backend' => ['developer', 'backend'],
                    'fullstack' => ['developer', 'fullstack'],
                    'ui_ux' => ['developer', 'ui_ux'],
                    default => ['developer', null],
                };

                DB::table('project_members')
                    ->where('id', $row->id)
                    ->update(['project_role' => $projectRole, 'specialization' => $specialization]);
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('project_members', function (Blueprint $table): void {
            $table->dropIndex('project_members_project_id_project_role_index');
            $table->dropColumn(['project_role', 'specialization']);
        });
    }
};
