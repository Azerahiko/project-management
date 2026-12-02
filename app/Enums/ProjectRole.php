<?php

namespace App\Enums;

enum ProjectRole: string
{
    case OWNER = 'owner';
    case MANAGER = 'manager';
    case DEVELOPER = 'developer';
    case FRONTEND = 'frontend';
    case BACKEND = 'backend';
    case FULLSTACK = 'fullstack';
    case UI_UX = 'ui_ux';
    case REVIEWER = 'reviewer';
    case CLIENT = 'client';

    public function label(): string
    {
        return match ($this) {
            self::OWNER => 'Project Manager',
            self::MANAGER => 'Manajer',
            self::DEVELOPER => 'Developer',
            self::FRONTEND => 'Frontend',
            self::BACKEND => 'Backend',
            self::FULLSTACK => 'Fullstack',
            self::UI_UX => 'UI/UX',
            self::REVIEWER => 'Reviewer',
            self::CLIENT => 'Client',
        };
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $role) => ['value' => $role->value, 'label' => $role->label()], self::cases());
    }

    /**
     * @return array<int, self>
     */
    public static function assignable(): array
    {
        return [
            self::MANAGER,
            self::FRONTEND,
            self::BACKEND,
            self::FULLSTACK,
            self::UI_UX,
            self::REVIEWER,
            self::CLIENT,
        ];
    }

    /**
     * @return array<int, self>
     */
    public static function projectRoles(): array
    {
        return [self::MANAGER, self::DEVELOPER, self::REVIEWER, self::CLIENT];
    }

    /**
     * @return array<int, self>
     */
    public static function specializations(): array
    {
        return [self::FRONTEND, self::BACKEND, self::FULLSTACK, self::UI_UX];
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public static function specializationOptions(): array
    {
        return array_map(
            fn (self $spec): array => ['value' => $spec->value, 'label' => $spec->label()],
            self::specializations()
        );
    }
}
