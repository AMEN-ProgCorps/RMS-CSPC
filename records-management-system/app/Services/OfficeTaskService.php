<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class OfficeTaskService
{
    public const TABLE = 'sys_office_tasks';

    /**
     * Create and assign a new task to a staff member within the target office.
     *
     * @return array{ok: bool, message: string, task_id?: int}
     */
    public static function createTask(User $assigner, int $officeId, array $data): array
    {
        if (! Schema::hasTable(self::TABLE)) {
            return ['ok' => false, 'message' => 'Office tasks table is not initialized. Please run migrations.'];
        }

        // Authorization: must be Admin/Super Admin, or Office Head of this exact office
        if (! HeadConsoleService::isAdminViewer($assigner)) {
            if (! $assigner->isOfficeHead() || (int) $assigner->officeId() !== $officeId) {
                return ['ok' => false, 'message' => 'Unauthorized: You can only assign tasks within your own office.'];
            }
        }

        $title = trim((string) ($data['title'] ?? ''));
        $assignedTo = (int) ($data['assigned_to'] ?? 0);

        if ($title === '') {
            return ['ok' => false, 'message' => 'Task title is required.'];
        }
        if ($assignedTo <= 0) {
            return ['ok' => false, 'message' => 'Please select a staff member to assign this task to.'];
        }

        // Verify assignee belongs to the target office and is active
        $detTbl = Schema::hasTable('sys_account_details') ? 'sys_account_details' : 'account_details';
        $accTbl = Schema::hasTable('sys_account') ? 'sys_account' : 'account';
        $assigneeValid = DB::table($detTbl . ' as ad')
            ->join($accTbl . ' as a', 'a.id', '=', 'ad.account_id')
            ->where('ad.account_id', $assignedTo)
            ->where('ad.office_id', $officeId)
            ->where('a.account_active', true)
            ->exists();

        if (! $assigneeValid) {
            return ['ok' => false, 'message' => 'Selected staff member does not belong to this office.'];
        }

        $officeTbl = Schema::hasTable('sys_office') ? 'sys_office' : 'office';
        $officeCode = DB::table($officeTbl)->where('id', $officeId)->value('office_code');

        $priority = in_array($data['priority'] ?? 'normal', ['low', 'normal', 'high', 'urgent'], true)
            ? $data['priority']
            : 'normal';

        $subsystemRef = in_array($data['subsystem_ref'] ?? null, ['dts', 'rdp', 'dcs', 'general'], true)
            ? $data['subsystem_ref']
            : 'general';

        $taskId = DB::table(self::TABLE)->insertGetId([
            'office_id'      => $officeId,
            'office_code'    => $officeCode,
            'title'          => mb_substr($title, 0, 200),
            'description'    => ! empty(trim((string) ($data['description'] ?? ''))) ? trim((string) $data['description']) : null,
            'assigned_to'    => $assignedTo,
            'assigned_by'    => $assigner->id,
            'priority'       => $priority,
            'status'         => 'pending',
            'subsystem_ref'  => $subsystemRef,
            'reference_code' => ! empty(trim((string) ($data['reference_code'] ?? ''))) ? mb_substr(trim((string) $data['reference_code']), 0, 120) : null,
            'due_date'       => ! empty($data['due_date']) ? $data['due_date'] : null,
            'created_at'     => now(),
            'updated_at'     => now(),
        ]);

        // Notify the office / staff member
        try {
            if ($officeCode) {
                $assignerName = trim(($assigner->first_name ?? '') . ' ' . ($assigner->last_name ?? '')) ?: $assigner->username;
                $assigneeRow = DB::table($detTbl)->where('account_id', $assignedTo)->first(['first_name', 'last_name']);
                $assigneeName = trim(($assigneeRow->first_name ?? '') . ' ' . ($assigneeRow->last_name ?? '')) ?: 'Staff';
                $msg = "[Task Assigned] {$assignerName} assigned '{$title}' to {$assigneeName}.";
                RdpNotificationService::createNotification($officeCode, $msg, '/profile', $assigner->id);
            }
        } catch (\Throwable $e) {
            Log::warning('OfficeTaskService notification failed: ' . $e->getMessage());
        }

        return [
            'ok'      => true,
            'message' => 'Task assigned successfully.',
            'task_id' => (int) $taskId,
        ];
    }

    /**
     * Update a task's status (and optional staff notes).
     * Allowed: assigned staff member, office's Office Head, or Admin/Super Admin.
     *
     * @return array{ok: bool, message: string}
     */
    public static function updateStatus(int $taskId, User $actor, string $status, ?string $staffNotes = null): array
    {
        if (! Schema::hasTable(self::TABLE)) {
            return ['ok' => false, 'message' => 'Office tasks table missing.'];
        }

        if (! in_array($status, ['pending', 'in_progress', 'done', 'cancelled'], true)) {
            return ['ok' => false, 'message' => 'Invalid task status.'];
        }

        $task = DB::table(self::TABLE)->where('id', $taskId)->first();
        if (! $task) {
            return ['ok' => false, 'message' => 'Task not found.'];
        }

        $isAdmin = HeadConsoleService::isAdminViewer($actor);
        $isOfficeHeadOfTask = $actor->isOfficeHead() && (int) $actor->officeId() === (int) $task->office_id;
        $isAssignee = (int) $actor->id === (int) $task->assigned_to;

        if (! $isAdmin && ! $isOfficeHeadOfTask && ! $isAssignee) {
            return ['ok' => false, 'message' => 'Unauthorized: You cannot update this task.'];
        }

        $update = [
            'status'       => $status,
            'completed_at' => $status === 'done' ? now() : null,
            'updated_at'   => now(),
        ];

        if ($staffNotes !== null) {
            $update['staff_notes'] = trim($staffNotes) !== '' ? trim($staffNotes) : null;
        }

        DB::table(self::TABLE)->where('id', $taskId)->update($update);

        return ['ok' => true, 'message' => 'Task status updated to ' . str_replace('_', ' ', $status) . '.'];
    }

    /**
     * Delete a task (Office Head of that office or Admin/Super Admin only).
     *
     * @return array{ok: bool, message: string}
     */
    public static function deleteTask(int $taskId, User $actor): array
    {
        if (! Schema::hasTable(self::TABLE)) {
            return ['ok' => false, 'message' => 'Office tasks table missing.'];
        }

        $task = DB::table(self::TABLE)->where('id', $taskId)->first();
        if (! $task) {
            return ['ok' => false, 'message' => 'Task not found.'];
        }

        $isAdmin = HeadConsoleService::isAdminViewer($actor);
        $isOfficeHeadOfTask = $actor->isOfficeHead() && (int) $actor->officeId() === (int) $task->office_id;

        if (! $isAdmin && ! $isOfficeHeadOfTask) {
            return ['ok' => false, 'message' => 'Unauthorized: Only the Office Head or Administrator can delete tasks.'];
        }

        DB::table(self::TABLE)->where('id', $taskId)->delete();

        return ['ok' => true, 'message' => 'Task removed.'];
    }

    /**
     * Query tasks scoped to a specific office.
     */
    public static function queryOfficeTasks(int $officeId, array $filters = []): Builder
    {
        $detTbl = Schema::hasTable('sys_account_details') ? 'sys_account_details' : 'account_details';

        $q = DB::table(self::TABLE . ' as t')
            ->leftJoin($detTbl . ' as assignee', 'assignee.account_id', '=', 't.assigned_to')
            ->leftJoin($detTbl . ' as assigner', 'assigner.account_id', '=', 't.assigned_by')
            ->where('t.office_id', $officeId)
            ->select(
                't.*',
                'assignee.first_name as assignee_first_name',
                'assignee.last_name as assignee_last_name',
                'assignee.position as assignee_position',
                'assigner.first_name as assigner_first_name',
                'assigner.last_name as assigner_last_name'
            );

        if (! empty($filters['status']) && $filters['status'] !== 'all') {
            if ($filters['status'] === 'open') {
                $q->whereIn('t.status', ['pending', 'in_progress']);
            } else {
                $q->where('t.status', $filters['status']);
            }
        }
        if (! empty($filters['assigned_to'])) {
            $q->where('t.assigned_to', (int) $filters['assigned_to']);
        }
        if (! empty($filters['priority']) && $filters['priority'] !== 'all') {
            $q->where('t.priority', $filters['priority']);
        }
        if (! empty($filters['search'])) {
            $like = '%' . trim((string) $filters['search']) . '%';
            $q->where(function ($sub) use ($like) {
                $sub->where('t.title', 'ilike', $like)
                    ->orWhere('t.description', 'ilike', $like)
                    ->orWhere('t.reference_code', 'ilike', $like)
                    ->orWhere('assignee.first_name', 'ilike', $like)
                    ->orWhere('assignee.last_name', 'ilike', $like);
            });
        }

        return $q->orderByRaw("CASE WHEN t.status IN ('pending','in_progress') THEN 0 ELSE 1 END")
            ->orderByRaw("CASE t.priority WHEN 'urgent' THEN 0 WHEN 'high' THEN 1 WHEN 'normal' THEN 2 ELSE 3 END")
            ->orderByDesc('t.created_at');
    }

    /**
     * Query tasks assigned to a specific staff member (for Profile -> My Assigned Tasks).
     */
    public static function queryAssignedToUser(int $accountId, ?string $status = 'open'): Builder
    {
        $detTbl = Schema::hasTable('sys_account_details') ? 'sys_account_details' : 'account_details';

        $q = DB::table(self::TABLE . ' as t')
            ->leftJoin($detTbl . ' as assigner', 'assigner.account_id', '=', 't.assigned_by')
            ->where('t.assigned_to', $accountId)
            ->select(
                't.*',
                'assigner.first_name as assigner_first_name',
                'assigner.last_name as assigner_last_name'
            );

        if ($status === 'open') {
            $q->whereIn('t.status', ['pending', 'in_progress']);
        } elseif ($status && $status !== 'all') {
            $q->where('t.status', $status);
        }

        return $q->orderByRaw("CASE WHEN t.status IN ('pending','in_progress') THEN 0 ELSE 1 END")
            ->orderBy('t.due_date', 'asc')
            ->orderByDesc('t.created_at');
    }
}
