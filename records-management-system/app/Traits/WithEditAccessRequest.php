<?php

namespace App\Traits;

use App\Services\EditAccessRequestService;
use App\Services\OfficeHeadService;
use Illuminate\Support\Facades\Auth;

trait WithEditAccessRequest
{
    public bool $hasApprovedEditGrant = false;
    public ?string $editRequestStatus = null; // null | 'pending' | 'approved'
    public bool $editRequestRoutedToAdmin = false;
    public bool $showEditRequestForm = false;
    public string $editRequestReason = '';
    public string $editRequestFeedback = '';
    public bool $editRequestFeedbackIsError = false;
    public bool $userOfficeHasHead = true;

    public function resetEditAccessRequestState(): void
    {
        $this->hasApprovedEditGrant = false;
        $this->editRequestStatus = null;
        $this->editRequestRoutedToAdmin = false;
        $this->showEditRequestForm = false;
        $this->editRequestReason = '';
        $this->editRequestFeedback = '';
        $this->editRequestFeedbackIsError = false;
    }

    /**
     * Load the current user's edit access request state for a specific record.
     */
    public function syncEditAccessRequestState(string $subsystem, string $recordType, string $recordId, bool $hasRoleEdit): void
    {
        $this->resetEditAccessRequestState();

        $user = Auth::user();
        if (! $user) {
            return;
        }

        $this->userOfficeHasHead = OfficeHeadService::officeHasHead($user->officeId());

        if ($hasRoleEdit) {
            return;
        }

        $activeReq = EditAccessRequestService::getActiveRequest($user->id, $subsystem, $recordType, $recordId);
        if ($activeReq) {
            $this->editRequestStatus = $activeReq->status;
            $this->editRequestRoutedToAdmin = (bool) ($activeReq->routed_to_admin ?? false);
            $this->hasApprovedEditGrant = ($activeReq->status === 'approved');
        }
    }

    public function openEditRequestForm(): void
    {
        $this->showEditRequestForm = true;
        $this->editRequestFeedback = '';
        $this->editRequestFeedbackIsError = false;
    }

    public function cancelEditRequestForm(): void
    {
        $this->showEditRequestForm = false;
        $this->editRequestReason = '';
        $this->editRequestFeedback = '';
        $this->editRequestFeedbackIsError = false;
    }

    /**
     * Submit an edit access request for the given record.
     */
    public function submitEditAccessRequestFor(string $subsystem, string $recordType, string $recordId, ?string $recordLabel = null): void
    {
        $user = Auth::user();
        if (! $user) {
            return;
        }

        $result = EditAccessRequestService::submitRequest(
            $user,
            $subsystem,
            $recordType,
            $recordId,
            $recordLabel,
            $this->editRequestReason
        );

        $this->editRequestFeedback = $result['message'];
        $this->editRequestFeedbackIsError = ! $result['ok'];

        if ($result['ok']) {
            $this->editRequestStatus = 'pending';
            $this->editRequestRoutedToAdmin = (bool) $result['routed_to_admin'];
            $this->showEditRequestForm = false;
            $this->editRequestReason = '';
        }
    }

    /**
     * Consume an approved one-time edit access grant after saving changes.
     */
    public function consumeEditAccessGrantFor(string $subsystem, string $recordType, string $recordId): void
    {
        if (! $this->hasApprovedEditGrant) {
            return;
        }

        $userId = Auth::id();
        if ($userId) {
            EditAccessRequestService::consumeApprovedAccess($userId, $subsystem, $recordType, $recordId);
        }

        $this->hasApprovedEditGrant = false;
        $this->editRequestStatus = null;
    }
}
