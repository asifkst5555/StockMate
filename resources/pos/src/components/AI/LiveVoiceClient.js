import { environment } from "../../config/environment";

const arrayBufferToBase64 = (buffer) => {
    const bytes = new Uint8Array(buffer);
    let binary = "";
    const chunk = 0x8000;
    for (let i = 0; i < bytes.length; i += chunk) {
        binary += String.fromCharCode(...bytes.subarray(i, i + chunk));
    }
    return btoa(binary);
};

const base64ToInt16Array = (b64) => {
    const binary = atob(b64);
    const bytes = new Uint8Array(binary.length);
    for (let i = 0; i < binary.length; i += 1) {
        bytes[i] = binary.charCodeAt(i);
    }
    return new Int16Array(bytes.buffer);
};

const resampleTo16kInt16 = (inputFloat32, inputSampleRate) => {
    if (inputSampleRate === 16000) {
        const pcm = new Int16Array(inputFloat32.length);
        for (let i = 0; i < inputFloat32.length; i += 1) {
            const s = Math.max(-1, Math.min(1, inputFloat32[i]));
            pcm[i] = s < 0 ? s * 0x8000 : s * 0x7fff;
        }
        return pcm;
    }

    const ratio = inputSampleRate / 16000;
    const newLen = Math.max(1, Math.round(inputFloat32.length / ratio));
    const pcm = new Int16Array(newLen);
    const maxIdx = inputFloat32.length - 1;
    for (let i = 0; i < newLen; i += 1) {
        const pos = i * ratio;
        const i0 = Math.min(maxIdx, Math.floor(pos));
        const i1 = Math.min(maxIdx, i0 + 1);
        const frac = pos - i0;
        const sample = inputFloat32[i0] + (inputFloat32[i1] - inputFloat32[i0]) * frac;
        const s = Math.max(-1, Math.min(1, sample));
        pcm[i] = s < 0 ? s * 0x8000 : s * 0x7fff;
    }
    return pcm;
};

/**
 * Real-time bidirectional voice client for Google Gemini Live API (BidiGenerateContentConstrained).
 * Permanent credentials never touch the browser; sessions use server-minted short-lived tokens
 * and execute business tools exclusively through authenticated Laravel endpoints.
 */
export default class LiveVoiceClient {
    constructor({
        getToken,
        language = "auto",
        conversationUuid = "",
        onStatus = () => {},
        onTranscript = () => {},
        onActionProposal = () => {},
        onLevel = () => {},
        onError = () => {},
        onEnded = () => {},
    }) {
        this.getToken = getToken;
        this.language = language;
        this.conversationUuid = conversationUuid;
        this.onStatus = onStatus;
        this.onTranscript = onTranscript;
        this.onActionProposal = onActionProposal;
        this.onLevel = onLevel;
        this.onError = onError;
        this.onEnded = onEnded;

        this.sessionId = null;
        this.model = null;
        this.ws = null;
        this.stream = null;
        this.captureCtx = null;
        this.processor = null;
        this.playbackCtx = null;
        this.nextPlayTime = 0;
        this.activeSources = new Set();
        this.muted = false;
        this.endedByUser = false;
        this.startedAtMs = 0;
        this.maxTimer = null;
        this.turns = [];
        this.reconnectAttempts = 0;
        this.pendingUserText = "";
        this.pendingAiText = "";
    }

    createAudioContext(sampleRate = null) {
        const AudioCtx = window.AudioContext || window.webkitAudioContext;
        if (!AudioCtx) return null;
        if (sampleRate) {
            try {
                return new AudioCtx({ sampleRate, latencyHint: "interactive" });
            } catch {
                // Fallback when browser disallows custom AudioContext sampleRate
            }
        }
        return new AudioCtx({ latencyHint: "interactive" });
    }

    async acquireMicStream() {
        if (this.stream && this.stream.getAudioTracks().some((t) => t.readyState === "live")) {
            return this.stream;
        }
        if (!navigator.mediaDevices?.getUserMedia) {
            throw new Error("Microphone streaming is not supported in this browser.");
        }
        return navigator.mediaDevices.getUserMedia({
            audio: {
                echoCancellation: true,
                noiseSuppression: true,
                autoGainControl: true,
                channelCount: 1,
            },
        });
    }

    async start() {
        this.endedByUser = false;
        this.onStatus("connecting", "Initializing Live Voice...");

        const authToken = this.getToken();
        const sessionPromise = fetch(`${environment.URL}/api/ai/voice/live/session`, {
            method: "POST",
            headers: {
                "Content-Type": "application/json",
                Accept: "application/json",
                "X-Requested-With": "XMLHttpRequest",
                Authorization: `Bearer ${authToken}`,
            },
            body: JSON.stringify({
                language: this.language,
                conversation_uuid: this.conversationUuid || undefined,
            }),
        }).then(async (resp) => ({ ok: resp.ok, json: await resp.json().catch(() => ({})) }));

        // Acquire microphone + warm playback AudioContext in parallel with ephemeral token minting
        const micPromise = this.acquireMicStream()
            .then((stream) => ({ stream }))
            .catch((err) => ({ error: err }));

        if (!this.playbackCtx || this.playbackCtx.state === "closed") {
            this.playbackCtx = this.createAudioContext(24000);
            if (this.playbackCtx) {
                this.nextPlayTime = this.playbackCtx.currentTime;
                if (this.playbackCtx.state === "suspended") {
                    this.playbackCtx.resume().catch(() => {});
                }
            }
        }

        const [sessionRes, micRes] = await Promise.all([sessionPromise, micPromise]);

        if (!sessionRes.ok || !sessionRes.json?.data?.ephemeral_token) {
            if (micRes.stream && !this.stream) {
                micRes.stream.getTracks().forEach((t) => t.stop());
            }
            throw new Error(sessionRes.json?.message || "Unable to start Live Voice session.");
        }

        const data = sessionRes.json.data;
        this.sessionId = data.session_id;
        this.model = data.model;
        this.startedAtMs = Date.now();

        if (micRes.error || !micRes.stream) {
            await this.endServerSession("mic_denied");
            throw new Error(micRes.error?.message || "Microphone permission is required for Live Voice.");
        }
        this.stream = micRes.stream;

        const maxSec = Number(data.max_session_seconds || 300);
        if (this.maxTimer) clearTimeout(this.maxTimer);
        this.maxTimer = setTimeout(() => {
            this.stop("timeout");
        }, Math.max(30, maxSec) * 1000);

        await this.connectWebSocket(data.ws_url, data.ephemeral_token, data.model);
        this.startMicPipeline();
    }

    connectWebSocket(wsBaseUrl, ephemeralToken, model) {
        return new Promise((resolve, reject) => {
            const url = `${wsBaseUrl}?access_token=${encodeURIComponent(ephemeralToken)}`;
            const ws = new WebSocket(url);
            this.ws = ws;
            let settled = false;

            ws.onopen = () => {
                ws.send(JSON.stringify({
                    setup: {
                        model: `models/${model}`,
                    },
                }));
            };

            ws.onmessage = async (ev) => {
                try {
                    const text = typeof ev.data === "string" ? ev.data : await ev.data.text();
                    const msg = JSON.parse(text);

                    if (msg.setupComplete && !settled) {
                        settled = true;
                        this.reconnectAttempts = 0;
                        this.onStatus("listening", "Listening — speak naturally");
                        resolve();
                    }

                    if (msg.serverContent?.interrupted) {
                        this.flushPlayback();
                        this.flushPendingAiText();
                        this.onStatus("listening", "Listening");
                    }

                    const parts = msg.serverContent?.modelTurn?.parts || [];
                    for (const part of parts) {
                        if (part.inlineData?.data) {
                            this.onStatus("speaking", "Speaking");
                            this.enqueuePcm24kAudio(part.inlineData.data);
                        }
                        if (part.text && !part.thought) {
                            this.pendingAiText += part.text;
                            this.onTranscript({ role: "assistant", text: this.pendingAiText, partial: true });
                        }
                    }

                    const inTrans = msg.serverContent?.inputTranscription?.text;
                    if (inTrans) {
                        this.pendingUserText += inTrans;
                        this.onTranscript({ role: "user", text: this.pendingUserText, partial: true });
                    }

                    const outTrans = msg.serverContent?.outputTranscription?.text;
                    if (outTrans) {
                        this.pendingAiText += outTrans;
                        this.onTranscript({ role: "assistant", text: this.pendingAiText, partial: true });
                    }

                    if (msg.toolCall?.functionCalls?.length) {
                        this.flushPendingUserText();
                        await this.handleToolCalls(msg.toolCall.functionCalls);
                    }

                    if (msg.serverContent?.turnComplete) {
                        this.flushPendingUserText();
                        this.flushPendingAiText();
                        if (this.activeSources.size === 0) {
                            this.onStatus("listening", "Listening");
                        }
                    }
                } catch {
                    // Ignore malformed frame
                }
            };

            ws.onerror = () => {
                if (!settled) {
                    settled = true;
                    reject(new Error("Live Voice WebSocket connection failed."));
                }
            };

            ws.onclose = async (ev) => {
                if (!settled) {
                    settled = true;
                    reject(new Error(ev.reason || `Live connection closed (${ev.code}).`));
                    return;
                }
                if (!this.endedByUser) {
                    if (this.reconnectAttempts < 1 && ev.code !== 1008) {
                        this.reconnectAttempts += 1;
                        this.onStatus("connecting", "Reconnecting...");
                        try {
                            await this.endServerSession("reconnecting");
                            await this.start();
                            return;
                        } catch (reErr) {
                            this.onError(reErr?.message || "Live Voice disconnected.");
                        }
                    } else {
                        this.onError("Live Voice session disconnected.");
                    }
                    await this.stop("disconnected");
                }
            };
        });
    }

    startMicPipeline() {
        if (!this.stream) return;

        if (!this.captureCtx || this.captureCtx.state === "closed") {
            this.captureCtx = this.createAudioContext(16000);
        }
        if (!this.captureCtx) return;

        if (this.processor) {
            try { this.processor.disconnect(); } catch {}
            this.processor = null;
        }

        const source = this.captureCtx.createMediaStreamSource(this.stream);
        const bufSize = this.captureCtx.sampleRate <= 24000 ? 1024 : 2048;
        const processor = this.captureCtx.createScriptProcessor(bufSize, 1, 1);
        const silentSink = this.captureCtx.createGain();
        silentSink.gain.value = 0;
        this.processor = processor;

        processor.onaudioprocess = (event) => {
            if (event.outputBuffer?.numberOfChannels > 0) {
                event.outputBuffer.getChannelData(0).fill(0);
            }
            if (!this.ws || this.ws.readyState !== WebSocket.OPEN || this.muted) {
                this.onLevel(0);
                return;
            }
            const channel = event.inputBuffer.getChannelData(0);
            let sumSq = 0;
            for (let i = 0; i < channel.length; i += 4) {
                sumSq += channel[i] * channel[i];
            }
            const rms = Math.sqrt(sumSq / Math.max(1, channel.length / 4));
            this.onLevel(Math.min(1, rms * 6));

            const pcm16 = resampleTo16kInt16(channel, this.captureCtx.sampleRate);
            const b64 = arrayBufferToBase64(pcm16.buffer);
            this.ws.send(JSON.stringify({
                realtimeInput: {
                    mediaChunks: [{
                        mimeType: "audio/pcm;rate=16000",
                        data: b64,
                    }],
                },
            }));
        };

        source.connect(processor);
        processor.connect(silentSink);
        silentSink.connect(this.captureCtx.destination);
    }

    enqueuePcm24kAudio(base64Data) {
        if (!this.playbackCtx || this.playbackCtx.state === "closed") {
            this.playbackCtx = this.createAudioContext(24000);
            if (!this.playbackCtx) return;
            this.nextPlayTime = this.playbackCtx.currentTime;
        }
        if (this.playbackCtx.state === "suspended") {
            this.playbackCtx.resume().catch(() => {});
        }

        const pcm16 = base64ToInt16Array(base64Data);
        if (pcm16.length === 0) return;

        const float32 = new Float32Array(pcm16.length);
        for (let i = 0; i < pcm16.length; i += 1) {
            float32[i] = pcm16[i] / 0x8000;
        }

        const buf = this.playbackCtx.createBuffer(1, float32.length, 24000);
        buf.getChannelData(0).set(float32);

        const src = this.playbackCtx.createBufferSource();
        src.buffer = buf;
        src.connect(this.playbackCtx.destination);

        const now = this.playbackCtx.currentTime;
        const startAt = Math.max(now + 0.004, this.nextPlayTime);
        this.nextPlayTime = startAt + buf.duration;

        this.activeSources.add(src);
        src.onended = () => {
            this.activeSources.delete(src);
            if (this.activeSources.size === 0 && !this.endedByUser) {
                this.onStatus("listening", "Listening");
            }
        };
        src.start(startAt);
    }

    flushPlayback() {
        for (const src of this.activeSources) {
            try { src.stop(); } catch {}
        }
        this.activeSources.clear();
        if (this.playbackCtx) {
            this.nextPlayTime = this.playbackCtx.currentTime;
        }
    }

    interrupt() {
        this.flushPlayback();
        this.flushPendingAiText();
        this.onStatus("listening", "Interrupted — listening");
    }

    setMuted(flag) {
        this.muted = Boolean(flag);
        this.onStatus(this.muted ? "muted" : "listening", this.muted ? "Microphone muted" : "Listening");
    }

    async handleToolCalls(calls) {
        if (!calls.length) return;
        this.onStatus("thinking", `Checking ${calls.map((c) => c.name).join(", ")}...`);

        const functionResponses = await Promise.all(
            calls.map(async (call) => {
                try {
                    const resp = await fetch(`${environment.URL}/api/ai/voice/live/session/${this.sessionId}/tool-call`, {
                        method: "POST",
                        headers: {
                            "Content-Type": "application/json",
                            Accept: "application/json",
                            Authorization: `Bearer ${this.getToken()}`,
                        },
                        body: JSON.stringify({
                            tool_name: call.name,
                            arguments: call.args || {},
                        }),
                    });
                    const json = await resp.json().catch(() => ({}));
                    const data = json?.data || {};
                    if (data.action_proposal) {
                        this.onActionProposal(data.action_proposal);
                    }
                    return {
                        id: call.id,
                        name: call.name,
                        response: {
                            ok: Boolean(data.ok),
                            summary: data.summary || "",
                            error: data.error || (!resp.ok ? (json?.message || "Permission denied.") : null),
                            data: data.data || {},
                        },
                    };
                } catch (err) {
                    return {
                        id: call.id,
                        name: call.name,
                        response: { ok: false, error: err?.message || "Tool execution failed." },
                    };
                }
            })
        );

        if (this.ws && this.ws.readyState === WebSocket.OPEN) {
            this.ws.send(JSON.stringify({
                toolResponse: { functionResponses },
            }));
        }
    }

    flushPendingUserText() {
        const text = this.pendingUserText.trim();
        if (text) {
            this.turns.push({ role: "user", content: text });
            this.onTranscript({ role: "user", text, partial: false });
        }
        this.pendingUserText = "";
    }

    flushPendingAiText() {
        const text = this.pendingAiText.trim();
        if (text) {
            this.turns.push({ role: "assistant", content: text });
            this.onTranscript({ role: "assistant", text, partial: false });
        }
        this.pendingAiText = "";
    }

    async endServerSession(reason = "user_ended") {
        if (!this.sessionId) return;
        const sid = this.sessionId;
        this.sessionId = null;
        const durationSeconds = this.startedAtMs > 0
            ? Math.max(1, Math.round((Date.now() - this.startedAtMs) / 1000))
            : 0;

        try {
            await fetch(`${environment.URL}/api/ai/voice/live/session/${sid}/end`, {
                method: "POST",
                keepalive: true,
                headers: {
                    "Content-Type": "application/json",
                    Accept: "application/json",
                    Authorization: `Bearer ${this.getToken()}`,
                },
                body: JSON.stringify({
                    duration_seconds: durationSeconds,
                    end_reason: reason,
                    turns: this.turns.slice(-20),
                }),
            });
        } catch {
            // Best-effort cleanup
        }
    }

    async stop(reason = "user_ended") {
        this.endedByUser = true;
        if (this.maxTimer) {
            clearTimeout(this.maxTimer);
            this.maxTimer = null;
        }
        this.flushPendingUserText();
        this.flushPendingAiText();
        this.flushPlayback();

        if (this.processor) {
            try { this.processor.disconnect(); } catch {}
            this.processor = null;
        }
        if (this.captureCtx) {
            try { await this.captureCtx.close(); } catch {}
            this.captureCtx = null;
        }
        if (this.playbackCtx) {
            try { await this.playbackCtx.close(); } catch {}
            this.playbackCtx = null;
        }
        if (this.stream) {
            this.stream.getTracks().forEach((t) => t.stop());
            this.stream = null;
        }
        if (this.ws) {
            try { this.ws.close(1000, reason); } catch {}
            this.ws = null;
        }

        await this.endServerSession(reason);
        this.onStatus("idle", "");
        this.onEnded(this.turns);
    }
}
