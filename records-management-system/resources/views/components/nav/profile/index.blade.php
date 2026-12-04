<div id="profile-details-id" class="button-section-container">
    <div class="button-container {{ request()->routeIs('profile') ? 'force-active' : '' }}" onclick="proccedto('{{ route('profile') }}')">
        <div class="button-icon">
            <svg xmlns="http://www.w3.org/2000/svg" width="29" height="29" viewBox="0 0 29 29" fill="none">
                <path d="M14.5 4.83331C12.0147 4.83331 10 6.84798 10 9.33331C10 11.8186 12.0147 13.8333 14.5 13.8333C16.9853 13.8333 19 11.8186 19 9.33331C19 6.84798 16.9853 4.83331 14.5 4.83331ZM14.5 15.8333C9.80667 15.8333 6 17.7373 6 20.0833V21.8333C6 22.3856 6.44772 22.8333 7 22.8333H22C22.5523 22.8333 23 22.3856 23 21.8333V20.0833C23 17.7373 19.1933 15.8333 14.5 15.8333Z" fill="#4F4F4F"/>
            </svg>
        </div>
        <div class="button-label">
            <span>Personal Details</span>
        </div>
    </div>
</div>

<div id="profile-settings-id" class="button-section-container">
    <div class="button-container {{ request()->routeIs('profile.settings') ? 'force-active' : '' }}" onclick="proccedto('{{ route('profile.settings') }}')">
        <div class="button-icon">
            <svg xmlns="http://www.w3.org/2000/svg" width="29" height="29" viewBox="0 0 24 24" fill="none">
                <path d="M3 17v2h6v-2H3zM3 5v2h10V5H3zm10 16v-2h8v-2h-8v-2h-2v6h2zM7 9v2H3v2h4v2h2V9H7zm14 4v-2H11v2h10zm-6-4h2V7h4V5h-4V3h-2v6z" fill="#4F4F4F"/>
            </svg>
        </div>
        <div class="button-label">
            <span>Preferences & Settings</span>
        </div>
    </div>
</div>

<div id="profile-security-id" class="button-section-container">
    <div class="button-container {{ request()->routeIs('profile.security-logs') ? 'force-active' : '' }}" onclick="proccedto('{{ route('profile.security-logs') }}')">
        <div class="button-icon">
            <svg xmlns="http://www.w3.org/2000/svg" width="29" height="29" viewBox="0 0 29 29" fill="none">
                <path d="M14.5 3.625L5.4375 7.83331V14.5C5.4375 19.5209 9.40208 24.2063 14.5 25.375C19.5979 24.2063 23.5625 19.5209 23.5625 14.5V7.83331L14.5 3.625ZM13.2917 18.9583L9.66667 15.3333L10.9958 14.0042L13.2917 16.2958L18.0042 11.5833L19.3333 12.9167L13.2917 18.9583Z" fill="#4F4F4F"/>
            </svg>
        </div>
        <div class="button-label">
            <span>Security Logs</span>
        </div>
    </div>
</div>

<div id="profile-notifications-id" class="button-section-container">
    <div class="button-container {{ request()->routeIs('profile.notification-manager') ? 'force-active' : '' }}" onclick="proccedto('{{ route('profile.notification-manager') }}')">
        <div class="button-icon">
            <svg xmlns="http://www.w3.org/2000/svg" width="29" height="29" viewBox="0 0 29 29" fill="none">
                <path d="M14.5 26.125C15.8083 26.125 16.875 25.0583 16.875 23.75H12.125C12.125 25.0583 13.1917 26.125 14.5 26.125ZM21.625 19V13.0833C21.625 9.47748 19.7067 6.46081 16.2917 5.65831V4.85581C16.2917 3.84748 15.5083 3.02081 14.5 3.02081C13.4917 3.02081 12.7083 3.84748 12.7083 4.85581V5.65831C9.28167 6.46081 7.375 9.46581 7.375 13.0833V19L5 21.375V22.5625H24V21.375L21.625 19Z" fill="#4F4F4F"/>
            </svg>
        </div>
        <div class="button-label">
            <span>Notification Manager</span>
        </div>
    </div>
</div>

@php
    $hasUnseenPatchNotes = auth()->check() && \App\Services\PatchNoteService::hasUnseenRelease(auth()->id());
@endphp
<div id="profile-patch-notes-id" class="button-section-container">
    <div class="button-container {{ request()->routeIs('profile.patch-notes') ? 'force-active' : '' }}" onclick="proccedto('{{ route('profile.patch-notes') }}')">
        <div class="button-icon" style="position: relative;">
            <svg xmlns="http://www.w3.org/2000/svg" width="29" height="29" viewBox="0 0 24 24" fill="none">
                <path d="M19 3H5c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2V5c0-1.1-.9-2-2-2zm-5 14H7v-2h7v2zm3-4H7v-2h10v2zm0-4H7V7h10v2z" fill="#4F4F4F"/>
            </svg>
            @if($hasUnseenPatchNotes)
                <span style="position: absolute; top: 2px; right: 2px; width: 8px; height: 8px; border-radius: 50%; background: #0ea5e9; box-shadow: 0 0 0 2px #ffffff;" title="New patch notes available"></span>
            @endif
        </div>
        <div class="button-label">
            <span>Patch Notes</span>
        </div>
    </div>
</div>
