<?php

use App\Helpers\SubsystemHelper;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.external-subsystem')] class extends Component
{
    public string $slug = '';
    public string $subsystemName = '';
    public string $subsystemVersion = '';
    public string $targetUrl = '';

    /** @var bool Whether the server-side embed diagnostic check has finished */
    public bool $checkDone = false;

    /** @var bool Whether a blocking embed error was detected */
    public bool $embedBlocked = false;

    /** @var string Short error title */
    public string $embedErrorTitle = '';

    /** @var string Human-readable explanation of why the iframe cannot load */
    public string $embedErrorReason = '';

    /** @var string Technical header/error detail detected */
    public string $embedErrorDetail = '';

    /** @var string Suggested fix for the administrator */
    public string $embedErrorFix = '';

    /** @var bool Allow user to dismiss overlay and view the raw iframe anyway */
    public bool $dismissErrorOverlay = false;

    public function mount(string $slug): mixed
    {
        if (! Auth::check()) {
            return redirect()->route('login');
        }

        $this->slug = $slug;
        $subsystem = SubsystemHelper::findActiveExternalBySlug($slug);

        if (! $subsystem || empty($subsystem->url) || ! SubsystemHelper::canAccessExternal($subsystem)) {
            return redirect()->route('portal');
        }

        if (! ($subsystem->is_iframe ?? false)) {
            return redirect()->away($subsystem->url);
        }

        $this->subsystemName = SubsystemHelper::resolveDisplayName($subsystem);
        $this->subsystemVersion = trim((string) ($subsystem->subsystem_version ?? ''));
        $this->targetUrl = (string) $subsystem->url;

        return null;
    }

    /**
     * Inspect the target URL's response headers (X-Frame-Options, CSP frame-ancestors,
     * SSL validity, and mixed content) to explain why the browser refused to embed it.
     */
    public function checkEmbedStatus(): void
    {
        $this->checkDone = false;
        $this->embedBlocked = false;
        $this->embedErrorTitle = '';
        $this->embedErrorReason = '';
        $this->embedErrorDetail = '';
        $this->embedErrorFix = '';
        $this->dismissErrorOverlay = false;

        $portalOrigin = request()->getSchemeAndHttpHost();
        $portalScheme = strtolower((string) parse_url($portalOrigin, PHP_URL_SCHEME));
        $targetScheme = strtolower((string) parse_url($this->targetUrl, PHP_URL_SCHEME));
        $targetHost = (string) (parse_url($this->targetUrl, PHP_URL_HOST) ?? $this->targetUrl);
        $targetOrigin = ($targetScheme && $targetHost)
            ? $targetScheme . '://' . $targetHost . (parse_url($this->targetUrl, PHP_URL_PORT) ? ':' . parse_url($this->targetUrl, PHP_URL_PORT) : '')
            : $this->targetUrl;

        // 1. Mixed content check (HTTPS portal embedding HTTP site)
        if ($portalScheme === 'https' && $targetScheme === 'http') {
            $this->embedBlocked = true;
            $this->embedErrorTitle = 'Blocked by Browser Mixed Content Policy';
            $this->embedErrorReason = "This portal is served over HTTPS ({$portalOrigin}), so browsers block embedding an insecure HTTP site ({$this->targetUrl}) inside an iframe.";
            $this->embedErrorDetail = "Portal: {$portalOrigin} (HTTPS) -> Target: {$targetOrigin} (HTTP)";
            $this->embedErrorFix = 'Enable HTTPS on the target server and update the subsystem URL to https:// in Admin Console -> Subsystems, or uncheck "Open inside RMS Portal Frame" to open it in a new tab.';
            $this->checkDone = true;
            return;
        }

        $sslUntrusted = false;
        $response = null;

        try {
            $response = Http::timeout(4)
                ->withOptions(['allow_redirects' => ['max' => 5]])
                ->withHeaders(['User-Agent' => 'RMS-Portal-Embed-Check/1.0'])
                ->get($this->targetUrl);
        } catch (\Throwable $e) {
            $msg = $e->getMessage();
            $looksLikeSsl = str_contains(strtolower($msg), 'ssl')
                || str_contains(strtolower($msg), 'certificate')
                || str_contains(strtolower($msg), 'curl error 60')
                || str_contains(strtolower($msg), 'curl error 51');

            if ($looksLikeSsl) {
                $sslUntrusted = true;
                try {
                    $response = Http::timeout(4)
                        ->withoutVerifying()
                        ->withOptions(['allow_redirects' => ['max' => 5]])
                        ->withHeaders(['User-Agent' => 'RMS-Portal-Embed-Check/1.0'])
                        ->get($this->targetUrl);
                } catch (\Throwable) {
                    $response = null;
                }
            }

            if (! $response) {
                if ($sslUntrusted) {
                    $this->embedBlocked = true;
                    $this->embedErrorTitle = 'Untrusted / Self-Signed SSL Certificate';
                    $this->embedErrorReason = "The target server ({$targetHost}) uses an SSL certificate that is not trusted by browsers, so the iframe cannot establish a secure connection.";
                    $this->embedErrorDetail = $msg;
                    $this->embedErrorFix = 'Install a trusted SSL certificate on the target server, or click "Open in New Tab" to accept the certificate in your browser first.';
                } else {
                    $this->embedBlocked = true;
                    $this->embedErrorTitle = 'Target Server Unreachable';
                    $this->embedErrorReason = "The server at {$targetHost} could not be reached or timed out when checking its connection.";
                    $this->embedErrorDetail = $msg;
                    $this->embedErrorFix = 'Verify that the target server is online, reachable from your network, and that the URL in Admin Console -> Subsystems is correct.';
                }
                $this->checkDone = true;
                return;
            }
        }

        // 2. Inspect Content-Security-Policy frame-ancestors
        $cspHeaders = $response->headers()['Content-Security-Policy']
            ?? $response->headers()['content-security-policy']
            ?? [];
        if (is_string($cspHeaders)) {
            $cspHeaders = [$cspHeaders];
        }

        foreach ($cspHeaders as $csp) {
            if (preg_match('/frame-ancestors\s+([^;]+)/i', (string) $csp, $m)) {
                $policy = trim($m[1]);
                if (! $this->isOriginAllowedByFrameAncestors($policy, $portalOrigin, $targetOrigin)) {
                    $this->embedBlocked = true;
                    $this->embedErrorTitle = 'Blocked by Target Server (CSP frame-ancestors)';
                    $this->embedErrorReason = "{$targetHost} explicitly restricts which sites can embed it in an iframe, and {$portalOrigin} is not in its allowed list.";
                    $this->embedErrorDetail = "Content-Security-Policy: frame-ancestors {$policy}";
                    $this->embedErrorFix = "On {$targetHost}, update its Content-Security-Policy header to include {$portalOrigin} (e.g. Content-Security-Policy: frame-ancestors 'self' {$portalOrigin};), or click Open in New Tab.";
                    $this->checkDone = true;
                    return;
                }
            }
        }

        // 3. Inspect X-Frame-Options
        $xfoHeaders = $response->headers()['X-Frame-Options']
            ?? $response->headers()['x-frame-options']
            ?? [];
        if (is_string($xfoHeaders)) {
            $xfoHeaders = [$xfoHeaders];
        }

        foreach ($xfoHeaders as $xfo) {
            $val = strtoupper(trim((string) $xfo));
            if ($val === 'DENY' || ($val === 'SAMEORIGIN' && strcasecmp($portalOrigin, $targetOrigin) !== 0)) {
                $this->embedBlocked = true;
                $this->embedErrorTitle = 'Refused to Connect (X-Frame-Options)';
                $this->embedErrorReason = "{$targetHost} sent an X-Frame-Options: {$val} security header, which instructs your browser to refuse loading it inside an iframe on {$portalOrigin}.";
                $this->embedErrorDetail = "X-Frame-Options: {$val}";
                $this->embedErrorFix = "On the target server ({$targetHost}), remove the X-Frame-Options header (in Nginx/Apache or app middleware) and replace it with: Content-Security-Policy: frame-ancestors 'self' {$portalOrigin}; — or switch this subsystem to Direct External Link in Admin Console -> Subsystems.";
                $this->checkDone = true;
                return;
            }
        }

        // 4. Inspect HTTP 403 Forbidden responses
        if ($response->status() === 403) {
            $serverHeader = trim((string) ($response->header('Server') ?? ''));
            $detail = 'HTTP 403 Forbidden from ' . $this->targetUrl;
            if ($serverHeader !== '') {
                $detail .= " (Server: {$serverHeader})";
            }

            $this->embedBlocked = true;
            $this->embedErrorTitle = 'Access Denied by Target Server (403 Forbidden)';
            $this->embedErrorReason = "{$targetHost} returned HTTP 403 Forbidden. This typically happens when the target server or WAF blocks embedded/cross-site requests, requires first-party session cookies (SameSite), or restricts access by origin/IP.";
            $this->embedErrorDetail = $detail;
            $this->embedErrorFix = "On {$targetHost}, check its Nginx/Apache/WAF rules and allow cross-site session cookies (SameSite=None; Secure over HTTPS), or serve it behind a same-origin reverse proxy on {$portalOrigin}. You can also click \"Try Loading Anyway\" or \"Open in New Tab\".";
            $this->checkDone = true;
            return;
        }

        // 5. If SSL was untrusted even though headers didn't block
        if ($sslUntrusted) {
            $this->embedBlocked = true;
            $this->embedErrorTitle = 'Untrusted / Self-Signed SSL Certificate';
            $this->embedErrorReason = "{$targetHost} responded, but its HTTPS certificate is self-signed or untrusted. Browsers typically block untrusted HTTPS sites inside iframes.";
            $this->embedErrorDetail = 'SSL certificate verification failed for ' . $this->targetUrl;
            $this->embedErrorFix = 'Click "Open in New Tab" to trust the certificate in your browser (or install a valid SSL certificate on the target server), then click Reload.';
            $this->checkDone = true;
            return;
        }

        $this->checkDone = true;
    }

    public function showFrameAnyway(): void
    {
        $this->dismissErrorOverlay = true;
    }

    protected function isOriginAllowedByFrameAncestors(string $policy, string $portalOrigin, string $targetOrigin): bool
    {
        $tokens = preg_split('/\s+/', trim($policy)) ?: [];
        foreach ($tokens as $token) {
            $t = strtolower(trim($token));
            if ($t === "'none'") {
                return false;
            }
            if ($t === '*') {
                return true;
            }
            if ($t === "'self'" && strcasecmp($portalOrigin, $targetOrigin) === 0) {
                return true;
            }
            if (strcasecmp(rtrim($t, '/'), rtrim($portalOrigin, '/')) === 0) {
                return true;
            }
        }

        return false;
    }

    public function rendering($view): void
    {
        $view->title('CSPC - ' . ($this->subsystemName ?: 'External Subsystem'));
    }
};
?>

@push('styles')
<style>
    .ext-sub-shell {
        display: flex;
        flex-direction: column;
        width: 100%;
        height: 100%;
        min-height: 0;
        background: #f8fafc;
    }
    [data-theme="dark"] .ext-sub-shell {
        background: #0b1120;
    }

    .ext-sub-toolbar {
        flex-shrink: 0;
        height: 40px;
        padding: 0 16px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        background: #ffffff;
        border-bottom: 1px solid #e2e8f0;
        box-sizing: border-box;
    }
    [data-theme="dark"] .ext-sub-toolbar {
        background: #0f172a;
        border-bottom-color: #1e293b;
    }

    .ext-sub-meta {
        display: flex;
        align-items: center;
        gap: 10px;
        min-width: 0;
    }
    .ext-sub-title {
        font-size: 13.5px;
        font-weight: 700;
        color: #0f172a;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    [data-theme="dark"] .ext-sub-title {
        color: #f8fafc;
    }

    .ext-sub-version {
        font-size: 11px;
        font-weight: 600;
        color: #003699;
        background: #eff6ff;
        border: 1px solid #bfdbfe;
        padding: 2px 8px;
        border-radius: 999px;
        flex-shrink: 0;
    }
    [data-theme="dark"] .ext-sub-version {
        color: #60a5fa;
        background: rgba(37, 99, 235, 0.16);
        border-color: rgba(37, 99, 235, 0.35);
    }

    .ext-sub-url-pill {
        font-size: 11.5px;
        color: #64748b;
        background: #f1f5f9;
        border: 1px solid #e2e8f0;
        padding: 2px 10px;
        border-radius: 999px;
        max-width: 340px;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    [data-theme="dark"] .ext-sub-url-pill {
        color: #94a3b8;
        background: #1e293b;
        border-color: #334155;
    }

    .ext-sub-actions {
        display: flex;
        align-items: center;
        gap: 8px;
        flex-shrink: 0;
    }
    .ext-sub-btn {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        height: 28px;
        padding: 0 11px;
        border-radius: 6px;
        font-size: 12px;
        font-weight: 600;
        text-decoration: none;
        cursor: pointer;
        border: 1px solid #cbd5e1;
        background: #ffffff;
        color: #334155;
        transition: all 0.15s ease;
    }
    .ext-sub-btn:hover {
        background: #f1f5f9;
        border-color: #94a3b8;
        color: #0f172a;
    }
    [data-theme="dark"] .ext-sub-btn {
        background: #1e293b;
        border-color: #334155;
        color: #e2e8f0;
    }
    [data-theme="dark"] .ext-sub-btn:hover {
        background: #334155;
        color: #ffffff;
    }
    .ext-sub-btn--primary {
        background: #003699;
        border-color: #003699;
        color: #ffffff;
    }
    .ext-sub-btn--primary:hover {
        background: #002873;
        border-color: #002873;
        color: #ffffff;
    }

    .ext-sub-frame-wrap {
        flex: 1 1 auto;
        min-height: 0;
        position: relative;
        width: 100%;
        background: #ffffff;
    }
    [data-theme="dark"] .ext-sub-frame-wrap {
        background: #0f172a;
    }

    .ext-sub-iframe {
        width: 100%;
        height: 100%;
        border: 0;
        display: block;
    }

    .ext-sub-loader {
        position: absolute;
        inset: 0;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        gap: 12px;
        background: rgba(248, 250, 252, 0.92);
        z-index: 5;
        transition: opacity 0.25s ease;
    }
    [data-theme="dark"] .ext-sub-loader {
        background: rgba(11, 17, 32, 0.92);
        color: #e2e8f0;
    }
    .ext-sub-loader.hidden {
        opacity: 0;
        pointer-events: none;
    }
    .ext-sub-spinner {
        width: 34px;
        height: 34px;
        border-radius: 50%;
        border: 3px solid #cbd5e1;
        border-top-color: #003699;
        animation: extSubSpin 0.8s linear infinite;
    }
    @keyframes extSubSpin {
        to { transform: rotate(360deg); }
    }

    .ext-sub-error-overlay {
        position: absolute;
        inset: 0;
        z-index: 10;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 24px;
        background: #f1f5f9;
        overflow-y: auto;
    }
    [data-theme="dark"] .ext-sub-error-overlay {
        background: #0b1120;
    }
    .ext-sub-error-card {
        width: 100%;
        max-width: 580px;
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        box-shadow: 0 12px 32px rgba(15, 23, 42, 0.08);
        overflow: hidden;
    }
    [data-theme="dark"] .ext-sub-error-card {
        background: #131c2e;
        border-color: #1e293b;
        box-shadow: 0 12px 32px rgba(0, 0, 0, 0.45);
    }
    .ext-sub-error-header {
        padding: 18px 22px;
        background: #fef2f2;
        border-bottom: 1px solid #fecaca;
        display: flex;
        align-items: center;
        gap: 14px;
    }
    [data-theme="dark"] .ext-sub-error-header {
        background: rgba(239, 68, 68, 0.12);
        border-bottom-color: rgba(239, 68, 68, 0.25);
    }
    .ext-sub-error-icon {
        width: 42px;
        height: 42px;
        border-radius: 12px;
        background: #fee2e2;
        color: #dc2626;
        border: 1px solid #fca5a5;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 18px;
        flex-shrink: 0;
    }
    [data-theme="dark"] .ext-sub-error-icon {
        background: rgba(239, 68, 68, 0.2);
        color: #f87171;
        border-color: rgba(239, 68, 68, 0.35);
    }
    .ext-sub-error-body {
        padding: 20px 22px;
        display: flex;
        flex-direction: column;
        gap: 14px;
        font-size: 13.5px;
        color: #334155;
        line-height: 1.55;
    }
    [data-theme="dark"] .ext-sub-error-body {
        color: #cbd5e1;
    }
    .ext-sub-code-box {
        font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace !important;
        font-size: 12px;
        background: #0f172a;
        color: #f87171;
        padding: 10px 14px;
        border-radius: 8px;
        word-break: break-all;
        border: 1px solid #1e293b;
    }
    .ext-sub-fix-box {
        background: #eff6ff;
        border: 1px solid #bfdbfe;
        color: #1e3a8a;
        padding: 12px 14px;
        border-radius: 10px;
        font-size: 12.5px;
        line-height: 1.5;
    }
    [data-theme="dark"] .ext-sub-fix-box {
        background: rgba(37, 99, 235, 0.14);
        border-color: rgba(59, 130, 246, 0.3);
        color: #bfdbfe;
    }
    .ext-sub-error-footer {
        padding: 14px 22px;
        background: #f8fafc;
        border-top: 1px solid #e2e8f0;
        display: flex;
        align-items: center;
        justify-content: flex-end;
        flex-wrap: wrap;
        gap: 8px;
    }
    [data-theme="dark"] .ext-sub-error-footer {
        background: #0f172a;
        border-top-color: #1e293b;
    }

    @media (max-width: 768px) {
        .ext-sub-url-pill,
        .ext-sub-version {
            display: none;
        }
    }
</style>
@endpush

<div class="ext-sub-shell" wire:init="checkEmbedStatus">
    <div class="ext-sub-toolbar">
        <div class="ext-sub-meta">
            <span class="ext-sub-title">
                <i class="fa-solid fa-window-maximize" style="color: #003699; margin-right: 6px;"></i>
                {{ $subsystemName }}
            </span>
            @if($subsystemVersion !== '')
                <span class="ext-sub-version">v{{ $subsystemVersion }}</span>
            @endif
            <span class="ext-sub-url-pill" title="{{ $targetUrl }}">{{ $targetUrl }}</span>
        </div>

        <div class="ext-sub-actions">
            <a href="{{ route('portal') }}" class="ext-sub-btn" title="Return to RMS Portal">
                <i class="fa-solid fa-arrow-left"></i>
                <span>Portal</span>
            </a>
            <button type="button" class="ext-sub-btn" id="ext-sub-reload-btn" wire:click="checkEmbedStatus" title="Reload Embedded Site & Re-check Connection">
                <i class="fa-solid fa-rotate-right"></i>
                <span>Reload</span>
            </button>
            <a href="{{ $targetUrl }}" target="_blank" rel="noopener noreferrer" class="ext-sub-btn ext-sub-btn--primary" title="Open directly in a new browser tab">
                <i class="fa-solid fa-arrow-up-right-from-square"></i>
                <span>Open in New Tab</span>
            </a>
        </div>
    </div>

    <div class="ext-sub-frame-wrap">
        @if($embedBlocked && !$dismissErrorOverlay)
            <div class="ext-sub-error-overlay">
                <div class="ext-sub-error-card">
                    <div class="ext-sub-error-header">
                        <div class="ext-sub-error-icon">
                            <i class="fa-solid fa-shield-halved"></i>
                        </div>
                        <div>
                            <div style="font-size: 15px; font-weight: 700; color: #991b1b;">{{ $embedErrorTitle }}</div>
                            <div style="font-size: 12px; color: #b91c1c; margin-top: 2px;">Cannot embed {{ $subsystemName }} inside an iframe</div>
                        </div>
                    </div>

                    <div class="ext-sub-error-body">
                        <div>{{ $embedErrorReason }}</div>

                        @if($embedErrorDetail !== '')
                            <div>
                                <div style="font-size: 11.5px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; color: #64748b; margin-bottom: 5px;">Detected Response / Error</div>
                                <div class="ext-sub-code-box">{{ $embedErrorDetail }}</div>
                            </div>
                        @endif

                        @if($embedErrorFix !== '')
                            <div class="ext-sub-fix-box">
                                <strong><i class="fa-solid fa-wrench" style="margin-right: 5px;"></i>How to fix:</strong><br>
                                {{ $embedErrorFix }}
                            </div>
                        @endif
                    </div>

                    <div class="ext-sub-error-footer">
                        <button type="button" class="ext-sub-btn" wire:click="showFrameAnyway">
                            <i class="fa-solid fa-eye"></i>
                            <span>Try Loading Anyway</span>
                        </button>
                        <button type="button" class="ext-sub-btn" wire:click="checkEmbedStatus">
                            <i class="fa-solid fa-rotate-right"></i>
                            <span>Re-check</span>
                        </button>
                        <a href="{{ $targetUrl }}" target="_blank" rel="noopener noreferrer" class="ext-sub-btn ext-sub-btn--primary">
                            <i class="fa-solid fa-arrow-up-right-from-square"></i>
                            <span>Open in New Tab</span>
                        </a>
                    </div>
                </div>
            </div>
        @endif

        <div class="ext-sub-loader" id="ext-sub-loader" wire:ignore>
            <div class="ext-sub-spinner"></div>
            <div id="ext-sub-loader-text" style="font-size: 13.5px; font-weight: 600;">Loading {{ $subsystemName }}…</div>
        </div>

        <iframe
            id="rms-external-iframe"
            class="ext-sub-iframe"
            src="{{ $targetUrl }}"
            data-base-url="{{ $targetUrl }}"
            title="{{ $subsystemName }}"
            referrerpolicy="no-referrer"
            allow="clipboard-read; clipboard-write; fullscreen; camera; microphone"
            allowfullscreen
            onload="var l = document.getElementById('ext-sub-loader'); if (l && !l.dataset.retrying) l.classList.add('hidden');"
            wire:ignore
        ></iframe>
    </div>
</div>

@push('scripts')
<script>
    (function () {
        const iframe = document.getElementById('rms-external-iframe');
        const loader = document.getElementById('ext-sub-loader');
        const loaderText = document.getElementById('ext-sub-loader-text');
        const reloadBtn = document.getElementById('ext-sub-reload-btn');

        if (!iframe || !loader) return;

        const baseUrl = iframe.dataset.baseUrl || iframe.getAttribute('src') || '';
        const defaultLoaderMsg = loaderText ? loaderText.textContent : 'Loading…';
        const MAX_AUTO_RETRIES = 3;
        const RETRY_WINDOW_MS = 30000;
        const ERROR_STATUS_CODES = '(?:401|403|416|419|500|502|503|504)';

        let retryCount = 0;
        let lastRetryAt = 0;
        let retryTimer = null;

        function setLoader(visible, message) {
            if (loaderText && typeof message === 'string') {
                loaderText.textContent = message;
            }
            if (visible) {
                loader.classList.remove('hidden');
            } else {
                delete loader.dataset.retrying;
                loader.classList.add('hidden');
            }
        }

        function detectSameOriginError() {
            let doc;
            try {
                doc = iframe.contentDocument || (iframe.contentWindow && iframe.contentWindow.document);
            } catch (e) {
                // Cross-origin iframe: Same-Origin Policy blocks DOM inspection
                return null;
            }

            if (!doc) return null;

            const title = (doc.title || '').trim();
            const bodyText = (doc.body ? (doc.body.innerText || doc.body.textContent || '') : '')
                .replace(/\s+/g, ' ')
                .trim();

            // 1. Check document title (e.g. "Forbidden", "403 Forbidden", "Page Expired", "416 Refuse")
            const titleCodeMatch = title.match(new RegExp('^' + ERROR_STATUS_CODES + '(?:\\s*[|\\-:]\\s*[^\\n]+)?$', 'i'));
            if (titleCodeMatch) {
                return titleCodeMatch[0];
            }

            const exactErrorTitles = /^(forbidden|page expired|unauthorized|refuse[d]?|range not satisfiable|server error|internal server error|bad gateway|service unavailable|gateway timeout)$/i;
            if (exactErrorTitles.test(title) && bodyText.length <= 1500) {
                const pipeInBody = bodyText.match(new RegExp('\\b' + ERROR_STATUS_CODES + '\\s*\\|\\s*[a-z\\s]{2,40}', 'i'));
                return pipeInBody ? pipeInBody[0].trim() : title;
            }

            // 2. Check short error page body (Laravel "403 | Forbidden", "416 | Refuse", "419 | Page Expired", Nginx/Apache)
            if (bodyText.length > 0 && bodyText.length <= 1200) {
                const pipeMatch = bodyText.match(new RegExp('\\b' + ERROR_STATUS_CODES + '\\s*\\|\\s*[a-z\\s]{2,40}', 'i'));
                if (pipeMatch) {
                    return pipeMatch[0].trim();
                }

                const phraseMatch = bodyText.match(/\b(403\s+forbidden|416\s+(?:refuse[d]?|range not satisfiable)|419\s+page expired|401\s+unauthorized|500\s+(?:internal\s+)?server error|502\s+bad gateway|503\s+service unavailable|504\s+gateway timeout)\b/i);
                if (phraseMatch) {
                    return phraseMatch[1].trim();
                }
            }

            return null;
        }

        function scheduleIframeRefresh(reasonLabel) {
            const now = Date.now();
            if (now - lastRetryAt > RETRY_WINDOW_MS) {
                retryCount = 0;
            }

            if (retryCount >= MAX_AUTO_RETRIES) {
                setLoader(false, defaultLoaderMsg);
                return;
            }

            retryCount += 1;
            lastRetryAt = now;

            if (retryTimer) {
                clearTimeout(retryTimer);
            }

            loader.dataset.retrying = '1';
            const delayMs = 800 * retryCount;
            setLoader(
                true,
                'Detected ' + reasonLabel + ' — refreshing (' + retryCount + '/' + MAX_AUTO_RETRIES + ')…'
            );

            retryTimer = setTimeout(() => {
                retryTimer = null;
                let targetHref = baseUrl;

                // On first retry, try reloading the current URL via GET (avoids POST resubmission);
                // on subsequent retries, fall back to the clean base subsystem URL.
                if (retryCount === 1) {
                    try {
                        const currentHref = iframe.contentWindow && iframe.contentWindow.location && iframe.contentWindow.location.href;
                        if (currentHref && /^https?:\/\//i.test(currentHref)) {
                            targetHref = currentHref;
                        }
                    } catch (e) {
                        targetHref = baseUrl;
                    }
                }

                try {
                    if (iframe.contentWindow && targetHref !== baseUrl) {
                        iframe.contentWindow.location.replace(targetHref);
                    } else {
                        iframe.src = targetHref;
                    }
                } catch (e) {
                    iframe.src = baseUrl;
                }
            }, delayMs);
        }

        function handleIframeLoad() {
            const detectedError = detectSameOriginError();
            if (detectedError) {
                scheduleIframeRefresh(detectedError);
                return;
            }

            // Healthy load (or cross-origin page): clear retry state and hide loader
            retryCount = 0;
            setLoader(false, defaultLoaderMsg);
        }

        iframe.addEventListener('load', handleIframeLoad);

        iframe.addEventListener('error', () => {
            scheduleIframeRefresh('load error');
        });

        // Optional postMessage hook for cross-origin embedded apps to request a refresh on error
        window.addEventListener('message', (event) => {
            const data = event && event.data;
            if (!data || typeof data !== 'object') return;
            if (data.type === 'rms-iframe-error' || data.type === 'rms-iframe-reload') {
                const label = data.status ? ('HTTP ' + data.status) : 'page error';
                scheduleIframeRefresh(label);
            }
        });

        if (reloadBtn) {
            reloadBtn.addEventListener('click', () => {
                if (retryTimer) {
                    clearTimeout(retryTimer);
                    retryTimer = null;
                }
                retryCount = 0;
                loader.dataset.retrying = '1';
                setLoader(true, defaultLoaderMsg);
                iframe.src = baseUrl;
            });
        }

        // Handle case where same-origin iframe already finished loading before script attached
        try {
            if (iframe.contentDocument && iframe.contentDocument.readyState === 'complete' && iframe.contentWindow.location.href !== 'about:blank') {
                handleIframeLoad();
            }
        } catch (e) {
            // Cross-origin: ignore
        }
    })();
</script>
@endpush
