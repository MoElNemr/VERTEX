const fs = require('fs');
const path = require('path');
const crypto = require('crypto');

// Load environment variables BEFORE configuring CORS, ports, or API keys
if (typeof process.loadEnvFile === 'function') {
    const localEnv = path.join(__dirname, '.env');
    const backendEnv = path.join(__dirname, '..', 'back', '.env');
    const rootEnv = path.join(__dirname, '..', '.env');
    if (fs.existsSync(localEnv)) {
        process.loadEnvFile(localEnv);
    } else if (fs.existsSync(backendEnv)) {
        process.loadEnvFile(backendEnv);
    } else if (fs.existsSync(rootEnv)) {
        process.loadEnvFile(rootEnv);
    }
}

const express = require('express');
const cors = require('cors');
const rateLimit = require('express-rate-limit');
const pino = require('pino');
const qrcode = require('qrcode');
const {
    default: makeWASocket,
    fetchLatestBaileysVersion,
    DisconnectReason,
    Browsers,
    initAuthCreds,
    BufferJSON,
    downloadMediaMessage,
} = require('@whiskeysockets/baileys');

const app = express();
const allowedOrigins = process.env.CORS_ORIGIN ? process.env.CORS_ORIGIN.split(',').map((o) => o.trim()).filter(Boolean) : false;
app.use(cors(allowedOrigins && allowedOrigins.length ? { origin: allowedOrigins } : { origin: false }));
app.use(express.json({ limit: '2mb' }));

const PORT = process.env.PORT || 3000;
const API_KEY = process.env.WHATSAPP_SERVER_API_KEY || process.env.API_KEY;

if (!API_KEY || API_KEY === 'default_wa_secret_key') {
    console.error('FATAL: A secure WHATSAPP_SERVER_API_KEY or API_KEY environment variable is required.');
    process.exit(1);
}

const LARAVEL_WEBHOOK_URL = process.env.LARAVEL_WEBHOOK_URL || 'http://127.0.0.1:8000';
const SESSIONS_DIR = path.join(__dirname, 'sessions');

if (!fs.existsSync(SESSIONS_DIR)) {
    fs.mkdirSync(SESSIONS_DIR, { recursive: true });
}

const LOGGER = pino({ level: 'silent' });

function sanitizeSessionId(sessionId) {
    if (!sessionId || typeof sessionId !== 'string') return null;
    const clean = sessionId.trim();
    if (!/^[a-zA-Z0-9_-]{1,64}$/.test(clean)) return null;
    return clean;
}

app.param('sessionId', (req, res, next, id) => {
    const clean = sanitizeSessionId(id);
    if (!clean) {
        return res.status(400).json({ error: 'Invalid sessionId parameter' });
    }
    req.params.sessionId = clean;
    next();
});

// Global active sessions map: sessionId -> { sock, qr, qrImage, status, businessId, phoneNumber, userJid, authHelper }
const sessions = new Map();
const outboundQueues = new Map();
const reconnectAttempts = new Map();
const reconnectTimers = new Map();

const MAX_MEDIA_BYTES = 15 * 1024 * 1024;
const MAX_RECONNECT_ATTEMPTS = 10;
const RECONNECT_DELAYS_MS = [5000, 10000, 20000, 40000, 60000];
const WEBHOOK_RETRY_DELAYS_MS = [1000, 3000, 7000];

function clearReconnectTimer(sessionId) {
    const timer = reconnectTimers.get(sessionId);
    if (timer) {
        clearTimeout(timer);
        reconnectTimers.delete(sessionId);
    }
}

function enqueueSessionSend(sessionId, task) {
    const previous = outboundQueues.get(sessionId) || Promise.resolve();
    const next = previous.catch(() => {}).then(task);
    outboundQueues.set(sessionId, next);
    next.finally(() => {
        if (outboundQueues.get(sessionId) === next) {
            outboundQueues.delete(sessionId);
        }
    });
    return next;
}

function inferMimeType(mediaType, filename, mediaUrl, explicitMime) {
    if (explicitMime) return explicitMime;
    let source = filename || '';
    if (!source && mediaUrl) {
        try {
            source = new URL(mediaUrl).pathname;
        } catch (e) {
            source = String(mediaUrl);
        }
    }
    const ext = path.extname(source).toLowerCase();
    const map = {
        '.ogg': 'audio/ogg; codecs=opus',
        '.opus': 'audio/ogg; codecs=opus',
        '.mp3': 'audio/mpeg',
        '.m4a': 'audio/mp4',
        '.aac': 'audio/aac',
        '.wav': 'audio/wav',
        '.webm': 'audio/webm',
        '.jpg': 'image/jpeg',
        '.jpeg': 'image/jpeg',
        '.png': 'image/png',
        '.webp': 'image/webp',
        '.mp4': 'video/mp4',
        '.pdf': 'application/pdf',
        '.doc': 'application/msword',
        '.docx': 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    };
    if (map[ext]) return map[ext];
    if (mediaType === 'audio') return 'audio/ogg; codecs=opus';
    if (mediaType === 'video') return 'video/mp4';
    if (mediaType === 'image') return 'image/jpeg';
    return 'application/octet-stream';
}

function unwrapMessageContent(rawMessage) {
    let current = rawMessage;
    for (let i = 0; i < 4 && current; i++) {
        if (current.ephemeralMessage?.message) {
            current = current.ephemeralMessage.message;
        } else if (current.viewOnceMessage?.message) {
            current = current.viewOnceMessage.message;
        } else if (current.viewOnceMessageV2?.message) {
            current = current.viewOnceMessageV2.message;
        } else if (current.documentWithCaptionMessage?.message) {
            current = current.documentWithCaptionMessage.message;
        } else {
            break;
        }
    }
    return current;
}

const API_KEY_HASH = crypto.createHash('sha256').update(API_KEY).digest();

/**
 * Middleware: Verify x-api-key via constant-time SHA-256 digest comparison
 */
const authenticate = (req, res, next) => {
    const rawHeader = req.headers['x-api-key'] || req.headers['authorization']?.replace(/^Bearer\s+/i, '');
    const providedKey = typeof rawHeader === 'string' ? rawHeader : '';
    if (!providedKey) {
        return res.status(401).json({ error: 'Unauthorized: Invalid or missing API key' });
    }
    const providedHash = crypto.createHash('sha256').update(providedKey).digest();
    if (!crypto.timingSafeEqual(providedHash, API_KEY_HASH)) {
        return res.status(401).json({ error: 'Unauthorized: Invalid or missing API key' });
    }
    next();
};

const sessionLimiter = rateLimit({
    windowMs: 60 * 1000,
    max: 60,
    standardHeaders: true,
    legacyHeaders: false,
    skip: (req) => /^\/[^/]+\/messages$/.test(req.path),
});

const messagingLimiter = rateLimit({
    windowMs: 60 * 1000,
    max: 120,
    standardHeaders: true,
    legacyHeaders: false,
});

app.use('/api/sessions', sessionLimiter);

/**
 * Debounced In-Memory + Single-File Atomic JSON Auth State
 * Prevents Signal pre-key filesystem thrashing and persists session metadata
 */
function useDebouncedAuthState(sessionId) {
    const sessionFile = path.join(SESSIONS_DIR, `${sessionId}_auth.json`);
    let creds;
    let keys = {};
    let meta = { sessionId };
    let saveTimeout = null;

    if (fs.existsSync(sessionFile)) {
        try {
            const raw = fs.readFileSync(sessionFile, 'utf-8');
            const parsed = JSON.parse(raw, BufferJSON.reviver);
            creds = parsed.creds || initAuthCreds();
            keys = parsed.keys || {};
            meta = parsed.meta || { sessionId };
        } catch (e) {
            creds = initAuthCreds();
            keys = {};
            meta = { sessionId };
        }
    } else {
        creds = initAuthCreds();
        keys = {};
    }

    const flushSync = () => {
        if (saveTimeout) {
            clearTimeout(saveTimeout);
            saveTimeout = null;
        }
        try {
            const tmpFile = `${sessionFile}.tmp`;
            const serialized = JSON.stringify({ creds, keys, meta }, BufferJSON.replacer);
            fs.writeFileSync(tmpFile, serialized, 'utf-8');
            fs.renameSync(tmpFile, sessionFile);
        } catch (err) {
            // write error fallback
        }
    };

    const scheduleSave = () => {
        if (saveTimeout) return;
        saveTimeout = setTimeout(() => {
            saveTimeout = null;
            flushSync();
        }, 5000);
    };

    const state = {
        creds,
        keys: {
            get: (type, ids) => {
                const data = {};
                for (const id of ids) {
                    const value = keys[`${type}-${id}`];
                    if (value) {
                        data[id] = value;
                    }
                }
                return data;
            },
            set: (data) => {
                for (const category in data) {
                    for (const id in data[category]) {
                        const value = data[category][id];
                        const key = `${category}-${id}`;
                        if (value) {
                            keys[key] = value;
                        } else {
                            delete keys[key];
                        }
                    }
                }
                scheduleSave();
            },
        },
    };

    return {
        state,
        meta,
        saveCreds: () => scheduleSave(),
        flushSync,
        updateMeta: (newMeta) => {
            meta = { ...meta, ...newMeta };
            scheduleSave();
        },
    };
}

/**
 * Upload decrypted inbound media bytes to Laravel staging endpoint to avoid base64 queue payloads
 */
async function uploadInboundMedia(businessId, buffer, mimetype, filename) {
    if (!businessId || !Buffer.isBuffer(buffer) || buffer.length === 0) {
        return null;
    }

    const url = `${LARAVEL_WEBHOOK_URL.replace(/\/$/, '')}/webhooks/whatsapp/${businessId}/media`;

    for (let attempt = 0; attempt <= WEBHOOK_RETRY_DELAYS_MS.length; attempt++) {
        const controller = new AbortController();
        const timeoutId = setTimeout(() => controller.abort(), 15000);
        try {
            const response = await fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/octet-stream',
                    'x-api-key': API_KEY,
                    'x-media-mime': mimetype || 'application/octet-stream',
                    'x-file-name': encodeURIComponent(filename || ''),
                },
                body: buffer,
                signal: controller.signal,
            });
            clearTimeout(timeoutId);

            if (response.ok) {
                return await response.json();
            }

            const errText = await response.text().catch(() => '');
            const retryable = response.status >= 500 || response.status === 429;
            console.error(JSON.stringify({
                level: 'error',
                component: 'uploadInboundMedia',
                businessId,
                attempt: attempt + 1,
                status: response.status,
                body: errText.slice(0, 300),
            }));

            if (!retryable || attempt === WEBHOOK_RETRY_DELAYS_MS.length) {
                return null;
            }
        } catch (err) {
            clearTimeout(timeoutId);
            console.error(JSON.stringify({
                level: 'error',
                component: 'uploadInboundMedia',
                businessId,
                attempt: attempt + 1,
                error: err?.message || String(err),
            }));

            if (attempt === WEBHOOK_RETRY_DELAYS_MS.length) {
                return null;
            }
        }

        const delayMs = WEBHOOK_RETRY_DELAYS_MS[attempt];
        await new Promise((resolve) => setTimeout(resolve, delayMs));
    }

    return null;
}

/**
 * Forward webhook events to Laravel with retries and structured error logging
 */
async function forwardWebhook(businessId, event, data) {
    if (!businessId) return;
    const url = `${LARAVEL_WEBHOOK_URL.replace(/\/$/, '')}/webhooks/whatsapp/${businessId}`;
    const body = JSON.stringify({ event, data });

    for (let attempt = 0; attempt <= WEBHOOK_RETRY_DELAYS_MS.length; attempt++) {
        const controller = new AbortController();
        const timeoutId = setTimeout(() => controller.abort(), 10000);
        try {
            const response = await fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'x-api-key': API_KEY,
                },
                body,
                signal: controller.signal,
            });
            clearTimeout(timeoutId);

            if (response.ok) {
                return;
            }

            const errText = await response.text().catch(() => '');
            const retryable = response.status >= 500 || response.status === 429;
            console.error(JSON.stringify({
                level: 'error',
                component: 'forwardWebhook',
                businessId,
                event,
                attempt: attempt + 1,
                status: response.status,
                body: errText.slice(0, 300),
            }));

            if (!retryable || attempt === WEBHOOK_RETRY_DELAYS_MS.length) {
                return;
            }
        } catch (err) {
            clearTimeout(timeoutId);
            console.error(JSON.stringify({
                level: 'error',
                component: 'forwardWebhook',
                businessId,
                event,
                attempt: attempt + 1,
                error: err?.message || String(err),
            }));

            if (attempt === WEBHOOK_RETRY_DELAYS_MS.length) {
                return;
            }
        }

        const delayMs = WEBHOOK_RETRY_DELAYS_MS[attempt];
        await new Promise((resolve) => setTimeout(resolve, delayMs));
    }
}

/**
 * Start or boot a WhatsApp socket session with low-RAM configuration
 */
async function createSession(sessionId, businessId = null) {
    const cleanSessionId = sanitizeSessionId(sessionId);
    if (!cleanSessionId) {
        throw new Error('Invalid sessionId');
    }

    clearReconnectTimer(cleanSessionId);

    if (sessions.has(cleanSessionId)) {
        const existing = sessions.get(cleanSessionId);
        if (businessId && !existing.businessId) existing.businessId = businessId;
        if (existing.authHelper) {
            existing.authHelper.updateMeta({ businessId: existing.businessId });
        }
        if (existing.sock && existing.status === 'connected') return existing;
        if (existing.sock && existing.status !== 'connected') {
            try {
                existing.sock.end();
            } catch (e) {}
        }
    }

    const authHelper = useDebouncedAuthState(cleanSessionId);
    const { state, saveCreds, flushSync, updateMeta } = authHelper;
    
    // Merge provided metadata with stored metadata
    const finalBusinessId = businessId || authHelper.meta?.businessId || null;
    updateMeta({ sessionId: cleanSessionId, businessId: finalBusinessId });

    let version;
    try {
        const v = await fetchLatestBaileysVersion();
        version = v.version;
    } catch (e) {
        version = [2, 3000, 1015901307];
    }

    const sock = makeWASocket({
        version,
        auth: state,
        logger: LOGGER,
        printQRInTerminal: false,
        browser: Browsers.ubuntu('Chrome'),
        connectTimeoutMs: 45000,
        keepAliveIntervalMs: 30000,
        syncFullHistory: false,
        markOnlineOnConnect: false,
        fireInitQueries: false,
        shouldSyncHistoryMessage: () => false,
        shouldIgnoreJid: (jid) => !jid || jid === 'status@broadcast' || jid.endsWith('@broadcast') || jid.endsWith('@newsletter') || jid.endsWith('@g.us'),
        getMessage: async () => undefined,
    });

    const sessionObj = {
        sock,
        qr: null,
        qrImage: null,
        status: 'connecting',
        businessId: finalBusinessId,
        phoneNumber: authHelper.meta?.phoneNumber || null,
        userJid: null,
        authHelper,
    };
    sessions.set(cleanSessionId, sessionObj);

    sock.ev.on('creds.update', saveCreds);

    sock.ev.on('connection.update', async (update) => {
        const { connection, lastDisconnect, qr } = update;

        if (qr) {
            sessionObj.qr = qr;
            sessionObj.status = 'scan_qr';
            try {
                sessionObj.qrImage = await qrcode.toDataURL(qr);
            } catch (e) {
                sessionObj.qrImage = null;
            }

            await forwardWebhook(sessionObj.businessId, 'connection.update', {
                status: 'connecting',
                qr_code: sessionObj.qr,
                qr_image: sessionObj.qrImage,
                sessionId: cleanSessionId,
                session_id: cleanSessionId,
            });
        }

        if (connection === 'open') {
            reconnectAttempts.set(cleanSessionId, 0);
            clearReconnectTimer(cleanSessionId);
            sessionObj.status = 'connected';
            sessionObj.qr = null;
            sessionObj.qrImage = null;
            sessionObj.userJid = sock.user?.id || null;
            if (sock.user?.id) {
                sessionObj.phoneNumber = sock.user.id.split('@')[0].split(':')[0];
                updateMeta({ phoneNumber: sessionObj.phoneNumber });
            }
            flushSync();

            await forwardWebhook(sessionObj.businessId, 'connection.update', {
                status: 'connected',
                user: sock.user,
                phone_number: sessionObj.phoneNumber,
                phoneNumber: sessionObj.phoneNumber,
                sessionId: cleanSessionId,
                session_id: cleanSessionId,
            });
        }

        if (connection === 'close') {
            const statusCode = lastDisconnect?.error?.output?.statusCode;
            const shouldReconnect = statusCode !== DisconnectReason.loggedOut;

            sessionObj.status = 'disconnected';
            sessionObj.qr = null;
            sessionObj.qrImage = null;

            const nextAttempt = shouldReconnect ? (reconnectAttempts.get(cleanSessionId) || 0) + 1 : 0;
            const maxRetriesExceeded = shouldReconnect && nextAttempt > MAX_RECONNECT_ATTEMPTS;

            await forwardWebhook(sessionObj.businessId, 'connection.update', {
                status: 'disconnected',
                statusCode,
                reconnect_attempt: nextAttempt,
                max_retries_exceeded: maxRetriesExceeded,
                sessionId: cleanSessionId,
                session_id: cleanSessionId,
            });

            if (shouldReconnect && !maxRetriesExceeded) {
                reconnectAttempts.set(cleanSessionId, nextAttempt);
                const delayMs = RECONNECT_DELAYS_MS[Math.min(nextAttempt - 1, RECONNECT_DELAYS_MS.length - 1)];
                clearReconnectTimer(cleanSessionId);
                const timer = setTimeout(() => {
                    reconnectTimers.delete(cleanSessionId);
                    createSession(cleanSessionId, sessionObj.businessId).catch((err) => {
                        console.error(JSON.stringify({
                            level: 'error',
                            component: 'reconnect',
                            sessionId: cleanSessionId,
                            attempt: nextAttempt,
                            error: err?.message || String(err),
                        }));
                    });
                }, delayMs);
                reconnectTimers.set(cleanSessionId, timer);
            } else {
                reconnectAttempts.delete(cleanSessionId);
                clearReconnectTimer(cleanSessionId);
                sessions.delete(cleanSessionId);
            }
        }
    });

    sock.ev.on('messages.upsert', async (upsert) => {
        if (upsert.type === 'notify') {
            for (const msg of upsert.messages) {
                if (msg.key.fromMe) continue;
                if (!msg.message) continue;

                const senderJid = msg.key.remoteJid;
                if (!senderJid || senderJid === 'status@broadcast' || senderJid.endsWith('@broadcast') || senderJid.endsWith('@newsletter') || senderJid.endsWith('@g.us')) {
                    continue;
                }

                const content = unwrapMessageContent(msg.message) || msg.message;
                const text = content.conversation ||
                    content.extendedTextMessage?.text ||
                    content.imageMessage?.caption ||
                    content.videoMessage?.caption ||
                    content.documentMessage?.caption ||
                    '';

                let media = null;
                let mediaType = null;
                let mediaNode = null;

                if (content.imageMessage) {
                    mediaType = 'image';
                    mediaNode = content.imageMessage;
                } else if (content.audioMessage) {
                    mediaType = 'audio';
                    mediaNode = content.audioMessage;
                } else if (content.videoMessage) {
                    mediaType = 'video';
                    mediaNode = content.videoMessage;
                } else if (content.documentMessage) {
                    mediaType = 'document';
                    mediaNode = content.documentMessage;
                }

                if (mediaNode && mediaType) {
                    const declaredSize = Number(mediaNode.fileLength || 0);
                    if (declaredSize > MAX_MEDIA_BYTES) {
                        console.error(JSON.stringify({
                            level: 'warn',
                            component: 'inboundMedia',
                            sessionId: cleanSessionId,
                            messageId: msg.key.id,
                            error: 'Media fileLength exceeds 15MB limit',
                            declaredSize,
                        }));
                    } else {
                        try {
                            const buffer = await downloadMediaMessage(
                                msg,
                                'buffer',
                                {},
                                {
                                    logger: LOGGER,
                                    reuploadRequest: sock.updateMediaMessage,
                                }
                            );
                            if (Buffer.isBuffer(buffer) && buffer.length > 0 && buffer.length <= MAX_MEDIA_BYTES) {
                                const mimetype = mediaNode.mimetype || inferMimeType(mediaType, mediaNode.fileName);
                                const filename = mediaNode.fileName || null;
                                const uploaded = await uploadInboundMedia(
                                    sessionObj.businessId,
                                    buffer,
                                    mimetype,
                                    filename || ''
                                );
                                if (uploaded?.media_ref) {
                                    media = {
                                        type: mediaType,
                                        mimetype,
                                        filename,
                                        media_ref: uploaded.media_ref,
                                    };
                                } else {
                                    console.error(JSON.stringify({
                                        level: 'error',
                                        component: 'inboundMedia',
                                        sessionId: cleanSessionId,
                                        messageId: msg.key.id,
                                        error: 'Media upload failed; omitting base64 payload from webhook',
                                    }));
                                }
                            } else if (Buffer.isBuffer(buffer) && buffer.length > MAX_MEDIA_BYTES) {
                                console.error(JSON.stringify({
                                    level: 'warn',
                                    component: 'inboundMedia',
                                    sessionId: cleanSessionId,
                                    messageId: msg.key.id,
                                    error: 'Downloaded media buffer exceeds 15MB limit',
                                    size: buffer.length,
                                }));
                            }
                        } catch (mediaErr) {
                            console.error(JSON.stringify({
                                level: 'error',
                                component: 'inboundMedia',
                                sessionId: cleanSessionId,
                                messageId: msg.key.id,
                                error: mediaErr?.message || String(mediaErr),
                            }));
                        }
                    }
                }

                await forwardWebhook(sessionObj.businessId, 'messages.upsert', {
                    sessionId: cleanSessionId,
                    session_id: cleanSessionId,
                    message_id: msg.key.id,
                    from: senderJid,
                    push_name: msg.pushName || null,
                    text,
                    type: mediaType || 'text',
                    media,
                    timestamp: msg.messageTimestamp,
                    account_phone_number: sessionObj.phoneNumber,
                    raw: msg,
                });
            }
        }
    });

    return sessionObj;
}

/**
 * Staggered Auto-Boot Queue (eliminates CPU/RAM spikes on boot)
 */
async function autoBootSessions() {
    try {
        const files = fs.readdirSync(SESSIONS_DIR);
        const authFiles = files.filter((f) => f.endsWith('_auth.json'));

        for (const file of authFiles) {
            try {
                const sessionFile = path.join(SESSIONS_DIR, file);
                const raw = fs.readFileSync(sessionFile, 'utf-8');
                const parsed = JSON.parse(raw, BufferJSON.reviver);
                const meta = parsed.meta || {};
                const rawSessionId = meta.sessionId || file.replace('_auth.json', '');
                const sessionId = sanitizeSessionId(rawSessionId);
                const businessId = meta.businessId || null;

                if (sessionId) {
                    await createSession(sessionId, businessId);
                    await new Promise((resolve) => setTimeout(resolve, 2000));
                }
            } catch (err) {
                // skip corrupted session
            }
        }
    } catch (e) {
        // sessions dir empty or unreadable
    }
}

// ---------------------------------------------------------------------
// REST API ROUTES
// ---------------------------------------------------------------------

app.get('/health', (req, res) => {
    res.json({
        status: 'ok',
        activeSessions: sessions.size,
        uptime: process.uptime(),
    });
});

/**
 * SuperAdmin WhatsApp Sessions Overview
 */
app.get('/api/sessions', authenticate, (req, res) => {
    const sessionsMap = {};
    for (const [id, s] of sessions.entries()) {
        sessionsMap[id] = {
            sessionId: id,
            session_id: id,
            status: s.status,
            user: s.userJid,
            phoneNumber: s.phoneNumber || (s.userJid ? s.userJid.split('@')[0].split(':')[0] : null),
            phone_number: s.phoneNumber || (s.userJid ? s.userJid.split('@')[0].split(':')[0] : null),
            businessId: s.businessId,
            business_id: s.businessId,
        };
    }

    res.json({
        sessions: sessionsMap,
        active_instances: Array.from(sessions.keys()),
        count: sessions.size,
    });
});

/**
 * Start/Initialize WhatsApp Session
 * Supports snake_case and camelCase parameters.
 * Waits up to 6s for QR generation.
 */
app.post('/api/sessions/start', authenticate, async (req, res) => {
    const rawSessionId = req.body.session_id || req.body.sessionId;
    const sessionId = sanitizeSessionId(rawSessionId);
    const businessId = req.body.business_id || req.body.businessId || null;

    if (!sessionId) {
        return res.status(400).json({ error: 'Valid alphanumeric sessionId is required' });
    }

    try {
        const session = await createSession(sessionId, businessId);

        if (session.status === 'connected') {
            return res.json({
                status: 'connected',
                session_id: sessionId,
                sessionId,
                qr_code: null,
                qr_image: null,
                phone_number: session.phoneNumber,
            });
        }

        // Wait up to 6 seconds for QR code generation if not immediately ready
        const startTime = Date.now();
        while (!session.qr && session.status !== 'connected' && Date.now() - startTime < 6000) {
            await new Promise((r) => setTimeout(r, 400));
        }

        let qrImage = session.qrImage;
        if (session.qr && !qrImage) {
            try {
                qrImage = await qrcode.toDataURL(session.qr);
                session.qrImage = qrImage;
            } catch (e) {
                qrImage = null;
            }
        }

        res.json({
            status: session.status,
            session_id: sessionId,
            sessionId,
            qr_code: session.qr,
            qr_image: qrImage,
            qr: session.qr,
            phone_number: session.phoneNumber,
        });
    } catch (e) {
        res.status(500).json({ error: e.message });
    }
});

/**
 * 8-Digit Pairing Code Generation
 */
app.post('/api/sessions/pairing-code', authenticate, async (req, res) => {
    const rawSessionId = req.body.session_id || req.body.sessionId;
    const sessionId = sanitizeSessionId(rawSessionId);
    const businessId = req.body.business_id || req.body.businessId || null;
    const phoneNumber = req.body.phone_number || req.body.phoneNumber;

    if (!sessionId) {
        return res.status(400).json({ error: 'Valid alphanumeric sessionId is required' });
    }
    if (!phoneNumber) {
        return res.status(400).json({ error: 'phone_number is required' });
    }

    const cleanPhone = String(phoneNumber).replace(/[^0-9]/g, '');

    try {
        const session = await createSession(sessionId, businessId);

        if (session.status === 'connected') {
            return res.json({
                status: 'already_connected',
                session_id: sessionId,
                phone_number: session.phoneNumber,
            });
        }

        // Wait briefly for socket handshake readiness if just created
        let attempts = 0;
        while (!session.sock?.requestPairingCode && attempts < 15) {
            await new Promise((r) => setTimeout(r, 300));
            attempts++;
        }

        if (!session.sock?.requestPairingCode) {
            return res.status(500).json({ error: 'Socket initialization failed' });
        }

        const rawCode = await session.sock.requestPairingCode(cleanPhone);
        const formattedCode = rawCode?.match(/.{1,4}/g)?.join('-') || rawCode;

        res.json({
            status: 'pairing_code_ready',
            session_id: sessionId,
            sessionId,
            pairing_code: formattedCode,
            raw_code: rawCode,
            phone_number: cleanPhone,
        });
    } catch (e) {
        res.status(500).json({ error: e.message });
    }
});

/**
 * Session Status
 */
app.get('/api/sessions/:sessionId/status', authenticate, (req, res) => {
    const { sessionId } = req.params;
    const session = sessions.get(sessionId);
    if (!session) {
        return res.json({
            status: 'disconnected',
            session_id: sessionId,
            sessionId,
            qr: null,
            qr_code: null,
            qr_image: null,
        });
    }
    res.json({
        status: session.status,
        session_id: sessionId,
        sessionId,
        qr: session.qr,
        qr_code: session.qr,
        qr_image: session.qrImage,
        user: session.userJid,
        phone_number: session.phoneNumber,
        phoneNumber: session.phoneNumber,
        business_id: session.businessId,
        businessId: session.businessId,
    });
});

app.get('/api/sessions/:sessionId', authenticate, (req, res) => {
    const { sessionId } = req.params;
    const session = sessions.get(sessionId);
    if (!session) {
        return res.status(404).json({ error: 'Session not found' });
    }
    res.json({
        status: session.status,
        session_id: sessionId,
        sessionId,
        qr_code: session.qr,
        qr_image: session.qrImage,
        phone_number: session.phoneNumber,
        business_id: session.businessId,
    });
});

/**
 * Send WhatsApp Message (Text or Media) via Per-Session Serial Queue with Human Typing Simulation
 */
app.post('/api/sessions/:sessionId/messages', messagingLimiter, authenticate, async (req, res) => {
    const { sessionId } = req.params;
    const { to, text, media_url: mediaUrl, media_type: mediaType, caption, filename, mimetype } = req.body;

    if (!to || (!text && !mediaUrl)) {
        return res.status(400).json({ error: 'to and either text or media_url are required' });
    }

    const sessionSnapshot = sessions.get(sessionId);
    if (!sessionSnapshot || !sessionSnapshot.sock || sessionSnapshot.status !== 'connected') {
        return res.status(503).json({ error: 'Session is not connected' });
    }

    try {
        const result = await enqueueSessionSend(sessionId, async () => {
            const liveSession = sessions.get(sessionId);
            if (!liveSession || !liveSession.sock || liveSession.status !== 'connected') {
                const err = new Error('Session is not connected');
                err.statusCode = 503;
                throw err;
            }

            const jid = to.includes('@') ? to : `${to.replace(/[^0-9]/g, '')}@s.whatsapp.net`;
            const bodyText = String(caption ?? text ?? '');

            // Anti-ban typing presence simulation
            try {
                await liveSession.sock.sendPresenceUpdate('composing', jid);
                const typingDelay = Math.min(1200, Math.max(400, (bodyText.length || 12) * 18));
                await new Promise((r) => setTimeout(r, typingDelay));
                await liveSession.sock.sendPresenceUpdate('paused', jid);
            } catch (presenceErr) {
                // non-fatal
            }

            let messagePayload;
            if (mediaUrl) {
                const normalizedType = String(mediaType || 'document').toLowerCase();
                const resolvedMime = inferMimeType(normalizedType, filename, mediaUrl, mimetype);

                if (normalizedType === 'image') {
                    messagePayload = {
                        image: { url: mediaUrl },
                        ...(bodyText ? { caption: bodyText } : {}),
                    };
                } else if (normalizedType === 'audio') {
                    messagePayload = {
                        audio: { url: mediaUrl },
                        mimetype: resolvedMime,
                        ptt: true,
                    };
                } else if (normalizedType === 'video') {
                    messagePayload = {
                        video: { url: mediaUrl },
                        ...(bodyText ? { caption: bodyText } : {}),
                    };
                } else {
                    messagePayload = {
                        document: { url: mediaUrl },
                        fileName: filename || 'attachment',
                        mimetype: resolvedMime,
                        ...(bodyText ? { caption: bodyText } : {}),
                    };
                }
            } else {
                messagePayload = { text: String(text) };
            }

            return liveSession.sock.sendMessage(jid, messagePayload);
        });

        res.json({
            status: 'sent',
            message_id: result.key.id,
        });
    } catch (e) {
        const statusCode = e.statusCode || 500;
        res.status(statusCode).json({ error: e.message });
    }
});

/**
 * Restart WhatsApp Session
 */
app.post('/api/sessions/:sessionId/restart', authenticate, async (req, res) => {
    const { sessionId } = req.params;
    const session = sessions.get(sessionId);
    const businessId = session?.businessId || null;

    clearReconnectTimer(sessionId);
    reconnectAttempts.set(sessionId, 0);

    if (session && session.sock) {
        try {
            session.sock.end(new Error('Manual restart'));
        } catch (e) {}
    }
    sessions.delete(sessionId);

    const newSession = await createSession(sessionId, businessId);
    res.json({
        status: 'restarted',
        session_id: sessionId,
        sessionId,
        session_status: newSession.status,
    });
});

/**
 * Disconnect & Delete Session
 */
app.delete('/api/sessions/:sessionId', authenticate, async (req, res) => {
    const { sessionId } = req.params;
    const session = sessions.get(sessionId);
    clearReconnectTimer(sessionId);
    reconnectAttempts.delete(sessionId);
    if (session && session.sock) {
        try {
            await session.sock.logout();
        } catch (e) {}
        sessions.delete(sessionId);
    }

    const sessionFile = path.join(SESSIONS_DIR, `${sessionId}_auth.json`);
    if (fs.existsSync(sessionFile)) {
        try {
            fs.unlinkSync(sessionFile);
        } catch (e) {}
    }

    res.json({ status: 'deleted', session_id: sessionId, sessionId });
});

// Clean shutdown handler to flush debounced auth states
const handleShutdown = () => {
    for (const [, session] of sessions.entries()) {
        if (session.authHelper?.flushSync) {
            session.authHelper.flushSync();
        }
    }
    process.exit(0);
};
process.on('SIGINT', handleShutdown);
process.on('SIGTERM', handleShutdown);

app.listen(PORT, () => {
    console.log(`WhatsApp Baileys Service running on port ${PORT}`);
    autoBootSessions();
});
