<?php

namespace App\Models;

use App\Enums\ProjectRole;
use Database\Factories\ProjectMemberFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $project_id
 * @property int $user_id
 * @property ProjectRole $role
 * @property ProjectRole $project_role
 * @property ProjectRole|null $specialization
 * @property Carbon $joined_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Project $project
 * @property-read User $user
 */
#[Fillable(['project_id', 'user_id', 'role', 'project_role', 'specialization', 'joined_at'])]
class ProjectMember extends Pivot
{
    /** @use HasFactory<ProjectMemberFactory> */
    use HasFactory;

    protected $table = 'project_members';

    public $incrementing = true;

    /**
     * Ensure the join date is always populated and keep legacy `role` column
     * in sync with `project_role` + `specialization`.
     *
     * shortcut: role lama mirror dari project_role+specialization; hapus saat semua call site baca project_role.
     */
    protected static function booted(): void
    {
        static::creating(function (self $member): void {
            $member->joined_at ??= Carbon::now();
        });

        static::saving(function (self $member): void {
            $projectRoleDirty = $member->isDirty('project_role') || $member->isDirty('specialization');
            $legacyRoleDirty = $member->isDirty('role');

            if ($legacyRoleDirty && ! $projectRoleDirty) {
                [$member->project_role, $member->specialization] = self::mapLegacyRole($member->role);

                return;
            }

            if ($projectRoleDirty || ! $member->exists) {
                $role = $member->project_role ?? ProjectRole::DEVELOPER;
                $member->project_role = $role;

                if ($role === ProjectRole::DEVELOPER) {
                    $member->specialization ??= ProjectRole::FULLSTACK;
                    $member->role = $member->specialization;
                } else {
                    $member->specialization = null;
                    $member->role = $role;
                }
            }
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => ProjectRole::class,
            'project_role' => ProjectRole::class,
            'specialization' => ProjectRole::class,
            'joined_at' => 'datetime',
        ];
    }

    /**
     * Get the project that owns the developer record.
     *
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * Get the user that owns the developer record.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Check if this developer is the project owner.
     */
    public function isOwner(): bool
    {
        return $this->role === ProjectRole::OWNER;
    }

    /**
     * Map legacy role value to [project_role, specialization].
     *
     * @return array{0: ProjectRole, 1: ProjectRole|null}
     */
    private static function mapLegacyRole(ProjectRole $role): array
    {
        return match ($role) {
            ProjectRole::FRONTEND, ProjectRole::BACKEND, ProjectRole::FULLSTACK, ProjectRole::UI_UX => [ProjectRole::DEVELOPER, $role],
            default => [$role, null],
        };
    }
}
