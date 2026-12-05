<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class DtsLogbookService
{
    public const FORM_CODE = 'CSPC-LB-REC-02';

    public const CATEGORIES = [
        'internal' => [
            'key' => 'internal',
            'trans_type' => 'internal',
            'label' => 'Internal Communication',
            'short' => 'Internal',
            'doc_type' => 'Internal',
            'manual_matches' => ['internal', 'internal communication', 'internal transaction', 'hard copy', ''],
        ],
        'external' => [
            'key' => 'external',
            'trans_type' => 'external',
            'label' => 'External Communication',
            'short' => 'External',
            'doc_type' => 'External',
            'manual_matches' => ['external', 'external communication', 'external transaction'],
        ],
        'application-letters' => [
            'key' => 'application-letters',
            'trans_type' => 'others',
            'label' => 'Application Letters',
            'short' => 'Application Letters',
            'doc_type' => 'Application Letters',
            'manual_matches' => ['others', 'application', 'application letter', 'application letters'],
        ],
        'issuances' => [
            'key' => 'issuances',
            'trans_type' => 'memorandom',
            'label' => 'Issuances',
            'short' => 'Issuances',
            'doc_type' => 'Issuances',
            'manual_matches' => ['memorandom', 'memorandum', 'issuance', 'issuances'],
        ],
    ];

    /**
     * Resolve a logbook category slug ('internal', 'external', 'application-letters', 'issuances').
     *
     * @return array<string, mixed>|null
     */
    public static function resolveCategory(?string $category): ?array
    {
        if ($category === null || trim($category) === '' || strtolower(trim($category)) === 'all') {
            return null;
        }
        $key = strtolower(trim($category));
        if ($key === 'application' || $key === 'others') {
            $key = 'application-letters';
        } elseif ($key === 'memorandom' || $key === 'memorandum' || $key === 'issuance') {
            $key = 'issuances';
        }
        return self::CATEGORIES[$key] ?? null;
    }

    /**
     * Whether DTS Transaction History is enabled in Site Settings.
     * Guarantees at least one of Transaction History or Logbook is always active.
     */
    public static function isTransactionHistoryEnabled(): bool
    {
        $tbl = Schema::hasTable('sys_system_settings') ? 'sys_system_settings' : (Schema::hasTable('system_settings') ? 'system_settings' : null);
        if (! $tbl) {
            return true;
        }
        $vals = DB::table($tbl)
            ->whereIn('key', ['dts_enable_transaction_history', 'dts_enable_logbook'])
            ->pluck('value', 'key');

        $historyEnabled = ($vals['dts_enable_transaction_history'] ?? 'true') !== 'false';
        $logbookEnabled = ($vals['dts_enable_logbook'] ?? 'true') !== 'false';

        if (! $historyEnabled && ! $logbookEnabled) {
            return true;
        }
        return $historyEnabled;
    }

    /**
     * Whether DTS Document Logbook is enabled in Site Settings.
     */
    public static function isLogbookEnabled(): bool
    {
        $tbl = Schema::hasTable('sys_system_settings') ? 'sys_system_settings' : (Schema::hasTable('system_settings') ? 'system_settings' : null);
        if (! $tbl) {
            return true;
        }
        $val = DB::table($tbl)->where('key', 'dts_enable_logbook')->value('value');
        return $val !== 'false';
    }

    /**
     * Get all active offices for office switcher and per-office worksheet tabs.
     *
     * @return array<int, array{office_code: string, office_name: string}>
     */
    public static function getActiveOffices(): array
    {
        $tbl = Schema::hasTable('sys_office') ? 'sys_office' : (Schema::hasTable('office') ? 'office' : null);
        if (! $tbl) {
            return [];
        }

        return DB::table($tbl)
            ->where('is_active', true)
            ->orderBy('office_code')
            ->get(['office_code', 'office_name'])
            ->map(fn ($o) => [
                'office_code' => (string) $o->office_code,
                'office_name' => (string) $o->office_name,
            ])
            ->all();
    }

    /**
     * Compute the last Friday of a given year & month (YYYY-MM-DD).
     */
    public static function lastFridayOfMonth(int $year, int $month): string
    {
        $date = Carbon::create($year, $month, 1)->endOfMonth();
        while (! $date->isFriday()) {
            $date->subDay();
        }
        return $date->format('Y-m-d');
    }

    /**
     * Fetch merged CSPC-LB-REC-02 logbook rows for an office (or 'ALL') in a given year.
     *
     * @return array{
     *   rows: array<int, array<string, mixed>>,
     *   grouped_by_month: array<int, array{month: int, label: string, rows: array<int, array<string, mixed>>}>,
     *   total: int
     * }
     */
    public static function getEntriesForOffice(
        string $officeCode,
        int $year,
        ?int $month = null,
        string $search = '',
        ?string $category = null
    ): array {
        $officeCode = strtoupper(trim($officeCode)) ?: 'ALL';
        $isAll = $officeCode === 'ALL';
        $searchLower = strtolower(trim($search));
        $cat = self::resolveCategory($category);

        $rows = [];

        if (Schema::hasTable('dts_transactions') && Schema::hasTable('dts_transaction_details')) {
            $logsTbl = Schema::hasTable('dts_transaction_logs') ? 'dts_transaction_logs' : 'sub_document_tracking_system_logs';
            $hasLogsTbl = Schema::hasTable($logsTbl);
            $hasFlowTbl = Schema::hasTable('dts_transaction_flow');
            $hasSeqTbl = Schema::hasTable('dts_sequence_list');
            $officeLower = strtolower(trim($officeCode));
            $filterMonth = ($month !== null && $month >= 1 && $month <= 12) ? $month : null;

            $txQuery = DB::table('dts_transactions as dt')
                ->join('dts_transaction_details as dtd', 'dtd.id', '=', 'dt.transaction_id')
                ->where('dtd.is_active', 1);

            if ($hasFlowTbl) {
                $txQuery->leftJoin('dts_transaction_flow as flow', 'flow.flow_code', '=', 'dtd.transaction_flow');
            }

            $selectCols = [
                'dt.transaction_id',
                'dt.trans_type',
                'dt.qr_code',
                'dt.current_office',
                'dt.status as tx_status',
                'dt.sequence',
                'dtd.control_number',
                'dtd.subject',
                'dtd.originated_from',
                'dtd.source_office',
                'dtd.date_created',
                'dtd.status as detail_status',
                'dtd.action_needed',
                'dtd.type as detail_type',
                'dtd.transaction_flow',
            ];
            if ($hasFlowTbl) {
                $selectCols[] = 'flow.id as flow_id';
            }
            $txQuery->select($selectCols);

            if ($cat !== null) {
                $txQuery->where('dt.trans_type', $cat['trans_type']);
            }

            if (! $isAll) {
                $txQuery->where(function ($q) use ($officeLower, $hasLogsTbl, $logsTbl, $hasFlowTbl, $hasSeqTbl) {
                    $q->whereRaw('LOWER(TRIM(COALESCE(dtd.originated_from, \'\'))) = ?', [$officeLower])
                        ->orWhereRaw('LOWER(TRIM(COALESCE(dt.current_office, \'\'))) = ?', [$officeLower]);

                    if ($hasFlowTbl && $hasSeqTbl) {
                        $q->orWhereExists(function ($sub) use ($officeLower) {
                            $sub->select(DB::raw(1))
                                ->from('dts_sequence_list as sl')
                                ->whereColumn('sl.control_id', 'flow.id')
                                ->whereRaw('LOWER(TRIM(COALESCE(sl.office_code, \'\'))) = ?', [$officeLower]);
                        });
                    }

                    if ($hasLogsTbl) {
                        $q->orWhereExists(function ($sub) use ($officeLower, $logsTbl) {
                            $sub->select(DB::raw(1))
                                ->from($logsTbl . ' as log')
                                ->whereColumn('log.transaction_id', 'dt.transaction_id')
                                ->whereRaw('LOWER(TRIM(COALESCE(log.office_code, \'\'))) = ?', [$officeLower])
                                ->where(function ($ls) {
                                    $ls->whereIn('log.type', ['received', 'forwarded'])
                                        ->orWhereNotNull('log.date_in')
                                        ->orWhereNotNull('log.date_out');
                                });
                        });
                    }
                });
            }

            // Match transactions created, received, or forwarded in the selected year (and month)
            $txQuery->where(function ($dq) use ($year, $filterMonth, $isAll, $officeLower, $hasLogsTbl, $logsTbl, $hasFlowTbl, $hasSeqTbl) {
                $dq->where(function ($c) use ($year, $filterMonth) {
                    $c->whereRaw('EXTRACT(YEAR FROM dtd.date_created) = ?', [$year]);
                    if ($filterMonth !== null) {
                        $c->whereRaw('EXTRACT(MONTH FROM dtd.date_created) = ?', [$filterMonth]);
                    }
                });

                if ($hasLogsTbl) {
                    $dq->orWhereExists(function ($sub) use ($year, $filterMonth, $isAll, $officeLower, $logsTbl) {
                        $sub->select(DB::raw(1))
                            ->from($logsTbl . ' as log')
                            ->whereColumn('log.transaction_id', 'dt.transaction_id');
                        if (! $isAll) {
                            $sub->whereRaw('LOWER(TRIM(COALESCE(log.office_code, \'\'))) = ?', [$officeLower]);
                        }
                        $sub->where(function ($ts) use ($year, $filterMonth) {
                            $ts->where(function ($in) use ($year, $filterMonth) {
                                $in->whereNotNull('log.date_in')
                                    ->whereRaw('EXTRACT(YEAR FROM log.date_in) = ?', [$year]);
                                if ($filterMonth !== null) {
                                    $in->whereRaw('EXTRACT(MONTH FROM log.date_in) = ?', [$filterMonth]);
                                }
                            })->orWhere(function ($out) use ($year, $filterMonth) {
                                $out->whereNotNull('log.date_out')
                                    ->whereRaw('EXTRACT(YEAR FROM log.date_out) = ?', [$year]);
                                if ($filterMonth !== null) {
                                    $out->whereRaw('EXTRACT(MONTH FROM log.date_out) = ?', [$filterMonth]);
                                }
                            });
                        });
                    });
                }

                if ($hasFlowTbl && $hasSeqTbl) {
                    $dq->orWhereExists(function ($sub) use ($year, $filterMonth, $isAll, $officeLower) {
                        $sub->select(DB::raw(1))
                            ->from('dts_sequence_list as sl')
                            ->whereColumn('sl.control_id', 'flow.id');
                        if (! $isAll) {
                            $sub->whereRaw('LOWER(TRIM(COALESCE(sl.office_code, \'\'))) = ?', [$officeLower]);
                        }
                        $sub->where(function ($ts) use ($year, $filterMonth) {
                            $ts->where(function ($in) use ($year, $filterMonth) {
                                $in->whereNotNull('sl.date_in')
                                    ->whereRaw('EXTRACT(YEAR FROM sl.date_in) = ?', [$year]);
                                if ($filterMonth !== null) {
                                    $in->whereRaw('EXTRACT(MONTH FROM sl.date_in) = ?', [$filterMonth]);
                                }
                            })->orWhere(function ($out) use ($year, $filterMonth) {
                                $out->whereNotNull('sl.date_out')
                                    ->whereRaw('EXTRACT(YEAR FROM sl.date_out) = ?', [$year]);
                                if ($filterMonth !== null) {
                                    $out->whereRaw('EXTRACT(MONTH FROM sl.date_out) = ?', [$filterMonth]);
                                }
                            });
                        });
                    });
                }
            });

            $txList = $txQuery->orderBy('dtd.date_created', 'asc')->limit(2000)->get();

            // Preload Transaction History logs (dts_transaction_logs) for accurate receive/forward timestamps
            $logsByTx = [];
            if ($hasLogsTbl && $txList->isNotEmpty()) {
                $txIdsForLogs = $txList->pluck('transaction_id')->all();
                $logRows = DB::table($logsTbl)
                    ->whereIn('transaction_id', $txIdsForLogs)
                    ->orderBy('id', 'asc')
                    ->get();
                foreach ($logRows as $lr) {
                    $logsByTx[$lr->transaction_id][] = $lr;
                }
            }

            // Preload sequence stops for all returned transactions (dts_sequence_list.control_id = dts_transaction_flow.id)
            $flowIds = $hasFlowTbl ? $txList->pluck('flow_id')->filter()->unique()->values()->all() : [];
            $seqByControl = [];
            $userIds = [];
            if (! empty($flowIds) && $hasSeqTbl) {
                $seqRows = DB::table('dts_sequence_list')
                    ->whereIn('control_id', $flowIds)
                    ->orderBy('sequence_ranking', 'asc')
                    ->get();
                foreach ($seqRows as $sr) {
                    $seqByControl[(int) $sr->control_id][] = $sr;
                    if (! empty($sr->account_received)) {
                        $userIds[] = (int) $sr->account_received;
                    }
                    if (! empty($sr->account_forwarded)) {
                        $userIds[] = (int) $sr->account_forwarded;
                    }
                }
            }

            $usernamesById = [];
            if (! empty($userIds)) {
                $accTbl = Schema::hasTable('sys_account') ? 'sys_account' : 'account';
                $usernamesById = DB::table($accTbl)
                    ->whereIn('id', array_unique($userIds))
                    ->pluck('username', 'id')
                    ->toArray();
            }

            // Preload dts_logbook_entries for matching transactions
            $lbByTx = [];
            if (Schema::hasTable('dts_logbook_entries') && $txList->isNotEmpty()) {
                $txIds = $txList->pluck('transaction_id')->all();
                $lbQuery = DB::table('dts_logbook_entries')->whereIn('transaction_id', $txIds);
                if (! $isAll) {
                    $lbQuery->where('office_code', $officeCode);
                }
                foreach ($lbQuery->get() as $lb) {
                    $key = $isAll ? ($lb->transaction_id . '|' . $lb->office_code) : $lb->transaction_id;
                    if (! isset($lbByTx[$lb->transaction_id])) {
                        $lbByTx[$lb->transaction_id] = $lb;
                    }
                    $lbByTx[$key] = $lb;
                }
            }

            foreach ($txList as $tx) {
                $createdAt = $tx->date_created ? Carbon::parse($tx->date_created) : Carbon::create($year, 1, 1);
                $stops = $seqByControl[(int) ($tx->flow_id ?? 0)] ?? [];

                // Find this office's stop & next/action stop in sequence
                $myStop = null;
                $nextStop = null;
                $finalStop = ! empty($stops) ? $stops[count($stops) - 1] : null;
                if (! $isAll && ! empty($stops)) {
                    foreach ($stops as $idx => $st) {
                        if (strtoupper(trim((string) $st->office_code)) === $officeCode) {
                            if ($myStop === null || ! empty($st->date_in) || ! empty($st->date_out)) {
                                $myStop = $st;
                                $nextStop = $stops[$idx + 1] ?? null;
                            }
                        }
                    }
                } elseif (! empty($stops)) {
                    $myStop = $stops[0];
                    $nextStop = $stops[1] ?? null;
                }

                $lb = $lbByTx[$tx->transaction_id] ?? null;

                // Fallback to Transaction History logs (dts_transaction_logs) if sequence stop timestamps are missing
                $txLogs = $logsByTx[$tx->transaction_id] ?? [];
                $logDateIn = null;
                $logDateOut = null;
                foreach ($txLogs as $lr) {
                    if ($isAll || strtoupper(trim((string) ($lr->office_code ?? ''))) === $officeCode) {
                        if (! empty($lr->date_in)) {
                            $logDateIn = $lr->date_in;
                        }
                        if (! empty($lr->date_out)) {
                            $logDateOut = $lr->date_out;
                        }
                    }
                }

                $regRmsAt = $myStop && $myStop->date_in
                    ? Carbon::parse($myStop->date_in)
                    : ($logDateIn ? Carbon::parse($logDateIn) : $createdAt);
                $approvalReleasedRmsAt = $myStop && $myStop->date_out
                    ? Carbon::parse($myStop->date_out)
                    : ($logDateOut ? Carbon::parse($logDateOut) : null);

                // Determine the effective logbook date for month grouping & sorting:
                // prefer receive/forward activity date matching the active year/month filter so
                // transactions received or forwarded in a later month appear in that month's logbook.
                $matchesFilter = static function (?Carbon $dt) use ($year, $filterMonth): bool {
                    if (! $dt || (int) $dt->year !== $year) {
                        return false;
                    }
                    return $filterMonth === null || (int) $dt->month === $filterMonth;
                };
                if ($matchesFilter($regRmsAt)) {
                    $effectiveDate = $regRmsAt;
                } elseif ($matchesFilter($approvalReleasedRmsAt)) {
                    $effectiveDate = $approvalReleasedRmsAt;
                } elseif ($matchesFilter($createdAt)) {
                    $effectiveDate = $createdAt;
                } elseif ((int) $regRmsAt->year === $year) {
                    $effectiveDate = $regRmsAt;
                } elseif ($approvalReleasedRmsAt && (int) $approvalReleasedRmsAt->year === $year) {
                    $effectiveDate = $approvalReleasedRmsAt;
                } else {
                    $effectiveDate = $createdAt;
                }
                $rowMonth = (int) $effectiveDate->month;

                $actionStop = $nextStop ?: ($finalStop !== $myStop ? $finalStop : null);
                $actionStopHasAction = $actionStop !== null
                    && (! empty($actionStop->date_in) || ! empty($actionStop->date_out) || ! empty($actionStop->account_received));
                $actionRegRmsAt = $actionStopHasAction && ! empty($actionStop->date_in) ? Carbon::parse($actionStop->date_in) : null;
                $actionRelRmsAt = $actionStopHasAction && ! empty($actionStop->date_out) ? Carbon::parse($actionStop->date_out) : null;
                $actionRecByAuto = ($actionStopHasAction && ! empty($actionStop->account_received))
                    ? (string) ($usernamesById[(int) $actionStop->account_received] ?? '')
                    : '';

                $statusLower = strtolower((string) ($tx->tx_status ?? $tx->detail_status ?? ''));
                $autoColor = self::deriveRowColor($statusLower, $lb?->date_filed);
                $effectiveColor = ($lb && ! empty($lb->row_color)) ? (string) $lb->row_color : $autoColor;

                $row = [
                    'entry_id' => $lb ? (int) $lb->id : null,
                    'transaction_id' => (string) $tx->transaction_id,
                    'is_manual' => false,
                    'office_code' => $isAll ? strtoupper((string) ($tx->originated_from ?: $tx->current_office ?: 'ALL')) : $officeCode,
                    'log_year' => $year,
                    'log_month' => $rowMonth,
                    'row_color' => $effectiveColor,
                    'status' => (string) ($tx->tx_status ?? $tx->detail_status ?? ''),

                    // Blue section
                    'control_no' => (string) ($tx->control_number ?: $tx->transaction_id),
                    'barcode' => (string) ($tx->qr_code ?: $tx->transaction_id),
                    'file_code' => (string) ($lb->file_code ?? ''),
                    'hardcopy_received_date' => self::fmtDate($lb->hardcopy_received_at ?? null),
                    'hardcopy_received_time' => self::fmtTime($lb->hardcopy_received_at ?? null),
                    'hardcopy_received_at' => self::fmtInputDt($lb->hardcopy_received_at ?? null),
                    'registered_rms_date' => self::fmtDate($regRmsAt),
                    'registered_rms_time' => self::fmtTime($regRmsAt),
                    'source' => (string) ($tx->source_office ?: $tx->originated_from ?: ''),
                    'subject' => (string) ($tx->subject ?: ''),
                    'doc_type' => ucfirst(strtolower((string) ($tx->trans_type ?: $tx->detail_type ?: 'Internal'))),

                    // Yellow section (For Approval)
                    'approval_forwarded' => (string) (($lb->approval_forwarded_to ?? '') !== '' ? $lb->approval_forwarded_to : ($nextStop->office_code ?? '')),
                    'approval_returned_to' => (string) ($lb->approval_returned_to ?? ''),
                    'approval_rel_rms_date' => self::fmtDate($approvalReleasedRmsAt),
                    'approval_rel_rms_time' => self::fmtTime($approvalReleasedRmsAt),
                    'approval_rel_office_date' => self::fmtDate($lb->approval_released_office_at ?? null),
                    'approval_rel_office_time' => self::fmtTime($lb->approval_released_office_at ?? null),
                    'approval_released_office_at' => self::fmtInputDt($lb->approval_released_office_at ?? null),
                    'approval_remarks' => (string) (($lb->approval_remarks ?? '') !== '' ? $lb->approval_remarks : ($myStop->note ?? '')),

                    // Green section (With Action)
                    'action_hc_rec_date' => self::fmtDate($lb->action_hardcopy_received_at ?? null),
                    'action_hc_rec_time' => self::fmtTime($lb->action_hardcopy_received_at ?? null),
                    'action_hardcopy_received_at' => self::fmtInputDt($lb->action_hardcopy_received_at ?? null),
                    'action_reg_rms_date' => self::fmtDate($actionRegRmsAt),
                    'action_reg_rms_time' => self::fmtTime($actionRegRmsAt),
                    'action_destination' => (string) (($lb->action_destination ?? '') !== '' ? $lb->action_destination : ($actionStopHasAction ? ($actionStop->office_code ?? '') : '')),
                    'action_received_by' => (string) (($lb->action_received_by ?? '') !== '' ? $lb->action_received_by : $actionRecByAuto),
                    'action_rel_rms_date' => self::fmtDate($actionRelRmsAt),
                    'action_rel_rms_time' => self::fmtTime($actionRelRmsAt),
                    'action_rel_office_date' => self::fmtDate($lb->action_released_office_at ?? null),
                    'action_rel_office_time' => self::fmtTime($lb->action_released_office_at ?? null),
                    'action_released_office_at' => self::fmtInputDt($lb->action_released_office_at ?? null),
                    'action_remarks' => (string) (($lb->action_remarks ?? '') !== '' ? $lb->action_remarks : ($actionStopHasAction ? ($actionStop->note ?? '') : '')),

                    // Red section
                    'date_filed' => $lb && $lb->date_filed ? Carbon::parse($lb->date_filed)->format('Y-m-d') : '',
                    'date_filed_display' => $lb && $lb->date_filed ? Carbon::parse($lb->date_filed)->format('m/d/Y') : '',
                    'sort_ts' => $effectiveDate->getTimestamp(),
                ];

                $rows[] = $row;
            }
        }

        // Append manual (non-RMS) logbook entries
        if (Schema::hasTable('dts_logbook_entries')) {
            $manualQuery = DB::table('dts_logbook_entries')
                ->whereNull('transaction_id')
                ->where('log_year', $year);
            if (! $isAll) {
                $manualQuery->whereRaw('LOWER(TRIM(COALESCE(office_code, \'\'))) = ?', [strtolower(trim($officeCode))]);
            }
            if ($cat !== null) {
                $matches = $cat['manual_matches'];
                $placeholders = implode(',', array_fill(0, count($matches), '?'));
                $manualQuery->whereRaw("LOWER(TRIM(COALESCE(manual_doc_type, ''))) IN ({$placeholders})", $matches);
            }
            if ($month !== null && $month >= 1 && $month <= 12) {
                $manualQuery->where('log_month', $month);
            }

            foreach ($manualQuery->orderBy('log_month')->orderBy('created_at')->get() as $m) {
                $createdAt = $m->created_at ? Carbon::parse($m->created_at) : Carbon::create($year, (int) $m->log_month, 1);
                $rows[] = [
                    'entry_id' => (int) $m->id,
                    'transaction_id' => null,
                    'is_manual' => true,
                    'office_code' => (string) $m->office_code,
                    'log_year' => (int) $m->log_year,
                    'log_month' => (int) $m->log_month,
                    'row_color' => (string) ($m->row_color ?: ($m->date_filed ? 'green' : 'none')),
                    'status' => 'manual',

                    'control_no' => (string) ($m->manual_control_no ?? ''),
                    'barcode' => (string) ($m->manual_barcode ?? ''),
                    'file_code' => (string) ($m->file_code ?? ''),
                    'hardcopy_received_date' => self::fmtDate($m->hardcopy_received_at),
                    'hardcopy_received_time' => self::fmtTime($m->hardcopy_received_at),
                    'hardcopy_received_at' => self::fmtInputDt($m->hardcopy_received_at),
                    'registered_rms_date' => self::fmtDate($createdAt),
                    'registered_rms_time' => self::fmtTime($createdAt),
                    'source' => (string) ($m->manual_source ?? ''),
                    'subject' => (string) ($m->manual_subject ?? ''),
                    'doc_type' => (string) ($m->manual_doc_type ?: 'Hard Copy'),

                    'approval_forwarded' => (string) ($m->approval_forwarded_to ?? ''),
                    'approval_returned_to' => (string) ($m->approval_returned_to ?? ''),
                    'approval_rel_rms_date' => '',
                    'approval_rel_rms_time' => '',
                    'approval_rel_office_date' => self::fmtDate($m->approval_released_office_at),
                    'approval_rel_office_time' => self::fmtTime($m->approval_released_office_at),
                    'approval_released_office_at' => self::fmtInputDt($m->approval_released_office_at),
                    'approval_remarks' => (string) ($m->approval_remarks ?? ''),

                    'action_hc_rec_date' => self::fmtDate($m->action_hardcopy_received_at),
                    'action_hc_rec_time' => self::fmtTime($m->action_hardcopy_received_at),
                    'action_hardcopy_received_at' => self::fmtInputDt($m->action_hardcopy_received_at),
                    'action_reg_rms_date' => '',
                    'action_reg_rms_time' => '',
                    'action_destination' => (string) ($m->action_destination ?? ''),
                    'action_received_by' => (string) ($m->action_received_by ?? ''),
                    'action_rel_rms_date' => '',
                    'action_rel_rms_time' => '',
                    'action_rel_office_date' => self::fmtDate($m->action_released_office_at),
                    'action_rel_office_time' => self::fmtTime($m->action_released_office_at),
                    'action_released_office_at' => self::fmtInputDt($m->action_released_office_at),
                    'action_remarks' => (string) ($m->action_remarks ?? ''),

                    'date_filed' => $m->date_filed ? Carbon::parse($m->date_filed)->format('Y-m-d') : '',
                    'date_filed_display' => $m->date_filed ? Carbon::parse($m->date_filed)->format('m/d/Y') : '',
                    'sort_ts' => $createdAt->getTimestamp(),
                ];
            }
        }

        // Apply search filter
        if ($searchLower !== '') {
            $rows = array_values(array_filter($rows, function ($r) use ($searchLower) {
                $hay = strtolower(implode(' ', [
                    $r['control_no'],
                    $r['barcode'],
                    $r['file_code'],
                    $r['source'],
                    $r['subject'],
                    $r['doc_type'],
                    $r['approval_forwarded'],
                    $r['approval_returned_to'],
                    $r['approval_remarks'],
                    $r['action_destination'],
                    $r['action_received_by'],
                    $r['action_remarks'],
                ]));
                return str_contains($hay, $searchLower);
            }));
        }

        // Sort chronologically by month then timestamp
        usort($rows, fn ($a, $b) => ($a['log_month'] <=> $b['log_month']) ?: ($a['sort_ts'] <=> $b['sort_ts']));

        // Assign sequential NO. and group by month
        $grouped = [];
        $seq = 1;
        foreach ($rows as &$r) {
            $r['no'] = $seq++;
            $m = (int) $r['log_month'];
            if (! isset($grouped[$m])) {
                $grouped[$m] = [
                    'month' => $m,
                    'label' => strtoupper(Carbon::create($year, $m, 1)->format('F Y')),
                    'rows' => [],
                ];
            }
            $grouped[$m]['rows'][] = $r;
        }
        unset($r);
        ksort($grouped);

        return [
            'rows' => $rows,
            'grouped_by_month' => array_values($grouped),
            'total' => count($rows),
        ];
    }

    /**
     * Save or update a logbook entry (either linked to a DTS transaction or manual).
     */
    public static function saveEntry(array $data, ?int $userId = null): int
    {
        $now = now();
        $txId = ! empty($data['transaction_id']) ? trim((string) $data['transaction_id']) : null;
        $officeCode = strtoupper(trim((string) ($data['office_code'] ?? 'RFIU'))) ?: 'RFIU';
        $logYear = (int) ($data['log_year'] ?? $now->year);
        $logMonth = max(1, min(12, (int) ($data['log_month'] ?? $now->month)));

        $payload = [
            'office_code' => $officeCode,
            'log_year' => $logYear,
            'log_month' => $logMonth,
            'row_color' => self::nullableStr($data['row_color'] ?? null),
            'file_code' => self::nullableStr($data['file_code'] ?? null),
            'hardcopy_received_at' => self::parseNullableTimestamp($data['hardcopy_received_at'] ?? null),
            'approval_forwarded_to' => self::nullableStr($data['approval_forwarded_to'] ?? null),
            'approval_returned_to' => self::nullableStr($data['approval_returned_to'] ?? null),
            'approval_released_office_at' => self::parseNullableTimestamp($data['approval_released_office_at'] ?? null),
            'approval_remarks' => self::nullableStr($data['approval_remarks'] ?? null),
            'action_hardcopy_received_at' => self::parseNullableTimestamp($data['action_hardcopy_received_at'] ?? null),
            'action_destination' => self::nullableStr($data['action_destination'] ?? null),
            'action_received_by' => self::nullableStr($data['action_received_by'] ?? null),
            'action_released_office_at' => self::parseNullableTimestamp($data['action_released_office_at'] ?? null),
            'action_remarks' => self::nullableStr($data['action_remarks'] ?? null),
            'date_filed' => ! empty($data['date_filed']) ? Carbon::parse($data['date_filed'])->format('Y-m-d') : null,
            'updated_by' => $userId,
            'updated_at' => $now,
        ];

        if ($txId !== null) {
            $existing = DB::table('dts_logbook_entries')
                ->where('transaction_id', $txId)
                ->where('office_code', $officeCode)
                ->first();

            if ($existing) {
                DB::table('dts_logbook_entries')->where('id', $existing->id)->update($payload);
                return (int) $existing->id;
            }

            $payload['transaction_id'] = $txId;
            $payload['created_at'] = $now;
            return (int) DB::table('dts_logbook_entries')->insertGetId($payload);
        }

        // Manual entry (no transaction_id)
        $payload['manual_control_no'] = self::nullableStr($data['manual_control_no'] ?? null);
        $payload['manual_barcode'] = self::nullableStr($data['manual_barcode'] ?? null);
        $payload['manual_source'] = self::nullableStr($data['manual_source'] ?? null);
        $payload['manual_subject'] = self::nullableStr($data['manual_subject'] ?? null);
        $payload['manual_doc_type'] = self::nullableStr($data['manual_doc_type'] ?? null) ?? 'Hard Copy';

        if (! empty($data['entry_id'])) {
            $id = (int) $data['entry_id'];
            DB::table('dts_logbook_entries')->where('id', $id)->whereNull('transaction_id')->update($payload);
            return $id;
        }

        $payload['transaction_id'] = null;
        $payload['created_at'] = $now;
        return (int) DB::table('dts_logbook_entries')->insertGetId($payload);
    }

    /**
     * Delete a manual logbook entry (never deletes linked DTS transactions).
     */
    public static function deleteManualEntry(int $entryId): bool
    {
        return DB::table('dts_logbook_entries')
            ->where('id', $entryId)
            ->whereNull('transaction_id')
            ->delete() > 0;
    }

    /**
     * Build a formatted CSPC-LB-REC-02 Excel (.xlsx) workbook with one worksheet tab per office.
     *
     * @return array{path: string, tabs: int, total_rows: int}
     */
    public static function buildYearlyWorkbook(int $year, ?string $onlyOfficeCode = null, ?string $category = null): array
    {
        $cat = self::resolveCategory($category);
        $catTitle = $cat ? strtoupper($cat['label']) : 'ALL COMMUNICATIONS';
        $catSlug = $cat ? ('_' . str_replace('-', '_', $cat['key'])) : '';

        $spreadsheet = new Spreadsheet();
        $spreadsheet->getProperties()
            ->setCreator('CSPC Records Management System')
            ->setTitle(self::FORM_CODE . " {$catTitle} Logbook {$year}")
            ->setSubject('DTS Document Logbook');

        $sheetsToBuild = [];
        if ($onlyOfficeCode !== null && strtoupper(trim($onlyOfficeCode)) !== '' && strtoupper(trim($onlyOfficeCode)) !== 'ALL') {
            $code = trim($onlyOfficeCode);
            $sheetsToBuild[] = ['code' => $code, 'title' => strtoupper($code)];
        } else {
            // Master ALL_OFFICES tab first, then one tab per active office
            $sheetsToBuild[] = ['code' => 'ALL', 'title' => 'ALL_OFFICES'];
            foreach (self::getActiveOffices() as $off) {
                $code = trim($off['office_code']);
                if ($code !== '') {
                    $sheetsToBuild[] = ['code' => $code, 'title' => strtoupper($code)];
                }
            }
        }

        $usedNames = [];
        $tabCount = 0;
        $totalRows = 0;

        foreach ($sheetsToBuild as $idx => $spec) {
            $data = self::getEntriesForOffice($spec['code'], $year, null, '', $category);
            // Skip completely empty office tabs if there are already multiple offices (keep ALL_OFFICES & single-office exports)
            if ($onlyOfficeCode === null && $spec['code'] !== 'ALL' && $data['total'] === 0 && count($sheetsToBuild) > 10) {
                continue;
            }

            $sheet = $tabCount === 0
                ? $spreadsheet->getActiveSheet()
                : $spreadsheet->createSheet();

            $tabTitle = self::sanitizeSheetTitle($spec['title'], $usedNames);
            $usedNames[] = strtolower($tabTitle);
            $sheet->setTitle($tabTitle);

            self::populateCspcLogbookSheet($sheet, $spec['code'], $year, $data['grouped_by_month']);

            $tabCount++;
            $totalRows += $data['total'];
        }

        $spreadsheet->setActiveSheetIndex(0);

        $tmpDir = storage_path('app/tmp/logbooks');
        if (! is_dir($tmpDir)) {
            @mkdir($tmpDir, 0775, true);
        }
        $suffix = $onlyOfficeCode ? ('_' . preg_replace('/[^A-Za-z0-9_\-]/', '', $onlyOfficeCode)) : '';
        $filePath = $tmpDir . DIRECTORY_SEPARATOR . self::FORM_CODE . "{$catSlug}_Logbook_{$year}{$suffix}_" . time() . '.xlsx';

        $writer = new Xlsx($spreadsheet);
        $writer->save($filePath);

        return [
            'path' => $filePath,
            'tabs' => $tabCount,
            'total_rows' => $totalRows,
        ];
    }

    /**
     * Populate a single worksheet with the exact CSPC-LB-REC-02 layout, colors, and monthly dividers.
     */
    protected static function populateCspcLogbookSheet(
        Worksheet $sheet,
        string $officeCode,
        int $year,
        array $groupedByMonth
    ): void {
        // Row 1: Institutional header + Form code
        $sheet->mergeCells('A1:K1');
        $sheet->setCellValue('A1', "Republic of the Philippines | CAMARINES SUR POLYTECHNIC COLLEGES | Nabua, Camarines Sur — {$officeCode} ({$year})");
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(10);

        $sheet->mergeCells('AA1:AD1');
        $sheet->setCellValue('AA1', self::FORM_CODE);
        $sheet->getStyle('AA1')->getFont()->setBold(true)->setSize(10);
        $sheet->getStyle('AA1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

        // Row 2: Top Color-Coded Group Headers
        $sheet->mergeCells('A2:K2')->setCellValue('A2', 'DOCUMENT REGISTRATION & RECEIPT');
        $sheet->mergeCells('L2:R2')->setCellValue('L2', 'FOR APPROVAL');
        $sheet->mergeCells('S2:AC2')->setCellValue('S2', 'WITH ACTION');
        $sheet->setCellValue('AD2', 'DATE FILED');

        // Row 3 & 4: Sub-headers
        $sheet->mergeCells('A3:A4')->setCellValue('A3', 'NO.');
        $sheet->mergeCells('B3:B4')->setCellValue('B3', 'CONTROL NO.');
        $sheet->mergeCells('C3:C4')->setCellValue('C3', 'BARCODE');
        $sheet->mergeCells('D3:D4')->setCellValue('D3', 'FILE CODE');

        $sheet->mergeCells('E3:F3')->setCellValue('E3', "RECEIVED\n(HARD COPY)");
        $sheet->setCellValue('E4', 'DATE')->setCellValue('F4', 'TIME');

        $sheet->mergeCells('G3:H3')->setCellValue('G3', "REGISTERED\n(BASED ON RMS)");
        $sheet->setCellValue('G4', 'DATE')->setCellValue('H4', 'TIME');

        $sheet->mergeCells('I3:I4')->setCellValue('I3', 'SOURCE');
        $sheet->mergeCells('J3:J4')->setCellValue('J3', 'SUBJECT MATTER');
        $sheet->mergeCells('K3:K4')->setCellValue('K3', 'TYPE OF DOCUMENT');

        // Yellow: For Approval
        $sheet->mergeCells('L3:M3')->setCellValue('L3', 'DESTINATION');
        $sheet->setCellValue('L4', 'FORWARDED')->setCellValue('M4', 'RETURNED TO');

        $sheet->mergeCells('N3:O3')->setCellValue('N3', "RELEASED\n(BASED ON RMS)");
        $sheet->setCellValue('N4', 'DATE')->setCellValue('O4', 'TIME');

        $sheet->mergeCells('P3:Q3')->setCellValue('P3', "RELEASED\n(RECEIVING OFFICE)");
        $sheet->setCellValue('P4', 'DATE')->setCellValue('Q4', 'TIME');

        $sheet->mergeCells('R3:R4')->setCellValue('R3', 'REMARKS/NOTES');

        // Green: With Action
        $sheet->mergeCells('S3:T3')->setCellValue('S3', "RECEIVED\n(HARD COPY)");
        $sheet->setCellValue('S4', 'DATE')->setCellValue('T4', 'TIME');

        $sheet->mergeCells('U3:V3')->setCellValue('U3', "REGISTERED\n(BASED ON RMS)");
        $sheet->setCellValue('U4', 'DATE')->setCellValue('V4', 'TIME');

        $sheet->mergeCells('W3:W4')->setCellValue('W3', 'DESTINATION');
        $sheet->mergeCells('X3:X4')->setCellValue('X3', 'RECEIVED BY');

        $sheet->mergeCells('Y3:Z3')->setCellValue('Y3', "RELEASED\n(BASED ON RMS)");
        $sheet->setCellValue('Y4', 'DATE')->setCellValue('Z4', 'TIME');

        $sheet->mergeCells('AA3:AB3')->setCellValue('AA3', "RELEASED\n(RECEIVING OFFICE)");
        $sheet->setCellValue('AA4', 'DATE')->setCellValue('AB4', 'TIME');

        $sheet->mergeCells('AC3:AC4')->setCellValue('AC3', 'REMARKS/NOTES');

        // Red: Date Filed
        $sheet->mergeCells('AD3:AD4')->setCellValue('AD3', "(last Friday\nof the month)");

        // Style header sections matching CSPC-LB-REC-02 PDF
        self::styleHeaderRange($sheet, 'A2:K4', '003699', 'FFFFFF');
        self::styleHeaderRange($sheet, 'L2:R4', 'FACC15', '1E293B');
        self::styleHeaderRange($sheet, 'S2:AC4', '16A34A', 'FFFFFF');
        self::styleHeaderRange($sheet, 'AD2:AD4', 'DC2626', 'FFFFFF');

        $sheet->getRowDimension(1)->setRowHeight(20);
        $sheet->getRowDimension(2)->setRowHeight(18);
        $sheet->getRowDimension(3)->setRowHeight(28);
        $sheet->getRowDimension(4)->setRowHeight(18);

        // Data rows grouped by yellow monthly divider banners
        $rowNum = 5;
        foreach ($groupedByMonth as $group) {
            $sheet->mergeCells("A{$rowNum}:AD{$rowNum}");
            $sheet->setCellValue("A{$rowNum}", $group['label']);
            $sheet->getStyle("A{$rowNum}:AD{$rowNum}")->applyFromArray([
                'font' => ['bold' => true, 'size' => 9, 'color' => ['rgb' => '0F172A']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'FEF08A']],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '334155']]],
            ]);
            $sheet->getRowDimension($rowNum)->setRowHeight(18);
            $rowNum++;

            foreach ($group['rows'] as $r) {
                $values = [
                    $r['no'],
                    $r['control_no'],
                    $r['barcode'],
                    $r['file_code'],
                    $r['hardcopy_received_date'],
                    $r['hardcopy_received_time'],
                    $r['registered_rms_date'],
                    $r['registered_rms_time'],
                    $r['source'],
                    $r['subject'],
                    $r['doc_type'],
                    $r['approval_forwarded'],
                    $r['approval_returned_to'],
                    $r['approval_rel_rms_date'],
                    $r['approval_rel_rms_time'],
                    $r['approval_rel_office_date'],
                    $r['approval_rel_office_time'],
                    $r['approval_remarks'],
                    $r['action_hc_rec_date'],
                    $r['action_hc_rec_time'],
                    $r['action_reg_rms_date'],
                    $r['action_reg_rms_time'],
                    $r['action_destination'],
                    $r['action_received_by'],
                    $r['action_rel_rms_date'],
                    $r['action_rel_rms_time'],
                    $r['action_rel_office_date'],
                    $r['action_rel_office_time'],
                    $r['action_remarks'],
                    $r['date_filed_display'],
                ];

                $sheet->fromArray($values, null, "A{$rowNum}");

                $sheet->getStyle("A{$rowNum}:AD{$rowNum}")->applyFromArray([
                    'font' => ['size' => 8.5],
                    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
                    'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '94A3B8']]],
                ]);

                // Subtle section tints on data cells matching PDF
                $sheet->getStyle("L{$rowNum}:R{$rowNum}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FEFCE8');
                $sheet->getStyle("S{$rowNum}:AC{$rowNum}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F0FDF4');
                $sheet->getStyle("AD{$rowNum}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FEE2E2');

                // Left NO. column status color highlight
                $statusRgb = match ($r['row_color'] ?? 'none') {
                    'green' => ['bg' => '16A34A', 'fg' => 'FFFFFF'],
                    'yellow' => ['bg' => 'FACC15', 'fg' => '1E293B'],
                    'red' => ['bg' => 'DC2626', 'fg' => 'FFFFFF'],
                    default => null,
                };
                if ($statusRgb) {
                    $sheet->getStyle("A{$rowNum}")->applyFromArray([
                        'font' => ['bold' => true, 'color' => ['rgb' => $statusRgb['fg']]],
                        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $statusRgb['bg']]],
                        'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
                    ]);
                } else {
                    $sheet->getStyle("A{$rowNum}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                }

                $sheet->getRowDimension($rowNum)->setRowHeight(20);
                $rowNum++;
            }
        }

        // Column widths
        $widths = [
            'A' => 6, 'B' => 18, 'C' => 16, 'D' => 12,
            'E' => 11, 'F' => 9, 'G' => 11, 'H' => 9,
            'I' => 18, 'J' => 34, 'K' => 14,
            'L' => 14, 'M' => 14, 'N' => 11, 'O' => 9, 'P' => 11, 'Q' => 9, 'R' => 22,
            'S' => 11, 'T' => 9, 'U' => 11, 'V' => 9, 'W' => 14, 'X' => 14,
            'Y' => 11, 'Z' => 9, 'AA' => 11, 'AB' => 9, 'AC' => 22,
            'AD' => 13,
        ];
        foreach ($widths as $col => $w) {
            $sheet->getColumnDimension($col)->setWidth($w);
        }

        // Freeze header rows and configure landscape print
        $sheet->freezePane('A5');
        $sheet->getPageSetup()
            ->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)
            ->setPaperSize(PageSetup::PAPERSIZE_LEGAL)
            ->setFitToWidth(1)
            ->setFitToHeight(0);
        $sheet->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd(1, 4);
    }

    protected static function styleHeaderRange(Worksheet $sheet, string $range, string $bgRgb, string $fgRgb): void
    {
        $sheet->getStyle($range)->applyFromArray([
            'font' => ['bold' => true, 'size' => 8, 'color' => ['rgb' => $fgRgb]],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $bgRgb]],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
                'wrapText' => true,
            ],
            'borders' => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '1E293B']],
            ],
        ]);
    }

    /**
     * Get saved Google Drive sync metadata for a given year (and optional category).
     */
    public static function getDriveSyncInfo(int $year, ?string $category = null): array
    {
        $tbl = Schema::hasTable('sys_system_settings') ? 'sys_system_settings' : (Schema::hasTable('system_settings') ? 'system_settings' : null);
        if (! $tbl) {
            return ['file_id' => null, 'url' => null, 'synced_at' => null];
        }

        $cat = self::resolveCategory($category);
        $suffix = $cat ? "_{$year}_{$cat['key']}" : "_{$year}";

        $keys = [
            "dts_logbook_drive_file{$suffix}",
            "dts_logbook_drive_url{$suffix}",
            "dts_logbook_drive_synced{$suffix}",
        ];
        $vals = DB::table($tbl)->whereIn('key', $keys)->pluck('value', 'key');

        return [
            'file_id' => $vals["dts_logbook_drive_file{$suffix}"] ?? null,
            'url' => $vals["dts_logbook_drive_url{$suffix}"] ?? null,
            'synced_at' => $vals["dts_logbook_drive_synced{$suffix}"] ?? null,
        ];
    }

    /**
     * Sync the yearly multi-office CSPC-LB-REC-02 workbook to Google Drive as a native Google Sheet.
     * Creates a new Google Sheet on first run and updates the exact same File ID in-place on subsequent syncs.
     */
    public static function syncYearToGoogleDrive(int $year, ?string $category = null): array
    {
        $cat = self::resolveCategory($category);
        $built = self::buildYearlyWorkbook($year, null, $category);
        $xlsxPath = $built['path'];

        try {
            [$driveService, $folderId] = self::buildGoogleDriveClient();
            $binary = file_get_contents($xlsxPath);
            if ($binary === false) {
                throw new \RuntimeException('Failed to read generated Excel workbook.');
            }

            $existing = self::getDriveSyncInfo($year, $category);
            $existingFileId = $existing['file_id'];
            $catLabel = $cat ? strtoupper($cat['label']) : 'ALL';
            $sheetName = "{$year} {$catLabel} LOGBOOK (" . self::FORM_CODE . ')';
            $xlsxMime = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
            $googleSheetMime = 'application/vnd.google-apps.spreadsheet';

            $file = null;
            if (! empty($existingFileId)) {
                try {
                    $meta = new \Google\Service\Drive\DriveFile(['name' => $sheetName]);
                    $file = $driveService->files->update($existingFileId, $meta, [
                        'data' => $binary,
                        'mimeType' => $xlsxMime,
                        'uploadType' => 'multipart',
                        'fields' => 'id, webViewLink, name',
                    ]);
                } catch (\Throwable) {
                    // File was deleted or moved in Drive — recreate cleanly
                    $file = null;
                }
            }

            if ($file === null) {
                $metaArr = [
                    'name' => $sheetName,
                    'mimeType' => $googleSheetMime,
                ];
                if (! empty($folderId) && strtolower($folderId) !== 'root') {
                    $metaArr['parents'] = [$folderId];
                }
                $meta = new \Google\Service\Drive\DriveFile($metaArr);
                $file = $driveService->files->create($meta, [
                    'data' => $binary,
                    'mimeType' => $xlsxMime,
                    'uploadType' => 'multipart',
                    'fields' => 'id, webViewLink, name',
                ]);
            }

            $fileId = (string) $file->getId();
            $webUrl = (string) ($file->getWebViewLink() ?: "https://docs.google.com/spreadsheets/d/{$fileId}/edit");
            $syncedAt = now()->format('Y-m-d H:i:s');

            $suffix = $cat ? "_{$year}_{$cat['key']}" : "_{$year}";
            self::upsertSystemSetting("dts_logbook_drive_file{$suffix}", $fileId);
            self::upsertSystemSetting("dts_logbook_drive_url{$suffix}", $webUrl);
            self::upsertSystemSetting("dts_logbook_drive_synced{$suffix}", $syncedAt);

            return [
                'ok' => true,
                'file_id' => $fileId,
                'url' => $webUrl,
                'tabs' => $built['tabs'],
                'rows' => $built['total_rows'],
                'synced_at' => $syncedAt,
            ];
        } finally {
            if (is_file($xlsxPath)) {
                @unlink($xlsxPath);
            }
        }
    }

    /**
     * Build an authenticated Google\Service\Drive instance using the app's existing Drive settings.
     *
     * @return array{0: \Google\Service\Drive, 1: ?string}
     */
    protected static function buildGoogleDriveClient(): array
    {
        $tbl = Schema::hasTable('sys_system_settings') ? 'sys_system_settings' : (Schema::hasTable('system_settings') ? 'system_settings' : null);
        $settings = $tbl ? DB::table($tbl)->whereIn('key', [
            'google_drive_client_id',
            'google_drive_client_secret',
            'google_drive_refresh_token',
            'google_drive_folder_id',
            'google_drive_verify_ssl',
        ])->pluck('value', 'key') : collect();

        $clientId = $settings['google_drive_client_id'] ?? config('filesystems.disks.google.clientId');
        $clientSecret = $settings['google_drive_client_secret'] ?? config('filesystems.disks.google.clientSecret');
        $refreshToken = $settings['google_drive_refresh_token'] ?? config('filesystems.disks.google.refreshToken');
        $folderId = $settings['google_drive_folder_id'] ?? config('filesystems.disks.google.folder');
        $verifySsl = isset($settings['google_drive_verify_ssl'])
            ? filter_var($settings['google_drive_verify_ssl'], FILTER_VALIDATE_BOOLEAN)
            : filter_var(config('filesystems.disks.google.verify_ssl', false), FILTER_VALIDATE_BOOLEAN);

        $client = new \Google\Client();
        $guzzle = new \GuzzleHttp\Client([
            'verify' => $verifySsl,
            'timeout' => 180,
            'connect_timeout' => 20,
        ]);
        $client->setHttpClient($guzzle);
        $client->addScope(\Google\Service\Drive::DRIVE);

        if (! empty($clientId) && ! empty($clientSecret) && ! empty($refreshToken)) {
            $client->setClientId($clientId);
            $client->setClientSecret($clientSecret);
            $token = $client->fetchAccessTokenWithRefreshToken($refreshToken);
            if (! empty($token['error'])) {
                throw new \RuntimeException('Google Drive OAuth error: ' . ($token['error_description'] ?? $token['error']));
            }
        } else {
            $jsonFiles = glob(storage_path('app/*.json')) ?: [];
            $jsonPath = null;
            foreach ($jsonFiles as $f) {
                if (! str_ends_with($f, '.example')) {
                    $jsonPath = $f;
                    break;
                }
            }
            if (! $jsonPath || ! is_file($jsonPath)) {
                throw new \RuntimeException('Google Drive is not configured. Configure Google Drive credentials in Admin > System Settings first.');
            }
            $client->setAuthConfig($jsonPath);
            $client->fetchAccessTokenWithAssertion($guzzle);
        }

        return [new \Google\Service\Drive($client), $folderId ?: null];
    }

    protected static function upsertSystemSetting(string $key, string $value): void
    {
        $tbl = Schema::hasTable('sys_system_settings') ? 'sys_system_settings' : (Schema::hasTable('system_settings') ? 'system_settings' : null);
        if (! $tbl) {
            return;
        }
        $now = now();
        $exists = DB::table($tbl)->where('key', $key)->exists();
        if ($exists) {
            DB::table($tbl)->where('key', $key)->update(['value' => $value, 'updated_at' => $now]);
        } else {
            DB::table($tbl)->insert(['key' => $key, 'value' => $value, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    protected static function deriveRowColor(string $statusLower, mixed $dateFiled): string
    {
        if (! empty($dateFiled) || str_contains($statusLower, 'complet') || str_contains($statusLower, 'archiv') || str_contains($statusLower, 'done') || str_contains($statusLower, 'filed')) {
            return 'green';
        }
        if (str_contains($statusLower, 'return') || str_contains($statusLower, 'reject') || str_contains($statusLower, 'revis') || str_contains($statusLower, 'cancel')) {
            return 'red';
        }
        if (str_contains($statusLower, 'pending') || str_contains($statusLower, 'transit') || str_contains($statusLower, 'forward') || str_contains($statusLower, 'ongoing') || str_contains($statusLower, 'process')) {
            return 'yellow';
        }
        return 'none';
    }

    protected static function sanitizeSheetTitle(string $raw, array $usedLower): string
    {
        $clean = preg_replace('/[\\\\\/\?\*\[\]:]/', '-', trim($raw)) ?: 'Sheet';
        $clean = mb_substr($clean, 0, 28);
        $candidate = $clean;
        $i = 2;
        while (in_array(strtolower($candidate), $usedLower, true)) {
            $candidate = mb_substr($clean, 0, 25) . "_{$i}";
            $i++;
        }
        return $candidate;
    }

    protected static function fmtDate(mixed $val): string
    {
        if (empty($val)) return '';
        try {
            return Carbon::parse($val)->format('m/d/Y');
        } catch (\Throwable) {
            return '';
        }
    }

    protected static function fmtTime(mixed $val): string
    {
        if (empty($val)) return '';
        try {
            return Carbon::parse($val)->format('h:i A');
        } catch (\Throwable) {
            return '';
        }
    }

    protected static function fmtInputDt(mixed $val): string
    {
        if (empty($val)) return '';
        try {
            return Carbon::parse($val)->format('Y-m-d\TH:i');
        } catch (\Throwable) {
            return '';
        }
    }

    protected static function parseNullableTimestamp(mixed $val): ?string
    {
        if (empty($val)) return null;
        try {
            return Carbon::parse($val)->format('Y-m-d H:i:s');
        } catch (\Throwable) {
            return null;
        }
    }

    protected static function nullableStr(mixed $val): ?string
    {
        $s = trim((string) ($val ?? ''));
        return $s !== '' ? $s : null;
    }
}
