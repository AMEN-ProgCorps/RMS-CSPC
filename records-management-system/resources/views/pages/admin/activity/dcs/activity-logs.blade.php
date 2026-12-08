<?php

use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;
use Livewire\WithPagination;
use Illuminate\Support\Facades\DB;

new #[Layout('layouts.admin')] #[Title('Admin Console - DCS Activity Logs')] class extends Component {
    use WithPagination;

    public string $search = '';
    public string $actionFilter = '';
    public string $areaFilter = '';
    public string $dateFilter = '';
    public string $officeFilter = '';

    /**
     * Dcs system id.
     * @return int
     */
    private function dcsSystemId(): int
    {
        return (int) DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_subsystems') ? 'sys_subsystems' : 'subsystems')
            ->where('subsystem_name', 'Document Control System')
            ->value('subsystem_id');
    }

    /**
     * Initializes component state, authorization gates, and default configurations.
     * @return void
     */
    public function mount(): void
    {
        $perms = auth()->user()?->permissions;
        if (
            !$perms
            || (
                !$perms->is_sadm
                && !($perms->is_developer ?? false)
                && !($perms->can_access_activity_logs ?? false)
                && !($perms->can_access_dcs_admin ?? false)
            )
        ) {
            $this->redirect(route('portal'));
            return;
        }
    }

    /**
     * Lifecycle hook executed before updating the search property.
     * @return void
     */
    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    /**
     * Lifecycle hook executed before updating the action filter property.
     * @return void
     */
    public function updatingActionFilter(): void
    {
        $this->resetPage();
    }

    /**
     * Lifecycle hook executed before updating the area filter property.
     * @return void
     */
    public function updatingAreaFilter(): void
    {
        $this->resetPage();
    }

    /**
     * Lifecycle hook executed before updating the date filter property.
     * @return void
     */
    public function updatingDateFilter(): void
    {
        $this->resetPage();
    }

    /**
     * Lifecycle hook executed before updating the office filter property.
     * @return void
     */
    public function updatingOfficeFilter(): void
    {
        $this->resetPage();
    }

    /**
     * Resets filters and clears active selections.
     * @return void
     */
    public function clearFilters(): void
    {
        $this->search = '';
        $this->actionFilter = '';
        $this->areaFilter = '';
        $this->dateFilter = '';
        $this->officeFilter = '';
        $this->resetPage();
    }

    /**
     * Supplies view data, query collections, and metrics to the Blade template.
     * @return array
     */
    public function with(): array
    {
        $systemId = $this->dcsSystemId();

        $adminLogsTable = \Illuminate\Support\Facades\Schema::hasTable('sys_admin_logs')
            ? 'sys_admin_logs'
            : 'admin_logs';

        if ($systemId < 1 || !\Illuminate\Support\Facades\Schema::hasTable($adminLogsTable)) {
            return [
                'logs' => new \Illuminate\Pagination\LengthAwarePaginator([], 0, 15),
                'stats' => ['total' => 0, 'views' => 0, 'documents' => 0, 'office_intake' => 0, 'blocked' => 0, 'other' => 0],
                'offices' => collect(),
                'tableReady' => false,
            ];
        }

        $accountTable = \Illuminate\Support\Facades\Schema::hasTable('sys_account') ? 'sys_account' : 'account';
        $accountDetailsTable = \Illuminate\Support\Facades\Schema::hasTable('sys_account_details') ? 'sys_account_details' : 'account_details';
        $officeTable = \Illuminate\Support\Facades\Schema::hasTable('sys_office') ? 'sys_office' : 'office';

        $base = DB::table($adminLogsTable)->where('what_system', $systemId);

        $query = DB::table($adminLogsTable . ' as admin_logs')
            ->leftJoin($accountTable . ' as account', 'admin_logs.admin_id', '=', 'account.id')
            ->leftJoin($accountDetailsTable . ' as account_details', 'account.id', '=', 'account_details.account_id')
            ->leftJoin($officeTable . ' as office', 'account_details.office_id', '=', 'office.id')
            ->where('admin_logs.what_system', $systemId)
            ->select([
                'admin_logs.*',
                'account.username',
                'account_details.email',
                'account_details.first_name',
                'account_details.last_name',
                'office.office_name',
                'office.office_code',
            ]);

        if ($this->search !== '') {
            $s = '%' . $this->search . '%';
            $query->where(function ($q) use ($s) {
                $q->where('admin_logs.changes', 'ilike', $s)
                    ->orWhere('account.username', 'ilike', $s)
                    ->orWhere('account_details.first_name', 'ilike', $s)
                    ->orWhere('account_details.last_name', 'ilike', $s)
                    ->orWhere('office.office_name', 'ilike', $s)
                    ->orWhere('office.office_code', 'ilike', $s);
            });
        }

        if ($this->actionFilter !== '') {
            if ($this->actionFilter === 'calendar') {
                $query->where('admin_logs.changes', 'ilike', '%calendar%');
            } elseif ($this->actionFilter === 'blocked') {
                $query->where(function ($blocked) {
                    $blocked->where('admin_logs.changes', 'ilike', 'Blocked DCS access%')
                        ->orWhere('admin_logs.changes', 'ilike', 'Denied admin DCS page%')
                        ->orWhere('admin_logs.changes', 'ilike', 'Denied DCS page%')
                        ->orWhere('admin_logs.changes', 'ilike', 'Denied DCS access%');
                });
            } elseif ($this->actionFilter === 'office_intake_all') {
                $query->where(function ($intake) {
                    $intake->where('admin_logs.changes', 'ilike', '%office DRF%')
                        ->orWhere('admin_logs.changes', 'ilike', '%office DCN%')
                        ->orWhere('admin_logs.changes', 'ilike', '%office % #')
                        ->orWhere('admin_logs.changes', 'ilike', 'Began registration from office%')
                        ->orWhere('admin_logs.changes', 'ilike', 'Linked office %')
                        ->orWhere('admin_logs.changes', 'ilike', 'Received signed office%')
                        ->orWhere('admin_logs.changes', 'ilike', 'Cleared receipt on office%')
                        ->orWhere('admin_logs.changes', 'ilike', '% — Area: Office Intake%')
                        ->orWhere('admin_logs.changes', 'ilike', '% — Side: Office Intake%');
                });
            } else {
                $query->where('admin_logs.changes', 'ilike', $this->actionFilter . '%');
            }
        }

        if ($this->areaFilter === 'Office Intake') {
            $query->where(function ($areaQ) {
                $areaQ->where('admin_logs.changes', 'ilike', '% — Area: Office Intake%')
                    ->orWhere('admin_logs.changes', 'ilike', '% — Side: Office Intake%')
                    ->orWhere(function ($legacy) {
                        $legacy->where('admin_logs.changes', 'not ilike', '% — Area: DCS%')
                            ->where('admin_logs.changes', 'not ilike', 'Began registration from office%')
                            ->where('admin_logs.changes', 'not ilike', 'Linked office %')
                            ->where('admin_logs.changes', 'not ilike', 'Received signed office%')
                            ->where('admin_logs.changes', 'not ilike', 'Cleared receipt on office%')
                            ->where(function ($in) {
                                $in->where('admin_logs.changes', 'ilike', '%office DRF%')
                                    ->orWhere('admin_logs.changes', 'ilike', '%office DCN%')
                                    ->orWhere('admin_logs.changes', 'ilike', 'Opened Office %')
                                    ->orWhere('admin_logs.changes', 'ilike', 'Viewed Office %')
                                    ->orWhere('admin_logs.changes', 'ilike', 'Printed Office %');
                            });
                    });
            });
        } elseif ($this->areaFilter === 'DCS') {
            $query->where(function ($areaQ) {
                $areaQ->where('admin_logs.changes', 'ilike', '% — Area: DCS%')
                    ->orWhere('admin_logs.changes', 'ilike', '% — Side: Main DCS%')
                    ->orWhere('admin_logs.changes', 'ilike', '% — Side: Admin DCS%')
                    ->orWhere('admin_logs.changes', 'ilike', '% — Side: Super Admin%')
                    ->orWhere('admin_logs.changes', 'ilike', 'Began registration from office%')
                    ->orWhere('admin_logs.changes', 'ilike', 'Linked office %')
                    ->orWhere('admin_logs.changes', 'ilike', 'Received signed office%')
                    ->orWhere('admin_logs.changes', 'ilike', 'Cleared receipt on office%')
                    ->orWhere(function ($notIntake) {
                        $notIntake->where('admin_logs.changes', 'not ilike', '% — Area: Office Intake%')
                            ->where('admin_logs.changes', 'not ilike', '% — Side: Office Intake%')
                            ->where('admin_logs.changes', 'not ilike', '%office DRF%')
                            ->where('admin_logs.changes', 'not ilike', '%office DCN%')
                            ->where('admin_logs.changes', 'not ilike', 'Opened Office %')
                            ->where('admin_logs.changes', 'not ilike', 'Viewed Office %')
                            ->where('admin_logs.changes', 'not ilike', 'Printed Office %');
                    });
            });
        }

        if ($this->officeFilter !== '') {
            $query->where(function ($officeQ) {
                $officeQ->where('office.office_code', $this->officeFilter)
                    ->orWhere('admin_logs.changes', 'ilike', '% — Office: ' . $this->officeFilter . '%');
            });
        }

        if ($this->dateFilter !== '') {
            $query->whereDate('admin_logs.when_changes', $this->dateFilter);
        }

        $stats = [
            'total' => (clone $base)->count(),
            'views' => (clone $base)->where(function ($q) {
                $q->where('changes', 'like', 'Opened %')
                    ->orWhere('changes', 'like', 'Viewed %')
                    ->orWhere('changes', 'like', 'Printed %')
                    ->orWhere('changes', 'like', 'Accessed DCS%');
            })->count(),
            'documents' => (clone $base)->where(function ($q) {
                $q->where('changes', 'like', 'Registered document%')
                    ->orWhere('changes', 'like', 'Saved draft%')
                    ->orWhere('changes', 'like', 'Updated document%')
                    ->orWhere('changes', 'like', 'Deleted document%')
                    ->orWhere('changes', 'like', 'Restored document%')
                    ->orWhere('changes', 'like', 'Applied stamp%')
                    ->orWhere('changes', 'like', 'Removed stamp%');
            })->count(),
            'office_intake' => (clone $base)->where(function ($q) {
                $q->where('changes', 'like', '%office DRF%')
                    ->orWhere('changes', 'like', '%office DCN%')
                    ->orWhere('changes', 'like', 'Began registration from office%')
                    ->orWhere('changes', 'like', 'Linked office %')
                    ->orWhere('changes', 'like', 'Received signed office%')
                    ->orWhere('changes', 'like', 'Cleared receipt on office%')
                    ->orWhere('changes', 'like', '% — Area: Office Intake%')
                    ->orWhere('changes', 'like', '% — Side: Office Intake%');
            })->count(),
            'blocked' => (clone $base)->where(function ($blocked) {
                $blocked->where('changes', 'ilike', 'Blocked DCS access%')
                    ->orWhere('changes', 'ilike', 'Denied admin DCS page%')
                    ->orWhere('changes', 'ilike', 'Denied DCS page%')
                    ->orWhere('changes', 'ilike', 'Denied DCS access%');
            })->count(),
            'other' => (clone $base)->where(function ($q) {
                $q->where('changes', 'like', 'Exported %')
                    ->orWhere('changes', 'like', 'DCS settings:%')
                    ->orWhere('changes', 'like', '%calendar%')
                    ->orWhere('changes', 'like', 'Saved OPCR%')
                    ->orWhere('changes', 'like', '%syllabi monitoring%')
                    ->orWhere('changes', 'like', '%report template%');
            })->count(),
        ];

        $offices = DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_office') ? 'sys_office' : 'office')
            ->where('is_active', true)
            ->orderBy('office_name')
            ->get(['office_code', 'office_name']);

        $logs = $query->orderByDesc('admin_logs.when_changes')->paginate(15);

        // Batch-resolve referenced DRF / DCN / Masterlist IDs for the visible page so
        // historical logs that only recorded "#ID" still display human-readable doc no + title.
        $drfIds = [];
        $dcnIds = [];
        $reqIds = [];
        foreach ($logs->items() as $item) {
            $txt = (string) ($item->changes ?? '');
            if (preg_match_all('/\boffice\s+DRF\s+#(\d+)/i', $txt, $m)) {
                foreach ($m[1] as $v) {
                    $drfIds[(int) $v] = true;
                }
            }
            if (preg_match_all('/\boffice\s+DCN\s+#(\d+)/i', $txt, $m)) {
                foreach ($m[1] as $v) {
                    $dcnIds[(int) $v] = true;
                }
            }
            if (preg_match_all('/\b(?:request|registration|document|draft)\s+#(\d+)/i', $txt, $m)) {
                foreach ($m[1] as $v) {
                    $reqIds[(int) $v] = true;
                }
            }
        }

        $docTypeNameById = [];
        if (($drfIds !== [] || $dcnIds !== [] || $reqIds !== []) && \Illuminate\Support\Facades\Schema::hasTable('dcs_doc_types')) {
            $docTypeNameById = DB::table('dcs_doc_types')
                ->pluck('doc_type_name', 'id')
                ->mapWithKeys(fn ($name, $id) => [(int) $id => trim((string) $name)])
                ->all();
        }

        $buildTypeLabel = static function (?int $docTypeId, ?int $subTypeId, ?string $kind = null) use ($docTypeNameById): ?string {
            $parent = $docTypeId && isset($docTypeNameById[$docTypeId]) ? $docTypeNameById[$docTypeId] : '';
            $sub = $subTypeId && isset($docTypeNameById[$subTypeId]) ? $docTypeNameById[$subTypeId] : '';
            if ($parent !== '' && $sub !== '' && strcasecmp($parent, $sub) !== 0) {
                return "{$parent} › {$sub}";
            }
            if ($parent !== '') {
                return $parent;
            }
            if ($sub !== '') {
                return $sub;
            }
            $k = trim((string) ($kind ?? ''));
            return $k !== '' ? ucfirst(str_replace('_', ' ', $k)) : null;
        };

        $drfBatchCounts = [];
        if ($drfIds !== [] && \Illuminate\Support\Facades\Schema::hasTable('dcs_office_drf_batch_items')) {
            foreach (
                DB::table('dcs_office_drf_batch_items')
                    ->whereIn('office_intake_drf_id', array_keys($drfIds))
                    ->select('office_intake_drf_id', DB::raw('COUNT(*) as cnt'))
                    ->groupBy('office_intake_drf_id')
                    ->get() as $bc
            ) {
                $drfBatchCounts[(int) $bc->office_intake_drf_id] = (int) $bc->cnt;
            }
        }

        $drfMap = [];
        if ($drfIds !== [] && \Illuminate\Support\Facades\Schema::hasTable('dcs_office_intake_drf')) {
            $drfCols = ['id', 'doc_title'];
            foreach (['originator_name', 'doc_type_kind', 'doc_type_id', 'sub_type_id', 'syllabi_mode'] as $col) {
                if (\Illuminate\Support\Facades\Schema::hasColumn('dcs_office_intake_drf', $col)) {
                    $drfCols[] = $col;
                }
            }
            foreach (DB::table('dcs_office_intake_drf')->whereIn('id', array_keys($drfIds))->get($drfCols) as $r) {
                $rawTitle = trim((string) ($r->doc_title ?? ''));
                $batchCount = (int) ($drfBatchCounts[(int) $r->id] ?? 0);
                $isBatch = $batchCount > 1 || strtolower((string) ($r->syllabi_mode ?? '')) === 'batch';
                if (preg_match('/\s*\(\+(\d+)\s+more\)\s*$/i', $rawTitle, $bm)) {
                    $isBatch = true;
                    $batchCount = max($batchCount, ((int) $bm[1]) + 1);
                }
                $typeLabel = $buildTypeLabel(
                    isset($r->doc_type_id) ? (int) $r->doc_type_id : null,
                    isset($r->sub_type_id) ? (int) $r->sub_type_id : null,
                    $r->doc_type_kind ?? null
                );
                $meta = [];
                if (!empty($r->originator_name)) {
                    $meta[] = 'Originator: ' . mb_strimwidth(trim((string) $r->originator_name), 0, 48, '…');
                }
                $drfMap[(int) $r->id] = [
                    'doc_no' => '',
                    'title' => $rawTitle,
                    'type_label' => $typeLabel,
                    'batch_label' => $isBatch ? ($batchCount > 1 ? "By Batch ({$batchCount})" : 'By Batch') : null,
                    'meta' => $meta,
                ];
            }
        }

        $dcnMap = [];
        if ($dcnIds !== [] && \Illuminate\Support\Facades\Schema::hasTable('dcs_office_intake_dcn')) {
            $dcnCols = ['id', 'document_no', 'document_title'];
            foreach (['originator_name', 'revision_no', 'doc_type_id', 'sub_type_id'] as $col) {
                if (\Illuminate\Support\Facades\Schema::hasColumn('dcs_office_intake_dcn', $col)) {
                    $dcnCols[] = $col;
                }
            }
            foreach (DB::table('dcs_office_intake_dcn')->whereIn('id', array_keys($dcnIds))->get($dcnCols) as $r) {
                $typeLabel = $buildTypeLabel(
                    isset($r->doc_type_id) ? (int) $r->doc_type_id : null,
                    isset($r->sub_type_id) ? (int) $r->sub_type_id : null
                );
                $meta = [];
                if (isset($r->revision_no) && $r->revision_no !== '' && $r->revision_no !== null) {
                    $meta[] = 'Rev ' . $r->revision_no;
                }
                if (!empty($r->originator_name)) {
                    $meta[] = 'Originator: ' . mb_strimwidth(trim((string) $r->originator_name), 0, 48, '…');
                }
                $dcnMap[(int) $r->id] = [
                    'doc_no' => trim((string) ($r->document_no ?? '')),
                    'title' => trim((string) ($r->document_title ?? '')),
                    'type_label' => $typeLabel,
                    'batch_label' => null,
                    'meta' => $meta,
                ];
            }
        }

        $reqMap = [];
        $editHistoryByReq = [];
        if ($reqIds !== [] && \Illuminate\Support\Facades\Schema::hasTable('dcs_masterlist_registration')) {
            $mlCols = ['request_id', 'doc_no', 'doc_title'];
            foreach (['revise_no', 'revision_status', 'doc_type_id', 'sub_type_id'] as $col) {
                if (\Illuminate\Support\Facades\Schema::hasColumn('dcs_masterlist_registration', $col)) {
                    $mlCols[] = $col;
                }
            }
            foreach (DB::table('dcs_masterlist_registration')->whereIn('request_id', array_keys($reqIds))->get($mlCols) as $r) {
                $typeLabel = $buildTypeLabel(
                    isset($r->doc_type_id) ? (int) $r->doc_type_id : null,
                    isset($r->sub_type_id) ? (int) $r->sub_type_id : null
                );
                $meta = [];
                if (isset($r->revise_no) && $r->revise_no !== null && $r->revise_no !== '') {
                    $meta[] = 'Rev ' . (int) $r->revise_no;
                }
                if (!empty($r->revision_status)) {
                    $meta[] = ucfirst(strtolower((string) $r->revision_status));
                }
                $reqMap[(int) $r->request_id] = [
                    'doc_no' => trim((string) ($r->doc_no ?? '')),
                    'title' => trim((string) ($r->doc_title ?? '')),
                    'type_label' => $typeLabel,
                    'batch_label' => null,
                    'meta' => $meta,
                ];
            }
            foreach (\App\Helpers\RegisterEditHistoryHelper::listForRequests(array_keys($reqIds), 150) as $hist) {
                $editHistoryByReq[(int) $hist['request_id']][] = $hist;
            }
        }

        return [
            'logs' => $logs,
            'drfMap' => $drfMap,
            'dcnMap' => $dcnMap,
            'reqMap' => $reqMap,
            'editHistoryByReq' => $editHistoryByReq,
            'stats' => $stats,
            'offices' => $offices,
            'tableReady' => true,
        ];
    }

    /**
     * Format a raw DCS log action string into clean, scannable parts (summary, what, doc_no, doc_title, diffs, more_count, reason)
     * without internal "#ID" noise.
     *
     * @param  array<int, array{doc_no: string, title: string}>  $drfMap
     * @param  array<int, array{doc_no: string, title: string}>  $dcnMap
     * @param  array<int, array{doc_no: string, title: string}>  $reqMap
     * @param  array<int, list<array<string, mixed>>>  $editHistoryByReq
     * @return array{summary: string, what: ?string, doc_no: ?string, doc_title: ?string, diffs: list<array{label: string, old: string, new: string}>, more_count: int, reason: ?string}
     */
    public function formatChange(string $actionText, array $drfMap, array $dcnMap, array $reqMap, array $editHistoryByReq = [], ?string $whenChanges = null): array
    {
        $text = trim($actionText);
        $reason = null;
        $diffs = [];
        $moreCount = 0;

        // Extract inline field-level changes: "— Changes: Field: Old → New | ..."
        if (preg_match('/\s*(?:—|--)\s*Changes:\s*(.+)$/u', $text, $cm)) {
            $rawDiff = trim($cm[1]);
            $text = trim(substr($text, 0, -strlen($cm[0])));
            foreach (explode(' | ', $rawDiff) as $part) {
                $part = trim($part);
                if ($part === '') {
                    continue;
                }
                if (preg_match('/^\+(\d+)\s+more$/i', $part, $mm)) {
                    $moreCount = (int) $mm[1];
                    continue;
                }
                if (preg_match('/^([^:]+):\s*(.+?)\s*(?:→|->)\s*(.+)$/u', $part, $dm)) {
                    $diffs[] = [
                        'label' => trim($dm[1]),
                        'old' => trim($dm[2]),
                        'new' => trim($dm[3]),
                    ];
                }
            }
        }

        // Extract trailing deletion reason: "— reason: ..." or "(Reason: ...)"
        if (preg_match('/\s*(?:—|--|-)\s*reason:\s*(.+)$/i', $text, $rm)) {
            $reason = trim($rm[1]);
            $text = trim(substr($text, 0, -strlen($rm[0])));
        } elseif (preg_match('/\s*\(Reason:\s*([^)]+)\)\s*$/i', $text, $rm)) {
            $reason = trim($rm[1]);
            $text = trim(substr($text, 0, -strlen($rm[0])));
        }

        $attachHistoryDiff = static function (int $rid, string $expectedAction) use (&$diffs, &$moreCount, $editHistoryByReq, $whenChanges): void {
            if ($diffs !== [] || $rid < 1 || empty($editHistoryByReq[$rid]) || ! $whenChanges) {
                return;
            }
            $targetTs = strtotime($whenChanges) ?: 0;
            if ($targetTs <= 0) {
                return;
            }
            $best = null;
            $bestDelta = 20; // within 20 seconds
            foreach ($editHistoryByReq[$rid] as $h) {
                if ($expectedAction !== '' && ($h['action'] ?? '') !== $expectedAction) {
                    continue;
                }
                $hTs = strtotime((string) ($h['created_at_raw'] ?? '')) ?: 0;
                $delta = abs($targetTs - $hTs);
                if ($delta <= $bestDelta) {
                    $bestDelta = $delta;
                    $best = $h;
                }
            }
            if ($best && ! empty($best['changes']) && is_array($best['changes'])) {
                $allChanges = $best['changes'];
                $shown = array_slice($allChanges, 0, 4);
                foreach ($shown as $ch) {
                    $old = trim((string) ($ch['old'] ?? '—'));
                    $new = trim((string) ($ch['new'] ?? '—'));
                    $diffs[] = [
                        'label' => (string) ($ch['label'] ?? $ch['field'] ?? 'Field'),
                        'old' => mb_strimwidth($old === '' ? '—' : $old, 0, 42, '…'),
                        'new' => mb_strimwidth($new === '' ? '—' : $new, 0, 42, '…'),
                    ];
                }
                if (count($allChanges) > count($shown)) {
                    $moreCount = count($allChanges) - count($shown);
                }
            }
        };

        $humanizeFileKey = static function (string $key): string {
            $k = strtolower(trim($key));
            return match ($k) {
                'masterlist' => 'Masterlist',
                'drf' => 'DRF',
                'dcn' => 'DCN',
                'distribution' => 'Distribution & Retrieval',
                '' => '',
                default => ucfirst(str_replace('_', ' ', $k)),
            };
        };

        $splitDocPair = static function (string $raw): array {
            $raw = trim($raw);
            if ($raw === '') {
                return [null, null];
            }
            // Pattern: "DOC-NO: Title" (doc_no has no spaces or ends with "(Rev N)")
            if (preg_match('/^([^\s:][^:]{0,48}?):\s+(.+)$/u', $raw, $m)) {
                $left = trim($m[1]);
                $right = trim($m[2]);
                // Avoid splitting plain titles that happen to contain a colon after many words
                if (substr_count($left, ' ') <= 2) {
                    return [$left !== '' ? $left : null, $right !== '' ? $right : null];
                }
            }
            return [null, $raw];
        };

        // 1) Applied stamp (historical & new)
        if (preg_match('/^Applied stamp on request #(\d+)(?:\s*(?:—|--)\s*([^()]+?))?\s*\(([^)]+)\)\s*$/i', $text, $m)) {
            $rid = (int) $m[1];
            $inlineDocNo = trim((string) ($m[2] ?? ''));
            $parts = array_map('trim', explode(',', $m[3]));
            $stampType = ucfirst(strtolower($parts[0] ?? 'stamp'));
            $fileLabel = $humanizeFileKey($parts[1] ?? '');
            $docNo = $inlineDocNo !== '' ? $inlineDocNo : ($reqMap[$rid]['doc_no'] ?? '');
            $title = $reqMap[$rid]['title'] ?? '';
            return [
                'summary' => 'Applied ' . $stampType . ' stamp' . ($fileLabel !== '' ? ' (' . $fileLabel . ')' : ''),
                'what' => 'Stamped the ' . ($fileLabel !== '' ? $fileLabel : 'document') . ' copy as ' . $stampType,
                'doc_no' => $docNo !== '' ? $docNo : null,
                'doc_title' => $title !== '' ? $title : null,
                'type_label' => $reqMap[$rid]['type_label'] ?? null,
                'batch_label' => null,
                'doc_meta' => $reqMap[$rid]['meta'] ?? [],
                'diffs' => $diffs,
                'more_count' => $moreCount,
                'reason' => $reason,
            ];
        }
        if (preg_match('/^Applied stamp\s*\(([^)]+)\)(?:\s*(?:—|--)\s*(.+))?$/i', $text, $m)) {
            [$docNo, $title] = $splitDocPair((string) ($m[2] ?? ''));
            return [
                'summary' => 'Applied stamp (' . trim($m[1]) . ')',
                'what' => 'Stamped controlled file copy',
                'doc_no' => $docNo,
                'doc_title' => $title,
                'diffs' => $diffs,
                'more_count' => $moreCount,
                'reason' => $reason,
            ];
        }

        // 2) Removed stamp (historical & new)
        if (preg_match('/^Removed stamp on request #(\d+)(?:\s*(?:—|--)\s*(.+))?$/i', $text, $m)) {
            $rid = (int) $m[1];
            $fileLabel = $humanizeFileKey((string) ($m[2] ?? ''));
            $docNo = $reqMap[$rid]['doc_no'] ?? '';
            $title = $reqMap[$rid]['title'] ?? '';
            return [
                'summary' => 'Removed stamp' . ($fileLabel !== '' ? ' (' . $fileLabel . ')' : ''),
                'what' => 'Restored unstamped original ' . ($fileLabel !== '' ? $fileLabel . ' ' : '') . 'file',
                'doc_no' => $docNo !== '' ? $docNo : null,
                'doc_title' => $title !== '' ? $title : null,
                'diffs' => $diffs,
                'more_count' => $moreCount,
                'reason' => $reason,
            ];
        }
        if (preg_match('/^Removed stamp(?:\s*\(([^)]+)\))?(?:\s*(?:—|--)\s*(.+))?$/i', $text, $m)) {
            [$docNo, $title] = $splitDocPair((string) ($m[2] ?? ''));
            $paren = trim((string) ($m[1] ?? ''));
            return [
                'summary' => 'Removed stamp' . ($paren !== '' ? ' (' . $paren . ')' : ''),
                'what' => 'Restored unstamped original file',
                'doc_no' => $docNo,
                'doc_title' => $title,
                'diffs' => $diffs,
                'more_count' => $moreCount,
                'reason' => $reason,
            ];
        }

        // 3) Linked office DRF/DCN to registration (historical & new)
        if (preg_match('/^Linked office (DRF|DCN)(?:\s+#(\d+))?\s+to registration(?:\s+#(\d+))?(?:\s*(?:—|--)\s*(.+))?$/i', $text, $m)) {
            $kind = strtoupper($m[1]);
            $intakeId = (int) ($m[2] ?? 0);
            $rid = (int) ($m[3] ?? 0);
            [$docNo, $title] = $splitDocPair((string) ($m[4] ?? ''));
            $lookup = $rid > 0 ? ($reqMap[$rid] ?? null) : ($kind === 'DCN' ? ($dcnMap[$intakeId] ?? null) : ($drfMap[$intakeId] ?? null));
            if ($docNo === null && $title === null && $lookup) {
                $docNo = ($lookup['doc_no'] ?? '') !== '' ? $lookup['doc_no'] : null;
                $title = ($lookup['title'] ?? '') !== '' ? $lookup['title'] : null;
            }
            return [
                'summary' => "Registered Office {$kind} into Masterlist",
                'what' => "Published this Office {$kind} as a controlled document in the Masterlist",
                'doc_no' => $docNo,
                'doc_title' => $title,
                'type_label' => $lookup['type_label'] ?? null,
                'batch_label' => $lookup['batch_label'] ?? null,
                'doc_meta' => $lookup['meta'] ?? [],
                'diffs' => $diffs,
                'more_count' => $moreCount,
                'reason' => $reason,
            ];
        }

        // 4) Received signed / Cleared receipt / Began registration from office DRF/DCN
        if (preg_match('/^(Received signed|Cleared receipt on|Began registration from)\s+office\s+(DRF|DCN)(?:\s+#(\d+))?(?:\s*(?:—|--|:)\s*(.+))?$/i', $text, $m)) {
            $verb = $m[1];
            $kind = strtoupper($m[2]);
            $intakeId = (int) ($m[3] ?? 0);
            [$docNo, $title] = $splitDocPair((string) ($m[4] ?? ''));
            $lookup = $intakeId > 0 ? ($kind === 'DCN' ? ($dcnMap[$intakeId] ?? null) : ($drfMap[$intakeId] ?? null)) : null;
            if ($docNo === null && $title === null && $lookup) {
                $docNo = ($lookup['doc_no'] ?? '') !== '' ? $lookup['doc_no'] : null;
                $title = ($lookup['title'] ?? '') !== '' ? $lookup['title'] : null;
            }
            $what = match (strtolower($verb)) {
                'received signed' => "Confirmed receipt of signed physical {$kind} from submitting office",
                'cleared receipt on' => "Reverted physical {$kind} receipt confirmation",
                default => "Started Document Registration from this Office {$kind}",
            };
            return [
                'summary' => "{$verb} Office {$kind}",
                'what' => $what,
                'doc_no' => $docNo,
                'doc_title' => $title,
                'type_label' => $lookup['type_label'] ?? null,
                'batch_label' => $lookup['batch_label'] ?? null,
                'doc_meta' => $lookup['meta'] ?? [],
                'diffs' => $diffs,
                'more_count' => $moreCount,
                'reason' => $reason,
            ];
        }

        // 5) Created / Updated Office DRF or DCN
        if (preg_match('/^(Created(?: recurring)?|Updated)\s+office\s+(DRF|DCN)(?:\s+#(\d+))?(?:\s+(\(batch of \d+\)))?(?:\s*(?:—|--|:|for)\s*(.+))?$/i', $text, $m)) {
            $verb = $m[1];
            $kind = strtoupper($m[2]);
            $intakeId = (int) ($m[3] ?? 0);
            $batch = trim((string) ($m[4] ?? ''));
            [$docNo, $title] = $splitDocPair((string) ($m[5] ?? ''));
            $lookup = $intakeId > 0 ? ($kind === 'DCN' ? ($dcnMap[$intakeId] ?? null) : ($drfMap[$intakeId] ?? null)) : null;
            if ($docNo === null && $title === null && $lookup) {
                $docNo = ($lookup['doc_no'] ?? '') !== '' ? $lookup['doc_no'] : null;
                $title = ($lookup['title'] ?? '') !== '' ? $lookup['title'] : null;
            }
            $batchLabel = $lookup['batch_label'] ?? null;
            if ($batchLabel === null && $batch !== '' && preg_match('/(\d+)/', $batch, $bm)) {
                $batchLabel = 'By Batch (' . $bm[1] . ')';
            }
            $isUpdate = strcasecmp($verb, 'Updated') === 0;
            return [
                'summary' => "{$verb} Office {$kind}",
                'what' => $isUpdate
                    ? ($diffs === [] ? "Edited and resubmitted Office {$kind} details" : null)
                    : "Submitted new Office {$kind} for RFIU review",
                'doc_no' => $docNo,
                'doc_title' => $title,
                'type_label' => $lookup['type_label'] ?? null,
                'batch_label' => $batchLabel,
                'doc_meta' => $lookup['meta'] ?? [],
                'diffs' => $diffs,
                'more_count' => $moreCount,
                'reason' => $reason,
            ];
        }

        // 6) Viewed / Printed / Opened Edit Office DRF or DCN
        if (preg_match('/^(Viewed|Printed|Opened Edit)\s+Office\s+(DRF|DCN)(?:\s+#(\d+))?(?:\s*(?:—|--|:)\s*(.+))?$/i', $text, $m)) {
            $verb = $m[1];
            $kind = strtoupper($m[2]);
            $intakeId = (int) ($m[3] ?? 0);
            [$docNo, $title] = $splitDocPair((string) ($m[4] ?? ''));
            $lookup = $intakeId > 0 ? ($kind === 'DCN' ? ($dcnMap[$intakeId] ?? null) : ($drfMap[$intakeId] ?? null)) : null;
            if ($docNo === null && $title === null && $lookup) {
                $docNo = ($lookup['doc_no'] ?? '') !== '' ? $lookup['doc_no'] : null;
                $title = ($lookup['title'] ?? '') !== '' ? $lookup['title'] : null;
            }
            $what = match (strtolower($verb)) {
                'printed' => "Opened printable {$kind} form for signing",
                'opened edit' => "Opened {$kind} form to make corrections",
                default => "Viewed {$kind} submission details",
            };
            return [
                'summary' => "{$verb} Office {$kind}",
                'what' => $what,
                'doc_no' => $docNo,
                'doc_title' => $title,
                'type_label' => $lookup['type_label'] ?? null,
                'batch_label' => $lookup['batch_label'] ?? null,
                'doc_meta' => $lookup['meta'] ?? [],
                'diffs' => $diffs,
                'more_count' => $moreCount,
                'reason' => $reason,
            ];
        }

        // 7) Registered / Updated / Deleted / Restored / Permanently deleted document or Saved/Deleted draft
        if (preg_match('/^(Registered document|Updated document|Deleted document|Restored document|Permanently deleted document|Saved draft|Deleted draft)(?:\s+#(\d+))?(?:\s*(?:—|--|:)\s*(.+))?$/i', $text, $m)) {
            $verb = $m[1];
            $rid = (int) ($m[2] ?? 0);
            [$docNo, $title] = $splitDocPair((string) ($m[3] ?? ''));
            $lookup = $rid > 0 ? ($reqMap[$rid] ?? null) : null;
            if ($docNo === null && $title === null && $lookup) {
                $docNo = $lookup['doc_no'] !== '' ? $lookup['doc_no'] : null;
                $title = $lookup['title'] !== '' ? $lookup['title'] : null;
            }
            $vLow = strtolower($verb);
            if ($rid > 0 && in_array($vLow, ['updated document', 'saved draft'], true)) {
                $attachHistoryDiff($rid, $vLow === 'saved draft' ? 'draft' : 'update');
            }
            $what = match ($vLow) {
                'registered document' => 'Published controlled document to the Masterlist',
                'updated document' => $diffs === [] ? 'Updated registered document record' : null,
                'saved draft' => $diffs === [] ? 'Saved work-in-progress registration draft' : null,
                'deleted document' => 'Moved document to Admin Recycle Bin',
                'deleted draft' => 'Moved draft to Admin Recycle Bin',
                'restored document' => 'Recovered document from Admin Recycle Bin',
                'permanently deleted document' => 'Permanently purged document and attached scans',
                default => null,
            };
            return [
                'summary' => $verb,
                'what' => $what,
                'doc_no' => $docNo,
                'doc_title' => $title,
                'type_label' => $lookup['type_label'] ?? null,
                'batch_label' => null,
                'doc_meta' => $lookup['meta'] ?? [],
                'diffs' => $diffs,
                'more_count' => $moreCount,
                'reason' => $reason,
            ];
        }

        return [
            'summary' => $text,
            'what' => null,
            'doc_no' => null,
            'doc_title' => null,
            'diffs' => $diffs,
            'more_count' => $moreCount,
            'reason' => $reason,
        ];
    }
};
?>

@push('styles')
    @vite('resources/css/admin/activity_logs.css')
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        .action-badge {
            display: inline-flex; align-items: center; gap: 5px;
            padding: 3px 10px; border-radius: 20px;
            font-size: 11.5px; font-weight: 600; white-space: nowrap;
        }
        .action-badge.register { background: rgba(16,185,129,0.12); color: #059669; }
        .action-badge.update { background: rgba(245,158,11,0.12); color: #d97706; }
        .action-badge.stamp { background: rgba(99,102,241,0.12); color: #4f46e5; }
        .action-badge.delete { background: rgba(239,68,68,0.12); color: #dc2626; }
        .action-badge.restore { background: rgba(14,165,233,0.12); color: #0284c7; }
        .action-badge.access { background: rgba(59,130,246,0.12); color: #2563eb; }
        .action-badge.export { background: rgba(20,184,166,0.12); color: #0d9488; }
        .action-badge.settings { background: rgba(107,114,128,0.12); color: #4b5563; }
        .action-badge.intake { background: rgba(168,85,247,0.12); color: #7e22ce; }
        .action-badge.blocked { background: rgba(239,68,68,0.12); color: #b91c1c; }
        .action-badge.default-badge { background: rgba(100,116,139,0.12); color: #475569; }
        .area-badge {
            display: inline-flex; align-items: center; gap: 5px;
            padding: 3px 10px; border-radius: 20px;
            font-size: 11px; font-weight: 700; white-space: nowrap;
        }
        .area-badge.office-intake { background: rgba(168,85,247,0.14); color: #6b21a8; }
        .area-badge.dcs { background: rgba(37,99,235,0.12); color: #1d4ed8; }
        .subsystem-ref {
            display: inline-flex; align-items: center; gap: 6px;
            font-size: 12px; font-weight: 700; color: #1d4ed8;
            background: #eff6ff; border: 1px solid #bfdbfe;
            padding: 4px 10px; border-radius: 999px;
        }

        [data-theme="dark"] .area-badge.office-intake {
            background: rgba(168, 85, 247, 0.28) !important;
            color: #e9d5ff !important;
            border: 1px solid rgba(192, 132, 252, 0.45);
        }
        [data-theme="dark"] .area-badge.dcs {
            background: rgba(59, 130, 246, 0.28) !important;
            color: #bfdbfe !important;
            border: 1px solid rgba(96, 165, 250, 0.45);
        }
        [data-theme="dark"] .action-badge.intake {
            background: rgba(168, 85, 247, 0.28) !important;
            color: #e9d5ff !important;
        }
        [data-theme="dark"] .subsystem-ref {
            background: #1e293b !important;
            border-color: #334155 !important;
            color: #93c5fd !important;
        }
        .log-change-card {
            display: flex;
            flex-direction: column;
            gap: 3px;
            max-width: 580px;
        }
        .log-change-head {
            display: flex;
            align-items: center;
            gap: 6px;
            flex-wrap: wrap;
        }
        .log-change-summary {
            font-size: 13px;
            font-weight: 700;
            color: #0f172a;
            line-height: 1.35;
        }
        .log-change-tag {
            display: inline-flex;
            align-items: center;
            padding: 1px 7px;
            border-radius: 999px;
            font-size: 10.5px;
            font-weight: 700;
            letter-spacing: 0.01em;
            background: #f1f5f9;
            border: 1px solid #e2e8f0;
            color: #475569;
            white-space: nowrap;
        }
        .log-change-tag.is-batch {
            background: #eef2ff;
            border-color: #c7d2fe;
            color: #4338ca;
        }
        .log-change-meta-row {
            display: flex;
            align-items: center;
            gap: 6px;
            flex-wrap: wrap;
            font-size: 11.5px;
            color: #64748b;
            line-height: 1.35;
        }
        .log-type-pill {
            display: inline-flex;
            align-items: center;
            padding: 0 6px;
            border-radius: 4px;
            background: #f1f5f9;
            color: #334155;
            font-size: 11px;
            font-weight: 600;
            white-space: nowrap;
        }
        [data-theme="dark"] .log-change-tag.is-batch {
            background: rgba(99, 102, 241, 0.24);
            border-color: rgba(129, 140, 248, 0.4);
            color: #c7d2fe;
        }
        [data-theme="dark"] .log-change-meta-row {
            color: #94a3b8;
        }
        [data-theme="dark"] .log-type-pill {
            background: rgba(51, 65, 85, 0.75);
            color: #cbd5e1;
        }
        .log-change-doc-line {
            display: flex;
            align-items: baseline;
            gap: 6px;
            flex-wrap: wrap;
            line-height: 1.4;
        }
        .log-doc-no {
            display: inline-flex;
            align-items: center;
            padding: 0 6px;
            border-radius: 4px;
            background: #eff6ff;
            color: #1d4ed8;
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: 11px;
            font-weight: 700;
            white-space: nowrap;
        }
        .log-doc-title {
            font-size: 12.5px;
            font-weight: 600;
            color: #334155;
            word-break: break-word;
        }
        .log-doc-meta {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            flex-wrap: wrap;
            font-size: 11.5px;
            color: #64748b;
        }
        .log-doc-meta-item {
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }
        .log-doc-meta-item + .log-doc-meta-item::before {
            content: '·';
            margin-right: 4px;
            color: #94a3b8;
            font-weight: 700;
        }
        .log-change-what {
            font-size: 12px;
            color: #64748b;
            line-height: 1.35;
        }
        .log-diff-list {
            display: flex;
            flex-direction: column;
            gap: 3px;
            margin-top: 3px;
            padding-left: 8px;
            border-left: 2px solid #e2e8f0;
        }
        .log-diff-row {
            display: flex;
            align-items: center;
            gap: 5px;
            flex-wrap: wrap;
            font-size: 11.5px;
            line-height: 1.35;
        }
        .log-diff-field {
            font-weight: 700;
            color: #475569;
        }
        .log-diff-old {
            padding: 0 5px;
            border-radius: 4px;
            background: #fef2f2;
            color: #991b1b;
            text-decoration: line-through;
            text-decoration-color: rgba(153, 27, 27, 0.5);
        }
        .log-diff-arrow {
            font-size: 9.5px;
            color: #94a3b8;
        }
        .log-diff-new {
            padding: 0 5px;
            border-radius: 4px;
            background: #ecfdf5;
            color: #065f46;
            font-weight: 600;
        }
        .log-diff-more {
            font-size: 11px;
            font-weight: 600;
            color: #64748b;
        }
        .log-change-reason {
            font-size: 11.5px;
            color: #b91c1c;
            line-height: 1.35;
        }
        .log-change-reason strong {
            font-weight: 700;
        }
        [data-theme="dark"] .log-change-summary {
            color: #f8fafc;
        }
        [data-theme="dark"] .log-change-tag {
            background: rgba(51, 65, 85, 0.75);
            border-color: rgba(148, 163, 184, 0.25);
            color: #cbd5e1;
        }
        [data-theme="dark"] .log-doc-no {
            background: rgba(37, 99, 235, 0.22);
            color: #93c5fd;
        }
        [data-theme="dark"] .log-doc-title {
            color: #e2e8f0;
        }
        [data-theme="dark"] .log-doc-meta,
        [data-theme="dark"] .log-change-what,
        [data-theme="dark"] .log-diff-more {
            color: #94a3b8;
        }
        [data-theme="dark"] .log-diff-list {
            border-left-color: rgba(148, 163, 184, 0.25);
        }
        [data-theme="dark"] .log-diff-field {
            color: #cbd5e1;
        }
        [data-theme="dark"] .log-diff-old {
            background: rgba(153, 27, 27, 0.25);
            color: #fca5a5;
        }
        [data-theme="dark"] .log-diff-new {
            background: rgba(6, 95, 70, 0.28);
            color: #6ee7b7;
        }
        [data-theme="dark"] .log-change-reason {
            color: #fca5a5;
        }
    </style>
@endpush

<div class="activity-logs-container" wire:poll.5s>
    <div class="page-header">
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 16px;">
            <div>
                <h1>DCS Activity Logs</h1>
                <p>Every DCS action is logged with the user’s office, and whether it happened in Office Intake or the main DCS. This list refreshes every few seconds.</p>
            </div>
            <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                <span class="subsystem-ref">
                    <i class="fa-solid fa-link"></i> Document Control System
                </span>
                <span class="live-status-pill">
                    <span class="pulse-dot"></span> Live Audit Feed
                </span>
            </div>
        </div>
    </div>

    <div class="stats-overview-grid">
        <div class="stat-card blue">
            <div class="stat-icon"><i class="fa-solid fa-list-check"></i></div>
            <div class="stat-details">
                <span class="stat-value">{{ number_format($stats['total']) }}</span>
                <span class="stat-label">Total DCS Logs</span>
            </div>
        </div>
        <div class="stat-card blue">
            <div class="stat-icon"><i class="fa-solid fa-door-open"></i></div>
            <div class="stat-details">
                <span class="stat-value">{{ number_format($stats['views']) }}</span>
                <span class="stat-label">Page Views</span>
            </div>
        </div>
        <div class="stat-card green">
            <div class="stat-icon"><i class="fa-solid fa-file-circle-plus"></i></div>
            <div class="stat-details">
                <span class="stat-value">{{ number_format($stats['documents']) }}</span>
                <span class="stat-label">Document Actions</span>
            </div>
        </div>
        <div class="stat-card orange">
            <div class="stat-icon"><i class="fa-solid fa-building"></i></div>
            <div class="stat-details">
                <span class="stat-value">{{ number_format($stats['office_intake']) }}</span>
                <span class="stat-label">Office DRF/DCN</span>
            </div>
        </div>
        <div class="stat-card red">
            <div class="stat-icon"><i class="fa-solid fa-ban"></i></div>
            <div class="stat-details">
                <span class="stat-value">{{ number_format($stats['blocked']) }}</span>
                <span class="stat-label">Blocked Access</span>
            </div>
        </div>
        <div class="stat-card red">
            <div class="stat-icon"><i class="fa-solid fa-sliders"></i></div>
            <div class="stat-details">
                <span class="stat-value">{{ number_format($stats['other']) }}</span>
                <span class="stat-label">Exports &amp; Settings</span>
            </div>
        </div>
    </div>

    @if(!$tableReady)
        <div class="logs-table-card" style="padding: 48px; text-align: center; color: #94a3b8;">
            Shared admin activity log is not available, or Document Control System is missing from subsystems.
        </div>
    @else
        <div class="logs-controls-card">
            <div class="search-filter-group" style="flex-wrap: wrap; gap: 10px;">
                <div class="search-box-wrapper">
                    <i class="fa-solid fa-magnifying-glass search-icon"></i>
                    <input type="text"
                           class="search-input"
                           placeholder="Search changes, user, or office..."
                           wire:model.live.debounce.300ms="search">
                </div>

                <select class="filter-select" wire:model.live="actionFilter">
                    <option value="">All Action Types</option>
                    <option value="Opened ">Page Opened</option>
                    <option value="Viewed ">Page Viewed</option>
                    <option value="Printed ">Printed</option>
                    <option value="Registered document">Registered Document</option>
                    <option value="Saved draft">Saved Draft</option>
                    <option value="Updated document">Updated Document</option>
                    <option value="Deleted document">Deleted Document</option>
                    <option value="Restored document">Restored Document</option>
                    <option value="Applied stamp">Applied Stamp</option>
                    <option value="Removed stamp">Removed Stamp</option>
                    <option value="office_intake_all">All Office Intake</option>
                    <option value="Created office DRF">Created Office DRF</option>
                    <option value="Updated office DRF">Updated Office DRF</option>
                    <option value="Created office DCN">Created Office DCN</option>
                    <option value="Updated office DCN">Updated Office DCN</option>
                    <option value="Began registration from office">Began Intake Registration</option>
                    <option value="Received signed office">Received Signed Intake</option>
                    <option value="Linked office ">Registered from Office Intake</option>
                    <option value="blocked">Blocked Access</option>
                    <option value="Exported ">Exported</option>
                    <option value="DCS settings:">Settings Change</option>
                    <option value="calendar">Calendar</option>
                </select>

                <select class="filter-select" wire:model.live="areaFilter" title="Filter by page area">
                    <option value="">All Pages</option>
                    <option value="Office Intake">Office Intake</option>
                    <option value="DCS">DCS (not Office Intake)</option>
                </select>

                <select class="filter-select" wire:model.live="officeFilter" title="Filter by office">
                    <option value="">All Offices</option>
                    @foreach($offices as $off)
                        <option value="{{ $off->office_code }}">{{ $off->office_name }} ({{ $off->office_code }})</option>
                    @endforeach
                </select>

                <input type="date" class="filter-select" wire:model.live="dateFilter" title="Filter by date" style="min-width: 150px;">

                @if($search !== '' || $actionFilter !== '' || $areaFilter !== '' || $dateFilter !== '' || $officeFilter !== '')
                    <button type="button" class="btn-clear-filters" wire:click="clearFilters">
                        <i class="fa-solid fa-filter-circle-xmark"></i> Clear Filters
                    </button>
                @endif
            </div>
        </div>

        <div class="logs-table-card">
            <div class="table-responsive">
                <table class="logs-table">
                    <thead>
                        <tr>
                            <th style="width: 12%">TIMESTAMP</th>
                            <th style="width: 15%">USER</th>
                            <th style="width: 11%">PAGE</th>
                            <th style="width: 15%">OFFICE</th>
                            <th style="width: 11%">ACTION</th>
                            <th style="width: 36%">CHANGES</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($logs as $log)
                            @php
                                $fullName = trim(($log->first_name ?? '') . ' ' . ($log->last_name ?? ''));
                                $changes = (string) ($log->changes ?? '');
                                $parsed = \App\Helpers\RegisterPersistHelper::parseLogContext($changes);
                                $area = $parsed['area'] ?? 'DCS';
                                $isOfficeIntake = (bool) ($parsed['is_office_intake'] ?? false);
                                $actionText = $parsed['action'];
                                $areaClass = $isOfficeIntake ? 'office-intake' : 'dcs';
                                $badgeClass = 'default-badge';
                                $actionIcon = 'fa-bolt';
                                $actionLabel = 'DCS Activity';
                                if (str_starts_with($actionText, 'Opened ') || str_starts_with($actionText, 'Accessed DCS')) {
                                    $badgeClass = 'access'; $actionIcon = 'fa-door-open'; $actionLabel = 'Opened';
                                } elseif (str_starts_with($actionText, 'Viewed ')) {
                                    $badgeClass = 'access'; $actionIcon = 'fa-eye'; $actionLabel = 'Viewed';
                                } elseif (str_starts_with($actionText, 'Printed ')) {
                                    $badgeClass = 'access'; $actionIcon = 'fa-print'; $actionLabel = 'Printed';
                                } elseif (str_starts_with($actionText, 'Registered document') || str_starts_with($actionText, 'Saved draft')) {
                                    $badgeClass = 'register'; $actionIcon = 'fa-file-circle-plus'; $actionLabel = str_starts_with($actionText, 'Saved draft') ? 'Draft' : 'Registered';
                                } elseif (str_starts_with($actionText, 'Updated document')) {
                                    $badgeClass = 'update'; $actionIcon = 'fa-pen-to-square'; $actionLabel = 'Updated';
                                } elseif (str_starts_with($actionText, 'Permanently deleted document')) {
                                    $badgeClass = 'delete'; $actionIcon = 'fa-trash-can'; $actionLabel = 'Purged';
                                } elseif (str_starts_with($actionText, 'Deleted document') || str_starts_with($actionText, 'Deleted draft') || str_contains(strtolower($actionText), 'deleted calendar')) {
                                    $badgeClass = 'delete'; $actionIcon = 'fa-trash-can'; $actionLabel = 'Deleted';
                                } elseif (str_starts_with($actionText, 'Restored document')) {
                                    $badgeClass = 'restore'; $actionIcon = 'fa-rotate-left'; $actionLabel = 'Restored';
                                } elseif (str_starts_with($actionText, 'Applied stamp')) {
                                    $badgeClass = 'stamp'; $actionIcon = 'fa-stamp'; $actionLabel = 'Stamp Applied';
                                } elseif (str_starts_with($actionText, 'Removed stamp')) {
                                    $badgeClass = 'stamp'; $actionIcon = 'fa-eraser'; $actionLabel = 'Stamp Removed';
                                } elseif (str_starts_with($actionText, 'Received signed office')) {
                                    $badgeClass = 'register'; $actionIcon = 'fa-file-signature'; $actionLabel = 'Received Signed';
                                } elseif (str_starts_with($actionText, 'Cleared receipt on office')) {
                                    $badgeClass = 'update'; $actionIcon = 'fa-rotate-left'; $actionLabel = 'Cleared Receipt';
                                } elseif (str_starts_with($actionText, 'Began registration from office')) {
                                    $badgeClass = 'stamp'; $actionIcon = 'fa-play'; $actionLabel = 'Began Registration';
                                } elseif (preg_match('/^Linked office (DRF|DCN)/i', $actionText, $lm)) {
                                    $badgeClass = 'register'; $actionIcon = 'fa-file-circle-check'; $actionLabel = 'Registered ' . strtoupper($lm[1]);
                                } elseif (str_starts_with($actionText, 'Linked office ')) {
                                    $badgeClass = 'register'; $actionIcon = 'fa-file-circle-check'; $actionLabel = 'Registered Intake';
                                } elseif (preg_match('/^Created(?: recurring)? office (DRF|DCN)/i', $actionText, $cm)) {
                                    $badgeClass = 'register'; $actionIcon = 'fa-file-circle-plus'; $actionLabel = 'Created ' . strtoupper($cm[1]);
                                } elseif (preg_match('/^Updated office (DRF|DCN)/i', $actionText, $um)) {
                                    $badgeClass = 'update'; $actionIcon = 'fa-pen-to-square'; $actionLabel = 'Updated ' . strtoupper($um[1]);
                                } elseif (
                                    str_contains(strtolower($actionText), 'office drf')
                                    || str_contains(strtolower($actionText), 'office dcn')
                                ) {
                                    $badgeClass = 'intake'; $actionIcon = 'fa-building'; $actionLabel = 'Office Intake';
                                } elseif (str_starts_with($actionText, 'Blocked DCS access')
                                    || str_starts_with($actionText, 'Denied admin DCS page')
                                    || str_starts_with($actionText, 'Denied DCS page')
                                    || str_starts_with($actionText, 'Denied DCS access')) {
                                    $badgeClass = 'blocked'; $actionIcon = 'fa-ban'; $actionLabel = 'Denied';
                                } elseif (str_starts_with($actionText, 'Exported ')) {
                                    $badgeClass = 'export'; $actionIcon = 'fa-file-export'; $actionLabel = 'Exported';
                                } elseif (str_starts_with($actionText, 'DCS settings:')) {
                                    $badgeClass = 'settings'; $actionIcon = 'fa-sliders'; $actionLabel = 'Settings';
                                } elseif (str_contains(strtolower($actionText), 'calendar')) {
                                    $badgeClass = 'settings'; $actionIcon = 'fa-calendar'; $actionLabel = 'Calendar';
                                } elseif (str_starts_with($actionText, 'Saved OPCR') || str_contains(strtolower($actionText), 'syllabi monitoring')) {
                                    $badgeClass = 'update'; $actionIcon = 'fa-chart-line'; $actionLabel = 'Report Data';
                                } elseif (str_contains(strtolower($actionText), 'report template')) {
                                    $badgeClass = 'settings'; $actionIcon = 'fa-file-pdf'; $actionLabel = 'Template';
                                }
                                $displayOfficeName = $log->office_name ?: ($parsed['office'] ?? null);
                                $displayOfficeCode = $log->office_code ?: null;
                            @endphp
                            <tr>
                                <td>
                                    <div class="log-timestamp">
                                        <span class="log-date">{{ \Carbon\Carbon::parse($log->when_changes)->timezone('Asia/Manila')->format('M d, Y') }}</span>
                                        <span class="log-time">{{ \Carbon\Carbon::parse($log->when_changes)->timezone('Asia/Manila')->format('h:i:s A') }}</span>
                                    </div>
                                </td>
                                <td>
                                    <div class="admin-name-cell">
                                        <span class="name" style="font-size: 13.5px;">{{ $fullName ?: ($log->username ?? 'Unknown') }}</span>
                                        @if($log->username)
                                            <span class="email-sub">{{ '@' . $log->username }}</span>
                                        @endif
                                        <span class="log-id-sub">ID: {{ $log->admin_id }}</span>
                                    </div>
                                </td>
                                <td>
                                    <span class="area-badge {{ $areaClass }}">
                                        @if($isOfficeIntake)
                                            <i class="fa-solid fa-building" style="font-size: 10px;"></i>
                                            Office Intake
                                        @else
                                            <i class="fa-solid fa-folder-open" style="font-size: 10px;"></i>
                                            DCS
                                        @endif
                                    </span>
                                </td>
                                <td>
                                    <div class="admin-name-cell">
                                        <span class="name" style="font-size: 13px;">{{ $displayOfficeName ?: 'Unassigned' }}</span>
                                        @if($displayOfficeCode)
                                            <span class="email-sub">{{ $displayOfficeCode }}</span>
                                        @endif
                                    </div>
                                </td>
                                <td>
                                    <span class="action-badge {{ $badgeClass }}">
                                        <i class="fa-solid {{ $actionIcon }}" style="font-size: 10px;"></i>
                                        {{ $actionLabel }}
                                    </span>
                                </td>
                                <td>
                                    @php
                                        $fmt = $this->formatChange(
                                            $actionText,
                                            $drfMap ?? [],
                                            $dcnMap ?? [],
                                            $reqMap ?? [],
                                            $editHistoryByReq ?? [],
                                            isset($log->when_changes) ? (string) $log->when_changes : null
                                        );
                                        $summaryMain = $fmt['summary'];
                                        $summaryTags = [];
                                        if (preg_match('/^(.+?)\s*\(([^)]+)\)\s*$/', $summaryMain, $tm)) {
                                            $summaryMain = trim($tm[1]);
                                            foreach (array_map('trim', explode(',', $tm[2])) as $t) {
                                                if ($t !== '') {
                                                    $summaryTags[] = $t;
                                                }
                                            }
                                        }
                                    @endphp
                                    <div class="log-change-card">
                                        <div class="log-change-head">
                                            <span class="log-change-summary">{{ $summaryMain }}</span>
                                            @if(!empty($fmt['batch_label']))
                                                <span class="log-change-tag is-batch">
                                                    <i class="fa-solid fa-layer-group" style="font-size: 9.5px; margin-right: 4px;" aria-hidden="true"></i>{{ $fmt['batch_label'] }}
                                                </span>
                                            @endif
                                            @foreach($summaryTags as $tag)
                                                <span class="log-change-tag">{{ $tag }}</span>
                                            @endforeach
                                        </div>
                                        @if(!empty($fmt['doc_no']) || !empty($fmt['doc_title']))
                                            <div class="log-change-doc-line">
                                                @if(!empty($fmt['doc_no']))
                                                    <span class="log-doc-no">{{ $fmt['doc_no'] }}</span>
                                                @endif
                                                @if(!empty($fmt['doc_title']))
                                                    <span class="log-doc-title">{{ $fmt['doc_title'] }}</span>
                                                @endif
                                            </div>
                                        @endif
                                        @if(!empty($fmt['type_label']) || !empty($fmt['doc_meta']))
                                            <div class="log-change-meta-row">
                                                @if(!empty($fmt['type_label']))
                                                    <span class="log-type-pill">{{ $fmt['type_label'] }}</span>
                                                @endif
                                                @if(!empty($fmt['doc_meta']))
                                                    <span class="log-doc-meta">
                                                        @foreach($fmt['doc_meta'] as $metaItem)
                                                            <span class="log-doc-meta-item">{{ $metaItem }}</span>
                                                        @endforeach
                                                    </span>
                                                @endif
                                            </div>
                                        @endif
                                        @if(!empty($fmt['diffs']))
                                            <div class="log-diff-list">
                                                @foreach($fmt['diffs'] as $d)
                                                    <div class="log-diff-row">
                                                        <span class="log-diff-field">{{ $d['label'] }}:</span>
                                                        <span class="log-diff-old">{{ $d['old'] }}</span>
                                                        <i class="fa-solid fa-arrow-right log-diff-arrow" aria-hidden="true"></i>
                                                        <span class="log-diff-new">{{ $d['new'] }}</span>
                                                    </div>
                                                @endforeach
                                                @if(($fmt['more_count'] ?? 0) > 0)
                                                    <div class="log-diff-more">+{{ $fmt['more_count'] }} more field(s) changed</div>
                                                @endif
                                            </div>
                                        @elseif(!empty($fmt['what']))
                                            <div class="log-change-what">{{ $fmt['what'] }}</div>
                                        @endif
                                        @if(!empty($fmt['reason']))
                                            <div class="log-change-reason">
                                                <strong>Reason:</strong> {{ $fmt['reason'] }}
                                            </div>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" style="text-align: center; padding: 56px 24px; color: #94a3b8;">
                                    <i class="fa-solid fa-box-open" style="font-size: 36px; display: block; margin-bottom: 12px; color: #cbd5e1;"></i>
                                    No DCS activity records found in admin logs.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($logs->hasPages())
                <div style="padding: 16px 20px; border-top: 1px solid #e2e8f0; display: flex; justify-content: center;">
                    {{ $logs->links('components.pagination') }}
                </div>
            @endif
        </div>
    @endif
</div>
