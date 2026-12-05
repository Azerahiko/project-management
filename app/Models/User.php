<?php

/**
 * @use \Illuminate\Database\Concerns\BuildsQueries<\App\Models\User>
 */

namespace App\Models;

use App\Enums\ProjectRole;
// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Appends;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property bool $is_active
 * @property string|null $avatar
 * @property string|null $avatar_path
 * @property array<string, bool>|null $notification_preferences
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property Carbon|null $onboarding_password_changed_at
 * @property Carbon|null $onboarding_completed_at
 * @property-read Collection<int, Project> $ownedProjects
 * @property-read Collection<int, Project> $projects
 * @property-read Collection<int, ProjectMember> $projectMemberships
 */
#[Appends(['avatar_url'])]
#[Fillable(['name', 'email', 'password', 'is_active', 'avatar', 'avatar_path', 'notification_preferences', 'onboarding_password_changed_at', 'onboarding_completed_at', 'email_verified_at'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable, SoftDeletes, TwoFactorAuthenticatable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'notification_preferences' => 'array',
            'onboarding_password_changed_at' => 'datetime',
            'onboarding_completed_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    /**
     * Default notification preferences for users who have not customised them.
     *
     * @return array<string, bool>
     */
    public static function defaultNotificationPreferences(): array
    {
        return [
            'task_updates' => true,
            'deadline_reminders' => true,
            'daily_digest' => false,
            'mentions' => true,
            'comments' => false,
            'sound' => false,
        ];
    }

    /**
     * Get notification preferences merged with the application defaults.
     *
     * @return array<string, bool>
     */
    public function notificationPreferences(): array
    {
        return array_merge(
            self::defaultNotificationPreferences(),
            $this->notification_preferences ?? [],
        );
    }

    /**
     * Get the user's notifications.
     */
    public function notifications(): mixed
    {
        return $this->morphMany(Notification::class, 'notifiable')->latest();
    }

    /**
     * Get the user's timezone.
     */
    public function getTimezone(): string
    {
        return config('app.timezone', 'UTC');
    }

    /**
     * Get the user's timezone as a DateTimeZone object.
     */
    public function getTimezoneObject(): \DateTimeZone
    {
        return new \DateTimeZone($this->getTimezone());
    }

    /**
     * Get the user's current time.
     */
    public function now(): \Carbon\Carbon
    {
        return \Carbon\Carbon::now($this->getTimezoneObject());
    }

    /**
     * Get start of day in user's timezone.
     */
    public function startOfDay(): \Carbon\Carbon
    {
        return $this->now()->copy()->startOfDay();
    }

    /**
     * Get end of day in user's timezone.
     */
    public function endOfDay(): \Carbon\Carbon
    {
        return $this->now()->copy()->endOfDay();
    }

    /**
     * Get start of week in user's timezone.
     */
    public function startOfWeek(): \Carbon\Carbon
    {
        return $this->now()->copy()->startOfWeek();
    }

    /**
     * Get end of week in user's timezone.
     */
    public function endOfWeek(): \Carbon\Carbon
    {
        return $this->now()->copy()->endOfWeek();
    }

    /**
     * Get start of month in user's timezone.
     */
    public function startOfMonth(): \Carbon\Carbon
    {
        return $this->now()->copy()->startOfMonth();
    }

    /**
     * Get end of month in user's timezone.
     */
    public function endOfMonth(): \Carbon\Carbon
    {
        return $this->now()->copy()->endOfMonth();
    }

    /**
     * Get the two-letter initials used as the avatar fallback.
     *
     * @return Attribute<uppercase-string, never>
     */
    protected function initials(): Attribute
    {
        return Attribute::get(function (): string {
            $words = preg_split('/\s+/', trim($this->name)) ?: [];

            return Str::upper(Str::substr($words[0] ?? '', 0, 1).Str::substr($words[1] ?? '', 0, 1));
        });
    }

    /**
     * Get the public URL for the uploaded avatar.
     *
     * @return Attribute<string|null, never>
     */
    protected function avatarUrl(): Attribute
    {
        return Attribute::get(function (): ?string {
            $path = $this->attributes['avatar_path'] ?? null;

            return is_string($path) && $path !== ''
                ? Storage::disk('public')->url($path)
                : null;
        });
    }

    /**
     * Resolve the display avatar: uploaded file first, legacy URL fallback.
     *
     * @return Attribute<string|null, string|null>
     */
    protected function avatar(): Attribute
    {
        return Attribute::make(
            get: function (): ?string {
                $legacy = $this->attributes['avatar'] ?? null;

                return $this->avatar_url ?? (is_string($legacy) ? $legacy : null);
            },
            set: function (?string $value): void {
                $this->attributes['avatar'] = $value;
            },
        );
    }

    /**
     * Get the projects owned by this user (as project manager).
     *
     * @return HasMany<Project, $this>
     */
    public function ownedProjects(): HasMany
    {
        return $this->hasMany(Project::class, 'owner_id');
    }

    /**
     * Get all projects this user is a developer of.
     *
     * @return BelongsToMany<Project, $this, ProjectMember>
     */
    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class, 'project_members')
            ->withPivot('role', 'project_role', 'specialization', 'joined_at')
            ->withTimestamps()
            ->using(ProjectMember::class);
    }

    /**
     * Get the project membership pivot records.
     *
     * @return HasMany<ProjectMember, $this>
     */
    public function projectMemberships(): HasMany
    {
        return $this->hasMany(ProjectMember::class);
    }

    /**
     * Check if user is a developer of a project.
     */
    public function isMemberOf(Project $project): bool
    {
        return $this->projects()->where('projects.id', $project->id)->exists();
    }

    /**
     * Get the role of this user in a project.
     */
    public function getProjectRole(Project $project): ?ProjectRole
    {
        return $this->projectMemberships()->where('project_id', $project->id)->first()?->project_role;
    }

    /**
     * Check if user is owner of a project.
     */
    public function isOwnerOf(Project $project): bool
    {
        return $this->getProjectRole($project) === ProjectRole::OWNER;
    }

    /**
     * Check if user can manage a project (owner or manager role).
     */
    public function canManageProject(Project $project): bool
    {
        $role = $this->getProjectRole($project);

        return $role === ProjectRole::OWNER || $role === ProjectRole::MANAGER;
    }

    /**
     * Get the invitation linked to this user by email.
     *
     * @return HasOne<Invitation, $this>
     */
    public function invitation(): HasOne
    {
        return $this->hasOne(Invitation::class, 'email', 'email');
    }

    /**
     * Get the current onboarding step.
     */
    public function onboardingStep(): string
    {
        if ($this->onboarding_completed_at !== null) {
            return 'complete';
        }

        if ($this->onboarding_password_changed_at === null) {
            return 'password';
        }

        if ($this->two_factor_confirmed_at === null) {
            return 'two_factor';
        }

        return 'complete';
    }

    /**
     * Check if user has completed onboarding.
     */
    public function isOnboarded(): bool
    {
        return $this->onboarding_completed_at !== null;
    }

    /**
     * Check if user needs to change password as part of onboarding.
     */
    public function needsOnboardingPasswordChange(): bool
    {
        return $this->onboarding_password_changed_at === null;
    }

    /**
     * Check if user needs to enable two-factor authentication.
     */
    public function needsTwoFactor(): bool
    {
        return $this->two_factor_confirmed_at === null;
    }

    /**
     * Check if user needs to complete onboarding (any step).
     */
    public function needsOnboarding(): bool
    {
        return ! $this->isOnboarded();
    }
}
