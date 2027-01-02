{{--
  DCS PAGE: Update module list
  FILE: resources/views/pages/dcs/register/update.blade.php
  DEBUG: RegisterQueryHelper::updateList; RegisterUpdateHelper
--}}
<?php

/**
 * DCS file: Update an existing registration. Writes go through RegisterUpdateHelper.
 */

use App\Helpers\RegisterQueryHelper;
use App\Helpers\RegisterUpdateHelper;
use Illuminate\Http\RedirectResponse;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

new #[Layout('layouts.dcs')] #[Title('CSPC - Document Control System')] class extends Component {
    public bool $ready = false;

    #[Url]
    public string $search = '';

    #[Url]
    public string $docTypeId = 'all';

    public int $page = 1;

    public ?int $deleteId = null;
    public string $deleteTitle = '';
    public int $deleteRev = 0;
    public string $deleteReason = '';
    public string $deleteError = '';

    public function loadList(): void
    {
        $this->ready = true;
    }

    /**
     * Supplies view data, query collections, and metrics to the Blade template.
     * @return array
     */
    public function with(): array
    {
        if (! $this->ready) {
            return [
                'docTypes' => RegisterQueryHelper::parentDocTypes(),
                'list' => [
                    'rows' => [],
                    'total' => 0,
                    'current_page' => 1,
                    'last_page' => 1,
                    'per_page' => 15,
                ],
            ];
        }

        return [
            'docTypes' => RegisterQueryHelper::parentDocTypes(),
            'list' => RegisterQueryHelper::updateList($this->search, $this->docTypeId, $this->page),
        ];
    }

    /**
     * Lifecycle hook executed after updating the search property.
     * @return void
     */
    public function updatedSearch(): void
    {
        $this->page = 1;
    }

    /**
     * Lifecycle hook executed after updating the doc type id property.
     * @return void
     */
    public function updatedDocTypeId(): void
    {
        $this->page = 1;
    }

    /**
     * Resets filters and clears active selections.
     * @return void
     */
    public function clearFilters(): void
    {
        $this->search = '';
        $this->docTypeId = 'all';
        $this->page = 1;
    }

    /**
     * Gos to page.
     *
     * @param int $page
     *
     * @return void
     */
    public function goToPage(int $page): void
    {
        $this->page = max(1, $page);
    }

    /**
     * Submits and processes delete.
     *
     * @param int $id
     * @param string $title
     * @param int $rev
     *
     * @return void
     */
    public function confirmDelete(int $id, string $title, int $rev): void
    {
        if (! RegisterQueryHelper::isDocumentDeleteEnabled()) {
            $this->dispatch(
                'dcs-toast',
                message: 'Document delete is disabled by the administrator.',
                type: 'error'
            );

            return;
        }

        $this->deleteId = $id;
        $this->deleteTitle = $title;
        $this->deleteRev = $rev;
        $this->deleteReason = '';
        $this->deleteError = '';
    }

    /**
     * Closes or dismisses the delete.
     * @return void
     */
    public function closeDelete(): void
    {
        $this->deleteId = null;
        $this->deleteTitle = '';
        $this->deleteRev = 0;
        $this->deleteReason = '';
        $this->deleteError = '';
    }

    /**
     * Deletes or deactivates the record.
     * @return void
     */
    public function destroy(): void
    {
        if (!$this->deleteId) {
            return;
        }

        $reason = strip_tags(html_entity_decode((string) $this->deleteReason, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $reason = trim(preg_replace('/\s+/u', ' ', str_replace("\0", '', $reason)) ?? '');
        $reason = mb_substr($reason, 0, 1000);
        if ($reason === '' || mb_strlen($reason) < 5) {
            $this->deleteError = 'Please enter a delete reason (at least 5 characters).';

            return;
        }
        if (mb_strlen($reason) > 1000) {
            $this->deleteError = 'Delete reason must be 1000 characters or fewer.';

            return;
        }

        $id = (int) $this->deleteId;
        // Clear modal state before the helper runs so a double-click cannot re-fire delete.
        $this->deleteId = null;
        $this->deleteTitle = '';
        $this->deleteRev = 0;
        $this->deleteReason = '';
        $this->deleteError = '';

        $response = RegisterUpdateHelper::destroy($id, $reason);
        if ($response instanceof RedirectResponse) {
            $this->redirect($response->getTargetUrl(), navigate: true);
        }
    }
}; ?>

<div class="upd-container main-content" wire:init="loadList">
    <div class="upd-header">
        <div>
            <div class="upd-breadcrumb">Document Control System / Document Registration / <span>Update</span></div>
            <div class="upd-title">Update Documents</div>
        </div>
        <div class="upd-header-stats">
            <span class="upd-count">@if($ready){{ $list['total'] }} Document{{ $list['total'] === 1 ? '' : 's' }}@else Loading… @endif</span>
        </div>
    </div>

    <div class="upd-search-bar">
        <div class="upd-search-wrapper">
            <i class="fa-solid fa-magnifying-glass"></i>
            <input type="text" class="upd-search-input" wire:model.live.debounce.400ms="search"
                placeholder="Search by title, document no, keywords, DRF no, DCN no..." autocomplete="off">
        </div>
        <select class="upd-filter-select" wire:model.live="docTypeId">
            <option value="all">All Document Types</option>
            @foreach($docTypes as $type)
                <option value="{{ $type->id }}">{{ $type->doc_type_name }}</option>
            @endforeach
        </select>
        <button type="button" class="upd-btn-search" wire:click="clearFilters" title="Reset filters">
            <i class="fa-solid fa-xmark"></i> Clear
        </button>
    </div>

    <div class="upd-table-card" x-data="{ expanded: {} }" style="position:relative;">
        <div class="upd-table-scroll" @if($ready && count($list['rows']) === 0) style="display:none" @endif>
            <table class="upd-table">
                <thead>
                    <tr>
                        <th style="width:56px;">#</th>
                        <th>Doc Type</th>
                        <th>Title</th>
                        <th>Document No.</th>
                        <th>Rev</th>
                        <th>Status</th>
                        <th style="width:160px;">Actions</th>
                    </tr>
                </thead>
                <tbody class="ofi-ghost-tbody" @if($ready) wire:loading wire:target="search,docTypeId,clearFilters,goToPage" @endif aria-hidden="true">
                    @for($gr = 0; $gr < 7; $gr++)
                        <tr class="ofi-ghost-row">
                            <td><span class="ofi-ghost-bar" style="width:24px;"></span></td>
                            <td><span class="ofi-ghost-bar" style="width:92px;"></span></td>
                            <td><span class="ofi-ghost-bar" style="width:{{ $gr % 2 === 0 ? '74%' : '58%' }};"></span></td>
                            <td><span class="ofi-ghost-bar" style="width:116px;"></span></td>
                            <td><span class="ofi-ghost-bar" style="width:32px;height:20px;border-radius:999px;"></span></td>
                            <td><span class="ofi-ghost-bar" style="width:68px;height:20px;border-radius:999px;"></span></td>
                            <td><span class="ofi-ghost-bar" style="width:96px;height:26px;border-radius:7px;"></span></td>
                        </tr>
                    @endfor
                </tbody>
                @if($ready)
                <tbody wire:loading.remove wire:target="search,docTypeId,clearFilters,goToPage">
                    @foreach($list['rows'] as $i => $group)
                        @php
                            $doc = $group['parent'];
                            $itemNo = (($list['current_page'] - 1) * $list['per_page']) + $i + 1;
                            $revKey = 'g-' . $doc['request_id'];
                            $children = $group['children'] ?? [];
                        @endphp
                        <tr class="upd-parent-row">
                            <td>
                                @if(!empty($children))
                                    <button type="button" class="upd-expand-btn"
                                        :class="{ open: expanded['{{ $revKey }}'] }"
                                        @click="expanded['{{ $revKey }}'] = !expanded['{{ $revKey }}']"
                                        :aria-expanded="!!expanded['{{ $revKey }}']"
                                        title="{{ !empty($group['allows_revision']) || !array_key_exists('allows_revision', $group) ? 'Show obsolete revisions' : 'Show more registrations' }}">
                                        <i class="fa-solid" :class="expanded['{{ $revKey }}'] ? 'fa-chevron-down' : 'fa-chevron-right'"></i>
                                    </button>
                                @endif
                                <span class="upd-id">{{ $itemNo }}</span>
                            </td>
                            <td>{{ $doc['doc_type'] }}</td>
                            <td class="upd-doc-title">{{ $doc['title'] }}</td>
                            <td class="upd-doc-no">{{ $doc['doc_no'] }}</td>
                            <td><span class="upd-rev-badge">{{ $doc['rev_no'] }}</span></td>
                            <td>
                                @php
                                    $parentStatus = strtolower((string) ($doc['revision_status'] ?? 'latest'));
                                    $parentClass = match ($parentStatus) {
                                        'obsolete' => 'is-obsolete',
                                        'superseded' => 'is-superseded',
                                        'draft' => 'is-draft',
                                        default => 'is-latest',
                                    };
                                    $parentLabel = match ($parentStatus) {
                                        'obsolete' => 'Obsolete',
                                        'superseded' => 'Superseded',
                                        'draft' => 'Draft',
                                        default => 'Latest',
                                    };
                                @endphp
                                <span class="upd-status-badge {{ $parentClass }}">{{ $parentLabel }}</span>
                                @if(!empty($children))
                                    <span class="upd-rev-count">+{{ count($children) }} {{ (!array_key_exists('allows_revision', $group) || !empty($group['allows_revision'])) ? 'older' : 'more' }}</span>
                                @endif
                            </td>
                            <td>
                                <div class="upd-actions">
                                    @if(!empty($doc['can_edit']))
                                        <a href="{{ $doc['edit_url'] }}" class="upd-btn-icon" title="Edit"><i class="fa-solid fa-pen"></i></a>
                                    @endif
                                    @if($doc['history_url'])
                                        <a href="{{ $doc['history_url'] }}" class="upd-btn-icon" title="Edit History"><i class="fa-solid fa-clock-rotate-left"></i></a>
                                    @endif
                                    @if(!empty($doc['can_delete']))
                                        <button type="button" class="upd-btn-icon danger" title="Delete"
                                            wire:click="confirmDelete({{ $doc['request_id'] }}, @js($doc['title']), {{ $doc['rev_no'] }})">
                                            <i class="fa-solid fa-trash-can"></i>
                                        </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                        @foreach($children as $ci => $child)
                            @php
                                $childStatus = strtolower((string) ($child['revision_status'] ?? 'latest'));
                                $childClass = match ($childStatus) {
                                    'obsolete' => 'is-obsolete',
                                    'superseded' => 'is-superseded',
                                    'draft' => 'is-draft',
                                    default => 'is-latest',
                                };
                                $childLabel = match ($childStatus) {
                                    'obsolete' => 'Obsolete',
                                    'superseded' => 'Superseded',
                                    'draft' => 'Draft',
                                    default => 'Latest',
                                };
                            @endphp
                            <tr class="upd-child-row" x-show="expanded['{{ $revKey }}']" x-cloak>
                                <td class="upd-child-ind"></td>
                                <td>{{ $child['doc_type'] }}</td>
                                <td class="upd-doc-title">{{ $child['title'] }}</td>
                                <td class="upd-doc-no">{{ $child['doc_no'] }}</td>
                                <td><span class="upd-rev-badge">{{ $child['rev_no'] }}</span></td>
                                <td><span class="upd-status-badge {{ $childClass }}">{{ $childLabel }}</span></td>
                                <td>
                                    <div class="upd-actions">
                                        @if(!empty($child['can_edit']))
                                            <a href="{{ $child['edit_url'] }}" class="upd-btn-icon" title="Edit"><i class="fa-solid fa-pen"></i></a>
                                        @endif
                                        @if($child['history_url'])
                                            <a href="{{ $child['history_url'] }}" class="upd-btn-icon" title="Edit History"><i class="fa-solid fa-clock-rotate-left"></i></a>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    @endforeach
                </tbody>
                @endif
            </table>
        </div>
        <div class="upd-empty" @if(! $ready || count($list['rows']) > 0) style="display:none" @endif>
            <i class="fa-solid fa-folder-open"></i>
            <p>No documents found</p>
        </div>
        @php
            $pg = (int) ($list['current_page'] ?? 1);
            $pgLast = (int) ($list['last_page'] ?? 1);
            $pgTotal = (int) ($list['total'] ?? 0);
            $pgSize = (int) ($list['per_page'] ?? 15);
            $pgFrom = $pgTotal === 0 ? 0 : (($pg - 1) * $pgSize) + 1;
            $pgTo = min($pgTotal, $pg * $pgSize);
        @endphp
        @include('pages.dcs.partials.list-pagination', [
            'from' => $pgFrom,
            'to' => $pgTo,
            'total' => $pgTotal,
            'page' => $pg,
            'lastPage' => $pgLast,
        ])
    </div>

    @if($deleteId)
    @teleport('body')
    <div id="deleteModal" class="upd-modal-overlay" style="display:flex;">
        <div class="upd-modal upd-modal-wide">
            <div class="upd-modal-icon upd-modal-icon-recycle"><i class="fa-solid fa-trash-can"></i></div>
            <h3>Delete Document?</h3>
            <p>
                This will move <strong>{{ $deleteTitle }}</strong> (Rev {{ $deleteRev }}) to the
                Admin Console Recycle Bin. It is not permanently deleted.
                @if(\App\Helpers\RegisterQueryHelper::canAccessAdminRecycleBin())
                    You can review it in the
                    <a href="{{ route('admin.recycle-bin', absolute: false) }}" class="upd-modal-link">Admin Recycle Bin</a>.
                @else
                    Admins with Recycle Bin access can restore it or permanently delete it from the Admin Console.
                @endif
            </p>
            <div class="upd-modal-field">
                <label for="updDeleteReason">Delete reason <span>*</span></label>
                <textarea id="updDeleteReason" class="upd-modal-textarea" rows="3"
                    wire:model="deleteReason"
                    placeholder="Explain why this document is being deleted..."
                    maxlength="1000"></textarea>
                @if($deleteError !== '')
                    <div class="upd-modal-error">{{ $deleteError }}</div>
                @endif
            </div>
            <div class="upd-modal-actions">
                <button type="button" class="upd-modal-btn upd-modal-cancel" wire:click="closeDelete">Cancel</button>
                <button
                    type="button"
                    class="upd-modal-btn upd-modal-confirm"
                    wire:click="destroy"
                    wire:loading.attr="disabled"
                    wire:target="destroy"
                >
                    <span wire:loading.remove wire:target="destroy"><i class="fa-solid fa-trash-can"></i> Move to Recycle Bin</span>
                    <span wire:loading wire:target="destroy"><i class="fa-solid fa-spinner fa-spin"></i> Deleting…</span>
                </button>
            </div>
        </div>
    </div>
    @endteleport
    @endif
</div>
