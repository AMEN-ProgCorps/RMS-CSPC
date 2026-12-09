<?php

namespace App\Helpers;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Subsystem activation helpers shared by the Messify gating checks and the
 * force soft-refresh mechanism (see /api/systems/refresh-token).
 */
class SubsystemHelper
{
    /**
     * Subsystems table name (renamed with the sys_ prefix on newer installs).
     */
    public static function table(): string
    {
        return Schema::hasTable('sys_subsystems') ? 'sys_subsystems' : 'subsystems';
    }

    /**
     * Whether a subsystem (by exact name) is currently activated.
     */
    public static function isActive(string $name): bool
    {
        try {
            return DB::table(self::table())
                ->where('subsystem_name', $name)
                ->where('is_active', true)
                ->exists();
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Core built-in subsystems that have hardcoded routes/modules in RMS.
     *
     * @return array<int, string>
     */
    public static function coreNames(): array
    {
        return [
            'Document Tracking System',
            'Records Disposition Program',
            'Document Control System',
            'Admin Console',
            'Chatify',
            'Messify',
            'Profile Manager',
        ];
    }

    /**
     * Whether a subsystem name belongs to the built-in core modules.
     */
    public static function isCore(string $name): bool
    {
        return in_array($name, self::coreNames(), true);
    }

    /**
     * Whether the subsystems table supports external URL / iframe columns.
     */
    public static function hasEmbedColumns(): bool
    {
        try {
            $table = self::table();
            return Schema::hasColumn($table, 'url') && Schema::hasColumn($table, 'is_iframe');
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Whether the subsystems table supports custom display_name and url_slug columns.
     */
    public static function hasDisplayColumns(): bool
    {
        try {
            $table = self::table();
            return Schema::hasColumn($table, 'display_name') && Schema::hasColumn($table, 'url_slug');
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Resolve the user-facing display label for a subsystem.
     */
    public static function resolveDisplayName(?object $subsystem, ?string $fallback = null): string
    {
        if (! $subsystem) {
            return $fallback ?? '';
        }

        $display = trim((string) ($subsystem->display_name ?? ''));
        if ($display !== '') {
            return $display;
        }

        if ($fallback !== null && $fallback !== '') {
            return $fallback;
        }

        return (string) ($subsystem->subsystem_name ?? '');
    }

    /**
     * Resolve the URL slug for an external/embedded subsystem (/subsystem/{slug}).
     */
    public static function resolveSlug(object $subsystem): string
    {
        $custom = strtolower(trim((string) ($subsystem->url_slug ?? ''), " \t\n\r\0\x0B/"));
        if ($custom !== '') {
            return $custom;
        }

        return \Illuminate\Support\Str::slug((string) ($subsystem->subsystem_name ?? ''));
    }

    /**
     * Fetch registered non-core (external / custom) subsystems.
     *
     * @return \Illuminate\Support\Collection<int, object>
     */
    public static function externalSubsystems(bool $activeOnly = true): \Illuminate\Support\Collection
    {
        try {
            $query = DB::table(self::table())
                ->whereNotIn('subsystem_name', self::coreNames())
                ->orderBy('subsystem_name');

            if ($activeOnly) {
                $query->where('is_active', true);
            }

            return $query->get();
        } catch (\Throwable) {
            return collect();
        }
    }

    /**
     * Resolve an active external subsystem by its URL slug.
     */
    public static function findActiveExternalBySlug(string $slug): ?object
    {
        $slug = strtolower(trim($slug));
        if ($slug === '') {
            return null;
        }

        foreach (self::externalSubsystems(true) as $sub) {
            if (self::resolveSlug($sub) === $slug) {
                return $sub;
            }
        }

        return null;
    }

    /**
     * Whether the given (or authenticated) user has clearance to access an external subsystem.
     * Super Admins always have access; other roles require the subsystem_id in external_subsystem_access.
     */
    public static function canAccessExternal(object|int $subsystem, ?\App\Models\User $user = null): bool
    {
        $user = $user ?? auth()->user();
        $perms = $user?->permissions;
        if (! $perms) {
            return false;
        }

        if ($perms->is_sadm) {
            return true;
        }

        $subId = is_int($subsystem) ? $subsystem : (int) ($subsystem->subsystem_id ?? 0);
        if ($subId <= 0) {
            return false;
        }

        $raw = $perms->external_subsystem_access ?? [];
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : [];
        }

        $allowedIds = array_map('intval', is_array($raw) ? $raw : []);
        return in_array($subId, $allowedIds, true);
    }

    /**
     * Token derived from every subsystem's activation state.
     *
     * It changes whenever any subsystem is activated or deactivated. The
     * session guard polls this token and soft-refreshes the page when it
     * differs from the one the page was rendered with, so every open tab of
     * every online user picks up the change without waiting for navigation.
     */
    public static function refreshToken(): string
    {
        try {
            $cols = ['subsystem_id', 'subsystem_name', 'is_active'];
            if (self::hasEmbedColumns()) {
                $cols[] = 'url';
                $cols[] = 'is_iframe';
            }
            if (self::hasDisplayColumns()) {
                $cols[] = 'display_name';
                $cols[] = 'url_slug';
            }

            $rows = DB::table(self::table())
                ->orderBy('subsystem_id')
                ->get($cols);

            return md5($rows->toJson());
        } catch (\Throwable) {
            return '';
        }
    }
}
