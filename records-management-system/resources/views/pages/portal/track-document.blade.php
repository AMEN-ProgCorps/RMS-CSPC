<?php

use App\Helpers\NetworkHelper;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts.portal')] #[Title('Track Document')] class extends Component
{
    public string $trackingNumber = '';
    public bool $isProcessing = false;
    public string $deviceInfoJson = '';

    /**
     * Tracks action.
     *
     * @param ?string $code
     * @param ?string $deviceInfo
     *
     * @return void
     */
    public function track(?string $code = null, ?string $deviceInfo = null): void
    {
        if (!empty($code)) {
            $this->trackingNumber = trim($code);
        }
        if (!empty($deviceInfo)) {
            $this->deviceInfoJson = $deviceInfo;
        }

        $this->validate([
            'trackingNumber' => ['required', 'string'],
        ]);

        $ip = NetworkHelper::getClientIp();
        $rateKey = 'track_doc:' . $ip;

        // Server-side brute force protection: max 20 attempts per 10 min window per IP
        if (RateLimiter::tooManyAttempts($rateKey, 20)) {
            $seconds = RateLimiter::availableIn($rateKey);
            $mins = max(1, (int) ceil($seconds / 60));
            $this->dispatch('track-result', status: 'rate-limited', message: "Too many tracking attempts from your network. Please try again in {$mins} minute(s).");
            return;
        }
        RateLimiter::hit($rateKey, 600);

        $input = trim($this->trackingNumber);
        $decoded = base64_decode($input, true);
        if ($decoded !== false && ctype_print($decoded)) {
            $this->trackingNumber = trim($decoded);
        }

        $code = $this->trackingNumber;
        $deviceInfo = $this->deviceInfoJson ? json_decode($this->deviceInfoJson, true) : [];
        $deviceId   = $deviceInfo['device_id'] ?? 'unknown';
        $attempts   = (int) ($deviceInfo['document_tracked_within_10_minutes'] ?? 1);

        $status = match (true) {
            $attempts >= 3 => 'blocked',
            $attempts === 2 => 'danger',
            default        => 'warning',
        };

        // First level validation: check if QR exists or matches a control number
        $qrExists = DB::table('dts_qr_code')->where('code_id', $code)->exists();
        $cnExists = DB::table('dts_transaction_details')->where('control_number', $code)->exists();

        if (!$qrExists && !$cnExists) {
            try {
                DB::table('sys_tracking_devices_log')->insert([
                    'tracked_id'        => null,
                    'device_id'         => $deviceId,
                    'email'             => null,
                    'current_timestamp' => now(),
                    'status'            => $status,
                    'created_at'        => now(),
                    'updated_at'        => now(),
                ]);
            } catch (\Exception $e) {}

            $this->dispatch('track-result', status: 'not-found');
            return;
        }

        try {
            // Phase 2: Check if tracking number exists in dts_transactions or transaction details and has email access
            $exists = DB::table('dts_transactions as dt')
                ->join('dts_transaction_details as dtd', 'dtd.id', '=', 'dt.transaction_id')
                ->where('dtd.is_active', 1)
                ->where(function($q) use ($code) {
                    $q->where('dt.qr_code', $code)
                      ->orWhere('dtd.control_number', $code);
                })
                ->whereNotNull('dtd.email_access')
                ->exists();

            if (! $exists) {
                DB::table('sys_tracking_devices_log')->insert([
                    'tracked_id'        => null,
                    'device_id'         => $deviceId,
                    'email'             => null,
                    'current_timestamp' => now(),
                    'status'            => $status,
                    'created_at'        => now(),
                    'updated_at'        => now(),
                ]);

                $this->dispatch('track-result', status: 'not-found');
                return;
            }

            // Phase 3: Redirect to tracked results page
            session(['tracking_target_number' => $code]);
            $this->dispatch('track-result', status: 'found');
            $this->redirect(route('tracked', ['number' => $code]), navigate: true);

        } catch (\Illuminate\Database\QueryException $e) {
            $this->dispatch('track-result', status: 'db-error');
        }
    }
};
?>

@push('styles')
    <script>
        if (window.self !== window.top) {
            window.top.location.href = window.location.href;
        }
    </script>
    @vite(['resources/css/login.css', 'resources/css/track-document.css'])
@endpush

<div class="salesskip-viewport-root livewire-root" id="track-document-viewport-root">
    <div class="salesskip-split-container" id="main-swipe-wrapper" style="--login-bg: url('{{ asset('images/background.webp') }}');">
        <!-- LEFT PANEL: Campus Photo Hero with Welcome & Developers -->
        <div class="hero-blue-pane" id="pane-blue">
            <div class="hero-inner-content">
            <!-- Symmetrical top spacer matching white top bar -->
            <div class="hero-top-spacer" aria-hidden="true"></div>

            <!-- Middle: Main Heading, Welcome & Developers -->
            <div class="hero-middle-section">
                <h1 class="hero-heading">
                    CSPC<br>
                    <span>Records Management System</span>
                </h1>

                <p class="hero-welcome-text">
                    Welcome to the centralized portal for the Records Management System (RMS) at Camarines Sur Polytechnic Colleges (CSPC). Developed under the leadership of the Records and Freedom of Information Unit (RFIU) in collaboration with the Information and Communications Technology Unit (ICTU), this modernized web application platform enhances institutional transparency, document traceability, and operational accountability across all campus administrative offices.
                </p>

                <!-- Developers & Collaborators Section -->
                <div class="developers-plain-section">
                    <div class="developers-credits-group">
                        <div class="developers-plain-tag">Developers</div>
                        <ul class="developers-plain-names">
                            <li>John Albert T. Lagriada</li>
                            <li>Jan Russel S. Luce&ntilde;a</li>
                            <li>Shanice R. Magbanua</li>
                            <li>Jeroboam T. Oliveros</li>
                            <li>Kurt Gabrielle B. Zabala</li>
                        </ul>
                    </div>
                    <div class="developers-credits-group">
                        <div class="developers-plain-tag">Collaborators</div>
                        <ul class="developers-plain-names">
                            <li>Joemle M. Agravante</li>
                            <li>Ni&ntilde;o A. Bermundo</li>
                            <li>Jim Kenneth L. Bolalin</li>
                            <li>Elijah Joss R. Dela Fuente</li>
                            <li>Alliah Tradio</li>
                        </ul>
                    </div>
                </div>
            </div>

            <!-- Bottom Copyright -->
            <div class="hero-bottom-section">
                <span>&copy; {{ date('Y') }} CSPC Records Management System. All rights reserved.</span>
            </div>
        </div>
    </div>

    <!-- RIGHT PANEL: Clean White Minimalist Form (Default view on mobile) -->
    <div class="form-white-pane" id="pane-white">
        <!-- Top Header: Brand Name + Back to Login -->
        <div class="white-top-bar">
            <div class="white-brand-header">
                <img src="{{ asset('images/cspc.webp') }}" alt="CSPC Seal" class="white-brand-seal">
                <span class="white-brand-name">RMS CSPC</span>
            </div>

            <a href="{{ route('login') }}" class="white-track-btn">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                    <line x1="19" y1="12" x2="5" y2="12"></line>
                    <polyline points="12 19 5 12 12 5"></polyline>
                </svg>
                <span>Login</span>
            </a>
        </div>

        <!-- Center Tracking Area -->
        <div class="white-center-area">
            <div class="white-form-box">
                <div class="welcome-header-group">
                    <h2 class="welcome-heading">TRACK DOCUMENT</h2>
                    <p class="welcome-subheading">
                        Enter your tracking number or scan QR code to check your document status without logging in.
                    </p>
                </div>

                @if(session('error') || session('status') || session('warning') || $errors->any())
                    <div class="clean-alert-error" role="alert">
                        <svg class="alert-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" width="20" height="20">
                            <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7 4a1 1 0 11-2 0 1 1 0 012 0zm-1-9a1 1 0 00-1 1v4a1 1 0 102 0V6a1 1 0 00-1-1z" clip-rule="evenodd" />
                        </svg>
                        <div class="alert-msg">
                            @if(session('error'))
                                <span>{{ session('error') }}</span>
                            @elseif(session('warning'))
                                <span>{{ session('warning') }}</span>
                            @elseif(session('status'))
                                <span>{{ session('status') }}</span>
                            @elseif($errors->any())
                                <span>{{ $errors->first() }}</span>
                            @endif
                        </div>
                    </div>
                @endif

                <form id="track-form" class="track-form-box" onsubmit="return false;">
                    <div class="track-input-wrapper">
                        <svg class="track-input-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="11" cy="11" r="8"></circle>
                            <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                        </svg>
                        <input wire:model="trackingNumber" id="tracking-input" type="text" placeholder="Enter tracking number" class="track-input-field" required autocomplete="off" onkeydown="if(event.key==='Enter'){event.preventDefault();event.stopPropagation();return false;}">
                    </div>

                    <div class="track-btn-row">
                        <button type="button" id="open-public-scanner-btn" class="track-scan-btn" title="Scan QR Code">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <rect x="3" y="3" width="7" height="7"></rect>
                                <rect x="14" y="3" width="7" height="7"></rect>
                                <rect x="14" y="14" width="7" height="7"></rect>
                                <rect x="3" y="14" width="7" height="7"></rect>
                            </svg>
                            <span>Scan QR</span>
                        </button>

                        <button type="button" id="track-submit-btn" class="track-submit-btn" onclick="window.submitTracking();">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                <circle cx="11" cy="11" r="8"></circle>
                                <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                            </svg>
                            <span>Track Document</span>
                        </button>
                    </div>
                </form>

                <div class="bottom-support-info">
                    <p class="unit-text">Records and Freedom of Information Unit (RFIU)</p>
                    <p class="college-text">Camarines Sur Polytechnic Colleges</p>
                </div>
            </div>
        </div>

        <!-- Symmetrical bottom spacer matching hero bottom copyright -->
        <div class="white-bottom-spacer" aria-hidden="true"></div>
    </div>
    </div> <!-- /.salesskip-split-container -->

    <!-- Public QR Scanner Modal -->
    <div id="public-scanner-modal" class="scanner-backdrop" style="display: none;" wire:ignore>
        <div class="scanner-modal-card">
            <div class="scanner-modal-header">
                <div>
                    <h3 class="scanner-modal-title">Scan Document QR Code</h3>
                    <p class="scanner-modal-desc">Point your camera at the QR code or upload an image file</p>
                </div>
                <button type="button" id="close-public-scanner-btn" class="scanner-modal-close" aria-label="Close modal">&times;</button>
            </div>

            <div class="scanner-tabs">
                <button type="button" id="tab-camera-btn" class="scanner-tab-btn active">Camera Scan</button>
                <button type="button" id="tab-file-btn" class="scanner-tab-btn">Upload Image</button>
            </div>

            <!-- Camera Viewport Panel -->
            <div id="scanner-camera-panel" class="scanner-panel">
                <div class="scanner-viewport-wrapper">
                    <div id="public-qr-preview"></div>
                    <div id="public-camera-placeholder" class="scanner-placeholder">
                        <div class="scanner-loading-spinner"></div>
                        <span>Initializing Camera Feed...</span>
                    </div>
                </div>
                <div class="scanner-camera-controls">
                    <button type="button" id="scanner-switch-camera-btn" class="scanner-secondary-btn" style="display: none;">
                        Switch Camera
                    </button>
                    <span id="scanner-camera-status" class="scanner-camera-status">Position QR code inside the frame</span>
                </div>
            </div>

            <!-- Image File Upload Panel -->
            <div id="scanner-file-panel" class="scanner-panel" style="display: none;">
                <label for="public-qr-file-input" class="scanner-file-dropzone" id="scanner-dropzone">
                    <svg xmlns="http://www.w3.org/2000/svg" width="38" height="38" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                        <polyline points="17 8 12 3 7 8"></polyline>
                        <line x1="12" y1="3" x2="12" y2="15"></line>
                    </svg>
                    <span class="dropzone-text">Click to choose or drag & drop QR code image</span>
                    <span class="dropzone-hint">Supports PNG, JPG, JPEG, WEBP, BMP</span>
                    <input type="file" id="public-qr-file-input" accept="image/*" style="display: none;">
                </label>
                <div id="scanner-file-status" class="scanner-file-status" style="display: none;"></div>
            </div>
        </div>
    </div>

    <!-- Tracking Progress & Result Modal -->
    <div id="tracking-status-modal" class="clean-modal-backdrop" style="display: none;" wire:ignore>
        <div class="clean-modal-card">
            <div id="tsm-icon-wrap" class="clean-modal-icon-wrap loading">
                <div id="tsm-spinner" class="clean-modal-spinner"></div>
                <svg id="tsm-icon-success" style="display: none;" width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                    <polyline points="20 6 9 17 4 12"></polyline>
                </svg>
                <svg id="tsm-icon-error" style="display: none;" width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="12" r="10"></circle>
                    <line x1="12" y1="8" x2="12" y2="12"></line>
                    <line x1="12" y1="16" x2="12.01" y2="16"></line>
                </svg>
            </div>

            <h3 id="tsm-title" class="clean-modal-title">Tracking Document</h3>

            <div id="tsm-code-badge" style="margin-top: 10px; display: none;">
                <span class="tracked-code-pill" id="tsm-code-val"></span>
            </div>

            <p id="tsm-message" class="clean-modal-body">Searching and verifying document transaction...</p>

            <button type="button" id="tsm-close-btn" class="clean-modal-btn" style="display: none;">Close</button>
        </div>
    </div>
</div>

@push('scripts')
<script>
    // ==========================================
    // 1. PREVENT PINCH ZOOM & DOUBLE-TAP ZOOM
    // ==========================================
    (function preventPinchZoom() {
        const metaViewport = document.querySelector('meta[name="viewport"]');
        if (metaViewport) {
            metaViewport.setAttribute('content', 'width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no');
        }

        // Prevent multi-touch gestures (pinch zoom)
        document.addEventListener('touchstart', (e) => {
            if (e.touches.length > 1) {
                e.preventDefault();
            }
        }, { passive: false });

        // Prevent fast double-tap zooming on iOS Safari & mobile Chrome
        let lastTouchEnd = 0;
        document.addEventListener('touchend', (e) => {
            const now = Date.now();
            if (now - lastTouchEnd <= 300) {
                e.preventDefault();
            }
            lastTouchEnd = now;
        }, { passive: false });

        // Prevent iOS Safari gesture zoom events
        document.addEventListener('gesturestart', (e) => e.preventDefault());
        document.addEventListener('gesturechange', (e) => e.preventDefault());
        document.addEventListener('gestureend', (e) => e.preventDefault());
    })();

    // ==========================================
    // 2. MOBILE TOUCH SWIPE INTERACTION
    // ==========================================
    let currentActivePane = 'white';

    /**
     * Checks whether mobile condition is met.
     */
    function isMobile() {
        return window.innerWidth <= 992;
    }

    /**
     * Initializes and sets up mobile swipe.
     */
    function initMobileSwipe() {
        const wrapper = document.getElementById('main-swipe-wrapper');
        const whitePane = document.getElementById('pane-white');
        if (isMobile() && wrapper && whitePane) {
            wrapper.scrollTo({ left: whitePane.offsetLeft, behavior: 'instant' });
            currentActivePane = 'white';
        }
    }

    /**
     * Initializes and sets up swipe.
     */
    function setupSwipe() {
        const wrapper = document.getElementById('main-swipe-wrapper');
        const whitePane = document.getElementById('pane-white');

        initMobileSwipe();

        if (wrapper && !wrapper.dataset.scrollBound) {
            wrapper.dataset.scrollBound = "true";
            wrapper.addEventListener('scroll', () => {
                if (isMobile() && whitePane) {
                    currentActivePane = (wrapper.scrollLeft < whitePane.offsetLeft / 2) ? 'blue' : 'white';
                }
            }, { passive: true });
        }
    }

    document.addEventListener('DOMContentLoaded', setupSwipe);
    document.addEventListener('livewire:navigated', setupSwipe);

    window.addEventListener('resize', () => {
        const wrapper = document.getElementById('main-swipe-wrapper');
        if (!isMobile()) {
            if (wrapper) wrapper.scrollTo({ left: 0, behavior: 'instant' });
        } else {
            const whitePane = document.getElementById('pane-white');
            if (wrapper && whitePane) {
                const targetLeft = (currentActivePane === 'blue') ? 0 : whitePane.offsetLeft;
                wrapper.scrollTo({ left: targetLeft, behavior: 'instant' });
            }
        }
    });
<script src="{{ asset('vendor/html5-qrcode/html5-qrcode.min.js') }}"></script>
<script>
if (typeof Html5Qrcode === 'undefined') {
    document.write('<script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"><\/script>');
}
</script>
<script>
(function() {
    let publicHtml5QrCode = null;
    let availableCameras = [];
    let currentCameraIndex = 0;

    /**
     * Retrieves and returns modal.
     */
    function getModal() { return document.getElementById('public-scanner-modal'); }
    /**
     * Retrieves and returns input.
     */
    function getInput() { return document.getElementById('tracking-input'); }
    /**
     * Retrieves and returns form.
     */
    function getForm() { return document.getElementById('track-form'); }

    let currentFacingMode = 'environment';

    /**
     * Clears and resets public media tracks.
     */
    function releasePublicMediaTracks() {
        try {
            const preview = document.getElementById('public-qr-preview');
            const videos = preview ? preview.querySelectorAll('video') : document.querySelectorAll('#public-scanner-modal video');
            videos.forEach(v => {
                if (v.srcObject && typeof v.srcObject.getTracks === 'function') {
                    v.srcObject.getTracks().forEach(track => {
                        try { track.stop(); } catch(e) {}
                    });
                    v.srcObject = null;
                }
            });
        } catch (e) {
            console.warn('Error releasing public tracks:', e);
        }
    }

    /**
     * Stops and cleans up public scanner.
     */
    async function stopPublicScanner() {
        if (publicHtml5QrCode) {
            try {
                if (publicHtml5QrCode.isScanning) {
                    await publicHtml5QrCode.stop();
                }
                publicHtml5QrCode.clear();
            } catch(e) {}
            publicHtml5QrCode = null;
        }
        releasePublicMediaTracks();
    }

    /**
     * Displays the scanner modal.
     */
    async function openScannerModal() {
        const modal = getModal();
        if (!modal) return;
        modal.style.display = 'flex';
        switchTab('camera');
    }

    /**
     * Closes and hides the scanner modal.
     */
    async function closeScannerModal() {
        const modal = getModal();
        if (modal) modal.style.display = 'none';
        await stopPublicScanner();
        resetFileStatus();
    }

    /**
     * Toggles or switches tab.
     *
     * @param {*} tab
     */
    function switchTab(tab) {
        const camBtn = document.getElementById('tab-camera-btn');
        const fileBtn = document.getElementById('tab-file-btn');
        const camPanel = document.getElementById('scanner-camera-panel');
        const filePanel = document.getElementById('scanner-file-panel');

        if (tab === 'camera') {
            if (camBtn) camBtn.classList.add('active');
            if (fileBtn) fileBtn.classList.remove('active');
            if (camPanel) camPanel.style.display = '';
            if (filePanel) filePanel.style.display = 'none';
            startCamera();
        } else {
            if (fileBtn) fileBtn.classList.add('active');
            if (camBtn) camBtn.classList.remove('active');
            if (filePanel) filePanel.style.display = '';
            if (camPanel) camPanel.style.display = 'none';
            stopPublicScanner();
        }
    }

    /**
     * Starts and initializes camera.
     *
     * @param {*} cameraTarget
     */
    async function startCamera(cameraTarget = null) {
        const placeholder = document.getElementById('public-camera-placeholder');
        const statusEl = document.getElementById('scanner-camera-status');
        const switchBtn = document.getElementById('scanner-switch-camera-btn');

        if (placeholder) {
            placeholder.style.display = 'flex';
            placeholder.innerHTML = '<div class="scanner-loading-spinner"></div><span>Starting camera feed...</span>';
        }
        if (statusEl) statusEl.textContent = 'Position QR code inside the frame';

        await stopPublicScanner();

        if (typeof Html5Qrcode === 'undefined') {
            if (placeholder) placeholder.innerHTML = '⚠️ Scanner library loading... Please check your network connection.';
            return;
        }

        try {
            publicHtml5QrCode = new Html5Qrcode("public-qr-preview");

            // Enumerate cameras if not already done
            if (availableCameras.length === 0) {
                try {
                    const devices = await Html5Qrcode.getCameras();
                    if (devices && devices.length > 0) {
                        availableCameras = devices;
                    }
                } catch(e) {}
            }

            const isTouch = ('ontouchstart' in window) || (navigator.maxTouchPoints > 0) || (window.matchMedia && window.matchMedia('(pointer: coarse)').matches);

            if (switchBtn) {
                switchBtn.style.display = (availableCameras.length > 1 || isTouch) ? 'inline-block' : 'none';
            }

            const qrConfig = {
                fps: 20,
                qrbox: function(viewfinderWidth, viewfinderHeight) {
                    const minDimension = Math.min(viewfinderWidth, viewfinderHeight);
                    let boxSize = Math.floor(minDimension * 0.75);
                    if (boxSize < 200 && minDimension >= 200) boxSize = 200;
                    return { width: boxSize, height: boxSize };
                }
            };

            let attempts = [];
            if (cameraTarget === 'environment' || cameraTarget === 'user') {
                currentFacingMode = cameraTarget;
                attempts = [
                    { facingMode: cameraTarget },
                    { facingMode: { exact: cameraTarget } }
                ];
            } else if (cameraTarget) {
                attempts = [
                    { deviceId: cameraTarget },
                    { deviceId: { exact: cameraTarget } },
                    cameraTarget
                ];
            } else {
                currentFacingMode = 'environment';
                attempts = [
                    { facingMode: "environment" },
                    { facingMode: "user" }
                ];
            }

            let started = false;
            let lastErr = null;

            for (const att of attempts) {
                try {
                    await publicHtml5QrCode.start(
                        att,
                        qrConfig,
                        (decodedText) => {
                            handleSuccessfulScan(decodedText);
                        },
                        () => {}
                    );
                    started = true;
                    break;
                } catch (err) {
                    lastErr = err;
                }
            }

            if (!started) {
                throw lastErr || new Error('Could not start camera');
            }

            // After camera permission is granted, refresh device list
            if (availableCameras.length <= 1) {
                try {
                    const postDevices = await Html5Qrcode.getCameras();
                    if (postDevices && postDevices.length > 0) {
                        availableCameras = postDevices;
                        if (switchBtn && (availableCameras.length > 1 || isTouch)) {
                            switchBtn.style.display = 'inline-block';
                        }
                    }
                } catch(e) {}
            }

            if (placeholder) placeholder.style.display = 'none';
        } catch (err) {
            console.error('Public camera start failed:', err);
            if (placeholder) {
                placeholder.style.display = 'flex';
                placeholder.innerHTML = 'Camera access unavailable or permission denied.<br><small style="margin-top:6px;opacity:0.8;">You can switch to the "Upload Image" tab to scan a QR image.</small>';
            }
            if (statusEl) statusEl.textContent = 'Camera unavailable';
        }
    }

    /**
     * Toggles or switches camera.
     */
    async function switchCamera() {
        if (availableCameras && availableCameras.length > 1) {
            currentCameraIndex = (currentCameraIndex + 1) % availableCameras.length;
            const targetCamera = availableCameras[currentCameraIndex];
            await startCamera(targetCamera.id);
        } else {
            currentFacingMode = (currentFacingMode === 'environment' ? 'user' : 'environment');
            await startCamera(currentFacingMode);
        }
    }

    /**
     * Handles successful scan event or response.
     *
     * @param {*} decodedText
     */
    function handleSuccessfulScan(decodedText) {
        const cleaned = decodedText ? decodedText.trim() : '';
        if (!cleaned) return;

        const input = getInput();
        if (input) {
            input.value = cleaned;
            input.dispatchEvent(new Event('input', { bubbles: true }));
        }

        // Update Livewire model directly
        if (typeof @this !== 'undefined' && @this.set) {
            @this.set('trackingNumber', cleaned);
        } else {
            let livewireRoot = document.querySelector('.livewire-root');
            let component = (typeof Livewire !== 'undefined' && livewireRoot) 
                ? Livewire.find(livewireRoot.getAttribute('wire:id')) 
                : null;
            if (component) {
                component.set('trackingNumber', cleaned);
            }
        }

        closeScannerModal();
    }

    /**
     * Sets the file status value.
     *
     * @param {*} msg
     * @param {*} type
     */
    function setFileStatus(msg, type) {
        const el = document.getElementById('scanner-file-status');
        if (!el) return;
        el.className = 'scanner-file-status ' + (type || '');
        el.textContent = msg;
        el.style.display = 'block';
    }

    /**
     * Clears and resets file status.
     */
    function resetFileStatus() {
        const el = document.getElementById('scanner-file-status');
        if (el) {
            el.style.display = 'none';
            el.textContent = '';
        }
        const fileInput = document.getElementById('public-qr-file-input');
        if (fileInput) fileInput.value = '';
    }

    /**
     * Handles file scan event or response.
     *
     * @param {*} file
     */
    async function handleFileScan(file) {
        if (!file || !file.type.startsWith('image/')) {
            setFileStatus('Please select a valid image file (PNG, JPG, WEBP).', 'error');
            return;
        }

        setFileStatus('Scanning image for QR code...', '');

        if (typeof Html5Qrcode === 'undefined') {
            setFileStatus('Scanner library not loaded yet.', 'error');
            return;
        }

        try {
            const tempScanner = new Html5Qrcode("public-qr-preview");
            const decodedText = await tempScanner.scanFile(file, true);
            setFileStatus('QR Code detected! Loading document...', 'success');
            setTimeout(() => {
                handleSuccessfulScan(decodedText);
            }, 300);
        } catch (err) {
            setFileStatus('No QR code found in this image. Please try another image or use the camera.', 'error');
        }
    }

    /**
     * Initializes and sets up public scanner.
     */
    function setupPublicScanner() {
        const openBtn = document.getElementById('open-public-scanner-btn');
        const closeBtn = document.getElementById('close-public-scanner-btn');
        const modal = getModal();
        const tabCam = document.getElementById('tab-camera-btn');
        const tabFile = document.getElementById('tab-file-btn');
        const switchBtn = document.getElementById('scanner-switch-camera-btn');
        const fileInput = document.getElementById('public-qr-file-input');
        const dropzone = document.getElementById('scanner-dropzone');

        if (openBtn) {
            openBtn.onclick = (e) => { e.preventDefault(); openScannerModal(); };
        }
        if (closeBtn) {
            closeBtn.onclick = (e) => { e.preventDefault(); closeScannerModal(); };
        }
        if (modal) {
            modal.onclick = (e) => {
                if (e.target === modal) closeScannerModal();
            };
        }
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && modal && modal.style.display === 'flex') {
                closeScannerModal();
            }
        });

        if (tabCam) tabCam.onclick = () => switchTab('camera');
        if (tabFile) tabFile.onclick = () => switchTab('file');
        if (switchBtn) switchBtn.onclick = () => switchCamera();

        if (fileInput) {
            fileInput.onchange = (e) => {
                if (e.target.files && e.target.files[0]) {
                    handleFileScan(e.target.files[0]);
                }
            };
        }

        if (dropzone) {
            ['dragenter', 'dragover'].forEach(name => {
                dropzone.addEventListener(name, (e) => {
                    e.preventDefault();
                    dropzone.classList.add('dragover');
                });
            });
            ['dragleave', 'drop'].forEach(name => {
                dropzone.addEventListener(name, (e) => {
                    e.preventDefault();
                    dropzone.classList.remove('dragover');
                });
            });
            dropzone.addEventListener('drop', (e) => {
                if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0]) {
                    handleFileScan(e.dataTransfer.files[0]);
                }
            });
        }
    }

    document.addEventListener('livewire:navigated', setupPublicScanner);
    document.addEventListener('DOMContentLoaded', setupPublicScanner);
})();
</script>
<script>
(function () {
    const STORAGE_KEY  = 'rms_tracking_device';
    const MAX_ATTEMPTS = 3;
    const WINDOW_MS    = 10 * 60 * 1000; // 10 minutes
    const BLOCK_MS     = 50 * 60 * 1000; // 50 minutes
    const CSPC_PATTERN = /^[^@]+@(cspc\.edu\.ph|[^@]+\.cspc\.edu\.ph)$/i;

    const wait = ms => new Promise(r => setTimeout(r, ms));
    const step = () => wait(160);
    let submitting = false;
    let cleanupTrackResult = null;

    /**
     * Retrieves and returns device.
     */
    function getDevice() {
        try { return JSON.parse(localStorage.getItem(STORAGE_KEY)); } catch { return null; }
    }

    /**
     * Persists device to local storage or state.
     *
     * @param {*} d
     */
    function saveDevice(d) { localStorage.setItem(STORAGE_KEY, JSON.stringify(d)); }

    /**
     * Initializes and sets up device.
     */
    function initDevice() {
        let d = getDevice();
        if (!d || typeof d !== 'object') {
            d = {
                device_id: 'dev_' + Date.now() + '_' + Math.random().toString(36).slice(2, 10),
                document_tracked_within_10_minutes: 0,
                last_document_tracked_at: null,
                email_used_on_verification: null,
                is_email_not_cspc: false,
                device_blocked_until: null,
            };
            saveDevice(d);
        }
        return d;
    }

    /**
     * Displays the tracking modal.
     *
     * @param {*} type
     * @param {*} title
     * @param {*} message
     * @param {*} code
     * @param {*} showClose
     */
    window.showTrackingModal = function (type, title, message, code = '', showClose = false) {
        const modalEl = document.getElementById('tracking-status-modal');
        const iconWrapEl = document.getElementById('tsm-icon-wrap');
        const spinnerEl = document.getElementById('tsm-spinner');
        const iconSuccessEl = document.getElementById('tsm-icon-success');
        const iconErrorEl = document.getElementById('tsm-icon-error');
        const titleEl = document.getElementById('tsm-title');
        const codeBadgeEl = document.getElementById('tsm-code-badge');
        const codeValEl = document.getElementById('tsm-code-val');
        const messageEl = document.getElementById('tsm-message');
        const closeBtnEl = document.getElementById('tsm-close-btn');

        if (!modalEl) return;
        modalEl.style.display = 'flex';
        if (iconWrapEl) iconWrapEl.className = 'clean-modal-icon-wrap ' + type;
        if (spinnerEl) spinnerEl.style.display = (type === 'loading') ? '' : 'none';
        if (iconSuccessEl) iconSuccessEl.style.display = (type === 'success') ? '' : 'none';
        if (iconErrorEl) iconErrorEl.style.display = (type === 'error' || type === 'warning') ? '' : 'none';
        if (titleEl) titleEl.textContent = title;
        if (code && codeValEl && codeBadgeEl) {
            codeBadgeEl.style.display = '';
            codeValEl.textContent = code;
        } else if (codeBadgeEl) {
            codeBadgeEl.style.display = 'none';
        }
        if (messageEl) messageEl.innerHTML = message;
        if (closeBtnEl) {
            closeBtnEl.style.display = showClose ? 'block' : 'none';
            closeBtnEl.onclick = window.hideTrackingModal;
        }
        modalEl.onclick = function (e) {
            if (e.target === modalEl && showClose) {
                window.hideTrackingModal();
            }
        };
    };

    /**
     * Closes and hides the tracking modal.
     */
    window.hideTrackingModal = function () {
        const modalEl = document.getElementById('tracking-status-modal');
        if (modalEl) modalEl.style.display = 'none';
        submitting = false;
        window.isTrackingSubmitting = false;
    };

    /**
     * Submits and sends tracking request.
     */
    window.submitTracking = async function () {
        if (submitting || window.isTrackingSubmitting) return;

        const inputEl = document.getElementById('tracking-input');
        const codeVal = inputEl ? inputEl.value.trim() : '';
        if (!codeVal) {
            window.showTrackingModal(
                'warning',
                'Tracking Number Required',
                'Please enter or scan a valid tracking number to track your document.',
                '',
                true
            );
            if (inputEl) inputEl.focus();
            return;
        }

        let d = initDevice();
        const nowMs = Date.now();

        // Unblock if block period has expired
        if (d.device_blocked_until) {
            const blockedUntil = new Date(d.device_blocked_until).getTime();
            if (nowMs < blockedUntil) {
                const mins = Math.ceil((blockedUntil - nowMs) / 60000);
                window.showTrackingModal(
                    'warning',
                    'Device Rate-Limited',
                    'Your device is temporarily rate-limited (' + mins + ' min remaining).',
                    codeVal,
                    true
                );
                return;
            }
            d.device_blocked_until = null;
            d.document_tracked_within_10_minutes = 0;
            d.last_document_tracked_at = null;
            saveDevice(d);
        }

        // Reset counter if 10-minute window expired
        if (d.last_document_tracked_at) {
            const lastMs = new Date(d.last_document_tracked_at).getTime();
            if (nowMs - lastMs > WINDOW_MS) {
                d.document_tracked_within_10_minutes = 0;
                d.last_document_tracked_at = null;
                saveDevice(d);
            }
        }

        // Block if limit reached
        if (d.document_tracked_within_10_minutes >= MAX_ATTEMPTS) {
            d.device_blocked_until = new Date(nowMs + BLOCK_MS).toISOString();
            saveDevice(d);
            window.showTrackingModal(
                'warning',
                'Device Rate-Limited',
                'Too many failed attempts. Your device has been blocked for 50 minutes.',
                codeVal,
                true
            );
            return;
        }

        // Phase 1.4 — evaluate email domain
        if (d.email_used_on_verification) {
            d.is_email_not_cspc = !CSPC_PATTERN.test(d.email_used_on_verification);
            saveDevice(d);
        }

        submitting = true;
        window.isTrackingSubmitting = true;

        // Show loading modal immediately
        window.showTrackingModal(
            'loading',
            'Tracking Document',
            'Searching and validating tracking number with the server...',
            codeVal,
            false
        );

        let comp = null;
        const rootEl = document.getElementById('track-document-viewport-root');
        if (rootEl && typeof Livewire !== 'undefined') {
            comp = Livewire.find(rootEl.getAttribute('wire:id'));
        }
        if (!comp) {
            const wireEl = document.querySelector('[wire\\:id]');
            if (wireEl && typeof Livewire !== 'undefined') {
                comp = Livewire.find(wireEl.getAttribute('wire:id'));
            }
        }
        if (!comp && typeof @this !== 'undefined') {
            comp = @this;
        }

        if (comp) {
            try {
                await comp.call('track', codeVal, JSON.stringify(d));
            } catch (err) {
                submitting = false;
                window.isTrackingSubmitting = false;
                window.showTrackingModal('error', 'Validation Request Failed', 'Please check your connection and try again.', codeVal, true);
            }
        } else {
            submitting = false;
            window.isTrackingSubmitting = false;
            window.showTrackingModal('error', 'Connection Error', 'Tracking service could not be initialized. Please refresh the page.', codeVal, true);
        }
    };

    /**
     * Initializes setup component.
     */
    function setup() {
        const form = document.getElementById('track-form');
        if (!form) return;

        initDevice();

        /**
         * Binds and registers result listener event listeners.
         */
        function bindResultListener() {
            if (typeof Livewire === 'undefined') return;
            if (cleanupTrackResult) { cleanupTrackResult(); cleanupTrackResult = null; }

            cleanupTrackResult = Livewire.on('track-result', function (data) {
                submitting = false;
                window.isTrackingSubmitting = false;

                let status = null;
                let msg = null;
                if (typeof data === 'string') {
                    status = data;
                } else if (data && typeof data === 'object') {
                    status = data.status || (data[0] && (data[0].status || data[0])) || null;
                    msg = data.message || (data[0] && data[0].message) || null;
                }

                let d = getDevice();
                const inputEl = document.getElementById('tracking-input');
                const codeVal = inputEl ? inputEl.value.trim() : '';

                if (status === 'not-found') {
                    if (d && typeof d === 'object') {
                        const nowMs = Date.now();
                        d.document_tracked_within_10_minutes = (d.document_tracked_within_10_minutes ?? 0) + 1;
                        d.last_document_tracked_at = new Date(nowMs).toISOString();
                        if (d.document_tracked_within_10_minutes >= MAX_ATTEMPTS) {
                            d.device_blocked_until = new Date(nowMs + BLOCK_MS).toISOString();
                        }
                        saveDevice(d);
                    }
                    window.showTrackingModal(
                        'error',
                        'Document Not Found',
                        'The tracking number could not be found in the records system. Please check your tracking number and try again.',
                        codeVal,
                        true
                    );
                } else if (status === 'found') {
                    if (d) {
                        d.document_tracked_within_10_minutes = 0;
                        d.device_blocked_until = null;
                        saveDevice(d);
                    }
                    window.showTrackingModal(
                        'success',
                        'Document Found!',
                        'Redirecting to transaction details and verification...',
                        codeVal,
                        false
                    );
                    setTimeout(() => {
                        window.location.href = '{{ route('tracked') }}?number=' + encodeURIComponent(codeVal);
                    }, 600);
                } else if (status === 'rate-limited') {
                    window.showTrackingModal(
                        'warning',
                        'Rate Limited',
                        msg || 'Too many attempts from your network. Please wait a few minutes.',
                        codeVal,
                        true
                    );
                } else if (status === 'db-error') {
                    window.showTrackingModal(
                        'error',
                        'Database Error',
                        'Cannot connect to the records database server. Please try again later or contact the Records Office.',
                        codeVal,
                        true
                    );
                }
            });
        }

        if (typeof Livewire !== 'undefined') {
            bindResultListener();
        } else {
            document.addEventListener('livewire:init', bindResultListener, { once: true });
        }

        const trackingInput = document.getElementById('tracking-input');
        if (trackingInput && !trackingInput.dataset.enterBound) {
            trackingInput.dataset.enterBound = 'true';
            trackingInput.addEventListener('keydown', function (e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    e.stopPropagation();
                    return false;
                }
            });
        }

        form.addEventListener('submit', function (e) {
            e.preventDefault();
            return false;
        });

        const submitBtn = document.getElementById('track-submit-btn');
        if (submitBtn && !submitBtn.dataset.clickBound) {
            submitBtn.dataset.clickBound = 'true';
            submitBtn.addEventListener('click', function (e) {
                e.preventDefault();
                window.submitTracking();
            });
        }
    }

    document.addEventListener('livewire:navigated', setup);
    document.addEventListener('DOMContentLoaded', setup);
})();
</script>
<script>
/**
 * Validates and verifies device status.
 */
window.checkDeviceStatus = function () {
    const KEY = 'rms_tracking_device';
    let d;
    try { d = JSON.parse(localStorage.getItem(KEY)); } catch { d = null; }

    if (!d) {
        console.warn('%c[RMS Debug] No device data found in localStorage.', 'color:#92400E;font-weight:700;');
        return null;
    }

    const now       = Date.now();
    const blockTs   = d.device_blocked_until ? new Date(d.device_blocked_until).getTime() : null;
    const isBlocked = blockTs !== null && now < blockTs;
    const minsLeft  = isBlocked ? Math.ceil((blockTs - now) / 60000) : 0;

    console.group('%c RMS — Device Status ', 'background:#1D4ED8;color:#fff;font-weight:700;border-radius:3px;padding:2px 8px;');
    console.log('%cdevice_id%c                         ', 'font-weight:700;color:#1D4ED8;', '', d.device_id ?? 'null');
    console.log('%cdocument_tracked_within_10_minutes%c', 'font-weight:700;color:#1D4ED8;', '', (d.document_tracked_within_10_minutes ?? 0) + ' / 3');
    console.log('%clast_document_tracked_at%c          ', 'font-weight:700;color:#1D4ED8;', '', d.last_document_tracked_at ?? 'null');
    console.log('%cemail_used_on_verification%c        ', 'font-weight:700;color:#1D4ED8;', '', d.email_used_on_verification ?? 'null');
    console.log('%cis_email_not_cspc%c                 ', 'font-weight:700;color:#1D4ED8;', '', d.is_email_not_cspc ?? false);
    console.log(
        '%cdevice_blocked_until%c              ',
        'font-weight:700;color:#1D4ED8;',
        isBlocked ? 'color:#B45309;font-weight:700;' : '',
        (d.device_blocked_until ?? 'null') + (isBlocked ? '  ⛔  blocked — ' + minsLeft + ' min remaining' : '')
    );
    console.groupEnd();

    return d;
};
/**
 * Clears and resets tracking device.
 */
window.resetTrackingDevice = function () {
    const KEY = 'rms_tracking_device';
    localStorage.removeItem(KEY);
    console.log('%c[RMS] Device tracking state reset.', 'color:#16a34a;font-weight:700;');
    return true;
};
</script>
@endpush
