<?php
/**
 * Admin Console - Error Tracking & Tickets
 * Miller Columns & Inspector Layout (Matching /admin/rdp/brackets)
 */

use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('layouts.admin')] #[Title('Admin Console - Error Tickets')] class extends Component {
    /** @var string View layout mode: 'default' (Classic) or 'horizontal' (ESXi Miller Columns) */
    public string $layoutMode = 'horizontal';

    use WithPagination;

    public string $search = '';
    public string $statusFilter = 'open';
    public string $priorityFilter = '';
    public string $sourceFilter = '';

    public bool $showDetail = false;
    public ?int $selectedId = null;
    public string $editStatus = 'open';
    public string $editPriority = 'medium';
    public string $editAssignedTo = '';
    public string $editAdminNotes = '';

    public ?string $successMessage = null;
    public ?string $errorMessage = null;

    /**
     * Initializes component state, authorization gates, and default configurations.
     * @return void
     */
    public function mount(): void
    {
        $this->layoutMode = 'horizontal';
        $perms = auth()->user()?->permissions;
        if (! $perms || (! $perms->is_sadm && ! $perms->is_developer && ! $perms->can_access_activity_logs)) {
            $this->redirect(route('portal'));
            return;
        }

        \App\Services\ErrorTicketRecorder::consolidateHistoricalDuplicates();

        $this->autoSelectFirstTicket();
    }

    /**
     * Consolidates tickets.
     * @return void
     */
    public function consolidateTickets(): void
    {
        $perms = auth()->user()?->permissions;
        if (! $perms || (! $perms->is_sadm && ! $perms->is_developer && ! $perms->can_access_activity_logs)) {
            abort(403, 'Unauthorized access.');
        }

        $count = \App\Services\ErrorTicketRecorder::consolidateHistoricalDuplicates();
        $this->successMessage = $count > 0
            ? "Consolidated {$count} duplicate tickets into unified threads."
            : "All duplicate tickets are already consolidated.";
        $this->resetPage();
        $this->autoSelectFirstTicket();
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
     * Lifecycle hook executed before updating the status filter property.
     * @return void
     */
    public function updatingStatusFilter(): void
    {
        $this->resetPage();
    }

    /**
     * Lifecycle hook executed before updating the priority filter property.
     * @return void
     */
    public function updatingPriorityFilter(): void
    {
        $this->resetPage();
    }

    /**
     * Lifecycle hook executed before updating the source filter property.
     * @return void
     */
    public function updatingSourceFilter(): void
    {
        $this->resetPage();
    }

    /**
     * Sets the active layout mode.
     *
     * @param string $mode
     *
     * @return void
     */
    public function setLayoutMode(string $mode): void
    {
        if (in_array($mode, ['default', 'horizontal'])) {
            $this->layoutMode = $mode;
            session(['admin_tickets_layout_mode' => $mode]);
            session(['admin_management_layout_mode' => $mode]);
            if ($mode === 'default') {
                $this->showDetail = false;
            } elseif (! $this->selectedId) {
                $this->autoSelectFirstTicket();
            }
        }
    }

    /**
     * Resets filters and clears active selections.
     * @return void
     */
    public function clearFilters(): void
    {
        $this->search = '';
        $this->statusFilter = '';
        $this->priorityFilter = '';
        $this->sourceFilter = '';
        $this->selectedId = null;
        $this->clearMessages();
        $this->resetPage();
    }

    /**
     * Resets messages and clears active selections.
     * @return void
     */
    public function clearMessages(): void
    {
        $this->successMessage = null;
        $this->errorMessage = null;
    }

    /**
     * Sets the active category filter.
     *
     * @param string $status
     * @param string $priority
     * @param string $source
     *
     * @return void
     */
    public function setCategoryFilter(string $status = '', string $priority = '', string $source = ''): void
    {
        $this->statusFilter = $status;
        $this->priorityFilter = $priority;
        $this->sourceFilter = $source;
        $this->selectedId = null;
        $this->clearMessages();
        $this->resetPage();
    }

    /**
     * Selects ticket and populates the details panel.
     *
     * @param int $id
     *
     * @return void
     */
    public function openTicket(int $id): void
    {
        $this->selectTicket($id);
    }

    public function selectTicket(int $id): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('sys_error_tickets')) {
            return;
        }

        $ticket = \App\Models\ErrorTicket::query()->find($id);
        if (! $ticket) {
            return;
        }

        $this->selectedId = $ticket->id;
        $this->editStatus = $ticket->status;
        $this->editPriority = $ticket->priority;
        $this->editAssignedTo = $ticket->assigned_to ? (string) $ticket->assigned_to : '';
        $this->editAdminNotes = (string) ($ticket->admin_notes ?? '');
        $this->showDetail = true;
        $this->clearMessages();
    }

    /**
     * Closes the active ticket details modal.
     * @return void
     */
    public function closeDetail(): void
    {
        $this->showDetail = false;
        $this->selectedId = null;
    }

    /**
     * Autos select first ticket.
     * @return void
     */
    public function autoSelectFirstTicket(): void
    {
        if ($this->layoutMode === 'default') {
            $this->showDetail = false;
            return;
        }
        if (! \Illuminate\Support\Facades\Schema::hasTable('sys_error_tickets')) {
            return;
        }

        $first = $this->baseQuery()->orderByDesc('t.last_seen_at')->orderByDesc('t.created_at')->first();
        if ($first) {
            $this->selectTicket($first->id);
        } else {
        $this->selectedId = null;
        }
    }

    public function saveTicketClient(int $id, string $status, string $priority, ?string $assignedTo = '', string $adminNotes = ''): void
    {
        $this->selectedId = $id;
        $this->editStatus = $status;
        $this->editPriority = $priority;
        $this->editAssignedTo = (string) ($assignedTo ?? '');
        $this->editAdminNotes = $adminNotes;
        $this->saveTicket();
    }

    /**
     * Persists ticket changes to the database.
     * @return void
     */
    public function saveTicket(): void
    {
        $perms = auth()->user()?->permissions;
        if (! $perms || (! $perms->is_sadm && ! $perms->is_developer && ! $perms->can_access_activity_logs)) {
            abort(403, 'Unauthorized access.');
        }

        if (! $this->selectedId || ! \Illuminate\Support\Facades\Schema::hasTable('sys_error_tickets')) {
            return;
        }

        $this->validate([
            'editStatus' => 'required|in:open,in_progress,notice,resolved,closed',
            'editPriority' => 'required|in:low,medium,high,critical',
            'editAssignedTo' => 'nullable|integer',
            'editAdminNotes' => 'nullable|string|max:5000',
        ]);

        $ticket = \App\Models\ErrorTicket::query()->find($this->selectedId);
        if (! $ticket) {
            $this->errorMessage = 'Ticket not found.';
            return;
        }

        $previousAssignee = $ticket->assigned_to ? (int) $ticket->assigned_to : null;
        $newAssignee = $this->editAssignedTo !== '' ? (int) $this->editAssignedTo : null;

        $ticket->status = $this->editStatus;
        $ticket->priority = $this->editPriority;
        $ticket->assigned_to = $newAssignee;
        $ticket->admin_notes = $this->editAdminNotes !== '' ? $this->editAdminNotes : null;

        if (in_array($this->editStatus, ['resolved', 'closed'], true)) {
            $ticket->resolved_at = $ticket->resolved_at ?? now();
        } else {
            $ticket->resolved_at = null;
        }

        $ticket->save();
        \App\Services\ErrorTicketRecorder::clearGuardsCache();

        if ($newAssignee && $newAssignee !== $previousAssignee && $newAssignee !== (int) auth()->id()) {
            $this->notifyTicketAssignee($ticket, $newAssignee);
        }

        \DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_admin_logs') ? 'sys_admin_logs' : 'admin_logs')->insert([
            'changes' => "Updated error ticket {$ticket->ticket_number} â†’ {$ticket->status}/{$ticket->priority}",
            'admin_id' => auth()->id(),
            'what_system' => 3,
            'when_changes' => now(),
        ]);

        $this->showDetail = false;
        $this->successMessage = "Ticket {$ticket->ticket_number} updated successfully.";
    }

    /**
     * Notifies ticket assignee.
     *
     * @param \App\Models\ErrorTicket $ticket
     * @param int $assigneeId
     *
     * @return void
     */
    private function notifyTicketAssignee(\App\Models\ErrorTicket $ticket, int $assigneeId): void
    {
        try {
            $accDetailsTbl = \Illuminate\Support\Facades\Schema::hasTable('sys_account_details') ? 'sys_account_details' : 'account_details';
            $officeTbl = \Illuminate\Support\Facades\Schema::hasTable('sys_office') ? 'sys_office' : 'office';
            $officeCode = \DB::table($accDetailsTbl.' as ad')
                ->join($officeTbl.' as o', 'o.id', '=', 'ad.office_id')
                ->where('ad.account_id', $assigneeId)
                ->value('o.office_code');

            if (! is_string($officeCode) || $officeCode === '') {
                return;
            }

            $subsystemsTbl = \Illuminate\Support\Facades\Schema::hasTable('sys_subsystems') ? 'sys_subsystems' : 'subsystems';
            $subsystemId = \DB::table($subsystemsTbl)
                ->where('subsystem_name', 'Admin Console')
                ->value('subsystem_id');
            if (! $subsystemId) {
                $subsystemId = \DB::table($subsystemsTbl)
                    ->where('subsystem_name', 'Profile Manager')
                    ->value('subsystem_id');
            }
            if (! $subsystemId) {
                return;
            }

            $assigner = trim((string) (auth()->user()?->username ?? 'An admin'));
            $message = "{$assigner} assigned error ticket {$ticket->ticket_number} to you.";
            $notifContentTbl = \Illuminate\Support\Facades\Schema::hasTable('sys_notif_content') ? 'sys_notif_content' : 'notif_content';
            $notifTbl = \Illuminate\Support\Facades\Schema::hasTable('sys_notifications') ? 'sys_notifications' : 'notifications';

            $contentId = \DB::table($notifContentTbl)->insertGetId([
                'system' => $subsystemId,
                'content' => \Illuminate\Support\Str::limit($message, 255, 'â€¦'),
                'redirect_url' => '/admin/tickets',
                'created_at' => now(),
            ]);

            \DB::table($notifTbl)->insert([
                'office' => $officeCode,
                'contents' => $contentId,
                'created_at' => now(),
            ]);
        } catch (\Throwable) {
            // Assignment notification must not block triage saves.
        }
    }

    /**
     * Exports and downloads csv data.
     * @return \Symfony\Component\HttpFoundation\StreamedResponse
     */
    public function exportCsv(): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $perms = auth()->user()?->permissions;
        if (! $perms || (! $perms->is_sadm && ! $perms->is_developer && ! $perms->can_access_activity_logs)) {
            abort(403, 'Unauthorized access.');
        }

        $records = $this->baseQuery()->orderByDesc('t.created_at')->limit(5000)->get();

        \DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_admin_logs') ? 'sys_admin_logs' : 'admin_logs')->insert([
            'changes' => 'Exported Error Tickets to CSV ('.count($records).' records)',
            'admin_id' => auth()->id(),
            'what_system' => 3,
            'when_changes' => now(),
        ]);

        $filename = 'error_tickets_'.date('Y-m-d_His').'.csv';
        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ];

        return new \Symfony\Component\HttpFoundation\StreamedResponse(function () use ($records) {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, [
                'Ticket', 'Source', 'Reference', 'Title', 'Status', 'Priority',
                'Subsystem', 'HTTP', 'Occurrences', 'Reporter', 'Assignee', 'Created', 'Last Seen',
            ]);

            foreach ($records as $row) {
                $sourceLabel = match ($row->source) {
                    'user' => 'User Added',
                    'user_auto' => 'User Added | Auto',
                    default => 'Automatically Detected',
                };

                fputcsv($handle, [
                    $row->ticket_number,
                    $sourceLabel,
                    $row->reference,
                    $row->title,
                    $row->status,
                    $row->priority,
                    $row->subsystem,
                    $row->http_status,
                    $row->occurrence_count,
                    $row->reporter_username,
                    $row->assignee_username,
                    $row->created_at,
                    $row->last_seen_at,
                ]);
            }
            fclose($handle);
        }, 200, $headers);
    }

    private static function cachedTableMeta(): array
    {
        return \Illuminate\Support\Facades\Cache::remember('admin.tickets.schema_meta.v1', 300, static function (): array {
            return [
                'has_tickets' => \Illuminate\Support\Facades\Schema::hasTable('sys_error_tickets'),
                'account' => \Illuminate\Support\Facades\Schema::hasTable('sys_account') ? 'sys_account' : 'account',
                'condition_key' => \Illuminate\Support\Facades\Schema::hasTable('sys_condition_key') ? 'sys_condition_key' : 'condition_key',
                'condition_details' => \Illuminate\Support\Facades\Schema::hasTable('sys_condition_details') ? 'sys_condition_details' : 'condition_details',
            ];
        });
    }

    /**
     * Bases query.
     */
    private function baseQuery(bool $includeHeavy = true)
    {
        $accountTable = self::cachedTableMeta()['account'];

        $columns = $includeHeavy
            ? [
                't.*',
                'reporter.username as reporter_username',
                'assignee.username as assignee_username',
            ]
            : [
                't.id',
                't.ticket_number',
                't.reference',
                't.title',
                't.source',
                't.status',
                't.priority',
                't.subsystem',
                't.http_status',
                't.occurrence_count',
                't.reported_by',
                't.assigned_to',
                't.url',
                't.exception_class',
                't.file',
                't.line',
                't.created_at',
                't.last_seen_at',
                't.resolved_at',
                'reporter.username as reporter_username',
                'assignee.username as assignee_username',
            ];

        $query = \DB::table('sys_error_tickets as t')
            ->leftJoin($accountTable.' as reporter', 't.reported_by', '=', 'reporter.id')
            ->leftJoin($accountTable.' as assignee', 't.assigned_to', '=', 'assignee.id')
            ->select($columns);

        if ($this->search !== '') {
            $searchVal = '%'.$this->search.'%';
            $query->where(function ($q) use ($searchVal) {
                $q->where('t.ticket_number', 'ilike', $searchVal)
                    ->orWhere('t.reference', 'ilike', $searchVal)
                    ->orWhere('t.title', 'ilike', $searchVal)
                    ->orWhere('t.description', 'ilike', $searchVal)
                    ->orWhere('t.url', 'ilike', $searchVal)
                    ->orWhere('t.exception_class', 'ilike', $searchVal)
                    ->orWhere('reporter.username', 'ilike', $searchVal)
                    ->orWhere('assignee.username', 'ilike', $searchVal);
            });
        }

        if ($this->statusFilter !== '') {
            $query->where('t.status', $this->statusFilter);
        }
        if ($this->priorityFilter !== '') {
            $query->where('t.priority', $this->priorityFilter);
        }
        if ($this->sourceFilter !== '') {
            $query->where('t.source', $this->sourceFilter);
        }

        return $query;
    }

    /**
     * Supplies view data, query collections, and metrics to the Blade template.
     * @return array
     */
    public function with(): array
    {
        $meta = self::cachedTableMeta();
        $hasTable = (bool) $meta['has_tickets'];

        $stats = [
            'open' => 0,
            'in_progress' => 0,
            'resolved' => 0,
            'closed' => 0,
            'critical' => 0,
            'total' => 0,
            'source_user' => 0,
            'source_auto' => 0,
            'source_user_auto' => 0,
        ];

        $tickets = new \Illuminate\Pagination\LengthAwarePaginator([], 0, 15);
        $ticketsClientMap = [];
        $selected = null;
        $admins = collect();

        if ($hasTable) {
            $statRow = \DB::table('sys_error_tickets')
                ->selectRaw("COUNT(*)::int as total")
                ->selectRaw("COUNT(*) FILTER (WHERE status = 'open')::int as open")
                ->selectRaw("COUNT(*) FILTER (WHERE status = 'in_progress')::int as in_progress")
                ->selectRaw("COUNT(*) FILTER (WHERE status = 'notice')::int as notice")
                ->selectRaw("COUNT(*) FILTER (WHERE status = 'resolved')::int as resolved")
                ->selectRaw("COUNT(*) FILTER (WHERE status = 'closed')::int as closed")
                ->selectRaw("COUNT(*) FILTER (WHERE priority = 'critical' AND status IN ('open', 'in_progress'))::int as critical")
                ->selectRaw("COUNT(*) FILTER (WHERE source = 'user')::int as source_user")
                ->selectRaw("COUNT(*) FILTER (WHERE source = 'auto')::int as source_auto")
                ->selectRaw("COUNT(*) FILTER (WHERE source = 'user_auto')::int as source_user_auto")
                ->first();

            $stats = [
                'open' => (int) ($statRow->open ?? 0),
                'in_progress' => (int) ($statRow->in_progress ?? 0),
                'notice' => (int) ($statRow->notice ?? 0),
                'resolved' => (int) ($statRow->resolved ?? 0),
                'closed' => (int) ($statRow->closed ?? 0),
                'critical' => (int) ($statRow->critical ?? 0),
                'total' => (int) ($statRow->total ?? 0),
                'source_user' => (int) ($statRow->source_user ?? 0),
                'source_auto' => (int) ($statRow->source_auto ?? 0),
                'source_user_auto' => (int) ($statRow->source_user_auto ?? 0),
            ];

            $allMatching = $this->baseQuery(false)
                ->orderByDesc('t.last_seen_at')
                ->orderByDesc('t.created_at')
                ->limit(500)
                ->get();

            // Group identical errors (same page path + title) into unified queue cards
            $groupedMap = [];
            foreach ($allMatching as $row) {
                $rowPath = $row->url ? strtolower(rtrim((string) (parse_url($row->url, PHP_URL_PATH) ?: $row->url), '/')) : '';
                $rowTitle = strtolower(trim((string) ($row->title ?? '')));
                $gKey = ($rowPath !== '' ? $rowPath : strtolower((string) ($row->subsystem ?? 'system'))) . '|' . $rowTitle;
                if (! isset($groupedMap[$gKey])) {
                    $groupedMap[$gKey] = [];
                }
                $groupedMap[$gKey][] = $row;
            }

            // Paginate BEFORE fetching heavy context/description blobs or building Carbon timelines.
            $perPage = 15;
            $page = max(1, (int) $this->getPage());
            $totalGroupCount = count($groupedMap);
            $pageGroupedMap = array_slice($groupedMap, ($page - 1) * $perPage, $perPage, true);

            $visibleIds = [];
            foreach ($pageGroupedMap as $items) {
                foreach ($items as $it) {
                    $visibleIds[] = (int) $it->id;
                }
            }
            $heavyById = $visibleIds !== []
                ? \DB::table('sys_error_tickets')
                    ->whereIn('id', $visibleIds)
                    ->get(['id', 'description', 'admin_notes', 'context'])
                    ->keyBy('id')
                : collect();

            $pageGroups = [];
            foreach ($pageGroupedMap as $gKey => $items) {
                $master = $items[0];
                $totalHits = 0;
                $memberIds = [];
                $timeline = [];

                foreach ($items as $it) {
                    $heavy = $heavyById->get($it->id);
                    $it->description = $heavy->description ?? '';
                    $it->admin_notes = $heavy->admin_notes ?? '';
                    $it->context = $heavy->context ?? null;

                    $memberIds[] = (int) $it->id;
                    $totalHits += max(1, (int) ($it->occurrence_count ?? 1));

                    $itSeen = $it->last_seen_at ? \Carbon\Carbon::parse($it->last_seen_at) : ($it->created_at ? \Carbon\Carbon::parse($it->created_at) : null);
                    $itCreated = $it->created_at ? \Carbon\Carbon::parse($it->created_at) : null;
                    $itCtx = is_string($it->context ?? null)
                        ? json_decode($it->context, true)
                        : (is_array($it->context ?? null) ? $it->context : []);

                    if (! empty($it->resolved_at)) {
                        $timeline[] = [
                            'ticket_id' => (int) $it->id,
                            'at' => \Carbon\Carbon::parse($it->resolved_at),
                            'source' => 'resolved',
                            'label' => 'Resolved',
                            'user' => $it->assignee_username ?: 'System',
                            'url' => null,
                            'ref' => $it->reference ?: $it->ticket_number,
                            'note' => null,
                        ];
                    }

                    if (! empty($itCtx['occurrences']) && is_array($itCtx['occurrences'])) {
                        // Only parse the most recent 80 occurrences per ticket.
                        $occSlice = count($itCtx['occurrences']) > 80
                            ? array_slice($itCtx['occurrences'], -80)
                            : $itCtx['occurrences'];
                        foreach ($occSlice as $occ) {
                            if (empty($occ['at'])) continue;
                            try {
                                $occAt = \Carbon\Carbon::parse($occ['at']);
                            } catch (\Throwable) {
                                continue;
                            }
                            $src = (string) ($occ['source'] ?? 'auto');
                            $timeline[] = [
                                'ticket_id' => (int) $it->id,
                                'at' => $occAt,
                                'source' => $src === 'user' ? 'user' : 'auto',
                                'label' => $src === 'user' ? 'User Report' : 'Auto Hit',
                                'user' => (string) ($occ['user'] ?? ($it->reporter_username ?: 'System / Guest')),
                                'url' => $occ['url'] ?? ($it->url ?? null),
                                'ref' => $occ['reference'] ?? ($it->reference ?: $it->ticket_number),
                                'note' => $occ['note'] ?? null,
                            ];
                        }
                    } else {
                        if ($itSeen) {
                            $timeline[] = [
                                'ticket_id' => (int) $it->id,
                                'at' => $itSeen,
                                'source' => $it->source === 'user' ? 'user' : 'auto',
                                'label' => $itCreated && $itSeen->ne($itCreated) ? 'Latest Hit' : 'Detected',
                                'user' => $it->reporter_username ?: 'Automated System',
                                'url' => $it->url ?? null,
                                'ref' => $it->reference ?: $it->ticket_number,
                                'note' => null,
                            ];
                        }
                        if ($itCreated && (! $itSeen || $itCreated->ne($itSeen))) {
                            $timeline[] = [
                                'ticket_id' => (int) $it->id,
                                'at' => $itCreated,
                                'source' => $it->source === 'user' ? 'user' : 'auto',
                                'label' => 'First Detected',
                                'user' => $it->reporter_username ?: 'Automated System',
                                'url' => $it->url ?? null,
                                'ref' => $it->ticket_number,
                                'note' => null,
                            ];
                        }
                    }
                }

                usort($timeline, fn ($a, $b) => $b['at']->getTimestamp() <=> $a['at']->getTimestamp());
                $timeline = array_slice($timeline, 0, 80);

                $pageGroups[] = [
                    'group_key' => md5($gKey),
                    'master' => $master,
                    'items' => $items,
                    'member_ids' => $memberIds,
                    'ticket_count' => count($items),
                    'total_hits' => $totalHits,
                    'timeline' => $timeline,
                ];
            }

            $tickets = new \Illuminate\Pagination\LengthAwarePaginator(
                $pageGroups,
                $totalGroupCount,
                $perPage,
                $page,
                ['path' => request()->url(), 'query' => request()->query()]
            );

            // Populate client map for EVERY ticket inside the current page's groups
            foreach ($pageGroups as $grp) {
                foreach ($grp['items'] as $t) {
                    $srcMeta = match ($t->source) {
                        'user' => ['icon' => 'fa-user-pen', 'label' => 'User Added'],
                        'user_auto' => ['icon' => 'fa-wand-magic-sparkles', 'label' => 'User Added | Auto'],
                        default => ['icon' => 'fa-robot', 'label' => 'Automatically Detected'],
                    };
                    $tSeen = $t->last_seen_at ? \Carbon\Carbon::parse($t->last_seen_at) : ($t->created_at ? \Carbon\Carbon::parse($t->created_at) : null);
                    $tCreated = $t->created_at ? \Carbon\Carbon::parse($t->created_at) : null;
                    $ticketsClientMap[(int) $t->id] = [
                        'id' => (int) $t->id,
                        'group_id' => (int) $grp['master']->id,
                        'ticket_number' => (string) $t->ticket_number,
                        'reference' => (string) ($t->reference ?? ''),
                        'ref_display' => (string) ($t->reference ?: $t->ticket_number),
                        'title' => (string) ($t->title ?? ''),
                        'description' => (string) ($t->description ?? ''),
                        'source' => (string) ($t->source ?? 'auto'),
                        'source_icon' => $srcMeta['icon'],
                        'source_label' => $srcMeta['label'],
                        'status' => (string) ($t->status ?? 'open'),
                        'status_upper' => strtoupper(str_replace('_', ' ', (string) ($t->status ?? 'open'))),
                        'priority' => (string) ($t->priority ?? 'low'),
                        'priority_label' => ucfirst((string) ($t->priority ?? 'low')),
                        'subsystem' => $t->subsystem ? strtoupper((string) $t->subsystem) : 'Admin Console',
                        'http_status' => (string) ($t->http_status ?: '200'),
                        'occurrence_count' => (int) ($t->occurrence_count ?? 1),
                        'reporter' => (string) ($t->reporter_username ?: ($t->source === 'auto' ? 'Automated System' : 'User')),
                        'assignee' => (string) ($t->assignee_username ?: 'Unassigned'),
                        'assigned_to' => $t->assigned_to ? (string) $t->assigned_to : '',
                        'url' => (string) ($t->url ?? ''),
                        'exception' => $t->exception_class ? class_basename((string) $t->exception_class) : '',
                        'location' => $t->file ? (basename((string) $t->file) . ($t->line ? ':' . $t->line : '')) : '',
                        'created_fmt' => $tCreated ? $tCreated->format('M d, Y h:i A') : '—',
                        'seen_human' => $tSeen ? $tSeen->diffForHumans() : '—',
                        'admin_notes' => (string) ($t->admin_notes ?? ''),
                    ];
                }
            }

            if ($this->selectedId && $this->layoutMode === 'default') {
                $selected = $this->baseQuery()->where('t.id', $this->selectedId)->first();
            }

            $accountTable = $meta['account'];
            $conditionKey = $meta['condition_key'];
            $conditionDetails = $meta['condition_details'];

            $admins = \Illuminate\Support\Facades\Cache::remember('admin.tickets.assignable_admins.v1', 120, static function () use ($accountTable, $conditionKey, $conditionDetails) {
                return \DB::table($accountTable.' as a')
                    ->leftJoin($conditionKey.' as ck', 'a.account_role', '=', 'ck.id')
                    ->leftJoin($conditionDetails.' as cd', 'ck.modifier_key', '=', 'cd.key_id')
                    ->where(function ($q) {
                        $q->where('cd.is_sadm', true)
                            ->orWhere('cd.is_admin', true)
                            ->orWhere('cd.is_developer', true)
                            ->orWhere('cd.can_access_activity_logs', true);
                    })
                    ->where('a.account_active', true)
                    ->orderBy('a.username')
                    ->select('a.id', 'a.username')
                    ->distinct()
                    ->limit(200)
                    ->get();
            });
        }

        $initialSelectedId = $this->selectedId && isset($ticketsClientMap[(int) $this->selectedId])
            ? (int) $this->selectedId
            : (int) (array_key_first($ticketsClientMap) ?? 0);
        $initialTimelineId = $initialSelectedId && isset($ticketsClientMap[$initialSelectedId])
            ? (int) $ticketsClientMap[$initialSelectedId]['group_id']
            : null;

        return [
            'hasTable' => $hasTable,
            'tickets' => $tickets,
            'ticketsClientMap' => $ticketsClientMap,
            'initialSelectedId' => $initialSelectedId ?: null,
            'initialTimelineId' => $initialTimelineId,
            'stats' => $stats,
            'selected' => $selected,
            'admins' => $admins,
        ];
    }
};
?>
<div>

@push('styles')
    @vite('resources/css/admin/activity_logs.css')
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        .miller-container {
            width: 100%;
            max-width: none;
            margin: 0;
            padding: 16px 20px;
            height: calc((100vh / var(--rms-ui-scale, 1)) - 90px);
            display: flex;
            flex-direction: column;
            box-sizing: border-box;
            user-select: none;
            font-family: Inter, system-ui, -apple-system, sans-serif;
        }

        /* Top Header & Actions */
        .m-top-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 12px;
            flex-wrap: wrap;
            gap: 12px;
        }
        .m-top-title {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .m-top-title h1 {
            margin: 0;
            font-size: 1.25rem;
            font-weight: 800;
            color: #0f172a;
            letter-spacing: -0.02em;
        }
        .m-top-title p {
            margin: 2px 0 0 0;
            font-size: 0.8rem;
            color: #64748b;
        }
        .m-top-actions {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }

        /* Quick Filter Source Pills in Top Bar */
        .source-pills-bar {
            display: flex;
            align-items: center;
            gap: 6px;
            flex-wrap: wrap;
        }
        .source-pill-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 5px 12px;
            border-radius: 9999px;
            font-size: 12px;
            font-weight: 600;
            border: 1px solid #cbd5e1;
            background: #ffffff;
            color: #475569;
            cursor: pointer;
            transition: all 0.15s ease;
        }
        .source-pill-btn:hover {
            background: #f1f5f9;
            border-color: #94a3b8;
            color: #0f172a;
        }
        .source-pill-btn.active {
            background: #0284c7;
            border-color: #0284c7;
            color: #ffffff;
        }
        .source-pill-btn .pill-num {
            padding: 1px 6px;
            border-radius: 9999px;
            background: rgba(0, 0, 0, 0.08);
            font-size: 11px;
            font-weight: 700;
        }
        .source-pill-btn.active .pill-num {
            background: rgba(255, 255, 255, 0.25);
            color: #ffffff;
        }

        /* 3-Column Miller Layout (Filters/Categories, Ticket Queue, Inspector) */
        .miller-browser {
            flex: 1 1 auto;
            display: grid;
            grid-template-columns: 240px 1fr 450px;
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 10px 10px 0 0;
            overflow: hidden;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.03);
            min-height: 540px;
        }
        .miller-column {
            border-right: 1px solid #e2e8f0;
            display: flex;
            flex-direction: column;
            background: #ffffff;
            min-height: 0;
            position: relative;
        }
        .miller-column:nth-child(even) {
            background: #fafbfc;
        }

        .m-col-header {
            padding: 11px 14px;
            background: #f8fafc;
            border-bottom: 1px solid #e2e8f0;
            display: flex;
            align-items: center;
            justify-content: space-between;
            font-size: 12px;
            font-weight: 800;
            color: #334155;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }
        .m-col-header span {
            display: flex;
            align-items: center;
            gap: 7px;
        }
        .m-col-search {
            padding: 8px 10px;
            border-bottom: 1px solid #f1f5f9;
            background: #ffffff;
            display: flex;
            gap: 6px;
            align-items: center;
        }
        .m-col-search input {
            width: 100%;
            padding: 6px 10px;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            font-size: 12px;
            outline: none;
            box-sizing: border-box;
            background: #ffffff;
        }
        .m-col-search input:focus {
            border-color: #0284c7;
        }
        .m-col-search select {
            padding: 5px 8px;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            font-size: 11.5px;
            background: #ffffff;
            color: #334155;
            outline: none;
        }

        .m-col-list {
            flex: 1 1 auto;
            overflow-y: auto;
            padding: 4px 0;
        }

        /* Stream / Section Header in Col 1 */
        .m-section-label {
            padding: 8px 14px 4px 14px;
            font-size: 10.5px;
            font-weight: 800;
            color: #94a3b8;
            text-transform: uppercase;
            letter-spacing: 0.06em;
        }

        /* Queue List Items */
        .m-item {
            padding: 10px 14px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            font-size: 13px;
            color: #334155;
            cursor: pointer;
            user-select: none;
            transition: none;
            border-left: 3px solid transparent;
            border-bottom: 1px solid #f1f5f9;
        }
        .m-item:hover {
            background: #f1f5f9;
            color: #0f172a;
        }
        .m-item.active {
            background: #0284c7;
            color: #ffffff;
            border-left-color: #0369a1;
            font-weight: 600;
        }
        .m-item.active .m-item-icon {
            color: #ffffff !important;
        }
        .m-item.active .m-item-badge {
            background: rgba(255, 255, 255, 0.25);
            color: #ffffff;
        }
        .m-item.active .m-item-arrow {
            color: #ffffff;
        }
        .m-item.active .m-item-subtext,
        .m-item.active .m-item-tag {
            color: rgba(255, 255, 255, 0.85);
        }
        .m-item.active .m-forum-footer,
        .m-item.active .m-forum-footer span {
            color: rgba(255, 255, 255, 0.9) !important;
        }
        .m-item-left {
            display: flex;
            align-items: center;
            gap: 10px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            flex: 1;
        }
        .m-item-icon {
            font-size: 13px;
            color: #64748b;
            flex-shrink: 0;
            width: 16px;
            text-align: center;
        }
        .m-item-title {
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            font-size: 13px;
        }
        .m-item-subtext {
            font-size: 11px;
            color: #64748b;
            margin-top: 1px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .m-item-badge {
            font-size: 11px;
            padding: 1px 7px;
            border-radius: 10px;
            background: #e2e8f0;
            color: #475569;
            font-weight: 700;
            flex-shrink: 0;
        }
        .m-item-arrow {
            font-size: 11px;
            color: #94a3b8;
            margin-left: 8px;
            flex-shrink: 0;
        }

        /* Status Dot Indicator */
        .status-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            display: inline-block;
            flex-shrink: 0;
        }
        .status-dot.open { background: #2563eb; }
        .status-dot.in_progress { background: #d97706; }
        .status-dot.notice { background: #06b6d4; }
        .status-dot.resolved { background: #16a34a; }
        .status-dot.closed { background: #64748b; }

        .notice-pill {
            font-size: 10px;
            font-weight: 700;
            padding: 2px 7px;
            border-radius: 4px;
            background: #ecfeff;
            color: #0891b2;
            border: 1px solid #cffafe;
            display: inline-flex;
            align-items: center;
            gap: 4px;
            text-transform: uppercase;
            letter-spacing: 0.03em;
        }

        /* Priority Badge Pills */
        .priority-pill {
            font-size: 10.5px;
            font-weight: 700;
            padding: 2px 7px;
            border-radius: 4px;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            display: inline-flex;
            align-items: center;
            gap: 4px;
            flex-shrink: 0;
        }
        .priority-pill.critical { background: #fef2f2; color: #dc2626; border: 1px solid #fecaca; }
        .priority-pill.high { background: #fff7ed; color: #ea580c; border: 1px solid #fed7aa; }
        .priority-pill.medium { background: #eff6ff; color: #2563eb; border: 1px solid #bfdbfe; }
        .priority-pill.low { background: #f1f5f9; color: #64748b; border: 1px solid #e2e8f0; }

        /* Source Badge Tag */
        .source-tag {
            font-size: 10.5px;
            font-weight: 700;
            padding: 2px 6px;
            border-radius: 4px;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }
        .source-tag.user { background: #e0f2fe; color: #0284c7; }
        .source-tag.auto { background: #fef3c7; color: #d97706; }
        .source-tag.user_auto { background: #f3e8ff; color: #9333ea; }

        /* Tool Buttons */
        .m-tool-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 12px;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            background: #ffffff;
            color: #334155;
            font-size: 12.5px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.15s ease;
        }
        .m-tool-btn:hover {
            background: #f1f5f9;
            color: #0f172a;
            border-color: #94a3b8;
        }
        .m-tool-btn.primary {
            background: #0284c7;
            color: #ffffff;
            border-color: #0284c7;
        }
        .m-tool-btn.primary:hover {
            background: #0369a1;
            border-color: #0369a1;
        }

        /* Inspector Pane (Right Side) */
        .m-inspector {
            background: #ffffff;
            display: flex;
            flex-direction: column;
            padding: 16px 18px;
            overflow-y: auto;
            position: relative;
        }
        .m-inspector-preview {
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
            padding: 12px 0 16px 0;
            border-bottom: 1px solid #e2e8f0;
            margin-bottom: 16px;
        }
        .m-inspector-icon-wrap {
            width: 52px;
            height: 52px;
            border-radius: 12px;
            background: #f1f5f9;
            display: grid;
            place-items: center;
            margin-bottom: 10px;
            color: #0284c7;
            font-size: 24px;
        }
        .m-inspector-title {
            font-size: 15px;
            font-weight: 800;
            color: #0f172a;
            line-height: 1.35;
            margin: 0 0 6px 0;
            word-break: break-word;
        }
        .m-inspector-kind {
            font-size: 11.5px;
            color: #64748b;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }
        .m-inspector-section-title {
            font-size: 11px;
            font-weight: 800;
            color: #94a3b8;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            margin: 14px 0 8px 0;
        }
        .m-inspector-prop {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            font-size: 12px;
            margin-bottom: 8px;
            color: #64748b;
            gap: 12px;
        }
        .m-inspector-prop strong {
            color: #1e293b;
            text-align: right;
            word-break: break-all;
        }
        .m-inspector-pre {
            background: #f8fafc;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            padding: 10px 12px;
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: 11.5px;
            line-height: 1.5;
            color: #1e293b;
            min-height: 80px;
            max-height: 240px;
            overflow-y: auto;
            white-space: pre-wrap;
            word-break: break-word;
            margin: 6px 0 12px 0;
            flex-shrink: 0;
            box-sizing: border-box;
        }
        .m-inspector-pre::-webkit-scrollbar {
            width: 6px;
            height: 6px;
        }
        .m-inspector-pre::-webkit-scrollbar-track {
            background: rgba(0, 0, 0, 0.04);
            border-radius: 4px;
        }
        .m-inspector-pre::-webkit-scrollbar-thumb {
            background: #cbd5e1;
            border-radius: 4px;
        }
        .m-inspector-pre::-webkit-scrollbar-thumb:hover {
            background: #94a3b8;
        }
        .m-copy-diag-btn {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 3px 9px;
            background: #f1f5f9;
            border: 1px solid #cbd5e1;
            border-radius: 5px;
            color: #475569;
            font-size: 11px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.15s ease;
            user-select: none;
            line-height: 1.4;
        }
        .m-copy-diag-btn:hover {
            background: #e2e8f0;
            color: #0f172a;
            border-color: #94a3b8;
        }
        .m-copy-diag-btn.is-copied {
            background: #ecfdf5 !important;
            border-color: #6ee7b7 !important;
            color: #059669 !important;
        }

        /* Triage Form in Inspector */
        .triage-box {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 12px;
            margin-top: 10px;
        }
        .triage-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
        }
        .triage-grid label {
            display: block;
            font-size: 11.5px;
            font-weight: 700;
            color: #475569;
        }
        .triage-grid select,
        .triage-grid textarea {
            width: 100%;
            margin-top: 4px;
            padding: 6px 9px;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            font-size: 12px;
            background: #ffffff;
            color: #1e293b;
            box-sizing: border-box;
            outline: none;
        }
        .triage-grid select:focus,
        .triage-grid textarea:focus {
            border-color: #0284c7;
        }
        .triage-full {
            grid-column: 1 / -1;
        }

        /* Bottom Breadcrumb / Path Bar */
        .miller-path-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            background: #f8fafc;
            border: 1px solid #cbd5e1;
            border-top: none;
            border-radius: 0 0 10px 10px;
            padding: 8px 16px;
            font-size: 12px;
            color: #475569;
            overflow-x: auto;
            white-space: nowrap;
        }
        .miller-path-tag {
            font-weight: 700;
            color: #0f172a;
        }

        /* Mini Pagination in Column 2 */
        .m-col-pagination {
            padding: 8px 12px;
            background: #f8fafc;
            border-top: 1px solid #e2e8f0;
            display: flex;
            align-items: center;
            justify-content: space-between;
            font-size: 11.5px;
            color: #64748b;
        }
        .m-pager-btn {
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 4px;
            padding: 3px 8px;
            font-size: 11.5px;
            color: #334155;
            cursor: pointer;
        }
        .m-pager-btn:hover:not(:disabled) {
            background: #f1f5f9;
            border-color: #94a3b8;
        }
        .m-pager-btn:disabled {
            opacity: 0.45;
            cursor: not-allowed;
        }

        /* Responsive Layout */
        @media (max-width: 1200px) {
            .miller-browser {
                grid-template-columns: 220px 1fr 390px;
            }
        }
        @media (max-width: 992px) {
            .miller-container {
                height: auto;
            }
            .miller-browser {
                display: flex;
                flex-direction: column;
                height: auto;
            }
            .miller-column {
                border-right: none;
                border-bottom: 1px solid #e2e8f0;
                min-height: 260px;
            }
            .m-inspector {
                min-height: 380px;
            }
        }

        /* Dark Mode Overrides (Matching /admin/rdp/brackets) */
        [data-theme="dark"] .miller-browser,
        [data-theme="dark"] .miller-column,
        [data-theme="dark"] .m-inspector {
            background: #1e293b;
            border-color: #334155;
        }
        [data-theme="dark"] .miller-column:nth-child(even) {
            background: #182234;
        }
        [data-theme="dark"] .m-col-header,
        [data-theme="dark"] .m-col-pagination {
            background: #0f172a;
            border-color: #334155;
            color: #f1f5f9;
        }
        [data-theme="dark"] .miller-path-bar {
            background: #0f172a;
            border-color: #334155;
            color: #94a3b8;
        }
        [data-theme="dark"] .m-top-title h1 {
            color: #f8fafc;
        }
        [data-theme="dark"] .m-col-search {
            background: #1e293b;
            border-color: #334155;
        }
        [data-theme="dark"] .m-col-search input,
        [data-theme="dark"] .m-col-search select {
            background: #0f172a;
            border-color: #334155;
            color: #f1f5f9;
        }
        [data-theme="dark"] .source-pill-btn {
            background: #1e293b;
            border-color: #334155;
            color: #cbd5e1;
        }
        [data-theme="dark"] .source-pill-btn:hover {
            background: #334155;
            border-color: #475569;
            color: #f8fafc;
        }
        [data-theme="dark"] .source-pill-btn.active {
            background: #0284c7;
            border-color: #0284c7;
            color: #ffffff;
        }
        [data-theme="dark"] .m-item {
            color: #cbd5e1;
            border-bottom-color: #1e293b;
        }
        [data-theme="dark"] .m-item:hover {
            background: #334155;
            color: #f8fafc;
        }
        [data-theme="dark"] .m-item.active {
            background: #0284c7;
            color: #ffffff;
        }
        [data-theme="dark"] .m-item-badge {
            background: #334155;
            color: #cbd5e1;
        }
        [data-theme="dark"] .m-tool-btn {
            background: #1e293b;
            border-color: #334155;
            color: #e2e8f0;
        }
        [data-theme="dark"] .m-tool-btn:hover {
            background: #0f172a;
        }
        [data-theme="dark"] .m-inspector-title {
            color: #f1f5f9;
        }
        [data-theme="dark"] .m-inspector-icon-wrap {
            background: #0f172a;
        }
        [data-theme="dark"] .m-inspector-preview {
            border-bottom-color: #334155;
        }
        [data-theme="dark"] .m-inspector-prop strong {
            color: #e2e8f0;
        }
        [data-theme="dark"] .m-inspector-pre {
            background: #0f172a;
            border-color: #334155;
            color: #e2e8f0;
        }
        [data-theme="dark"] .m-inspector-pre::-webkit-scrollbar-track {
            background: rgba(255, 255, 255, 0.04);
        }
        [data-theme="dark"] .m-inspector-pre::-webkit-scrollbar-thumb {
            background: #334155;
        }
        [data-theme="dark"] .m-inspector-pre::-webkit-scrollbar-thumb:hover {
            background: #475569;
        }
        [data-theme="dark"] .m-copy-diag-btn {
            background: #1e293b;
            border-color: #334155;
            color: #94a3b8;
        }
        [data-theme="dark"] .m-copy-diag-btn:hover {
            background: #334155;
            color: #f1f5f9;
            border-color: #475569;
        }
        [data-theme="dark"] .m-copy-diag-btn.is-copied {
            background: rgba(16, 185, 129, 0.2) !important;
            border-color: #10b981 !important;
            color: #34d399 !important;
        }
        [data-theme="dark"] .triage-box {
            background: #0f172a;
            border-color: #334155;
        }
        [data-theme="dark"] .triage-grid label {
            color: #94a3b8;
        }
        [data-theme="dark"] .triage-grid select,
        [data-theme="dark"] .triage-grid textarea {
            background: #1e293b;
            border-color: #334155;
            color: #f8fafc;
        }
        [data-theme="dark"] .m-pager-btn {
            background: #1e293b;
            border-color: #334155;
            color: #e2e8f0;
        }
        [data-theme="dark"] .status-dot.notice { background: #22d3ee; }
        [data-theme="dark"] .notice-pill {
            background: rgba(6, 182, 212, 0.16);
            color: #22d3ee;
            border-color: rgba(6, 182, 212, 0.35);
        }
        [data-theme="dark"] .miller-path-tag {
            color: #f1f5f9;
        }

        /* Queue Inline Occurrence Timeline Dropdown */
        .m-queue-entry {
            display: flex;
            flex-direction: column;
            border-bottom: 1px solid #f1f5f9;
        }
        .m-queue-entry .m-item {
            border-bottom: none;
        }
        .m-queue-tl-btn {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            border: 1px solid rgba(148, 163, 184, 0.35);
            background: rgba(248, 250, 252, 0.9);
            color: #475569;
            border-radius: 6px;
            padding: 2px 7px;
            font-size: 10.5px;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.15s ease;
        }
        .m-queue-tl-btn:hover {
            background: #dbeafe;
            color: #003699;
            border-color: #93c5fd;
        }
        .m-queue-tl-btn.is-open {
            background: #003699;
            color: #ffffff;
            border-color: #003699;
        }
        .m-item.active .m-queue-tl-btn {
            background: rgba(255, 255, 255, 0.16);
            color: #ffffff;
            border-color: rgba(255, 255, 255, 0.32);
        }
        .m-item.active .m-queue-tl-btn:hover,
        .m-item.active .m-queue-tl-btn.is-open {
            background: #ffffff;
            color: #003699;
            border-color: #ffffff;
        }
        .m-queue-tl-drawer {
            background: #eff6ff;
            border-top: 2px solid #003699;
            border-bottom: 1px solid #bfdbfe;
            padding: 10px 14px 12px 14px;
            max-height: 260px;
            overflow-y: auto;
        }
        .m-queue-tl-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 8px;
            font-size: 10.5px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #003699;
        }
        /* GitHub-style vertical rail timeline */
        .gh-timeline {
            position: relative;
            display: flex;
            flex-direction: column;
            gap: 0;
            padding-left: 0;
        }
        .gh-tl-row {
            position: relative;
            display: flex;
            align-items: flex-start;
            gap: 10px;
            padding: 7px 0;
        }
        .gh-tl-row::before {
            content: '';
            position: absolute;
            left: 11px;
            top: 0;
            bottom: 0;
            width: 2px;
            background: #93c5fd;
        }
        .gh-tl-row:first-child::before {
            top: 14px;
        }
        .gh-tl-row:last-child::before {
            bottom: calc(100% - 14px);
        }
        .gh-tl-row:only-child::before {
            display: none;
        }
        .gh-tl-node {
            position: relative;
            z-index: 1;
            width: 24px;
            height: 24px;
            border-radius: 50%;
            flex-shrink: 0;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 10px;
            background: #dbeafe;
            color: #003699;
            border: 2px solid #eff6ff;
            box-shadow: 0 0 0 1px #93c5fd;
        }
        .gh-tl-node.is-auto {
            background: #003699;
            color: #ffffff;
            box-shadow: 0 0 0 1px #003699;
        }
        .gh-tl-node.is-user {
            background: #1d4ed8;
            color: #ffffff;
            box-shadow: 0 0 0 1px #1d4ed8;
        }
        .gh-tl-node.is-resolved {
            background: #16a34a;
            color: #ffffff;
            box-shadow: 0 0 0 1px #15803d;
        }
        .gh-tl-content {
            flex: 1;
            min-width: 0;
            display: flex;
            flex-direction: column;
            gap: 2px;
            padding-top: 2px;
        }
        .gh-tl-line {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            flex-wrap: wrap;
        }
        .gh-tl-summary {
            font-size: 11.5px;
            color: #1e3a5f;
            display: inline-flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 5px;
            line-height: 1.35;
        }
        .gh-tl-actor {
            font-weight: 700;
            color: #002870;
        }
        .gh-tl-pill {
            font-size: 10px;
            font-weight: 600;
            padding: 0 7px;
            line-height: 17px;
            border-radius: 99px;
            border: 1px solid #93c5fd;
            background: #dbeafe;
            color: #003699;
        }
        .gh-tl-pill.is-user {
            border-color: #93c5fd;
            background: #e0e7ff;
            color: #1e40af;
        }
        .gh-tl-pill.is-resolved {
            border-color: #86efac;
            background: rgba(22, 163, 74, 0.12);
            color: #15803d;
        }
        .gh-tl-right {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            flex-shrink: 0;
            font-size: 10.5px;
            color: #475569;
        }
        .gh-tl-sha {
            font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
            font-size: 10.5px;
            color: #003699;
            background: #dbeafe;
            border: 1px solid #bfdbfe;
            padding: 1px 6px;
            border-radius: 5px;
        }
        .gh-tl-sub {
            font-size: 10.5px;
            color: #3b5998;
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }

        [data-theme="dark"] .m-queue-entry {
            border-bottom-color: #1e293b;
        }
        [data-theme="dark"] .m-queue-tl-btn {
            background: #1e293b;
            color: #cbd5e1;
            border-color: #334155;
        }
        [data-theme="dark"] .m-queue-tl-btn:hover,
        [data-theme="dark"] .m-queue-tl-btn.is-open {
            background: #003699;
            color: #ffffff;
            border-color: #3b82f6;
        }
        [data-theme="dark"] .m-queue-tl-drawer {
            background: #0d1b36;
            border-top-color: #1d4ed8;
            border-bottom-color: #1e3a6e;
        }
        [data-theme="dark"] .m-queue-tl-header {
            color: #93c5fd;
        }
        [data-theme="dark"] .gh-tl-row::before {
            background: #1e3a8a;
        }
        [data-theme="dark"] .gh-tl-node {
            border-color: #0d1b36;
            background: #172554;
            color: #93c5fd;
            box-shadow: 0 0 0 1px #1d4ed8;
        }
        [data-theme="dark"] .gh-tl-node.is-auto {
            background: #003699;
            color: #ffffff;
            box-shadow: 0 0 0 1px #3b82f6;
        }
        [data-theme="dark"] .gh-tl-node.is-user {
            background: #2563eb;
            color: #ffffff;
            box-shadow: 0 0 0 1px #60a5fa;
        }
        [data-theme="dark"] .gh-tl-node.is-resolved {
            background: #238636;
            color: #ffffff;
            box-shadow: 0 0 0 1px #2ea043;
        }
        [data-theme="dark"] .gh-tl-actor {
            color: #e0f2fe;
        }
        [data-theme="dark"] .gh-tl-summary,
        [data-theme="dark"] .gh-tl-right,
        [data-theme="dark"] .gh-tl-sub {
            color: #93c5fd;
        }
        [data-theme="dark"] .gh-tl-pill {
            border-color: rgba(96, 165, 250, 0.45);
            background: rgba(37, 99, 235, 0.22);
            color: #bfdbfe;
        }
        [data-theme="dark"] .gh-tl-pill.is-user {
            border-color: rgba(129, 140, 248, 0.45);
            background: rgba(79, 70, 229, 0.22);
            color: #c7d2fe;
        }
        [data-theme="dark"] .gh-tl-pill.is-resolved {
            border-color: rgba(63, 185, 80, 0.45);
            background: rgba(63, 185, 80, 0.16);
            color: #56d364;
        }
        [data-theme="dark"] .gh-tl-sha {
            background: #172554;
            border-color: #1e40af;
            color: #bfdbfe;
        }
    </style>
@endpush

<div class="miller-container">
    {{-- Top Title & Quick Filters Bar --}}
    <div class="m-top-bar">
        <div class="m-top-title">
            <i class="fa-solid fa-ticket-simple" style="font-size: 24px; color: #0284c7;"></i>
            <div>
                <h1>Error Tracking & Tickets</h1>
                <p>Triage auto-captured system exceptions and user-submitted incident reports.</p>
            </div>
            </div>

        <div class="m-top-actions">
            <button type="button" class="m-tool-btn" wire:click="exportCsv" wire:loading.attr="disabled" title="Export tickets as CSV">
                <i class="fa-solid fa-file-csv" wire:loading.remove wire:target="exportCsv"></i>
                <i class="fa-solid fa-spinner fa-spin" wire:loading wire:target="exportCsv"></i>
                <span>Export CSV</span>
            </button>
        </div>
    </div>

    {{-- Alert Messages --}}
    @if($successMessage)
        <div role="status" style="margin-bottom: 10px; padding: 9px 14px; border: 1px solid #bbf7d0; border-radius: 8px; background: #f0fdf4; color: #15803d; font-size: 12.5px; font-weight: 600; display: flex; align-items: center; justify-content: space-between;">
            <div><i class="fa-solid fa-circle-check" style="margin-right: 8px;"></i> {{ $successMessage }}</div>
            <button type="button" wire:click="clearMessages" style="background: none; border: none; color: #15803d; cursor: pointer; font-size: 16px;">&times;</button>
        </div>
    @endif

    @if($errorMessage)
        <div role="alert" style="margin-bottom: 10px; padding: 9px 14px; border: 1px solid #fecaca; border-radius: 8px; background: #fef2f2; color: #b91c1c; font-size: 12.5px; font-weight: 600; display: flex; align-items: center; justify-content: space-between;">
            <div><i class="fa-solid fa-triangle-exclamation" style="margin-right: 8px;"></i> {{ $errorMessage }}</div>
            <button type="button" wire:click="clearMessages" style="background: none; border: none; color: #b91c1c; cursor: pointer; font-size: 16px;">&times;</button>
        </div>
    @endif

    @if(!$hasTable)
        <div class="miller-browser" style="display: flex; align-items: center; justify-content: center; padding: 40px; text-align: center;">
            <div>
                <i class="fa-solid fa-database" style="font-size: 40px; color: #94a3b8; margin-bottom: 12px; display: block;"></i>
                <h3 style="margin: 0 0 6px 0; color: #334155;">Tickets Table Not Ready</h3>
                <p style="color: #64748b; font-size: 13px;">Please run migrations to create the <code>sys_error_tickets</code> table, then reload.</p>
            </div>
        </div>
    @else
        <div
            style="display: flex; flex-direction: column; flex: 1; min-height: 0;"
            wire:key="tickets-workspace-{{ md5(json_encode(array_keys($ticketsClientMap)) . '|' . $tickets->currentPage() . '|' . $statusFilter . '|' . $priorityFilter . '|' . $sourceFilter . '|' . $search) }}"
            x-data="{
                ticketsMap: @js($ticketsClientMap),
                selectedId: @json($initialSelectedId),
                openTimelineId: @json($initialTimelineId),
                selectedEventKey: null,
                selectedEvent: null,
                editStatus: '',
                editPriority: '',
                editAssignedTo: '',
                editAdminNotes: '',
                copied: false,
                saving: false,
                get selected() {
                    return this.selectedId ? (this.ticketsMap[this.selectedId] || null) : null;
                },
                syncFormFromSelected() {
                    const t = this.selected;
                    if (!t) {
                        this.editStatus = 'open';
                        this.editPriority = 'low';
                        this.editAssignedTo = '';
                        this.editAdminNotes = '';
                        return;
                    }
                    this.editStatus = t.status || 'open';
                    this.editPriority = t.priority || 'low';
                    this.editAssignedTo = t.assigned_to || '';
                    this.editAdminNotes = t.admin_notes || '';
                    this.copied = false;
                },
                init() {
                    this.syncFormFromSelected();
                },
                selectLocal(id, groupId = null) {
                    this.selectedId = id;
                    const t = this.ticketsMap[id];
                    this.openTimelineId = groupId ?? (t ? t.group_id : id);
                    this.selectedEventKey = null;
                    this.selectedEvent = null;
                    this.syncFormFromSelected();
                },
                selectOccurrence(id, groupId, eventKey, eventData) {
                    this.selectedId = id;
                    const t = this.ticketsMap[id];
                    this.openTimelineId = groupId ?? (t ? t.group_id : id);
                    this.selectedEventKey = eventKey;
                    this.selectedEvent = eventData || null;
                    this.syncFormFromSelected();
                },
                async saveLocal() {
                    if (!this.selectedId || this.saving) return;
                    this.saving = true;
                    try {
                        await $wire.saveTicketClient(
                            this.selectedId,
                            this.editStatus,
                            this.editPriority,
                            this.editAssignedTo,
                            this.editAdminNotes
                        );
                    } finally {
                        this.saving = false;
                    }
                }
            }"
        >
        {{-- 3-Column Miller Browser --}}
        <div class="miller-browser">
            {{-- ========================================================
                 COLUMN 1: QUEUES & CATEGORIES
                 ======================================================== --}}
            <div class="miller-column">
                <div class="m-col-header">
                    <span><i class="fa-solid fa-folder-tree"></i> 1. Queues</span>
                    <span class="m-item-badge">{{ $stats['total'] }}</span>
                </div>

                @php
                    $initialCategoryKey = $sourceFilter === 'user' ? 'source_user'
                        : ($sourceFilter === 'auto' ? 'source_auto'
                        : ($sourceFilter === 'user_auto' ? 'source_user_auto'
                        : ($priorityFilter === 'critical' ? 'critical'
                        : ($statusFilter === 'open' ? 'open'
                        : ($statusFilter === 'in_progress' ? 'in_progress'
                        : ($statusFilter === 'notice' ? 'notice'
                        : ($statusFilter === 'resolved' ? 'resolved'
                        : ($statusFilter === 'closed' ? 'closed' : 'all'))))))));
                @endphp
                <div class="m-col-list" x-data="{ activeCat: @js($initialCategoryKey) }">
                    {{-- Status Queues --}}
                    <div class="m-section-label">By Status</div>

                    <div class="m-item {{ $initialCategoryKey === 'all' ? 'active' : '' }}"
                         :class="{ 'active': activeCat === 'all' }"
                         @click="activeCat = 'all'"
                         wire:click="setCategoryFilter('', '', '')">
                        <div class="m-item-left">
                            <i class="fa-solid fa-inbox m-item-icon"></i>
                            <span class="m-item-title">All Tickets</span>
            </div>
                        <span class="m-item-badge">{{ $stats['total'] }}</span>
                </div>

                    <div class="m-item {{ $initialCategoryKey === 'open' ? 'active' : '' }}"
                         :class="{ 'active': activeCat === 'open' }"
                         @click="activeCat = 'open'"
                         wire:click="setCategoryFilter('open', '', '')">
                        <div class="m-item-left">
                            <span class="status-dot open" style="margin-right: 2px;"></span>
                            <span class="m-item-title">Open Tickets</span>
            </div>
                        <span class="m-item-badge">{{ $stats['open'] }}</span>
                </div>

                    <div class="m-item {{ $initialCategoryKey === 'in_progress' ? 'active' : '' }}"
                         :class="{ 'active': activeCat === 'in_progress' }"
                         @click="activeCat = 'in_progress'"
                         wire:click="setCategoryFilter('in_progress', '', '')">
                        <div class="m-item-left">
                            <span class="status-dot in_progress" style="margin-right: 2px;"></span>
                            <span class="m-item-title">In Progress</span>
            </div>
                        <span class="m-item-badge">{{ $stats['in_progress'] }}</span>
                </div>

                    <div class="m-item {{ $initialCategoryKey === 'notice' ? 'active' : '' }}"
                         :class="{ 'active': activeCat === 'notice' }"
                         @click="activeCat = 'notice'"
                         wire:click="setCategoryFilter('notice', '', '')">
                        <div class="m-item-left">
                            <span class="status-dot notice" style="margin-right: 2px;"></span>
                            <span class="m-item-title">Notice (Gentle Notice)</span>
            </div>
                        <span class="m-item-badge" style="{{ $stats['notice'] > 0 ? 'background: #ecfeff; color: #0891b2;' : '' }}">{{ $stats['notice'] }}</span>
        </div>

                    <div class="m-item {{ $initialCategoryKey === 'resolved' ? 'active' : '' }}"
                         :class="{ 'active': activeCat === 'resolved' }"
                         @click="activeCat = 'resolved'"
                         wire:click="setCategoryFilter('resolved', '', '')">
                        <div class="m-item-left">
                            <span class="status-dot resolved" style="margin-right: 2px;"></span>
                            <span class="m-item-title">Resolved</span>
                        </div>
                        <span class="m-item-badge">{{ $stats['resolved'] }}</span>
                    </div>

                    <div class="m-item {{ $initialCategoryKey === 'closed' ? 'active' : '' }}"
                         :class="{ 'active': activeCat === 'closed' }"
                         @click="activeCat = 'closed'"
                         wire:click="setCategoryFilter('closed', '', '')">
                        <div class="m-item-left">
                            <span class="status-dot closed" style="margin-right: 2px;"></span>
                            <span class="m-item-title">Closed</span>
                        </div>
                        <span class="m-item-badge">{{ $stats['closed'] }}</span>
                    </div>

                    <div class="m-item {{ $initialCategoryKey === 'critical' ? 'active' : '' }}"
                         :class="{ 'active': activeCat === 'critical' }"
                         @click="activeCat = 'critical'"
                         wire:click="setCategoryFilter('open', 'critical', '')">
                        <div class="m-item-left">
                            <i class="fa-solid fa-bolt m-item-icon" style="color: #dc2626;"></i>
                            <span class="m-item-title">Critical Open</span>
                        </div>
                        <span class="m-item-badge" style="background: #fef2f2; color: #dc2626;">{{ $stats['critical'] }}</span>
                    </div>

                    {{-- Source Divisions --}}
                    <div class="m-section-label" style="margin-top: 10px;">By Origin</div>

                    <div class="m-item {{ $initialCategoryKey === 'source_user' ? 'active' : '' }}"
                         :class="{ 'active': activeCat === 'source_user' }"
                         @click="activeCat = 'source_user'"
                         wire:click="setCategoryFilter('', '', 'user')">
                        <div class="m-item-left">
                            <i class="fa-solid fa-user-pen m-item-icon" style="color: #0284c7;"></i>
                            <span class="m-item-title">User Added</span>
                        </div>
                        <span class="m-item-badge">{{ $stats['source_user'] }}</span>
                    </div>

                    <div class="m-item {{ $initialCategoryKey === 'source_auto' ? 'active' : '' }}"
                         :class="{ 'active': activeCat === 'source_auto' }"
                         @click="activeCat = 'source_auto'"
                         wire:click="setCategoryFilter('', '', 'auto')">
                        <div class="m-item-left">
                            <i class="fa-solid fa-robot m-item-icon" style="color: #d97706;"></i>
                            <span class="m-item-title">Auto Detected</span>
                        </div>
                        <span class="m-item-badge">{{ $stats['source_auto'] }}</span>
                    </div>

                    <div class="m-item {{ $initialCategoryKey === 'source_user_auto' ? 'active' : '' }}"
                         :class="{ 'active': activeCat === 'source_user_auto' }"
                         @click="activeCat = 'source_user_auto'"
                         wire:click="setCategoryFilter('', '', 'user_auto')">
                        <div class="m-item-left">
                            <i class="fa-solid fa-wand-magic-sparkles m-item-icon" style="color: #9333ea;"></i>
                            <span class="m-item-title">User Added | Auto</span>
                        </div>
                        <span class="m-item-badge">{{ $stats['source_user_auto'] }}</span>
                    </div>
                </div>
            </div>

            {{-- ========================================================
                 COLUMN 2: TICKET QUEUE LIST
                 ======================================================== --}}
            <div class="miller-column">
                <div class="m-col-header">
                    <span><i class="fa-solid fa-list-check"></i> 2. Ticket Queue</span>
                    <span class="m-item-badge">{{ $tickets->total() }}</span>
                </div>

                {{-- Live Search & Inline Dropdowns --}}
                <div class="m-col-search">
                    <input type="text"
                           wire:model.live.debounce.300ms="search"
                           placeholder="Search ticket, ref, title, URL, reporter...">

                    <select wire:model.live="statusFilter" title="Filter by status">
                        <option value="">Status: All</option>
                        <option value="open">Open</option>
                        <option value="in_progress">In Progress</option>
                        <option value="notice">Notice</option>
                        <option value="resolved">Resolved</option>
                        <option value="closed">Closed</option>
                    </select>

                    <select wire:model.live="priorityFilter" title="Filter by priority">
                        <option value="">Priority: All</option>
                        <option value="critical">Critical</option>
                        <option value="high">High</option>
                        <option value="medium">Medium</option>
                        <option value="low">Low</option>
                    </select>
                </div>

                <div class="m-col-list" wire:loading.style="opacity: 0.5; pointer-events: none;" wire:target="setCategoryFilter,statusFilter,priorityFilter,search,previousPage,nextPage,gotoPage">
                    @forelse($tickets as $grp)
                        @php
                            $t = $grp['master'];
                            $groupId = (int) $t->id;
                            $memberIds = $grp['member_ids'];
                            $ticketCount = (int) $grp['ticket_count'];
                            $totalHits = (int) $grp['total_hits'];
                            $rowTimeline = $grp['timeline'];
                            $seen = $t->last_seen_at ? \Carbon\Carbon::parse($t->last_seen_at) : ($t->created_at ? \Carbon\Carbon::parse($t->created_at) : null);
                            $urlPath = $t->url ? (parse_url($t->url, PHP_URL_PATH) ?: $t->url) : null;
                        @endphp
                        <div class="m-queue-entry" wire:key="queue-group-{{ $grp['group_key'] }}">
                            <div class="m-item"
                                 :class="{ 'active': @js($memberIds).includes(selectedId) }"
                                 @click="selectLocal({{ $groupId }}, {{ $groupId }})"
                                 style="flex-direction: column; align-items: stretch; gap: 6px; padding: 12px 14px;">
                                {{-- Forum Tags Row --}}
                                <div style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
                                    <span class="status-dot {{ $t->status }}" title="Status: {{ $t->status }}"></span>

                                    @if($t->subsystem)
                                        <span style="font-size: 10px; font-weight: 800; padding: 1px 6px; border-radius: 4px; background: rgba(59, 130, 246, 0.12); color: #2563eb; text-transform: uppercase;">
                                            [{{ $t->subsystem }}]
                                        </span>
                                    @endif

                                    @if($t->http_status)
                                        <span style="font-size: 10px; font-weight: 700; padding: 1px 5px; border-radius: 4px; background: #fee2e2; color: #dc2626;">
                                            {{ $t->http_status }}
                                        </span>
                                    @endif

                                    <span class="source-tag {{ $t->source }}" style="font-size: 10px; padding: 1px 6px;">
                                        @if($t->source === 'user')
                                            <i class="fa-solid fa-user-pen" style="font-size: 9px;"></i> User
                                        @elseif($t->source === 'user_auto')
                                            <i class="fa-solid fa-wand-magic-sparkles" style="font-size: 9px;"></i> User | Auto
                                        @else
                                            <i class="fa-solid fa-robot" style="font-size: 9px;"></i> Auto
                                        @endif
                                    </span>

                                    @if($ticketCount > 1)
                                        <span style="font-size: 10px; font-weight: 700; padding: 1px 6px; border-radius: 99px; background: rgba(0, 54, 153, 0.12); color: #003699;" title="{{ $ticketCount }} tickets grouped under this same error">
                                            {{ $ticketCount }} codes
                                        </span>
                                    @endif

                                    <span class="priority-pill {{ $t->priority }}" style="margin-left: auto; font-size: 9.5px; padding: 1px 6px;">
                                        {{ $t->priority }}
                                    </span>
                                </div>

                                {{-- Forum Post Header / Page Target --}}
                                <div>
                                    <strong class="m-item-title" style="font-size: 13px; font-weight: 700; line-height: 1.35; display: block;">
                                        @if($urlPath)
                                            {{ $urlPath }}
                                        @else
                                            {{ $t->ticket_number }}
                                        @endif
                                    </strong>
                                    <div class="m-item-subtext" style="font-size: 11.5px; margin-top: 2px; line-height: 1.4;" title="{{ $t->title }}">
                                        {{ $t->title }}
                                    </div>
                                </div>

                                {{-- Forum Post Footer: Clustered Hits, Latest Code, Reporter, Time, Timeline Toggle --}}
                                <div class="m-forum-footer" style="display: flex; align-items: center; justify-content: space-between; margin-top: 2px; font-size: 11px; color: #64748b; border-top: 1px dashed rgba(226, 232, 240, 0.6); padding-top: 5px; gap: 8px;">
                                    <div style="display: flex; align-items: center; gap: 8px;">
                                        <span title="Total clustered occurrences across {{ $ticketCount }} ticket(s)" style="display: inline-flex; align-items: center; gap: 4px; font-weight: 700; color: #0284c7;">
                                            <i class="fa-regular fa-comment-dots"></i> {{ $totalHits }}
                                        </span>
                                        <span title="Latest Ticket Code" style="font-family: monospace; font-size: 10.5px; opacity: 0.85;">
                                            {{ $t->ticket_number }}@if($ticketCount > 1) <span style="opacity: 0.75;">+{{ $ticketCount - 1 }}</span>@endif
                                        </span>
                                    </div>
                                    <div style="display: flex; align-items: center; gap: 8px;">
                                        <span title="Reporter" style="display: inline-flex; align-items: center; gap: 4px; max-width: 90px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                                            <i class="fa-regular fa-user" style="font-size: 10px;"></i> {{ $t->reporter_username ?? 'daemon' }}
                                        </span>
                                        @if($seen)
                                            <span style="opacity: 0.75; font-size: 10.5px;">
                                                {{ $seen->diffForHumans(short: true) }}
                                            </span>
                                        @endif
                                        @if(!empty($rowTimeline))
                                            <button
                                                type="button"
                                                class="m-queue-tl-btn"
                                                :class="{ 'is-open': openTimelineId === {{ $groupId }} }"
                                                @click.stop="openTimelineId = (openTimelineId === {{ $groupId }} ? null : {{ $groupId }})"
                                                :title="openTimelineId === {{ $groupId }} ? 'Hide Occurrence Timeline' : 'Show Occurrence Timeline ({{ count($rowTimeline) }})'"
                                            >
                                                <i class="fa-solid fa-clock-rotate-left" style="font-size: 9.5px;"></i>
                                                <span>{{ count($rowTimeline) }}</span>
                                                <i class="fa-solid fa-chevron-down" style="font-size: 9px; transition: transform 0.15s;" :style="openTimelineId === {{ $groupId }} ? 'transform: rotate(180deg);' : ''"></i>
                                            </button>
                                        @endif
                                    </div>
                                </div>
                            </div>

                            {{-- Inline Expandable GitHub-Style Occurrence Timeline Drawer (All Grouped Codes) --}}
                            @if(!empty($rowTimeline))
                                <div class="m-queue-tl-drawer" x-show="openTimelineId === {{ $groupId }}" x-cloak @click.stop>
                                    <div class="m-queue-tl-header">
                                        <span><i class="fa-solid fa-code-commit" style="color: #003699; margin-right: 4px;"></i> Occurrence Timeline @if($ticketCount > 1)&middot; {{ $ticketCount }} grouped codes @endif</span>
                                        <span>{{ count($rowTimeline) }} {{ \Illuminate\Support\Str::plural('event', count($rowTimeline)) }}</span>
                                    </div>
                                    <div class="gh-timeline">
                                        @foreach($rowTimeline as $evIdx => $ev)
                                            @php
                                                $nodeClass = $ev['source'] === 'user' ? 'is-user' : ($ev['source'] === 'resolved' ? 'is-resolved' : 'is-auto');
                                                $verb = $ev['source'] === 'resolved'
                                                    ? 'resolved this ticket'
                                                    : ($ev['source'] === 'user' ? 'submitted report' : 'triggered error');
                                                $evTicketId = (int) ($ev['ticket_id'] ?? $groupId);
                                                $evKey = $groupId . ':' . $evIdx;
                                                $evPayload = [
                                                    'ref' => (string) ($ev['ref'] ?? ''),
                                                    'label' => (string) ($ev['label'] ?? ''),
                                                    'user' => (string) ($ev['user'] ?? ''),
                                                    'url' => (string) ($ev['url'] ?? ''),
                                                    'note' => (string) ($ev['note'] ?? ''),
                                                    'at_fmt' => $ev['at']->format('M d, Y h:i:s A'),
                                                    'at_human' => $ev['at']->diffForHumans(),
                                                ];
                                            @endphp
                                            <div
                                                class="gh-tl-row"
                                                @click="selectOccurrence({{ $evTicketId }}, {{ $groupId }}, {{ \Illuminate\Support\Js::from($evKey) }}, {{ \Illuminate\Support\Js::from($evPayload) }})"
                                                style="cursor: pointer; border-radius: 8px; padding-left: 4px; padding-right: 6px; transition: background 0.15s;"
                                                :style="selectedEventKey === {{ \Illuminate\Support\Js::from($evKey) }} ? 'background: rgba(0, 54, 153, 0.10); outline: 1px solid rgba(0, 54, 153, 0.25);' : ''"
                                                title="Click to inspect {{ $ev['ref'] ?? '' }} in the right panel"
                                            >
                                                <span class="gh-tl-node {{ $nodeClass }}">
                                                    @if($ev['source'] === 'resolved')
                                                        <i class="fa-solid fa-check"></i>
                                                    @elseif($ev['source'] === 'user')
                                                        <i class="fa-solid fa-user-pen"></i>
                                                    @else
                                                        <i class="fa-solid fa-code-commit"></i>
                                                    @endif
                                                </span>
                                                <div class="gh-tl-content">
                                                    <div class="gh-tl-line">
                                                        <div class="gh-tl-summary">
                                                            <span class="gh-tl-actor">{{ $ev['user'] }}</span>
                                                            <span>{{ $verb }}</span>
                                                            <span class="gh-tl-pill {{ $nodeClass }}">{{ $ev['label'] }}</span>
                                                            <span title="{{ $ev['at']->format('M d, Y h:i:s A') }}">{{ $ev['at']->diffForHumans() }}</span>
                                                        </div>
                                                        <div class="gh-tl-right">
                                                            @if(!empty($ev['ref']))
                                                                <span class="gh-tl-sha" :style="selectedEventKey === {{ \Illuminate\Support\Js::from($evKey) }} ? 'background: #003699; color: #ffffff; border-color: #003699;' : ''">{{ $ev['ref'] }}</span>
                                                            @endif
                                                        </div>
                                                    </div>
                                                    <div class="gh-tl-sub">
                                                        <span><i class="fa-regular fa-clock" style="margin-right: 3px;"></i>{{ $ev['at']->format('M d, Y · h:i:s A') }}</span>
                                                        @if(!empty($ev['url']))
                                                            <span style="word-break: break-all;">{{ $ev['url'] }}</span>
                                                        @endif
                                                    </div>
                                                    @if(!empty($ev['note']))
                                                        <div style="font-size: 11px; color: #334155; font-style: italic; margin-top: 2px;">"{{ $ev['note'] }}"</div>
                                                    @endif
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            @endif
                        </div>
                    @empty
                        <div style="padding: 32px 16px; text-align: center; color: #94a3b8; font-size: 13px;">
                            <i class="fa-solid fa-ticket-simple" style="font-size: 28px; margin-bottom: 10px; display: block; opacity: 0.5;"></i>
                            No tickets match the current criteria.
                                    </div>
                        @endforelse
            </div>

                {{-- Column Pagination Footer --}}
            @if($tickets->hasPages())
                    <div class="m-col-pagination">
                        <span>Page {{ $tickets->currentPage() }} of {{ $tickets->lastPage() }}</span>
                        <div style="display: flex; gap: 4px;">
                            <button type="button" class="m-pager-btn" wire:click="previousPage" @disabled($tickets->onFirstPage())>
                                <i class="fa-solid fa-chevron-left"></i>
                            </button>
                            <button type="button" class="m-pager-btn" wire:click="nextPage" @disabled(!$tickets->hasMorePages())>
                                <i class="fa-solid fa-chevron-right"></i>
                            </button>
                    </div>
                    </div>
                        @endif
            </div>

            {{-- ========================================================
                 COLUMN 3: INSPECTOR PANE (100% CLIENT-SIDE INSTANT SWITCH)
                 ======================================================== --}}
            <div class="m-inspector">
                <template x-if="selected">
                    <div style="display: flex; flex-direction: column; flex: 1;">
                        {{-- Top Inspector Preview Header --}}
                        <div class="m-inspector-preview">
                            <div class="m-inspector-icon-wrap">
                                <i class="fa-solid fa-ticket-simple"></i>
                            </div>
                            <div class="m-inspector-title" x-text="selected.ticket_number"></div>
                            <div class="m-inspector-kind" style="margin-bottom: 8px;" x-text="selected.title"></div>
                            <div style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap; justify-content: center;">
                                <span class="source-tag" :class="selected.source" style="padding: 3px 8px; font-size: 11px;">
                                    <i class="fa-solid" :class="selected.source_icon"></i>
                                    <span x-text="selected.source_label"></span>
                                </span>
                                <span class="priority-pill" :class="selected.priority" style="padding: 3px 8px; font-size: 11px;" x-text="selected.priority_label"></span>
                                <template x-if="selected.status === 'notice'">
                                    <span class="notice-pill" style="padding: 3px 8px; font-size: 11px;">
                                        <i class="fa-solid fa-circle-info"></i> NOTICE (GENTLE NOTICE)
                                    </span>
                                </template>
                                <template x-if="selected.status !== 'notice'">
                                    <span class="priority-pill" style="background: #f1f5f9; color: #475569; border: 1px solid #cbd5e1; padding: 3px 8px; font-size: 11px;" x-text="selected.status_upper"></span>
                                </template>
                            </div>
                        </div>

                        {{-- Properties Sheet --}}
                        <div class="m-inspector-section-title">Ticket Properties</div>

                        <div class="m-inspector-prop">
                            <span>Reference Code</span>
                            <strong><code x-text="(selectedEvent && selectedEvent.ref) ? selectedEvent.ref : selected.ref_display"></code></strong>
                        </div>

                        <div class="m-inspector-prop" x-show="selectedEvent" x-cloak>
                            <span>Selected Event</span>
                            <strong style="color: #003699; font-size: 11px;" x-text="selectedEvent ? (selectedEvent.label + ' · ' + selectedEvent.at_fmt) : ''"></strong>
                        </div>

                        <div class="m-inspector-prop">
                            <span>Subsystem</span>
                            <strong x-text="selected.subsystem"></strong>
                        </div>

                        <div class="m-inspector-prop">
                            <span>HTTP Status</span>
                            <strong x-text="selected.http_status"></strong>
                        </div>

                        <div class="m-inspector-prop">
                            <span>Occurrences</span>
                            <strong x-text="selected.occurrence_count + '×'"></strong>
                        </div>

                        <div class="m-inspector-prop">
                            <span>Reporter</span>
                            <strong x-text="(selectedEvent && selectedEvent.user) ? selectedEvent.user : selected.reporter"></strong>
                        </div>

                        <div class="m-inspector-prop">
                            <span>Assignee</span>
                            <strong x-text="selected.assignee"></strong>
                        </div>

                        <div class="m-inspector-prop" x-show="(selectedEvent && selectedEvent.url) || selected.url">
                            <span>Request URL</span>
                            <strong style="max-width: 220px; font-size: 11px;" x-text="(selectedEvent && selectedEvent.url) ? selectedEvent.url : selected.url"></strong>
                        </div>

                        <div class="m-inspector-prop" x-show="selected.exception">
                            <span>Exception</span>
                            <strong style="max-width: 220px; font-size: 11px;" x-text="selected.exception"></strong>
                        </div>

                        <div class="m-inspector-prop" x-show="selected.location">
                            <span>Location</span>
                            <strong style="max-width: 220px; font-size: 11px;" x-text="selected.location"></strong>
                        </div>

                        <div class="m-inspector-prop">
                            <span>First Created</span>
                            <strong x-text="selected.created_fmt"></strong>
                        </div>

                        <div class="m-inspector-prop">
                            <span>Last Seen</span>
                            <strong x-text="selected.seen_human"></strong>
                        </div>

                        {{-- Diagnostics / Description Box --}}
                        <div x-show="selected.description" style="margin-top: 14px; margin-bottom: 12px; flex-shrink: 0;">
                            <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 6px;">
                                <div class="m-inspector-section-title" style="margin: 0;">Diagnostics &amp; User Notes</div>
                                <button
                                    type="button"
                                    class="m-copy-diag-btn"
                                    :class="copied ? 'is-copied' : ''"
                                    @click="
                                        const text = selected?.description || '';
                                        const onCopied = () => { copied = true; setTimeout(() => copied = false, 2000); };
                                        if (navigator.clipboard && window.isSecureContext) {
                                            navigator.clipboard.writeText(text).then(onCopied).catch(() => {
                                                const ta = document.createElement('textarea');
                                                ta.value = text;
                                                ta.style.position = 'fixed';
                                                ta.style.left = '-9999px';
                                                document.body.appendChild(ta);
                                                ta.select();
                                                document.execCommand('copy');
                                                document.body.removeChild(ta);
                                                onCopied();
                                            });
                                        } else {
                                            const ta = document.createElement('textarea');
                                            ta.value = text;
                                            ta.style.position = 'fixed';
                                            ta.style.left = '-9999px';
                                            document.body.appendChild(ta);
                                            ta.select();
                                            document.execCommand('copy');
                                            document.body.removeChild(ta);
                                            onCopied();
                                        }
                                    "
                                    title="Copy diagnostics to clipboard"
                                >
                                    <i :class="copied ? 'fa-solid fa-check' : 'fa-regular fa-copy'"></i>
                                    <span x-text="copied ? 'Copied!' : 'Copy'">Copy</span>
                                </button>
                            </div>
                            <div class="m-inspector-pre" x-text="selected.description"></div>
                        </div>

                        {{-- Notice Explanatory Banner --}}
                        <div x-show="selected.status === 'notice'" style="margin-top: 12px; margin-bottom: 8px; padding: 10px 14px; background: #ecfeff; border: 1px solid #a5f3fc; border-radius: 8px; font-size: 12px; color: #0e7490; display: flex; align-items: flex-start; gap: 8px;">
                            <i class="fa-solid fa-circle-info" style="font-size: 14px; margin-top: 2px; color: #0891b2; flex-shrink: 0;"></i>
                            <div>
                                <strong style="color: #0891b2;">Gentle Notice:</strong> This ticket is logged as a notice (slow internet / connection timeout). It does not require technical debugging or code fixes.
                            </div>
                        </div>

                        {{-- Inline Triage Form --}}
                        <div class="m-inspector-section-title" style="margin-top: 14px;">Triage &amp; Resolution</div>

                        <div class="triage-box">
                            <div class="triage-grid">
                                <label>
                                    Status
                                    <select x-model="editStatus">
                                        <option value="open">Open</option>
                                        <option value="in_progress">In Progress</option>
                                        <option value="notice">Notice (Gentle Notice - No Action Required)</option>
                                        <option value="resolved">Resolved</option>
                                        <option value="closed">Closed</option>
                                    </select>
                                </label>

                                <label>
                                    Priority
                                    <select x-model="editPriority">
                                        <option value="low">Low</option>
                                        <option value="medium">Medium</option>
                                        <option value="high">High</option>
                                        <option value="critical">Critical</option>
                                    </select>
                                </label>

                                <label class="triage-full">
                                    Assigned Admin
                                    <select x-model="editAssignedTo">
                                        <option value="">Unassigned</option>
                                        @foreach($admins as $admin)
                                            <option value="{{ $admin->id }}">{{ $admin->username }}</option>
                                        @endforeach
                                    </select>
                                </label>

                                <label class="triage-full">
                                    Internal Admin Notes
                                    <textarea x-model="editAdminNotes" rows="3" placeholder="Add resolution details or triage notes..."></textarea>
                                </label>
                            </div>

                            <div style="margin-top: 12px; display: flex; justify-content: flex-end;">
                                <button type="button" class="m-tool-btn primary" @click="saveLocal()" :disabled="saving" style="width: 100%; justify-content: center;">
                                    <i class="fa-solid" :class="saving ? 'fa-spinner fa-spin' : 'fa-floppy-disk'"></i>
                                    <span x-text="saving ? 'Saving...' : 'Save Triage Changes'">Save Triage Changes</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </template>

                <template x-if="!selected">
                    {{-- Empty State when no ticket is selected --}}
                    <div style="padding: 40px 20px; text-align: center; color: #94a3b8; font-size: 13px; margin: auto;">
                        <i class="fa-solid fa-ticket-simple" style="font-size: 42px; margin-bottom: 14px; display: block; opacity: 0.5;"></i>
                        <div style="font-weight: 700; color: #475569; font-size: 14px; margin-bottom: 6px;">No Ticket Selected</div>
                        Select any ticket from the queue to inspect error diagnostics, properties, and perform triage.
                    </div>
                </template>
            </div>
        </div>

        {{-- Bottom Breadcrumb / Path Bar (Matching /admin/rdp/brackets) --}}
        <div class="miller-path-bar">
            <div style="display: flex; align-items: center; gap: 8px;">
                <i class="fa-solid fa-terminal" style="font-size: 12px; color: #64748b;"></i>
                <span>Path:</span>
                <span class="miller-path-tag">
                    @if($sourceFilter)
                        [{{ match($sourceFilter) { 'user' => 'User Added', 'auto' => 'Auto Detected', 'user_auto' => 'User Added | Auto', default => $sourceFilter } }}]
                    @else
                        [All Sources]
                    @endif
                </span>
                <span>&gt;</span>
                <span class="miller-path-tag">
                    [{{ $statusFilter ? ucfirst(str_replace('_', ' ', $statusFilter)) : 'All Statuses' }}]
                </span>
                <template x-if="selected">
                    <span style="display: inline-flex; align-items: center; gap: 6px;">
                        <span>&gt;</span>
                        <span class="miller-path-tag" style="color: #0284c7;" x-text="'[' + selected.ticket_number + ']'"></span>
                        <span x-show="selected.reference && selected.reference !== selected.ticket_number" style="font-size: 11px; color: #64748b;" x-text="'(' + selected.reference + ')'"></span>
                    </span>
                </template>
            </div>

            <div style="font-size: 11.5px; color: #64748b; display: flex; align-items: center; gap: 12px;">
                <span><strong>{{ $stats['open'] }}</strong> Open</span>
                <span>&bull;</span>
                <span style="color: #0891b2;"><strong>{{ $stats['notice'] ?? 0 }}</strong> Notice</span>
                <span>&bull;</span>
                <span style="color: #dc2626;"><strong>{{ $stats['critical'] }}</strong> Critical</span>
                <span>&bull;</span>
                <span><strong>{{ $stats['total'] }}</strong> Total</span>
            </div>
        </div>
        </div>
    @endif
</div>

</div>
