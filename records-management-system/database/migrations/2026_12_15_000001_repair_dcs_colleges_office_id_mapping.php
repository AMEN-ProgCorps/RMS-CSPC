<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $officeTable = Schema::hasTable('sys_office') ? 'sys_office' : (Schema::hasTable('office') ? 'office' : null);
        if (! $officeTable || ! Schema::hasTable('dcs_colleges') || ! Schema::hasColumn('dcs_colleges', 'office_id')) {
            return;
        }

        $normalize = static function (string $s): string {
            $s = mb_strtolower(trim($s));
            $s = str_replace('&', ' and ', $s);
            $s = (string) preg_replace('/[^a-z0-9]+/u', ' ', $s);

            return trim($s);
        };

        $offices = DB::table($officeTable)->get(['id', 'office_code', 'office_name']);
        $byCode = [];
        $byNormName = [];
        foreach ($offices as $o) {
            $code = strtoupper(trim((string) ($o->office_code ?? '')));
            $norm = $normalize((string) ($o->office_name ?? ''));
            if ($code !== '') {
                $byCode[$code] = (int) $o->id;
            }
            if ($norm !== '') {
                $byNormName[$norm] = (int) $o->id;
            }
        }

        $colleges = DB::table('dcs_colleges')->get(['id', 'college_code', 'college_name', 'office_id']);
        foreach ($colleges as $col) {
            $cCode = strtoupper(trim((string) ($col->college_code ?? '')));
            $cNorm = $normalize((string) ($col->college_name ?? ''));

            $matchedOfficeId = null;
            if ($cCode !== '' && isset($byCode[$cCode])) {
                $matchedOfficeId = $byCode[$cCode];
            } elseif ($cNorm !== '' && isset($byNormName[$cNorm])) {
                $matchedOfficeId = $byNormName[$cNorm];
            } else {
                // Fuzzy token match for minor variations like "Development" vs "Developmental"
                foreach ($byNormName as $oNorm => $oId) {
                    if ($oNorm !== '' && $cNorm !== '' && (str_contains($oNorm, $cNorm) || str_contains($cNorm, $oNorm))) {
                        $matchedOfficeId = $oId;
                        break;
                    }
                }
            }

            if ($matchedOfficeId !== null && (int) ($col->office_id ?? 0) !== $matchedOfficeId) {
                DB::table('dcs_colleges')
                    ->where('id', (int) $col->id)
                    ->update(['office_id' => $matchedOfficeId]);
            }
        }
    }

    public function down(): void
    {
        // Data repair migration — no destructive rollback.
    }
};
