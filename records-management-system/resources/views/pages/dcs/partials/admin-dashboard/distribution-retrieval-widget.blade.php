{{--
  DCS WIDGET: Admin dashboard Distribution & Retrieval (isolated Volt component)
  FILE: resources/views/pages/dcs/partials/admin-dashboard/distribution-retrieval-widget.blade.php
--}}
<?php

use App\Helpers\DistributionRetrievalMonitorHelper;
use App\Helpers\RegisterQueryHelper;
use Livewire\Volt\Component;

new class extends Component {
    public ?int $openId = null;

    public string $actionDate = '';

    public function showRevision(int $requestId): void
    {
        abort_unless(RegisterQueryHelper::canAccessDcsModule('reports'), 403);
        $this->openId = $requestId > 0 ? $requestId : null;
        if ($this->actionDate === '') {
            $this->actionDate = now('Asia/Manila')->format('Y-m-d');
        }
    }

    public function closeRevision(): void
    {
        $this->openId = null;
    }

    /** @param  list<int>  $officeIds */
    public function markDistributedBatch(int $requestId, array $officeIds, ?string $date = null): void
    {
        abort_unless(RegisterQueryHelper::canAccessDcsModule('reports'), 403);
        if (\App\Services\DcsWorkingHoursService::isRestrictedNow()) {
            $this->dispatch('dcs-working-hours-blocked');
            return;
        }
        $dateToUse = trim((string) ($date ?: $this->actionDate));
        $res = DistributionRetrievalMonitorHelper::markOfficesDistributed(
            $requestId,
            $officeIds,
            $dateToUse !== '' ? $dateToUse : null,
            (int) (auth()->id() ?? 0)
        );
        if (empty($res['ok'])) {
            $this->dispatch('dcs-toast', message: $res['message'], type: 'error');
        }
    }

    /**
     * @param  list<int>  $oldRequestIds
     * @param  list<int>  $officeIds
     */
    public function markRetrievedBatch(int $leadRequestId, array $oldRequestIds, array $officeIds, ?string $date = null): void
    {
        abort_unless(RegisterQueryHelper::canAccessDcsModule('reports'), 403);
        if (\App\Services\DcsWorkingHoursService::isRestrictedNow()) {
            $this->dispatch('dcs-working-hours-blocked');
            return;
        }
        $dateToUse = trim((string) ($date ?: $this->actionDate));
        $res = DistributionRetrievalMonitorHelper::syncRetrievalForFamily(
            $leadRequestId,
            $oldRequestIds,
            $officeIds,
            true,
            $dateToUse !== '' ? $dateToUse : null,
            (int) (auth()->id() ?? 0)
        );
        if (empty($res['ok'])) {
            $this->dispatch('dcs-toast', message: $res['message'], type: 'error');
        }
    }

    public function with(): array
    {
        // Single monitor pass for both the 6-card dashboard grid and preloaded instant modals.
        $mon = DistributionRetrievalMonitorHelper::monitor('', 'all', false);
        $dashDistRet = DistributionRetrievalMonitorHelper::dashboardSnapshot(6, $mon);

        $familiesByLeadId = [];
        foreach ($mon['families'] ?? [] as $fam) {
            if (empty($fam['revisions'])) {
                continue;
            }
            $lead = $fam['revisions'][0];
            $leadId = (int) ($lead['request_id'] ?? 0);
            if ($leadId > 0) {
                $familiesByLeadId[$leadId] = [
                    'lead' => $lead,
                    'revisions' => $fam['revisions'],
                    'is_completed' => ! empty($fam['is_completed']),
                    'old_copy_total' => (int) ($fam['old_copy_total'] ?? 0),
                    'old_copy_retrieved' => (int) ($fam['old_copy_retrieved'] ?? 0),
                    'old_copy_pending' => (int) ($fam['old_copy_pending'] ?? 0),
                ];
            }
        }

        $preloadedCards = [];
        foreach ($dashDistRet['items'] ?? [] as $item) {
            $rid = (int) ($item['request_id'] ?? 0);
            if ($rid > 0 && isset($familiesByLeadId[$rid])) {
                $preloadedCards[$rid] = $familiesByLeadId[$rid];
            }
        }

        if ($this->actionDate === '') {
            $this->actionDate = now('Asia/Manila')->format('Y-m-d');
        }

        return [
            'dashDistRet' => $dashDistRet,
            'preloadedCards' => $preloadedCards,
        ];
    }
}; ?>

<div
    x-data="{
        openInstant(id) { window.dispatchEvent(new CustomEvent('dcs-drt-instant-open', { detail: Number(id) || null })); },
        closeInstant() { window.dispatchEvent(new CustomEvent('dcs-drt-instant-open', { detail: null })); }
    }"
    x-on:keydown.escape.window="closeInstant()"
    wire:poll.15s.visible
>
    @include('pages.dcs.partials.admin-dashboard.distribution-retrieval', [
        'dashDistRet' => $dashDistRet,
        'instantModal' => true,
    ])
    @foreach(($preloadedCards ?? []) as $preloadedId => $preloadedCard)
        @include('pages.dcs.monitoring._drt-modal', [
            'openCard' => $preloadedCard,
            'actionDate' => $actionDate,
            'instantMode' => true,
        ])
    @endforeach
</div>
