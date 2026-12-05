const WebSocket = require('ws');
const http = require('http');
const https = require('https');
const urlModule = require('url');
const crypto = require('crypto');
let monitorEventLoopDelay;
try {
  ({ monitorEventLoopDelay } = require('perf_hooks'));
} catch (e) {
  monitorEventLoopDelay = null; // very old Node — metrics will just skip lag
}

const PORT = process.env.PORT || 8080;
// Fallback key matches public/messify/config/db.php CHAT_SHARED_SECRET default
const CHAT_SHARED_SECRET = process.env.CHAT_SHARED_SECRET || '';

// Secret PHP uses to authenticate server-to-server pushes (see handleInternalPush
// below). Defaults to the same shared secret as client auth for convenience, but
// set INTERNAL_PUSH_SECRET separately in production if you want to be able to
// rotate them independently.
const INTERNAL_PUSH_SECRET = process.env.INTERNAL_PUSH_SECRET || CHAT_SHARED_SECRET;
const INTERNAL_PUSH_MAX_BODY_BYTES = 2 * 1024 * 1024;
const PHP_APP_BASE_URL = process.env.PHP_APP_BASE_URL || 'http://127.0.0.1';

function internalFetchPhp(endpointPath, queryParams, accountId, callback) {
  let queryString = '';
  if (queryParams && typeof queryParams === 'object') {
    const params = new URLSearchParams();
    for (const key in queryParams) {
      if (queryParams[key] !== undefined && queryParams[key] !== null) {
        params.append(key, queryParams[key]);
      }
    }
    queryString = '?' + params.toString();
  }

  const pathsToTry = [
    endpointPath,
    '/chatify' + endpointPath,
    '/public/chatify' + endpointPath,
    '/messify' + endpointPath,
    '/public/messify' + endpointPath
  ];

  let parsedUrl;
  try {
    parsedUrl = new urlModule.URL(PHP_APP_BASE_URL);
  } catch (e) {
    parsedUrl = new urlModule.URL('http://127.0.0.1');
  }

  const basePort = parsedUrl.port ? parseInt(parsedUrl.port, 10) : (parsedUrl.protocol === 'https:' ? 443 : 80);
  const portsToTry = Array.from(new Set([basePort, 80, 8000, 8080, 3000]));

  const targets = [];
  for (const p of portsToTry) {
    for (const path of pathsToTry) {
      targets.push({ port: p, path: path });
    }
  }

  function tryNextTarget(index) {
    if (index >= targets.length) {
      return callback(new Error('Internal PHP request failed for all target ports/paths'), null);
    }

    const t = targets[index];
    const httpModule = parsedUrl.protocol === 'https:' ? https : http;
    const reqOpts = {
      hostname: parsedUrl.hostname,
      port: t.port,
      path: t.path + queryString,
      method: 'GET',
      headers: {
        'X-Internal-Secret': INTERNAL_PUSH_SECRET,
        'X-Internal-Account-Id': String(accountId),
        'User-Agent': 'Messify-WS-Server/1.0'
      },
      timeout: 2000
    };

    const req = httpModule.request(reqOpts, (res) => {
      if ((res.statusCode === 404 || res.statusCode === 502 || res.statusCode === 503) && index < targets.length - 1) {
        res.resume();
        return tryNextTarget(index + 1);
      }
      let rawData = '';
      res.setEncoding('utf8');
      res.on('data', (chunk) => { rawData += chunk; });
      res.on('end', () => {
        if (res.statusCode !== 200) {
          return tryNextTarget(index + 1);
        }
        try {
          const parsed = JSON.parse(rawData);
          callback(null, parsed);
        } catch (e) {
          callback(e, null);
        }
      });
    });

    req.on('error', () => { tryNextTarget(index + 1); });
    req.on('timeout', () => { req.destroy(); tryNextTarget(index + 1); });
    req.end();
  }

  tryNextTarget(0);
}

function internalPostPhp(endpointPath, bodyObj, accountId, callback) {
  const payload = JSON.stringify(bodyObj || {});
  const payloadBytes = Buffer.byteLength(payload, 'utf8');

  const pathsToTry = [
    endpointPath,
    '/chatify' + endpointPath,
    '/public/chatify' + endpointPath,
    '/messify' + endpointPath,
    '/public/messify' + endpointPath
  ];

  let parsedUrl;
  try {
    parsedUrl = new urlModule.URL(PHP_APP_BASE_URL);
  } catch (e) {
    parsedUrl = new urlModule.URL('http://127.0.0.1');
  }

  const basePort = parsedUrl.port ? parseInt(parsedUrl.port, 10) : (parsedUrl.protocol === 'https:' ? 443 : 80);
  const portsToTry = Array.from(new Set([basePort, 80, 8000, 8080, 3000]));

  const targets = [];
  for (const p of portsToTry) {
    for (const path of pathsToTry) {
      targets.push({ port: p, path: path });
    }
  }

  function tryNextTarget(index) {
    if (index >= targets.length) {
      return callback(new Error('Internal PHP POST failed for all target ports/paths'), null);
    }

    const t = targets[index];
    const httpModule = parsedUrl.protocol === 'https:' ? https : http;
    const reqOpts = {
      hostname: parsedUrl.hostname,
      port: t.port,
      path: t.path,
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'Content-Length': payloadBytes,
        'X-Internal-Secret': INTERNAL_PUSH_SECRET,
        'X-Internal-Account-Id': String(accountId),
        'User-Agent': 'Messify-WS-Server/1.0'
      },
      timeout: 4000
    };

    const req = httpModule.request(reqOpts, (res) => {
      if ((res.statusCode === 404 || res.statusCode === 502 || res.statusCode === 503) && index < targets.length - 1) {
        res.resume();
        return tryNextTarget(index + 1);
      }
      let rawData = '';
      res.setEncoding('utf8');
      res.on('data', (chunk) => { rawData += chunk; });
      res.on('end', () => {
        if (res.statusCode !== 200) {
          return tryNextTarget(index + 1);
        }
        try {
          const parsed = JSON.parse(rawData);
          callback(null, parsed);
        } catch (e) {
          callback(e, null);
        }
      });
    });

    req.on('error', () => { tryNextTarget(index + 1); });
    req.on('timeout', () => { req.destroy(); tryNextTarget(index + 1); });
    req.write(payload);
    req.end();
  }

  tryNextTarget(0);
}

const AUTH_TIMEOUT_MS = 10000;
const HEARTBEAT_INTERVAL_MS = 15000;
const RMS_ONLINE_TTL_MS = 120000;
const OFFLINE_GRACE_MS = 1500;
const METRICS_INTERVAL_MS = 60000;
// Small JSON control/chat messages don't benefit from permessage-deflate —
// the CPU cost of compressing every frame is worse than the bytes saved,
// and at a few thousand concurrent sockets that CPU cost is what actually
// limits how many connections one process can serve.
const MAX_PAYLOAD_BYTES = 2 * 1024 * 1024; // 2MB ceiling — handles long text/conversations and control JSON
const MAX_CONNECTIONS = parseInt(process.env.MAX_CONNECTIONS || '10000', 10);

// ── Logging ──────────────────────────────────────────────────────────────
// Debug-level logs (one per message/typing/auth event) are gated off in
// production — at high load, console.log itself becomes a meaningful chunk
// of CPU time. Real errors and the periodic metrics line always print.
const IS_PROD = process.env.NODE_ENV === 'production';
function log(...args) {
  if (!IS_PROD) console.log(...args);
}
function logError(...args) {
  console.error(...args);
}

// Plain HTTP server that the WS upgrade attaches to. We also use it to expose
// a small internal-only POST endpoint (/internal/push) that PHP calls to push
// events — session kicks, name changes, notifications — straight to a user's
// already-open socket instead of the client having to poll for them.
const httpServer = http.createServer((req, res) => {
  handleInternalPush(req, res);
});

const wss = new WebSocket.Server({
  server: httpServer,
  perMessageDeflate: false,
  maxPayload: MAX_PAYLOAD_BYTES,
  // We maintain our own richer tracking (clients/accountSockets below), so
  // we don't need the library's built-in wss.clients bookkeeping too.
  clientTracking: false
});

httpServer.listen(PORT, () => {
  console.log(`WebSocket server starting on port ${PORT} (max connections: ${MAX_CONNECTIONS})...`);
});

// Map of ws -> { accountId, name, authenticated }
const clients = new Map();

// Reverse index: accountId -> Set<ws>
//
// Without this, every private message, typing event, or admin
// clear/delete notice would have to walk the ENTIRE connected-client list
// just to find the one or two sockets that actually care. That's fine at
// a few dozen users; at a few thousand it means every keystroke's typing
// event does thousands of wasted Map iterations. This index turns those
// lookups into O(1) (or O(sessions-for-that-account), which is tiny).
const accountSockets = new Map();

// In-memory "last seen" tracker — accountId -> unix seconds, set the moment
// an account's very last connected socket closes. This exists so the
// active-status indicator can be driven ENTIRELY by the WS server: without
// it, presence_snapshot could only tell a freshly-connecting client who is
// online *right now*, with no way to say "so-and-so was last seen 4 minutes
// ago" for someone who had already gone offline before that client
// connected — forcing a fallback to account_details.last_online_time in the
// database. Kept in memory only (same pattern as accountSockets/clients
// below); it resets on server restart, which just means "last seen" briefly
// shows nothing for anyone who went offline before the last restart instead
// of a wrong/stale value — an acceptable tradeoff for no longer depending on
// a separate DB read.
const lastSeenTimestamps = new Map();

// Hard cap on lastSeenTimestamps so it can't grow forever on a long-running
// server. Without this, the map would keep one entry per distinct account
// that has EVER gone offline since the process started, converging toward
// "the entire user base" over weeks/months of uptime — and the whole map
// gets shipped in full on every single presence_snapshot (i.e. every fresh
// connection), so an unbounded map means unbounded bandwidth/memory too.
// When we go over the cap we trim back down, keeping the most-recently-
// disconnected accounts (the ones actually likely to still be sitting in
// someone's sidebar) and dropping the oldest.
const LAST_SEEN_MAX_ENTRIES = 5000;
const LAST_SEEN_TRIM_TARGET = 4000; // trim below the cap, not right up to it, so this doesn't re-trigger on every single new entry

function recordLastSeen(accountId, timestamp) {
  lastSeenTimestamps.set(accountId, timestamp);
  if (lastSeenTimestamps.size > LAST_SEEN_MAX_ENTRIES) {
    const oldestFirst = Array.from(lastSeenTimestamps.entries()).sort((a, b) => a[1] - b[1]);
    const removeCount = oldestFirst.length - LAST_SEEN_TRIM_TARGET;
    for (let i = 0; i < removeCount; i++) {
      lastSeenTimestamps.delete(oldestFirst[i][0]);
    }
  }
}

function indexSocket(ws, accountId) {
  let set = accountSockets.get(accountId);
  if (!set) {
    set = new Set();
    accountSockets.set(accountId, set);
  }
  set.add(ws);
}

function unindexSocket(ws, accountId) {
  const set = accountSockets.get(accountId);
  if (!set) return;
  set.delete(ws);
  if (set.size === 0) accountSockets.delete(accountId);
}

// ── Real-Time Typing Preview (Memory-Only Architecture) ─────────────────
// Key format: `${senderId}:${recipientId}`
const activeTypingPreviews = new Map();
const userCommSettings = new Map();

function getUserCommSettings(accountId) {
  return userCommSettings.get(Number(accountId)) || {
    allow_typing_preview: true,
    allow_see_typing_preview: true
  };
}

function clearPreview(key, notify = false, reason = 'cleared') {
  const entry = activeTypingPreviews.get(key);
  if (!entry) return;
  if (entry.timeoutId) clearTimeout(entry.timeoutId);
  activeTypingPreviews.delete(key);

  if (notify) {
    const payloadStr = JSON.stringify({
      type: 'typing_preview_cleared',
      sender_id: entry.sender_id,
      recipient_id: entry.recipient_id,
      reason: reason
    });
    broadcastToAccounts([entry.recipient_id, entry.sender_id], payloadStr);
  }
}

// ── Rate limiting (per account, fixed window) ───────────────────────────
// Cheap spam/flood protection: a runaway client (buggy tab stuck in a
// loop, or someone intentionally hammering the socket) can't drown out
// the server or other users' events.
const RATE_LIMITS = {
  typing: { max: 5, windowMs: 1000 },
  typing_preview: { max: 60, windowMs: 1000 },
  message: { max: 10, windowMs: 1000 },
  control: { max: 20, windowMs: 1000 }, // update_name, chat_cleared, all_cleared
  mark_read: { max: 10, windowMs: 1000 }
};
const rateState = new Map(); // accountId -> { [category]: { count, windowStart } }
const lastReadBroadcastMap = new Map(); // `${readerId}:${targetId}` -> last_msg_uuid
const LAST_READ_MAP_MAX_ENTRIES = 10000;

function isRateLimited(accountId, category) {
  const limits = RATE_LIMITS[category];
  if (!limits) return false;

  let state = rateState.get(accountId);
  if (!state) {
    state = {};
    rateState.set(accountId, state);
  }

  const now = Date.now();
  let bucket = state[category];
  if (!bucket || now - bucket.windowStart >= limits.windowMs) {
    bucket = { count: 0, windowStart: now };
    state[category] = bucket;
  }
  bucket.count++;

  if (bucket.count > limits.max) {
    // Only log the moment a client crosses the line, not every dropped
    // event after that — an abusive/buggy client can fire hundreds/sec.
    if (bucket.count === limits.max + 1) {
      log(`Rate limit hit: account_id=${accountId}, category=${category}`);
    }
    return true;
  }
  return false;
}

function clearRateState(accountId) {
  // Only clear once no session for this account remains connected.
  if (!accountSockets.has(accountId)) {
    rateState.delete(accountId);
  }
}

// Helper for timing-safe string comparison
function timingSafeEqual(a, b) {
  try {
    const bufA = Buffer.from(a, 'utf8');
    const bufB = Buffer.from(b, 'utf8');
    if (bufA.length !== bufB.length) {
      return false;
    }
    return crypto.timingSafeEqual(bufA, bufB);
  } catch (e) {
    return false;
  }
}

// Track accounts marked online via RMS login/heartbeat pushes with a sliding TTL
// so presence_snapshot includes users actively using Main RMS even before opening
// a WS connection, without ever leaving closed/idle RMS tabs stuck "online" forever.
const rmsOnlineAccounts = new Map(); // accountId -> expiresAtMs
const pendingOfflineTimers = new Map(); // accountId -> Timeout
const accountRevokedUntilExpires = new Map();

function getValidRmsOnlineAccountIds() {
  const now = Date.now();
  const valid = [];
  for (const [id, expiresAt] of rmsOnlineAccounts.entries()) {
    if (expiresAt > now) {
      valid.push(id);
    }
  }
  return valid;
}

function clearPendingOfflineTimer(accountId) {
  const timer = pendingOfflineTimers.get(accountId);
  if (timer) {
    clearTimeout(timer);
    pendingOfflineTimers.delete(accountId);
  }
}

// Verify HMAC token issued by PHP
function verifyToken(accountId, expires, token) {
  const currentTimestamp = Math.floor(Date.now() / 1000);
  const expInt = parseInt(expires, 10);
  if (!expInt || currentTimestamp > expInt) {
    log(`Token expired: token expires at ${expires}, current time is ${currentTimestamp}`);
    return false;
  }
  const minAllowedExpires = accountRevokedUntilExpires.get(Number(accountId));
  if (minAllowedExpires && expInt <= minAllowedExpires) {
    log(`Token revoked by logout/kick for account_id=${accountId}`);
    return false;
  }
  const payload = accountId + '|' + expires;
  const expectedToken = crypto
    .createHmac('sha256', CHAT_SHARED_SECRET)
    .update(payload)
    .digest('hex');
  return timingSafeEqual(expectedToken, token);
}

// Send that never throws and never lets one slow/dead client block or
// crash a broadcast loop touching thousands of others.
function safeSend(ws, payloadStr) {
  if (ws.readyState !== WebSocket.OPEN) return;
  // Backpressure guard: if a client's outgoing buffer is already piling up
  // (slow network, stalled tab), skip this send instead of letting memory
  // balloon for one bad connection. That client's own reconnect/poll
  // fallback covers the gap.
  if (ws.bufferedAmount > 1_000_000) return;
  try {
    ws.send(payloadStr);
  } catch (e) {
    logError('Send failed:', e.message);
  }
}

// Notify specific accountIds (dedup'd), using the O(1) index instead of
// scanning every connected client.
function broadcastToAccounts(accountIds, payloadStr) {
  const seen = new Set();
  for (const id of accountIds) {
    if (seen.has(id)) continue;
    seen.add(id);
    const set = accountSockets.get(id);
    if (!set) continue;
    for (const ws of set) safeSend(ws, payloadStr);
  }
}

// Fan out to every authenticated client (optionally skipping one account) —
// inherently O(n), but only used for the handful of events that really are
// system-wide (global chat, delete-all, disconnect typing-cleanup).
function broadcastToAll(payloadStr, excludeAccountId) {
  for (const [clientWs, clientState] of clients.entries()) {
    if (!clientState.authenticated) continue;
    if (excludeAccountId !== undefined && clientState.accountId === excludeAccountId) continue;
    safeSend(clientWs, payloadStr);
  }
}

function applyUserCommSettings(targetAccId, allowTyping, allowSee) {
  targetAccId = Number(targetAccId);
  if (!targetAccId) return;

  const prevSettings = getUserCommSettings(targetAccId);
  const newSettings = {
    allow_typing_preview: !!allowTyping,
    allow_see_typing_preview: !!allowSee
  };
  userCommSettings.set(targetAccId, newSettings);

  log(`Communication settings updated for account ${targetAccId}: typing_preview=${newSettings.allow_typing_preview}, see_preview=${newSettings.allow_see_typing_preview}`);

  // If user turned OFF allow_typing_preview, clear previews sent by this user
  if (!newSettings.allow_typing_preview) {
    for (const [key, entry] of Array.from(activeTypingPreviews.entries())) {
      if (entry.sender_id === targetAccId) {
        clearPreview(key, true, 'settings_disabled');
      }
    }
  }

  // If user turned OFF allow_see_typing_preview, clear all previews from this user's view
  if (!newSettings.allow_see_typing_preview) {
    for (const [key, entry] of activeTypingPreviews.entries()) {
      if (entry.recipient_id === targetAccId) {
        const clearStr = JSON.stringify({
          type: 'typing_preview_cleared',
          sender_id: entry.sender_id,
          recipient_id: targetAccId,
          reason: 'settings_disabled'
        });
        broadcastToAccounts([targetAccId], clearStr);
      }
    }
  }

  // If user just turned ON allow_see_typing_preview, replay any active previews immediately
  if (newSettings.allow_see_typing_preview && !prevSettings.allow_see_typing_preview) {
    for (const [key, entry] of activeTypingPreviews.entries()) {
      if (entry.recipient_id === targetAccId) {
        const senderSettings = getUserCommSettings(entry.sender_id);
        if (senderSettings.allow_typing_preview) {
          broadcastToAccounts([targetAccId], JSON.stringify({
            type: 'typing_preview',
            sender_id: entry.sender_id,
            recipient_id: targetAccId,
            preview: entry.preview
          }));
        }
      }
    }
  }
}

// ── Internal push endpoint ───────────────────────────────────────────────
// PHP calls this (server-to-server, not exposed to browsers) right after it
// does its own DB write, so the change reaches an already-open socket
// immediately instead of the client having to poll for it. Expected JSON
// body: { secret, type, account_id (or account_ids: []), data: {...} }.
// `type` + `data` are merged into the payload sent to the client's existing
// ws.onmessage handler, so add a matching `data.type === '...'` case there
// for anything new pushed through here.
function handleInternalPush(req, res) {
  if (req.method !== 'POST' || req.url !== '/internal/push') {
    res.writeHead(404);
    res.end();
    return;
  }

  let body = '';
  let rejected = false;
  req.on('data', (chunk) => {
    if (rejected) return;
    body += chunk;
    if (body.length > INTERNAL_PUSH_MAX_BODY_BYTES) {
      rejected = true;
      res.writeHead(413);
      res.end('Payload too large');
      req.destroy();
    }
  });

  req.on('end', () => {
    if (rejected) return;

    let payload;
    try {
      payload = JSON.parse(body);
    } catch (e) {
      res.writeHead(400);
      res.end('Invalid JSON');
      return;
    }

    if (!timingSafeEqual(String(payload.secret || ''), INTERNAL_PUSH_SECRET)) {
      log('Rejected internal push: bad or missing secret');
      res.writeHead(403);
      res.end('Forbidden');
      return;
    }

    const { type, account_id, account_ids, broadcast, data: eventData } = payload;
    if (!type) {
      res.writeHead(400);
      res.end('Missing "type"');
      return;
    }

    const outPayloadStr = JSON.stringify(Object.assign({ type }, eventData || {}));

    if (type === 'presence' && eventData && eventData.account_id) {
      const pAccId = Number(eventData.account_id);
      if (pAccId > 0) {
        if (eventData.status === 'offline') {
          const ts = Number(eventData.timestamp) || Math.floor(Date.now() / 1000);
          clearPendingOfflineTimer(pAccId);
          rmsOnlineAccounts.delete(pAccId);
          recordLastSeen(pAccId, ts);
        } else if (eventData.status === 'online') {
          rmsOnlineAccounts.set(pAccId, Date.now() + RMS_ONLINE_TTL_MS);
          accountRevokedUntilExpires.delete(pAccId);
          lastSeenTimestamps.delete(pAccId);
        }
      }
    }

    if (type === 'update_comm_settings' && eventData) {
      const targetAccId = Number(eventData.account_id || account_id);
      applyUserCommSettings(targetAccId, eventData.allow_typing_preview, eventData.allow_see_typing_preview);
    }

    // force_disconnect=true means "this account's RMS session is gone —
    // don't just notify the client, make sure the socket can't be used
    // again." Used for explicit logout and session-kick events.
    const shouldForceDisconnect = payload.force_disconnect === true;

    function closeTargets(accountIds) {
      const seen = new Set();
      const offlineTimestamp = Math.floor(Date.now() / 1000);
      for (const id of accountIds) {
        if (!id || seen.has(id)) continue;
        seen.add(id);

        clearPendingOfflineTimer(id);
        rmsOnlineAccounts.delete(id);
        accountRevokedUntilExpires.set(id, offlineTimestamp + 905);
        recordLastSeen(id, offlineTimestamp);

        const set = accountSockets.get(id);
        const socketsToClose = set ? Array.from(set) : [];
        if (set) {
          for (const clientWs of socketsToClose) {
            const st = clients.get(clientWs);
            if (st) st.authenticated = false;
          }
          accountSockets.delete(id);
        }

        // Immediately broadcast presence: offline to all connected clients
        // so every other user sees the logout instantaneously without waiting
        // for the TCP/WebSocket close handshake or heartbeat timeout.
        const presenceMsg = JSON.stringify({
          type: 'presence',
          account_id: id,
          status: 'offline',
          timestamp: offlineTimestamp,
        });
        broadcastToAll(presenceMsg);

        for (const clientWs of socketsToClose) {
          try { clientWs.close(4002, 'Session invalidated'); } catch (e) {}
          setTimeout(() => {
            try { clientWs.terminate(); } catch (e) {}
          }, 150);
        }
      }
    }

    if (broadcast === true) {
      // System-wide sidebar-affecting event (e.g. account created/deleted)
      // that isn't scoped to a specific recipient.
      broadcastToAll(outPayloadStr);
      log(`Internal push relayed: type=${type}, targets=all`);
      res.writeHead(200, { 'Content-Type': 'application/json' });
      res.end(JSON.stringify({ ok: true, delivered_to: 'all' }));
      return;
    }

    const targets = Array.isArray(account_ids)
      ? account_ids.map(Number)
      : (account_id !== undefined ? [Number(account_id)] : []);

    if (targets.length === 0) {
      res.writeHead(400);
      res.end('Missing "account_id", "account_ids", or "broadcast: true"');
      return;
    }

    broadcastToAccounts(targets, outPayloadStr);
    log(`Internal push relayed: type=${type}, targets=${targets.join(',')}`);

    // Real DM sends go through send_dm.php -> here (not the client-originated
    // WS 'message' handler below), so that handler's typing-preview-clear
    // logic never ran for them — leaving the sidebar stuck showing the
    // last-typed preview text after the message was actually sent. Mirror
    // that same clearing here for private messages relayed from PHP.
    if (type === 'message' && eventData && eventData.chat_type === 'private') {
      const senderId = Number(eventData.sender_id);
      const recipientId = Number(eventData.recipient_id);
      if (senderId && recipientId) {
        const previewKey = `${senderId}:${recipientId}`;
        if (activeTypingPreviews.has(previewKey)) {
          clearPreview(previewKey, false);
          const sentPayloadStr = JSON.stringify({
            type: 'typing_preview_sent',
            sender_id: senderId,
            recipient_id: recipientId
          });
          broadcastToAccounts([recipientId, senderId], sentPayloadStr);
        }
      }
    }

    if (shouldForceDisconnect) {
      closeTargets(targets);
    }

    res.writeHead(200, { 'Content-Type': 'application/json' });
    res.end(JSON.stringify({ ok: true, delivered_to: targets }));
  });

  req.on('error', () => {
    // Client hung up mid-request — nothing to clean up, the 'end' handler
    // above simply never fires.
  });
}

wss.on('connection', (ws) => {
  // ── Connection cap ── reject new sockets once at capacity, so a bug or
  // an attack can't OOM the process. Existing users keep working; new
  // connection attempts get a clean close instead of the server falling over.
  if (clients.size >= MAX_CONNECTIONS) {
    log(`Connection cap reached (${MAX_CONNECTIONS}), rejecting new connection.`);
    ws.close(1013, 'Server at capacity, please try again shortly');
    return;
  }

  // Native ws heartbeat plumbing (see the interval below). This is the
  // library's own ping/pong frames — no custom app-level heartbeat
  // message type needed.
  ws.isAlive = true;
  ws.on('pong', () => { ws.isAlive = true; });

  log('New client connection initiated...');

  // Enforce authentication within 10 seconds, otherwise terminate connection
  const authTimeout = setTimeout(() => {
    const state = clients.get(ws);
    if (!state || !state.authenticated) {
      log('Authentication timeout, closing socket.');
      ws.close(4001, 'Authentication Timeout');
    }
  }, AUTH_TIMEOUT_MS);

  ws.on('message', (message) => {
    // Belt-and-suspenders payload size guard. `maxPayload` on the server
    // already makes `ws` terminate oversized frames before this handler
    // even runs, but this keeps the check explicit and self-contained in
    // case that option is ever changed or the server sits behind a proxy
    // that reframes messages.
    if (message.length > MAX_PAYLOAD_BYTES) {
      log('Oversized payload received, closing socket.');
      ws.close(1009, 'Payload too large');
      return;
    }

    let data;
    try {
      data = JSON.parse(message);
    } catch (e) {
      logError('Failed to parse message payload:', e.message);
      return;
    }

    const state = clients.get(ws) || { authenticated: false };

    // 1. Authenticate Handshake
    if (data.type === 'auth') {
      const { account_id, expires, token, name } = data;
      if (verifyToken(account_id, expires, token)) {
        clearTimeout(authTimeout);
        const accountId = Number(account_id);
        clients.set(ws, {
          accountId,
          name: name || `User ${account_id}`,
          avatarUrl: data.avatar_url || null,
          authenticated: true,
          expires: parseInt(expires, 10) // re-checked continuously, see sweep below
        });
        clearPendingOfflineTimer(accountId);
        const wasAlreadyOnline = accountSockets.has(accountId) && accountSockets.get(accountId).size > 0;
        indexSocket(ws, accountId);
        if (data.comm_settings && typeof data.comm_settings === 'object') {
          userCommSettings.set(accountId, {
            allow_typing_preview: !!data.comm_settings.allow_typing_preview,
            allow_see_typing_preview: !!data.comm_settings.allow_see_typing_preview
          });
        }
        log(`Client authenticated: account_id=${account_id}, name="${name}"`);
        ws.send(JSON.stringify({ type: 'auth_success' }));

        // Send initial presence snapshot (list of all online accountIds, plus
        // last-seen timestamps for currently-offline accounts this server
        // has seen disconnect since it started — see lastSeenTimestamps
        // above). This is what lets the frontend render "Active X ago" for
        // someone who was already offline before this client connected,
        // without needing a separate database fetch.
        const combinedOnline = Array.from(new Set([
          ...accountSockets.keys(),
          ...getValidRmsOnlineAccountIds()
        ]));
        safeSend(ws, JSON.stringify({
          type: 'presence_snapshot',
          online_accounts: combinedOnline,
          last_seen: Object.fromEntries(lastSeenTimestamps)
        }));

        // This account is live again — any last-seen timestamp we had for
        // it is now moot (superseded by "currently online").
        lastSeenTimestamps.delete(accountId);

        // If this is the account's first connected socket, broadcast online presence to all clients
        if (!wasAlreadyOnline) {
          broadcastToAll(JSON.stringify({
            type: 'presence',
            account_id: accountId,
            status: 'online',
            timestamp: Math.floor(Date.now() / 1000)
          }));
        }

        // Sync active typing previews for this recipient (handles page refresh)
        for (const [key, entry] of activeTypingPreviews.entries()) {
          if (entry.recipient_id === accountId) {
            const recSettings = getUserCommSettings(accountId);
            if (recSettings.allow_see_typing_preview) {
              safeSend(ws, JSON.stringify({
                type: 'typing_preview',
                sender_id: entry.sender_id,
                recipient_id: entry.recipient_id,
                preview: entry.preview
              }));
            }
          }
        }
      } else {
        log(`Authentication failed: account_id=${account_id}`);
        ws.send(JSON.stringify({ type: 'auth_failure', error: 'Invalid or expired token' }));
        ws.close(4003, 'Invalid Token');
      }
      return;
    }

    // Reject all other messages if the connection has not authenticated yet
    if (!state.authenticated) {
      log('Ignored message from unauthenticated socket.');
      return;
    }

    // 1b. Reauth — the client re-runs Auth::check() server-side (via
    // refresh_ws_token.php) every few minutes and pushes the freshly
    // minted token here to extend the socket's validity. If the RMS
    // session is gone, the client never gets a fresh token to send, the
    // old one simply expires, and the sweep below closes the socket.
    // If someone sends a bad/forged token here, close immediately —
    // same treatment as a failed initial handshake.
    if (data.type === 'reauth') {
      const { account_id, expires, token } = data;
      if (Number(account_id) === state.accountId && verifyToken(account_id, expires, token)) {
        state.expires = parseInt(expires, 10);
        log(`Reauth OK: account_id=${state.accountId}, new expiry=${state.expires}`);
      } else {
        log(`Reauth failed: account_id=${state.accountId} — closing socket.`);
        ws.close(4003, 'Invalid Reauth Token');
      }
      return;
    }

    // 1c. WebSocket query for DM user list / sidebar
    if (data.type === 'fetch_users_dm') {
      const q = (data.q || '').trim();
      internalFetchPhp('/fetch_users_dm.php', { q }, state.accountId, (err, resData) => {
        if (err) {
          logError('fetch_users_dm WS error:', err.message);
          return;
        }
        safeSend(ws, JSON.stringify({
          type: 'users_dm_response',
          req_id: data.req_id || null,
          data: resData
        }));
      });
      return;
    }

    // 1d. WebSocket query for chat messages (global or DM)
    if (data.type === 'fetch_messages') {
      const chatType = data.chat_type || 'global';
      const beforeUuid = data.before_uuid || '';
      const endpoint = chatType === 'global' ? '/load.php' : '/load_dm.php';
      const query = chatType === 'global'
        ? { before_uuid: beforeUuid }
        : { target_id: data.target_id || 0, target_user: data.target_user || '', before_uuid: beforeUuid };

      internalFetchPhp(endpoint, query, state.accountId, (err, resData) => {
        if (err) {
          logError('fetch_messages WS error:', err.message);
          return;
        }
        safeSend(ws, JSON.stringify({
          type: 'messages_response',
          req_id: data.req_id || null,
          chat_type: chatType,
          target_id: data.target_id || 0,
          data: resData
        }));
      });
      return;
    }

    // 1e. WebSocket query for unseen @mention / GC notifications
    if (data.type === 'fetch_notifications') {
      internalFetchPhp('/fetch_notifications.php', {}, state.accountId, (err, resData) => {
        if (err) {
          logError('fetch_notifications WS error:', err.message);
          safeSend(ws, JSON.stringify({
            type: 'notifications_error',
            bell_only: !!data.bell_only
          }));
          return;
        }
        safeSend(ws, JSON.stringify({
          type: 'notifications_response',
          req_id: data.req_id || null,
          bell_only: !!data.bell_only,
          data: resData
        }));
      });
      return;
    }

    // 1f. WebSocket query for media availability (replaces noisy check_media.php HTTP polling)
    if (data.type === 'check_media') {
      const bodyObj = {
        loaded: Array.isArray(data.loaded) ? data.loaded : [],
        lazy: Array.isArray(data.lazy) ? data.lazy : [],
        files: Array.isArray(data.files) ? data.files : []
      };
      internalPostPhp('/check_media.php', bodyObj, state.accountId, (err, resData) => {
        if (err) {
          logError('check_media WS error:', err.message);
          return;
        }
        safeSend(ws, JSON.stringify({
          type: 'check_media_response',
          data: resData
        }));
        if (resData && Array.isArray(resData.deleted) && resData.deleted.length > 0) {
          broadcastToAll(JSON.stringify({
            type: 'media_deleted',
            deleted: resData.deleted
          }), state.accountId);
        }
      });
      return;
    }

    // 2. Handle Message Dispatched Event
    if (data.type === 'message') {
      if (isRateLimited(state.accountId, 'message')) return;

      const { chat_type, recipient_id, msg_uuid, message, created_at, has_upload, reply_to_msg_uuid, reply_snippet, conv_id } = data;
      log(`Broadcasting message event: type=${chat_type}, sender_id=${state.accountId}, msg_uuid=${msg_uuid || ''}, conv_id=${conv_id || ''}, has_upload=${has_upload || false}`);

      const payloadObj = {
        type: 'message',
        chat_type: chat_type || 'global',
        conv_id: conv_id || null,
        sender_id: state.accountId,
        sender_name: state.name,
        sender_avatar: state.avatarUrl || null,
        recipient_id: recipient_id || null,
        msg_uuid: msg_uuid || null,
        message: message || '',
        created_at: created_at || new Date().toISOString(),
        has_upload: !!has_upload,
        reply_to_msg_uuid: reply_to_msg_uuid || null,
        reply_snippet: reply_snippet || null
      };
      const payloadStr = JSON.stringify(payloadObj);

      if (chat_type === 'global' || chat_type === 'office_gc' || chat_type === 'custom_gc') {
        broadcastToAll(payloadStr, state.accountId);
      } else if (chat_type === 'private') {
        // Recipient, any other session of the sender, and admin (1) for spymode
        broadcastToAccounts([Number(recipient_id), state.accountId, 1], payloadStr);
        // Clear active typing preview on message send
        const previewKey = `${state.accountId}:${Number(recipient_id)}`;
        if (activeTypingPreviews.has(previewKey)) {
          clearPreview(previewKey, false);
          const sentPayloadStr = JSON.stringify({
            type: 'typing_preview_sent',
            sender_id: state.accountId,
            recipient_id: Number(recipient_id)
          });
          broadcastToAccounts([Number(recipient_id), state.accountId], sentPayloadStr);
        }
      }
      return;
    }

    // 2b. Handle Message Edited Event
    if (data.type === 'message_edited') {
      if (isRateLimited(state.accountId, 'message')) return;

      const { chat_type, recipient_id, msg_uuid, message, conv_id } = data;
      log(`Broadcasting message_edited event: msg_uuid=${msg_uuid}, sender_id=${state.accountId}`);

      const payloadStr = JSON.stringify({
        type: 'message_edited',
        msg_uuid,
        message,
        chat_type,
        conv_id: conv_id || null,
        sender_id: state.accountId
      });

      if (chat_type === 'global' || chat_type === 'office_gc' || chat_type === 'custom_gc') {
        broadcastToAll(payloadStr, state.accountId);
      } else if (chat_type === 'private') {
        // Recipient, any other session of the sender, and admin (1) for spymode
        broadcastToAccounts([Number(recipient_id), state.accountId, 1], payloadStr);
      }
      return;
    }

    // 2c. Handle Reaction Dispatched Event
    if (data.type === 'reaction') {
      if (isRateLimited(state.accountId, 'message')) return;

      const { chat_type, recipient_id, msg_uuid, emoji, reactions, conv_id } = data;
      log(`Broadcasting reaction event: chat_type=${chat_type}, msg_uuid=${msg_uuid}, sender_id=${state.accountId}`);

      const payloadObj = {
        type: 'reaction_updated',
        chat_type: chat_type || 'global',
        conv_id: conv_id || null,
        msg_uuid: msg_uuid,
        emoji: emoji,
        reactions: reactions || {},
        account_id: state.accountId
      };
      const payloadStr = JSON.stringify(payloadObj);

      if (chat_type === 'global' || chat_type === 'office_gc' || chat_type === 'custom_gc') {
        broadcastToAll(payloadStr);
      } else if (chat_type === 'private') {
        // Recipient, sender's other tabs/sessions, and admin (1) for spy mode
        broadcastToAccounts([Number(recipient_id), state.accountId, 1], payloadStr);
      }
      return;
    }

    // 3. Handle Name Update Event
    if (data.type === 'update_name') {
      if (isRateLimited(state.accountId, 'control')) return;

      const newName = (data.name || '').trim();
      if (newName) {
        log(`Name updated: account_id=${state.accountId}, "${state.name}" → "${newName}"`);
        state.name = newName;
      }
      return;
    }

    // 4. Handle Typing Indicator Event
    if (data.type === 'typing') {
      if (isRateLimited(state.accountId, 'typing')) return;

      const { recipient_id, is_typing } = data;

      const payloadStr = JSON.stringify({
        type: 'typing',
        sender_id: state.accountId,
        sender_name: state.name,
        is_typing: !!is_typing
      });

      broadcastToAccounts([Number(recipient_id)], payloadStr);

      return;
    }

    // 4a2. Handle Communication Settings Update Event
    if (data.type === 'update_comm_settings') {
      applyUserCommSettings(state.accountId, data.allow_typing_preview, data.allow_see_typing_preview);
      return;
    }

    // 4a3. Handle Real-Time Typing Preview Event (Memory-Only)
    if (data.type === 'typing_preview') {
      if (isRateLimited(state.accountId, 'typing_preview')) return;

      const recipientId = Number(data.recipient_id);
      if (!recipientId) return;

      // Update in-memory user settings if passed with event
      if (data.allow_typing_preview !== undefined) {
        const existing = getUserCommSettings(state.accountId);
        userCommSettings.set(state.accountId, {
          ...existing,
          allow_typing_preview: !!data.allow_typing_preview
        });
      }
      if (data.allow_see_typing_preview !== undefined) {
        const existing = getUserCommSettings(state.accountId);
        userCommSettings.set(state.accountId, {
          ...existing,
          allow_see_typing_preview: !!data.allow_see_typing_preview
        });
      }

      const senderSettings = getUserCommSettings(state.accountId);
      const recipientSettings = getUserCommSettings(recipientId);

      const key = `${state.accountId}:${recipientId}`;
      const rawText = data.preview || '';
      const text = rawText.substring(0, 1000); // 1000 character draft limit

      if (!text || text.trim() === '') {
        clearPreview(key, true, 'empty');
        return;
      }

      // Server-Side Permission Check:
      // Sender MUST allow typing preview AND Recipient MUST allow seeing typing preview
      const isAllowedToBroadcast = senderSettings.allow_typing_preview && recipientSettings.allow_see_typing_preview;

      // Clear existing timer if present
      const existingEntry = activeTypingPreviews.get(key);
      if (existingEntry && existingEntry.timeoutId) {
        clearTimeout(existingEntry.timeoutId);
      }

      // Reset 5-second inactivity timeout
      const timeoutId = setTimeout(() => {
        clearPreview(key, true, 'timeout');
      }, 5000);

      activeTypingPreviews.set(key, {
        sender_id: state.accountId,
        recipient_id: recipientId,
        preview: text,
        timeoutId
      });

      if (isAllowedToBroadcast) {
        const payloadStr = JSON.stringify({
          type: 'typing_preview',
          sender_id: state.accountId,
          sender_name: state.name,
          recipient_id: recipientId,
          preview: text
        });
        // Target recipient sessions and sender sessions (multi-device support)
        broadcastToAccounts([recipientId, state.accountId], payloadStr);
      }
      return;
    }

    // 4b. Handle Seen/Read Receipt Event — relayed live over the socket the
    // instant the reader's client marks the conversation read, so the
    // sender's "Seen" indicator updates with no HTTP round trip and no
    // debounce delay (same pattern as the 'typing' event above). This is
    // the FAST, ephemeral path; the client also still calls mark_read.php
    // separately over HTTP so the read marker is durably persisted in
    // Postgres (this ws-server has no DB connection of its own and must
    // never be the only place the read state lives — a page reload or a
    // second tab has to see the correct state too).
    if (data.type === 'mark_read') {
      if (isRateLimited(state.accountId, 'mark_read')) return;

      const { target_id, last_msg_uuid } = data;
      const targetId = Number(target_id);
      if (!targetId || !last_msg_uuid) return;

      const readKey = `${state.accountId}:${targetId}`;
      if (lastReadBroadcastMap.get(readKey) === last_msg_uuid) {
        return;
      }
      if (lastReadBroadcastMap.size >= LAST_READ_MAP_MAX_ENTRIES) {
        const oldestKey = lastReadBroadcastMap.keys().next().value;
        lastReadBroadcastMap.delete(oldestKey);
      }
      lastReadBroadcastMap.set(readKey, last_msg_uuid);

      const payloadStr = JSON.stringify({
        type: 'message_read',
        reader_id: state.accountId,
        target_id: targetId,
        last_msg_uuid: last_msg_uuid
      });
      // Notify the sender's live socket(s) immediately, plus admin (1) for
      // spymode parity with the HTTP-triggered push in mark_read.php.
      broadcastToAccounts([targetId, 1], payloadStr);

      // Durably persist in Postgres immediately via internal PHP endpoint so the read
      // state is preserved even if the user closes/leaves the chat in under 150ms.
      internalFetchPhp('/mark_read.php', { target_id: targetId }, state.accountId, (err) => {
        if (err) logError('internalFetchPhp mark_read error:', err.message);
      });
      return;
    }

    // 5. Handle Chat Cleared Event (admin cleared one specific DM/conversation)
    if (data.type === 'chat_cleared') {
      if (isRateLimited(state.accountId, 'control')) return;

      const { chat_type, recipient_id, user_a, user_b } = data;
      log(`Broadcasting chat_cleared event: chat_type=${chat_type}, by=${state.accountId}`);

      if (chat_type === 'global') {
        const payloadStr = JSON.stringify({
          type: 'chat_cleared',
          chat_type: 'global',
          conv_id: 'global',
          sender_id: state.accountId
        });
        broadcastToAll(payloadStr);
      } else if (chat_type === 'office_gc') {
        const payloadStr = JSON.stringify({
          type: 'chat_cleared',
          chat_type: 'office_gc',
          conv_id: data.conv_id || (data.office_id ? 'office_' + data.office_id : null),
          office_id: data.office_id,
          sender_id: state.accountId
        });
        broadcastToAll(payloadStr);
      } else if (chat_type === 'private') {
        const a = Math.min(state.accountId, Number(recipient_id));
        const b = Math.max(state.accountId, Number(recipient_id));
        const payloadStr = JSON.stringify({
          type: 'chat_cleared',
          chat_type: 'private',
          conv_id: data.conv_id || `${a}_${b}`,
          sender_id: state.accountId,
          recipient_id: recipient_id,
          user_a: a,
          user_b: b
        });
        // Same audience as a private 'message' event: the recipient, any
        // other session of the person who cleared it, and admin (1) for spymode
        broadcastToAccounts([Number(recipient_id), state.accountId, 1], payloadStr);
      } else if (chat_type === 'admin_conv') {
        const a = Number(user_a);
        const b = Number(user_b);
        const payloadStr = JSON.stringify({
          type: 'chat_cleared',
          chat_type: 'admin_conv',
          conv_id: data.conv_id || `${a}_${b}`,
          user_a: a,
          user_b: b
        });
        // Both participants of the cleared conversation, any other admin
        // (spymode), and the admin session that triggered this
        broadcastToAccounts([a, b, 1, state.accountId], payloadStr);
      }
      return;
    }

    // 6. Handle Delete-All Event (admin wiped every message in the system)
    if (data.type === 'all_cleared') {
      if (isRateLimited(state.accountId, 'control')) return;

      log(`Broadcasting all_cleared event: triggered_by=${state.accountId}`);
      const payloadStr = JSON.stringify({ type: 'all_cleared' });
      broadcastToAll(payloadStr);
      return;
    }
  });

  ws.on('close', (code, reason) => {
    clearTimeout(authTimeout);
    const state = clients.get(ws);
    if (state && state.authenticated) {
      log(`Client disconnected: account_id=${state.accountId}, code=${code}`);
      unindexSocket(ws, state.accountId);
      clearRateState(state.accountId);

      // If user now has 0 remaining connected sockets, schedule a short grace
      // delay (1.5s) before broadcasting offline and calling mark_offline.php.
      // A page refresh reconnects within ~200-500ms and cancels this timer,
      // preventing false offline flickers and DB race conditions, while a real
      // tab close still reflects offline in near-real-time.
      if (!accountSockets.has(state.accountId)) {
        const disconnectedAccountId = state.accountId;
        clearPendingOfflineTimer(disconnectedAccountId);
        const offlineTimer = setTimeout(() => {
          pendingOfflineTimers.delete(disconnectedAccountId);
          if (accountSockets.has(disconnectedAccountId)) {
            return; // User reconnected during grace window
          }
          const offlineTimestamp = Math.floor(Date.now() / 1000);
          rmsOnlineAccounts.delete(disconnectedAccountId);
          recordLastSeen(disconnectedAccountId, offlineTimestamp);

          broadcastToAll(JSON.stringify({
            type: 'presence',
            account_id: disconnectedAccountId,
            status: 'offline',
            timestamp: offlineTimestamp
          }));

          internalFetchPhp('/mark_offline.php', {}, disconnectedAccountId, (err) => {
            if (err) {
              logError(`mark_offline.php push failed for account ${disconnectedAccountId}:`, err.message);
            }
          });
        }, OFFLINE_GRACE_MS);
        pendingOfflineTimers.set(disconnectedAccountId, offlineTimer);
      }

      // Clean up active typing previews sent by this disconnected user
      for (const [key, entry] of activeTypingPreviews.entries()) {
        if (entry.sender_id === state.accountId) {
          clearPreview(key, true, 'disconnect');
        }
      }

      // Deliberately NOT broadcasting an is_typing:false to everyone here.
      // That used to be an O(n) fan-out to every connected client on every
      // single disconnect — at 5,000 users, 100 near-simultaneous drops
      // (e.g. a campus-wide wifi hiccup) meant 500,000 sends in an
      // instant, enough to spike event-loop lag and cascade into timeouts
      // for otherwise-healthy connections. Typing indicators are best-
      // effort, not mission-critical: the frontend's own showTypingIndicator()
      // already auto-hides the indicator a few seconds after the last
      // typing packet, so a disconnected user's indicator disappears on
      // its own shortly after, without the server needing to announce it.
    }
    clients.delete(ws);
  });

  ws.on('error', (err) => {
    logError('Socket connection error:', err.message);
  });
});

// ── Heartbeat: reap dead connections (native ws ping/pong) ──────────────
// At a few thousand long-lived sockets, connections that die without a
// clean close (phone put to sleep, wifi drop, laptop lid closed)
// otherwise sit in `clients`/`accountSockets` forever — quietly wasting
// memory and, worse, making broadcasts try to write to a socket that's
// actually gone. This sweep uses the WebSocket protocol's own ping/pong
// control frames (no custom app-level message type) every 30s to detect
// and terminate anything that didn't answer the previous ping.
const heartbeatTimer = setInterval(() => {
  for (const [clientWs, clientState] of clients.entries()) {
    if (clientWs.isAlive === false) {
      log(`Terminating stale connection: account_id=${clientState.accountId ?? 'unauthenticated'}`);
      clientWs.terminate(); // triggers 'close', which does the map/index cleanup
      continue;
    }
    clientWs.isAlive = false;
    try {
      clientWs.ping();
    } catch (e) {
      // Socket already gone — 'close' will handle cleanup
    }
  }

  // Sweep expired RMS-only presence entries so users who closed Main RMS
  // without logging out (and had no Chatify WS open) are promptly marked offline.
  const nowMs = Date.now();
  for (const [accId, expiresAt] of rmsOnlineAccounts.entries()) {
    if (expiresAt <= nowMs) {
      rmsOnlineAccounts.delete(accId);
      if (!accountSockets.has(accId) && !pendingOfflineTimers.has(accId)) {
        const offlineTimestamp = Math.floor(nowMs / 1000);
        recordLastSeen(accId, offlineTimestamp);
        broadcastToAll(JSON.stringify({
          type: 'presence',
          account_id: accId,
          status: 'offline',
          timestamp: offlineTimestamp
        }));
        internalFetchPhp('/mark_offline.php', {}, accId, (err) => {
          if (err) {
            logError(`mark_offline.php push failed for expired RMS account ${accId}:`, err.message);
          }
        });
      }
    }
  }
}, HEARTBEAT_INTERVAL_MS);

// ── Token-expiry sweep ────────────────────────────────────────────────────
// Enforces the 'expires' claim on an ongoing basis instead of only at the
// initial handshake. A socket whose token has lapsed without a successful
// 'reauth' (see message handler above) means the client either went dark
// or its RMS session stopped validating — either way this connection must
// not be trusted to keep sending/receiving chat traffic.
const EXPIRY_SWEEP_INTERVAL_MS = 30000;
const expirySweepTimer = setInterval(() => {
  const nowSec = Math.floor(Date.now() / 1000);
  for (const [clientWs, clientState] of clients.entries()) {
    if (!clientState.authenticated || !clientState.expires) continue;
    if (nowSec > clientState.expires) {
      log(`Token expired without reauth: account_id=${clientState.accountId} — forcing disconnect.`);
      safeSend(clientWs, JSON.stringify({ type: 'session_kicked', reason: 'expired' }));
      try { clientWs.close(4002, 'Session expired'); } catch (e) {}
    }
  }
}, EXPIRY_SWEEP_INTERVAL_MS);

// ── Metrics: periodic operational snapshot ──────────────────────────────
// Cheap enough to always run (even in production) — this is exactly what
// you want in server logs to catch a memory leak or event-loop stall
// before it becomes an outage.
let eventLoopMonitor = null;
if (monitorEventLoopDelay) {
  eventLoopMonitor = monitorEventLoopDelay({ resolution: 20 });
  eventLoopMonitor.enable();
}

function formatUptime(seconds) {
  const d = Math.floor(seconds / 86400);
  const h = Math.floor((seconds % 86400) / 3600);
  const m = Math.floor((seconds % 3600) / 60);
  const parts = [];
  if (d) parts.push(`${d}d`);
  if (h || d) parts.push(`${h}h`);
  parts.push(`${m}m`);
  return parts.join(' ');
}

const metricsTimer = setInterval(() => {
  const mem = process.memoryUsage();
  const ramMB = Math.round(mem.rss / (1024 * 1024));
  const uptime = formatUptime(process.uptime());
  let lagLine = '';
  if (eventLoopMonitor) {
    const lagMs = (eventLoopMonitor.mean / 1e6).toFixed(2);
    lagLine = `, Event loop lag: ${lagMs}ms`;
    eventLoopMonitor.reset();
  }
  console.log(
    `[metrics] Connections: ${clients.size}, RAM: ${ramMB}MB, Uptime: ${uptime}${lagLine}`
  );
}, METRICS_INTERVAL_MS);

wss.on('close', () => {
  clearInterval(heartbeatTimer);
  clearInterval(metricsTimer);
  clearInterval(expirySweepTimer);
  if (eventLoopMonitor) eventLoopMonitor.disable();
});

process.on('SIGTERM', () => {
  clearInterval(heartbeatTimer);
  clearInterval(metricsTimer);
  clearInterval(expirySweepTimer);
  wss.close(() => process.exit(0));
});

// ── PM2 / cluster-mode note ──────────────────────────────────────────────
// This process holds no on-disk state and can be killed/restarted freely
// — but `clients`, `accountSockets`, `rateState`, and `lastTypingState`
// are plain in-memory Maps scoped to THIS process. Running
// `pm2 start server.js -i max` spins up multiple independent Node
// processes, each with its own empty copies of those Maps and its own OS
// socket for the same port (PM2/the OS load-balances new connections
// across them round-robin). Two users connected to two different workers
// would never see each other's broadcasts — messages, typing, and
// clear/delete-all notices would silently stop reaching some subset of
// users depending on which worker they landed on.
//
// This file is safe to run as a single instance (`pm2 start server.js -i 1`
// with auto-restart) for any connection count this hardware can hold in
// one process's memory/CPU. To actually scale horizontally across
// multiple workers or machines, the broadcast functions above
// (`broadcastToAccounts` / `broadcastToAll`) need to publish through a
// shared channel — e.g. Redis pub/sub — so every worker learns about
// every event regardless of which worker holds the relevant socket, with
// each worker still only writing to the sockets it personally owns.