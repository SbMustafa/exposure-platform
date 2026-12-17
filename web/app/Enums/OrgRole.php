<?php

namespace App\Enums;

/** Organization roles and what each may do (spec: "Permissions by role"). */
enum OrgRole: string
{
    case Owner = 'owner';
    case Admin = 'admin';
    case Analyst = 'analyst';
    case Viewer = 'viewer';

    private const ABILITIES = [
        'view_dashboard' => [self::Owner, self::Admin, self::Analyst, self::Viewer],
        'view_findings' => [self::Owner, self::Admin, self::Analyst],
        'manage_findings' => [self::Owner, self::Admin, self::Analyst],
        'run_scans' => [self::Owner, self::Admin, self::Analyst],
        'authorize_active_scans' => [self::Owner, self::Admin],
        'manage_assets' => [self::Owner, self::Admin],
        'manage_members' => [self::Owner, self::Admin],
        'view_audit_log' => [self::Owner, self::Admin],
        'manage_billing' => [self::Owner],
        'delete_organization' => [self::Owner],
    ];

    public function can(string $ability): bool
    {
        return in_array($this, self::ABILITIES[$ability] ?? [], true);
    }

    public function label(): string
    {
        return match ($this) {
            self::Owner => __('Propriétaire'),
            self::Admin => __('Administrateur'),
            self::Analyst => __('Analyste'),
            self::Viewer => __('Lecteur'),
        };
    }

    /** Roles an admin can hand out (ownership is transferred, never granted). */
    public static function assignable(): array
    {
        return [self::Admin, self::Analyst, self::Viewer];
    }
}
