<?php

namespace App\Services;

use App\Helpers\DtsFlowHelper;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class DtsCfPresetService
{
    private const EXCLUDED_CODES = ['ORIGIN', '[H]', '[HUB]', 'ALL'];

    /**
     * Retrieve active Copy Furnished presets visible to the given user,
     * formatted identically to officeClusters for seamless Alpine.js integration.
     *
     * @param  User|null  $user
     * @param  array<int, array<string, mixed>>  $activeOffices
     * @return array<int, array<string, mixed>>
     */
    public static function getPresetsForUser(?User $user, array $activeOffices): array
    {
        if (! $user || ! Schema::hasTable('dts_cf_presets')) {
            return [];
        }

        $userId = (int) $user->id;
        $userOfficeId = $user->details?->office_id ? (int) $user->details->office_id : null;
        $isSadm = (bool) ($user->permissions?->is_sadm ?? false);

        // Index active offices by code for fast resolution
        $officeMap = [];
        foreach ($activeOffices as $off) {
            $code = trim((string) ($off['office_code'] ?? ''));
            if ($code !== '' && ! in_array($code, self::EXCLUDED_CODES, true)) {
                $officeMap[$code] = [
                    'office_code' => $code,
                    'office_name' => (string) ($off['office_name'] ?? $code),
                ];
            }
        }

        $rows = DB::table('dts_cf_presets')
            ->where('is_active', true)
            ->where(function ($query) use ($userId, $userOfficeId) {
                $query->where('preset_for', 'system')
                    ->orWhere(function ($q) use ($userId) {
                        $q->where('preset_for', 'user')
                            ->where('added_by', $userId);
                    });

                if ($userOfficeId) {
                    $query->orWhere(function ($q) use ($userOfficeId) {
                        $q->where('preset_for', 'office')
                            ->where('office_id', $userOfficeId);
                    });
                }
            })
            ->orderBy('preset_name')
            ->get();

        $presets = [];
        foreach ($rows as $row) {
            $rawCodes = is_string($row->office_codes)
                ? json_decode($row->office_codes, true)
                : (is_array($row->office_codes) ? $row->office_codes : []);

            if (! is_array($rawCodes)) {
                $rawCodes = [];
            }

            $resolvedOffices = [];
            foreach ($rawCodes as $code) {
                $code = trim((string) $code);
                if (isset($officeMap[$code])) {
                    $resolvedOffices[] = $officeMap[$code];
                }
            }

            if (empty($resolvedOffices)) {
                continue;
            }

            $presets[] = [
                'id'           => (int) $row->id,
                'cluster_code' => (string) $row->preset_code,
                'cluster_name' => (string) $row->preset_name,
                'is_preset'    => true,
                'preset_for'   => (string) ($row->preset_for ?? 'office'),
                'can_manage'   => $isSadm || ((int) $row->added_by === $userId),
                'offices'      => $resolvedOffices,
            ];
        }

        return $presets;
    }

    /**
     * Sanitize and deduplicate a list of office codes for a preset.
     *
     * @param  array<int, mixed>  $officeCodes
     * @return array<int, string>
     */
    public static function sanitizeOfficeCodes(array $officeCodes): array
    {
        $cleaned = [];
        foreach ($officeCodes as $code) {
            $code = trim((string) $code);
            if ($code === '' || in_array($code, self::EXCLUDED_CODES, true)) {
                continue;
            }
            if (! in_array($code, $cleaned, true)) {
                $cleaned[] = $code;
            }
        }

        return $cleaned;
    }

    /**
     * Create or update a Copy Furnished preset.
     *
     * @param  User|null  $user
     * @param  string  $name
     * @param  array<int, string>  $officeCodes
     * @param  string  $presetFor  'user' | 'office'
     * @param  int|null  $editingId
     * @return array{id: int, preset_code: string, preset_name: string, preset_for: string, office_codes: array<int, string>}
     *
     * @throws \InvalidArgumentException|\RuntimeException
     */
    public static function savePreset(
        ?User $user,
        string $name,
        array $officeCodes,
        string $presetFor = 'office',
        ?int $editingId = null
    ): array {
        if (! $user) {
            throw new \RuntimeException('Authentication required.');
        }

        if (! Schema::hasTable('dts_cf_presets')) {
            throw new \RuntimeException('Copy Furnished presets table is not available.');
        }

        $trimmedName = trim($name);
        if ($trimmedName === '') {
            throw new \InvalidArgumentException('Preset name is required.');
        }

        $sanitizedCodes = self::sanitizeOfficeCodes($officeCodes);
        if (empty($sanitizedCodes)) {
            throw new \InvalidArgumentException('Please select at least one valid office for this preset.');
        }

        $userId = (int) $user->id;
        $userOfficeId = $user->details?->office_id ? (int) $user->details->office_id : null;
        $isSadm = (bool) ($user->permissions?->is_sadm ?? false);

        // Enforce scope selection policy mirroring Custom Flows
        $allowScopeSelection = DtsFlowHelper::isScopeSelectionAllowed();
        if (! $allowScopeSelection) {
            $resolvedScope = $userOfficeId ? 'office' : 'user';
        } else {
            $resolvedScope = in_array($presetFor, ['user', 'office'], true) ? $presetFor : 'user';
            if ($resolvedScope === 'office' && ! $userOfficeId) {
                $resolvedScope = 'user';
            }
        }

        $now = now();

        if ($editingId !== null) {
            $existing = DB::table('dts_cf_presets')
                ->where('id', $editingId)
                ->where('is_active', true)
                ->first();

            if (! $existing) {
                throw new \RuntimeException('Preset not found.');
            }

            if (! $isSadm && (int) $existing->added_by !== $userId) {
                throw new \RuntimeException('You do not have permission to edit this preset.');
            }

            DB::table('dts_cf_presets')
                ->where('id', $editingId)
                ->update([
                    'preset_name'  => $trimmedName,
                    'preset_for'   => $resolvedScope,
                    'office_codes' => json_encode($sanitizedCodes),
                    'office_id'    => $resolvedScope === 'office' ? ($existing->office_id ?: $userOfficeId) : $userOfficeId,
                    'updated_at'   => $now,
                ]);

            return [
                'id'           => (int) $existing->id,
                'preset_code'  => (string) $existing->preset_code,
                'preset_name'  => $trimmedName,
                'preset_for'   => $resolvedScope,
                'office_codes' => $sanitizedCodes,
            ];
        }

        $presetCode = 'CF-PRESET-' . strtoupper(Str::random(8));
        $id = DB::table('dts_cf_presets')->insertGetId([
            'preset_code'  => $presetCode,
            'preset_name'  => $trimmedName,
            'preset_for'   => $resolvedScope,
            'office_codes' => json_encode($sanitizedCodes),
            'added_by'     => $userId,
            'office_id'    => $userOfficeId,
            'is_active'    => true,
            'created_at'   => $now,
            'updated_at'   => $now,
        ]);

        return [
            'id'           => (int) $id,
            'preset_code'  => $presetCode,
            'preset_name'  => $trimmedName,
            'preset_for'   => $resolvedScope,
            'office_codes' => $sanitizedCodes,
        ];
    }

    /**
     * Soft-deactivate a Copy Furnished preset if owned by the user or Super Admin.
     */
    public static function deletePreset(?User $user, int $presetId): ?string
    {
        if (! $user || ! Schema::hasTable('dts_cf_presets')) {
            return null;
        }

        $existing = DB::table('dts_cf_presets')
            ->where('id', $presetId)
            ->where('is_active', true)
            ->first();

        if (! $existing) {
            return null;
        }

        $isSadm = (bool) ($user->permissions?->is_sadm ?? false);
        if (! $isSadm && (int) $existing->added_by !== (int) $user->id) {
            throw new \RuntimeException('You do not have permission to delete this preset.');
        }

        DB::table('dts_cf_presets')
            ->where('id', $presetId)
            ->update([
                'is_active'  => false,
                'updated_at' => now(),
            ]);

        return (string) $existing->preset_code;
    }
}
