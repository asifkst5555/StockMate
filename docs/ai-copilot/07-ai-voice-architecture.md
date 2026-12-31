# 07 — Voice AI Architecture (Bangla & English)

> **Language Scope:** Bengali / Bangla (`bn`, `bn-BD`, `bn-IN`) and English (`en`, `en-US`, `en-GB`).
> **Infrastructure Constraint:** OVH VPS (`4 vCPU`, `8 GB RAM`, **No GPU**). No self-hosted Whisper/XTTS/Piper inference on the app VPS; all heavy STT/TTS uses external API providers, with optional client-side browser fallback only where appropriate.

---

## 1. Modular Voice Architecture (`app/Services/AI/Voice/`)

```text
app/Services/AI/Voice/
├── Contracts/
│   ├── STTProviderInterface.php   # transcribe(UploadedFile|string $audioPath, VoiceRequestDTO $req): TranscriptionResultDTO
│   └── TTSProviderInterface.php   # synthesize(string $text, VoiceRequestDTO $req): AudioStreamDTO
├── VoiceProviderManager.php       # Resolves configured STT / TTS driver + fallback
├── VoiceService.php               # Orchestrates validation, Bangla/English normalization, usage logging, budget check
└── Providers/
    ├── OpenAIVoiceProvider.php    # gpt-4o-mini-transcribe / whisper-1 + gpt-4o-mini-tts / tts-1
    ├── GroqWhisperProvider.php    # whisper-large-v3-turbo (ultra-fast STT; no TTS)
    ├── GoogleCloudVoiceProvider.php # Cloud STT + Cloud TTS (strongest native bn-BD / bn-IN voices)
    ├── ElevenLabsTTSProvider.php  # Optional premium multilingual TTS
    └── StubVoiceProvider.php      # Deterministic test stub
```

---

## 2. Provider Capability & Bangla/English Comparison

*(Note: Provider model availability and pricing must be treated as external API dependencies verified during Phase 11 integration and editable via Super Admin pricing metadata.)*

| Capability | OpenAI Audio API | Groq Whisper API | Google Cloud STT & TTS | Browser Web Speech API (Client Fallback) |
| :--- | :--- | :--- | :--- | :--- |
| **English (`en`) STT** | Excellent (`whisper-1`, `gpt-4o-mini-transcribe`) | Excellent & very fast (`whisper-large-v3-turbo`) | Excellent | Browser-dependent (Chrome/Edge good; Safari/Firefox inconsistent) |
| **Bangla (`bn`) STT** | Good (supports `language=bn`, handles Banglish code-switching reasonably) | Good (`whisper-large-v3` / `v3-turbo` with `language=bn`) | **Strongest** native `bn-BD` / `bn-IN` acoustic models | Inconsistent across OS/browsers |
| **English (`en`) TTS** | Excellent (`gpt-4o-mini-tts`, `tts-1`) | **Not supported** | Excellent (Neural2 / Studio) | Robotic OS voices |
| **Bangla (`bn`) TTS** | Moderate/improving (multilingual voices; accent can vary) | **Not supported** | **Best-in-class** (`bn-BD-Standard/Wavenet`, `bn-IN-Wavenet`) | Poor / unavailable on many systems |
| **VPS CPU/RAM Load** | Minimal (HTTP upload/stream) | Minimal (HTTP upload) | Minimal (HTTP JSON/audio) | Zero server cost |

### Recommendation
- **Primary STT:** Configurable via Super Admin (`groq` `whisper-large-v3-turbo` or `openai` `gpt-4o-mini-transcribe` for low-latency English/Bangla; `google_cloud` optional for strict `bn-BD` accuracy).
- **Primary TTS:** Configurable via Super Admin (`google_cloud` `bn-BD`/`bn-IN` for Bangla + `openai` `gpt-4o-mini-tts` for English, or unified `openai` / `google_cloud` per language preference).
- **Do NOT assume** every LLM provider supports voice: e.g., Anthropic Claude has **no** native STT or TTS; Groq supports STT (`whisper-*`) but **not** TTS. `VoiceProviderManager` separates STT and TTS provider routing cleanly from Chat LLM routing.

---

## 3. End-to-End Voice Interaction Flows

### 3.1 Push-to-Talk Voice Input -> Copilot Reply -> Optional Spoken Output
1. User clicks Microphone button in Copilot drawer (explicit permission prompt via `navigator.mediaDevices.getUserMedia({ audio: true })`).
2. Browser records via `MediaRecorder` (`audio/webm;codecs=opus` or `audio/mp4` on iOS Safari), capped at `max_recording_seconds` (default `60s`) and max size (`10 MB`).
3. Client uploads `POST /api/ai/voice/transcribe` (`multipart/form-data`, optional `language_hint: auto|bn|en`).
4. Backend (`VoiceService`):
   - Validates `plan_feature:ai_voice`, `AIBudgetGuard`, MIME type (`webm`, `ogg`, `mp3`, `wav`, `m4a`), and duration/size.
   - Calls primary `STTProviderInterface` (with fallback).
   - Logs audio seconds + estimated cost in `ai_usage_logs`.
   - Returns `{ text, detected_language, duration_seconds }` — **placed in the editable input or auto-submitted** (user-configurable setting: "Preview transcript before sending" vs "Auto-send").
5. Copilot generates response via standard SSE stream (`/api/ai/conversations/{uuid}/stream`).
6. If user enabled **Speak Replies** (or clicked "Listen" on a message):
   - Client requests `POST /api/ai/voice/synthesize` with `{ text, language, message_id }` (strips markdown symbols before synthesis).
   - Backend enforces max character limit (e.g., `1500` chars per TTS request), caches generated audio briefly in `local_protected` or streams MP3 directly (`audio/mpeg`), and logs TTS characters/cost.

### 3.2 Live Voice Conversation & Voice Interruption (Barge-In)
- **Design for 4 vCPU / 8 GB RAM VPS (Without Heavy WebSocket/WebRTC Media Server):**
  - Implement a **Turn-Based Live Voice Mode** over lightweight browser VAD (Voice Activity Detection via Web Audio API `AnalyserNode`) + REST STT + SSE LLM + sentence-chunked TTS playback!
  - **Voice Interruption (Barge-In):**
    - While TTS `<audio>` / Web Audio buffer is playing, `AnalyserNode` monitors mic energy (or user taps **Interrupt / Speak** button).
    - Detecting speech immediately:
      1. Stops current `AudioBufferSourceNode` / `<audio>.pause()`,
      2. Aborts any in-flight SSE `fetch` + pending TTS fetches via `AbortController`,
      3. Transitions UI state cleanly from `speaking` -> `listening` for the new turn.
  - This delivers responsive conversational interruption with **zero persistent WebRTC/mediasoup processes** on the 8 GB OVH VPS.

---

## 4. Bangla & English UX Safeguards
- Font rendering leverages StockMate's existing `:lang(bn)` stack (`Noto Sans Bengali`, `Hind Siliguri`, etc. verified in `stockmate-theme.css`).
- Number/currency formatting preserves StockMate store currency (`BDT / ৳`, `USD`, etc.) while keeping digits clear in Bangla responses (`bn-BD` / standard numerals per store preference).
- Audio files uploaded for STT are processed in temp memory/ephemeral file and **deleted immediately** after transcription (`finally` block) — raw voice recordings are never retained unless debugging/audit policy explicitly requires otherwise.
