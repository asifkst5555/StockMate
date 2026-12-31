import React, { useEffect, useRef, useState } from "react";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import {
    faArrowLeft,
    faCheck,
    faCheckCircle,
    faChevronDown,
    faCog,
    faCopy,
    faExclamationCircle,
    faGlobe,
    faHand,
    faHeadset,
    faHistory,
    faMicrophone,
    faMicrophoneSlash,
    faPaperPlane,
    faPause,
    faPhoneSlash,
    faPlay,
    faPlus,
    faRotateRight,
    faStop,
    faThumbsDown,
    faThumbsUp,
    faTimes,
    faUsers,
    faVolumeUp,
} from "@fortawesome/free-solid-svg-icons";
import apiConfig from "../../config/apiConfig";
import { environment } from "../../config/environment";
import { Tokens } from "../../constants";
import Cookies from "js-cookie";
import LiveVoiceClient from "./LiveVoiceClient";
import AiSelect from "./AiSelect";

const stripThinkBlocks = (text) =>
    String(text || "")
        .replace(/<think>[\s\S]*?<\/think>/gi, "")
        .replace(/<thinking>[\s\S]*?<\/thinking>/gi, "")
        .replace(/<reasoning>[\s\S]*?<\/reasoning>/gi, "")
        .trim();

const getContextSuggestions = (pathname, allowedCapabilities = null) => {
    const canCap = (cap) => !Array.isArray(allowedCapabilities) || allowedCapabilities.includes(cap);
    const items = [];

    if (pathname.includes("sales") || pathname.includes("pos")) {
        if (canCap("reports_sales")) {
            items.push("Summarize today's sales and payment breakdown");
            items.push("Compare this week's sales vs last week");
        }
        if (canCap("reports_profit")) {
            items.push("আজকের মোট বিক্রি ও লাভ কত?");
        }
    } else if (pathname.includes("product") || pathname.includes("stock")) {
        if (canCap("reports_inventory")) {
            items.push("Which products are low on stock or out of stock?");
            items.push("কম স্টকের পণ্যগুলোর তালিকা দেখাও");
        }
    } else if (pathname.includes("expense") || pathname.includes("purchase")) {
        if (canCap("reports_expenses")) {
            items.push("Summarize this month's expenses by category");
            items.push("এই মাসের খরচের হিসাব দেখাও");
        }
        if (canCap("reports_customers_suppliers")) {
            items.push("Show pending purchase orders and supplier dues");
        }
    } else {
        if (canCap("staff_operations") || canCap("reports_sales")) {
            items.push("Give me today's store performance summary");
        }
        if (canCap("reports_inventory")) {
            items.push("Which products need restocking urgently?");
        }
        items.push("How do I use this screen in StockMate?");
    }

    return items.slice(0, 3);
};

const MASCOT_STATIC_URL = "/images/ai/stockmate-robot-static.png";

const HEADER_LANGUAGE_LABELS = {
    auto: "Auto",
    en: "EN",
    bn: "বাংলা",
};

const STORE_LANGUAGE_OPTIONS = [
    { value: "auto", label: "Auto", sublabel: "Automatically detect English or বাংলা per message" },
    { value: "en", label: "English", sublabel: "Prefer English responses" },
    { value: "bn", label: "বাংলা (Bangla)", sublabel: "Prefer Bangla responses" },
];

const normalizePreferredLanguage = (val) => (["auto", "en", "bn"].includes(val) ? val : "auto");

const STORE_TONE_OPTIONS = [
    { value: "professional", label: "Professional & Clear" },
    { value: "friendly", label: "Warm & Friendly" },
    { value: "concise", label: "Concise & Direct" },
];

const CopilotDrawer = ({
    isOpen,
    isOnline,
    currentPath,
    canUseVoice,
    canEditStoreSettings = false,
    canUseCustomInstructions = false,
    canManageUserAccess = false,
    allowedCapabilities = null,
    onStateChange,
    onClose,
}) => {
    const [conversations, setConversations] = useState([]);
    const [activeUuid, setActiveUuid] = useState("");
    const [messages, setMessages] = useState([]);
    const [input, setInput] = useState("");
    const [streamingText, setStreamingText] = useState("");
    const [statusLabel, setStatusLabel] = useState("");
    const [isBusy, setIsBusy] = useState(false);
    const [showHistory, setShowHistory] = useState(false);
    const [showSettings, setShowSettings] = useState(false);
    const [historySearch, setHistorySearch] = useState("");
    const [copiedId, setCopiedId] = useState(null);
    const [language, setLanguage] = useState("auto");
    const [isRecording, setIsRecording] = useState(false);
    const [micStatus, setMicStatus] = useState("idle"); // idle | requesting | recording | processing | ready | error
    const [micStatusText, setMicStatusText] = useState("");
    const [recordingSeconds, setRecordingSeconds] = useState(0);
    const [isSpeaking, setIsSpeaking] = useState(false);
    const [audioState, setAudioState] = useState("idle"); // idle | buffering | playing | paused | error
    const [playingMsgId, setPlayingMsgId] = useState(null);
    const [voiceAutoPlay, setVoiceAutoPlay] = useState(false);

    // Store AI Preferences state (persisted via /api/ai/store-settings)
    const [storeSettingsLoaded, setStoreSettingsLoaded] = useState(false);
    const [storeSettingsLoading, setStoreSettingsLoading] = useState(false);
    const [storeSettingsSaving, setStoreSettingsSaving] = useState(false);
    const [storeSettingsStatus, setStoreSettingsStatus] = useState(null);
    const [storePermissionsMeta, setStorePermissionsMeta] = useState({
        canEdit: null,
        canCustomInstructions: null,
        canManageUserAccess: null,
    });
    const [teamUsers, setTeamUsers] = useState([]);
    const [teamPlanCaps, setTeamPlanCaps] = useState(null);
    const [teamLoading, setTeamLoading] = useState(false);
    const [selectedTeamUserId, setSelectedTeamUserId] = useState("");
    const [teamPolicy, setTeamPolicy] = useState({
        copilot_enabled: null,
        voice_enabled: null,
        custom_instructions_enabled: null,
    });
    const [teamSaving, setTeamSaving] = useState(false);
    const [teamStatus, setTeamStatus] = useState(null);
    const [storeSettingsForm, setStoreSettingsForm] = useState({
        preferred_language: "auto",
        tone: "professional",
        voice_auto_play: false,
        custom_instructions: "",
    });

    // Real-time Bidirectional Live Voice state
    const [liveMode, setLiveMode] = useState(false);
    const [liveStatus, setLiveStatus] = useState("idle");
    const [liveStatusText, setLiveStatusText] = useState("");
    const [liveMuted, setLiveMuted] = useState(false);
    const [liveLevel, setLiveLevel] = useState(0);
    const [liveCaptions, setLiveCaptions] = useState([]);
    const [liveProposals, setLiveProposals] = useState([]);

    const logRef = useRef(null);
    const inputRef = useRef(null);
    const abortRef = useRef(null);
    const mediaRecorderRef = useRef(null);
    const mediaStreamRef = useRef(null);
    const recordingTimerRef = useRef(null);
    const audioRef = useRef(null);
    const audioUrlRef = useRef(null);
    const ttsAbortRef = useRef(null);
    const ttsQueueRef = useRef([]);
    const ttsProcessingRef = useRef(false);
    const vadCleanupRef = useRef(null);
    const liveClientRef = useRef(null);
    const mountedRef = useRef(true);

    const suggestions = getContextSuggestions(currentPath || "", allowedCapabilities);

    const scrollToBottom = () => {
        if (logRef.current) {
            logRef.current.scrollTop = logRef.current.scrollHeight;
        }
    };

    useEffect(() => {
        scrollToBottom();
    }, [messages, streamingText, statusLabel]);

    useEffect(() => {
        if (!isOpen) {
            return undefined;
        }

        const updateViewport = () => {
            const vv = window.visualViewport;
            const h = vv ? vv.height : window.innerHeight;
            const top = vv ? vv.offsetTop : 0;
            document.documentElement.style.setProperty("--sm-vv-height", `${h}px`);
            document.documentElement.style.setProperty("--sm-vv-offset-top", `${top}px`);
        };

        updateViewport();
        window.visualViewport?.addEventListener("resize", updateViewport);
        window.visualViewport?.addEventListener("scroll", updateViewport);
        setTimeout(() => inputRef.current?.focus(), 200);

        return () => {
            window.visualViewport?.removeEventListener("resize", updateViewport);
            window.visualViewport?.removeEventListener("scroll", updateViewport);
        };
    }, [isOpen]);

    useEffect(() => {
        mountedRef.current = true;
        return () => {
            mountedRef.current = false;
            abortRef.current?.abort();
            if (recordingTimerRef.current) clearInterval(recordingTimerRef.current);
            if (vadCleanupRef.current) {
                vadCleanupRef.current();
                vadCleanupRef.current = null;
            }
            if (ttsAbortRef.current) {
                ttsAbortRef.current.abort();
                ttsAbortRef.current = null;
            }
            if (typeof window !== "undefined" && window.speechSynthesis) {
                try { window.speechSynthesis.cancel(); } catch {}
            }
            if (mediaStreamRef.current) {
                mediaStreamRef.current.getTracks().forEach((t) => t.stop());
            }
            if (liveClientRef.current) {
                liveClientRef.current.stop("unmount").catch(() => {});
            }
            if (audioRef.current) {
                audioRef.current.pause();
                audioRef.current = null;
            }
            if (audioUrlRef.current) {
                URL.revokeObjectURL(audioUrlRef.current);
                audioUrlRef.current = null;
            }
        };
    }, []);

    useEffect(() => {
        if (!isOpen && liveClientRef.current) {
            liveClientRef.current.stop("drawer_closed").catch(() => {});
            liveClientRef.current = null;
            setLiveMode(false);
        }
        if (!isOpen && isRecording && mediaRecorderRef.current) {
            mediaRecorderRef.current.stop();
            setIsRecording(false);
        }
    }, [isOpen]);

    useEffect(() => {
        if (!onStateChange) return;
        if (liveMode) {
            if (liveStatus === "speaking") onStateChange("speaking");
            else if (liveStatus === "connecting" || liveStatus === "thinking") onStateChange("thinking");
            else onStateChange("idle");
            return;
        }
        if (isSpeaking || (isBusy && Boolean(streamingText))) {
            onStateChange("speaking");
        } else if (isBusy || micStatus === "processing") {
            onStateChange("thinking");
        } else {
            onStateChange("idle");
        }
    }, [isBusy, isSpeaking, streamingText, micStatus, liveMode, liveStatus, onStateChange]);

    const loadConversations = async (q = "") => {
        try {
            const res = await apiConfig.get("ai/conversations", { params: q ? { q } : {} });
            if (mountedRef.current) {
                setConversations(res?.data?.data || []);
            }
        } catch {
            // Silent when endpoint unavailable
        }
    };

    const loadStoreSettings = async () => {
        setStoreSettingsLoading(true);
        setStoreSettingsStatus(null);
        try {
            const res = await apiConfig.get("ai/store-settings");
            const data = res?.data?.data;
            if (mountedRef.current && data && !Array.isArray(data)) {
                const prefLang = normalizePreferredLanguage(data.preferred_language);
                const prefTone = ["professional", "friendly", "concise"].includes(data.tone)
                    ? data.tone
                    : "professional";
                const autoPlay = Boolean(data.voice_auto_play);

                setStoreSettingsForm({
                    preferred_language: prefLang,
                    tone: prefTone,
                    voice_auto_play: autoPlay,
                    custom_instructions: data.custom_instructions || "",
                });
                setLanguage(prefLang);
                if (canUseVoice) {
                    setVoiceAutoPlay(autoPlay);
                }
                setStorePermissionsMeta({
                    canEdit: typeof data.can_edit_store_settings === "boolean" ? data.can_edit_store_settings : null,
                    canCustomInstructions:
                        typeof data.can_use_custom_instructions === "boolean"
                            ? data.can_use_custom_instructions
                            : null,
                    canManageUserAccess:
                        typeof data.can_manage_user_access === "boolean"
                            ? data.can_manage_user_access
                            : null,
                });
                setStoreSettingsLoaded(true);
            }
        } catch {
            // Silent when store settings unavailable
        } finally {
            if (mountedRef.current) {
                setStoreSettingsLoading(false);
            }
        }
    };

    const loadTeamAccess = async () => {
        setTeamLoading(true);
        setTeamStatus(null);
        try {
            const res = await apiConfig.get("ai/user-access");
            const payload = res?.data?.data;
            if (mountedRef.current && payload) {
                const list = payload.users || [];
                setTeamUsers(list);
                setTeamPlanCaps(payload.plan_entitlements || null);
                if (list.length > 0 && !selectedTeamUserId) {
                    const first = list[0];
                    setSelectedTeamUserId(String(first.id));
                    setTeamPolicy({
                        copilot_enabled: first.policy?.copilot_enabled ?? null,
                        voice_enabled: first.policy?.voice_enabled ?? null,
                        custom_instructions_enabled: first.policy?.custom_instructions_enabled ?? null,
                    });
                }
            }
        } catch {
            // Ignore when unauthorized
        } finally {
            if (mountedRef.current) {
                setTeamLoading(false);
            }
        }
    };

    const saveTeamPolicy = async () => {
        if (!selectedTeamUserId) return;
        setTeamSaving(true);
        setTeamStatus(null);
        try {
            await apiConfig.put(`ai/user-access/${selectedTeamUserId}`, teamPolicy);
            if (mountedRef.current) {
                setTeamStatus({ type: "success", text: "Team member AI access updated." });
                loadTeamAccess();
            }
        } catch (err) {
            if (mountedRef.current) {
                setTeamStatus({
                    type: "error",
                    text: err?.response?.data?.message || "Unable to update team AI access.",
                });
            }
        } finally {
            if (mountedRef.current) {
                setTeamSaving(false);
            }
        }
    };

    const saveStoreSettings = async (e) => {
        e.preventDefault();
        setStoreSettingsSaving(true);
        setStoreSettingsStatus(null);
        try {
            const payload = {
                preferred_language: storeSettingsForm.preferred_language,
                tone: storeSettingsForm.tone,
                voice_auto_play: canUseVoice ? Boolean(storeSettingsForm.voice_auto_play) : false,
            };
            if (effectiveCanUseCustomInstructions) {
                payload.custom_instructions = storeSettingsForm.custom_instructions || "";
            }
            const res = await apiConfig.put("ai/store-settings", payload);
            const saved = res?.data?.data;
            if (mountedRef.current) {
                if (saved && !Array.isArray(saved)) {
                    const nextLang = normalizePreferredLanguage(saved.preferred_language || storeSettingsForm.preferred_language);
                    const nextAutoPlay = Boolean(saved.voice_auto_play);
                    setLanguage(nextLang);
                    if (canUseVoice) {
                        setVoiceAutoPlay(nextAutoPlay);
                    }
                    setStoreSettingsForm((prev) => ({
                        ...prev,
                        preferred_language: nextLang,
                        tone: saved.tone || prev.tone,
                        voice_auto_play: nextAutoPlay,
                        custom_instructions: saved.custom_instructions || "",
                    }));
                }
                setStoreSettingsStatus({
                    type: "success",
                    text: res?.data?.message || "Store AI settings saved successfully.",
                });
            }
        } catch (err) {
            if (mountedRef.current) {
                setStoreSettingsStatus({
                    type: "error",
                    text: err?.response?.data?.message || "Unable to save store AI settings.",
                });
            }
        } finally {
            if (mountedRef.current) {
                setStoreSettingsSaving(false);
            }
        }
    };

    const loadConversation = async (uuid) => {
        try {
            const res = await apiConfig.get(`ai/conversations/${uuid}`);
            setActiveUuid(uuid);
            setMessages(res?.data?.data?.messages || []);
            setShowHistory(false);
            setShowSettings(false);
        } catch {
            // Ignore
        }
    };

    useEffect(() => {
        if (isOpen && conversations.length === 0) {
            loadConversations();
        }
        if (isOpen && !storeSettingsLoaded) {
            loadStoreSettings();
        }
    }, [isOpen]);

    const ensureConversation = async () => {
        if (activeUuid) return activeUuid;
        const res = await apiConfig.post("ai/conversations", {});
        const created = res?.data?.data;
        if (created?.uuid) {
            setActiveUuid(created.uuid);
            loadConversations();
            return created.uuid;
        }
        throw new Error("Could not start AI conversation.");
    };

    const effectiveCanEditStoreSettings =
        storePermissionsMeta.canEdit !== null ? storePermissionsMeta.canEdit : canEditStoreSettings;
    const effectiveCanUseCustomInstructions =
        storePermissionsMeta.canCustomInstructions !== null
            ? storePermissionsMeta.canCustomInstructions
            : canUseCustomInstructions;
    const effectiveCanManageUserAccess =
        storePermissionsMeta.canManageUserAccess !== null
            ? storePermissionsMeta.canManageUserAccess
            : canManageUserAccess;

    const handleNewChat = () => {
        abortRef.current?.abort();
        setActiveUuid("");
        setMessages([]);
        setStreamingText("");
        setStatusLabel("");
        setShowHistory(false);
        setShowSettings(false);
    };

    const stopSpeech = () => {
        ttsQueueRef.current = [];
        ttsProcessingRef.current = false;
        if (ttsAbortRef.current) {
            try { ttsAbortRef.current.abort(); } catch {}
            ttsAbortRef.current = null;
        }
        if (typeof window !== "undefined" && window.speechSynthesis) {
            try { window.speechSynthesis.cancel(); } catch {}
        }
        if (audioRef.current) {
            try { audioRef.current.pause(); } catch {}
            audioRef.current = null;
        }
        if (audioUrlRef.current) {
            URL.revokeObjectURL(audioUrlRef.current);
            audioUrlRef.current = null;
        }
        if (mountedRef.current) {
            setIsSpeaking(false);
            setAudioState("idle");
            setPlayingMsgId(null);
        }
    };

    const splitSentences = (rawText) => {
        const clean = stripThinkBlocks(rawText || "").replace(/\s+/g, " ").trim();
        if (!clean) return [];
        const parts = clean.split(/(?<=[।.!?])\s+|\n+/u).map((s) => s.trim()).filter(Boolean);
        return parts.length > 0 ? parts : [clean];
    };

    const speakWithBrowserFallback = (text, lang) =>
        new Promise((resolve) => {
            if (typeof window === "undefined" || !window.speechSynthesis || typeof SpeechSynthesisUtterance === "undefined") {
                resolve(false);
                return;
            }
            try {
                const utter = new SpeechSynthesisUtterance(text);
                const isBn = lang === "bn" || /[\u0980-\u09FF]/.test(text);
                utter.lang = isBn ? "bn-BD" : "en-US";
                const voices = window.speechSynthesis.getVoices?.() || [];
                const matchVoice = voices.find((v) => String(v.lang || "").toLowerCase().startsWith(isBn ? "bn" : "en"));
                if (matchVoice) utter.voice = matchVoice;
                utter.rate = 1.05;
                utter.onstart = () => {
                    if (mountedRef.current) {
                        setIsSpeaking(true);
                        setAudioState("playing");
                    }
                };
                utter.onend = () => resolve(true);
                utter.onerror = () => resolve(false);
                window.speechSynthesis.speak(utter);
            } catch {
                resolve(false);
            }
        });

    const fetchTtsAudioSegment = async (text, signal) => {
        const token = Cookies.get("authToken") || localStorage.getItem(Tokens.ADMIN);
        const ttsLanguage = language === "auto"
            ? (/[\u0980-\u09FF]/.test(text) ? "bn" : "en")
            : (/[\u0980-\u09FF]/.test(text) ? "bn" : normalizePreferredLanguage(language));
        const resp = await fetch(`${environment.URL}/api/ai/voice/synthesize`, {
            method: "POST",
            signal,
            headers: {
                "Content-Type": "application/json",
                Accept: "audio/wav, audio/mpeg, audio/*",
                Authorization: `Bearer ${token}`,
            },
            body: JSON.stringify({ text: text.slice(0, 1500), language: ttsLanguage }),
        });
        if (!resp.ok) {
            const errJson = await resp.json().catch(() => null);
            throw new Error(errJson?.message || `TTS HTTP ${resp.status}`);
        }
        const speedHeader = parseFloat(resp.headers.get("X-AI-Speed") || "1.0");
        const blob = await resp.blob();
        if (!blob || blob.size === 0) {
            throw new Error("Empty audio returned.");
        }
        return { blob, speedHeader };
    };

    const playAudioBlob = ({ blob, speedHeader }) =>
        new Promise((resolve, reject) => {
            const url = URL.createObjectURL(blob);
            audioUrlRef.current = url;
            const audio = new Audio(url);
            if (Number.isFinite(speedHeader) && speedHeader >= 0.5 && speedHeader <= 2.0) {
                audio.playbackRate = speedHeader;
            }
            audioRef.current = audio;
            const cleanup = () => {
                if (audioUrlRef.current === url) {
                    URL.revokeObjectURL(url);
                    audioUrlRef.current = null;
                }
            };
            audio.onplay = () => {
                if (mountedRef.current) {
                    setIsSpeaking(true);
                    setAudioState("playing");
                }
            };
            audio.onended = () => {
                cleanup();
                resolve();
            };
            audio.onerror = () => {
                cleanup();
                reject(new Error("Audio playback failed."));
            };
            audio.onpause = () => {
                if (mountedRef.current && audioRef.current === audio && !audio.ended) {
                    setIsSpeaking(false);
                    setAudioState("paused");
                }
            };
            audio.play().catch((err) => {
                cleanup();
                reject(err);
            });
        });

    const processTtsQueue = async (msgId = null) => {
        if (ttsProcessingRef.current || !canUseVoice) return;
        ttsProcessingRef.current = true;
        const controller = new AbortController();
        ttsAbortRef.current = controller;

        let nextFetchPromise = null;
        try {
            while (ttsQueueRef.current.length > 0 && !controller.signal.aborted) {
                const segment = ttsQueueRef.current.shift();
                if (!segment) continue;

                if (mountedRef.current) {
                    setAudioState((prev) => (prev === "playing" ? "playing" : "buffering"));
                    if (msgId) setPlayingMsgId(msgId);
                }

                const currentPromise = nextFetchPromise || fetchTtsAudioSegment(segment, controller.signal);
                nextFetchPromise = null;

                // Prefetch the very next sentence concurrently while this sentence downloads/plays
                if (ttsQueueRef.current.length > 0) {
                    nextFetchPromise = fetchTtsAudioSegment(ttsQueueRef.current[0], controller.signal).catch(() => null);
                }

                try {
                    const audioData = await currentPromise;
                    if (controller.signal.aborted) break;
                    if (!audioData) throw new Error("TTS unavailable");
                    await playAudioBlob(audioData);
                } catch {
                    if (controller.signal.aborted) break;
                    nextFetchPromise = null;
                    await speakWithBrowserFallback(segment, language);
                }
            }
        } finally {
            ttsProcessingRef.current = false;
            if (!controller.signal.aborted && ttsQueueRef.current.length === 0 && mountedRef.current) {
                setIsSpeaking(false);
                setAudioState("idle");
                setPlayingMsgId(null);
            }
        }
    };

    const enqueueTtsSentence = (sentenceText, msgId = null) => {
        const clean = stripThinkBlocks(sentenceText || "").trim();
        if (!canUseVoice || !clean) return;
        ttsQueueRef.current.push(clean);
        processTtsQueue(msgId);
    };

    const togglePauseSpeech = () => {
        const audio = audioRef.current;
        if (!audio) return;
        if (audio.paused) {
            audio.play().catch(() => {
                if (mountedRef.current) setAudioState("error");
            });
        } else {
            audio.pause();
            if (mountedRef.current) {
                setAudioState("paused");
                setIsSpeaking(false);
            }
        }
    };

    const handleStop = () => {
        abortRef.current?.abort();
        stopSpeech();
        setIsBusy(false);
        setStatusLabel("");
    };

    const speakText = async (text, msgId = null) => {
        const chunks = splitSentences(text || "");
        if (!canUseVoice || chunks.length === 0) return;
        stopSpeech();
        ttsQueueRef.current = chunks;
        await processTtsQueue(msgId);
    };

    const sendText = async (textToSend, { skipOptimisticUser = false, replaceErrorId = null, voiceMode = false } = {}) => {
        const clean = String(textToSend || "").trim();
        if (!clean || isBusy) return;

        stopSpeech();
        if (micStatus === "ready" || micStatus === "error") {
            setMicStatus("idle");
            setMicStatusText("");
        }

        setMessages((prev) => {
            const base = replaceErrorId ? prev.filter((item) => item.id !== replaceErrorId) : prev;
            if (skipOptimisticUser) return base;
            return [...base, { id: `tmp-${Date.now()}`, role: "user", content: clean }];
        });
        if (!skipOptimisticUser) {
            setInput("");
        }
        setIsBusy(true);
        setStreamingText("");
        setStatusLabel("Thinking...");

        const controller = new AbortController();
        abortRef.current = controller;

        const usePipelinedTts = Boolean(canUseVoice && (voiceAutoPlay || voiceMode) && !liveMode);
        let spokenCursor = 0;

        try {
            const uuid = await ensureConversation();
            const token = Cookies.get("authToken") || localStorage.getItem(Tokens.ADMIN);
            const response = await fetch(`${environment.URL}/api/ai/conversations/${uuid}/stream`, {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    Accept: "text/event-stream",
                    "X-Requested-With": "XMLHttpRequest",
                    Authorization: `Bearer ${token}`,
                },
                body: JSON.stringify({
                    message: clean,
                    current_path: currentPath || window.location.pathname,
                    page_title: document.title,
                    language,
                    voice_mode: Boolean(voiceMode || voiceAutoPlay),
                }),
                signal: controller.signal,
            });

            if (!response.ok || !response.body) {
                let errMsg = "Streaming unavailable";
                try {
                    const errJson = await response.json();
                    if (errJson?.message) errMsg = errJson.message;
                } catch {
                    // Fallback to generic message
                }
                throw new Error(errMsg);
            }

            const reader = response.body.getReader();
            const decoder = new TextDecoder();
            let buffer = "";
            let assembled = "";
            let finalAssistant = null;
            let proposals = [];

            while (true) {
                const { value, done } = await reader.read();
                if (done) break;
                buffer += decoder.decode(value, { stream: true });

                const frames = buffer.split("\n\n");
                buffer = frames.pop() || "";

                for (const frame of frames) {
                    const lines = frame.split("\n");
                    let evt = "message";
                    let dataLine = "";
                    for (const l of lines) {
                        if (l.startsWith("event:")) evt = l.slice(6).trim();
                        if (l.startsWith("data:")) dataLine += l.slice(5).trim();
                    }
                    if (!dataLine) continue;
                    const payload = JSON.parse(dataLine);

                    if (evt === "status") {
                        setStatusLabel(payload.tool ? `Running ${payload.tool}...` : "Analyzing...");
                    } else if (evt === "delta") {
                        assembled += payload.text || "";
                        const visible = stripThinkBlocks(assembled);
                        setStreamingText(visible);

                        // Sentence-level pipelined TTS: synthesize completed sentences while SSE continues
                        if (usePipelinedTts && visible.length > spokenCursor) {
                            const tail = visible.slice(spokenCursor);
                            const match = tail.match(/^(.+?[।.!?])(?:\s+|$)/u);
                            if (match && match[1] && match[1].trim().length >= 8) {
                                enqueueTtsSentence(match[1].trim());
                                spokenCursor += match[0].length;
                            }
                        }
                    } else if (evt === "action_proposal") {
                        proposals.push(payload);
                    } else if (evt === "done") {
                        finalAssistant = payload.message;
                    } else if (evt === "error") {
                        throw new Error(payload.message || "AI request failed.");
                    }
                }
            }

            const finalMsg = finalAssistant || {
                id: `ast-${Date.now()}`,
                role: "assistant",
                content: stripThinkBlocks(assembled),
                metadata: { action_proposals: proposals },
            };

            setMessages((prev) => [...prev, finalMsg]);
            setStreamingText("");
            setStatusLabel("");
            loadConversations();

            if (usePipelinedTts && finalMsg.content) {
                const fullVisible = stripThinkBlocks(finalMsg.content);
                const remaining = fullVisible.slice(spokenCursor).trim();
                if (remaining) {
                    splitSentences(remaining).forEach((s) => enqueueTtsSentence(s, finalMsg.id));
                }
            }
        } catch (err) {
            if (err.name === "AbortError") {
                if (streamingText) {
                    setMessages((prev) => [
                        ...prev,
                        { id: `aborted-${Date.now()}`, role: "assistant", content: streamingText },
                    ]);
                }
            } else {
                setMessages((prev) => [
                    ...prev,
                    {
                        id: `err-${Date.now()}`,
                        role: "error",
                        content: err.message || "AI Copilot is currently unavailable.",
                        retryText: clean,
                    },
                ]);
            }
            setStreamingText("");
            setStatusLabel("");
        } finally {
            setIsBusy(false);
        }
    };

    const handleConfirmAction = async (proposalUuid, decision) => {
        try {
            const endpoint = decision === "confirm"
                ? `ai/actions/${proposalUuid}/confirm`
                : `ai/actions/${proposalUuid}/cancel`;
            const res = await apiConfig.post(endpoint, {});
            const nextStatus = decision === "confirm" ? "executed" : "cancelled";
            setMessages((prev) => [
                ...prev.map((msg) => {
                    if (!Array.isArray(msg.metadata?.action_proposals)) return msg;
                    return {
                        ...msg,
                        metadata: {
                            ...msg.metadata,
                            action_proposals: msg.metadata.action_proposals.map((p) =>
                                p.uuid === proposalUuid ? { ...p, status: nextStatus } : p
                            ),
                        },
                    };
                }),
                {
                    id: `act-${Date.now()}`,
                    role: "assistant",
                    content: res?.data?.message || `Action ${decision}ed.`,
                },
            ]);
        } catch (err) {
            setMessages((prev) => [
                ...prev,
                { id: `act-err-${Date.now()}`, role: "error", content: err?.response?.data?.message || "Action failed." },
            ]);
        }
    };

    const handleFeedback = async (msg, feedback) => {
        if (!msg.id || String(msg.id).startsWith("tmp-") || String(msg.id).startsWith("ast-")) return;
        try {
            await apiConfig.post(`ai/messages/${msg.id}/feedback`, { feedback });
            setMessages((prev) => prev.map((m) => (m.id === msg.id ? { ...m, feedback } : m)));
        } catch {
            // Ignore
        }
    };

    const toggleVoiceRecord = async () => {
        if (!canUseVoice || micStatus === "processing") return;
        stopSpeech();

        if (isRecording && mediaRecorderRef.current) {
            mediaRecorderRef.current.stop();
            setIsRecording(false);
            if (recordingTimerRef.current) {
                clearInterval(recordingTimerRef.current);
                recordingTimerRef.current = null;
            }
            return;
        }

        if (!navigator.mediaDevices?.getUserMedia || typeof MediaRecorder === "undefined") {
            setMicStatus("error");
            setMicStatusText("Microphone recording is not supported in this browser.");
            return;
        }

        setMicStatus("requesting");
        setMicStatusText("Requesting microphone permission...");

        try {
            const stream = await navigator.mediaDevices.getUserMedia({
                audio: {
                    echoCancellation: true,
                    noiseSuppression: true,
                    autoGainControl: true,
                    channelCount: 1,
                },
            });
            mediaStreamRef.current = stream;

            // Pre-warm active conversation while user speaks so chat starts immediately after STT
            if (!activeUuid) {
                ensureConversation().catch(() => {});
            }

            const preferredMime = ["audio/webm;codecs=opus", "audio/webm", "audio/mp4", "audio/ogg;codecs=opus"]
                .find((m) => MediaRecorder.isTypeSupported?.(m)) || "";
            const recorderOpts = preferredMime
                ? { mimeType: preferredMime, audioBitsPerSecond: 24000 }
                : { audioBitsPerSecond: 24000 };
            let recorder;
            try {
                recorder = new MediaRecorder(stream, recorderOpts);
            } catch {
                recorder = preferredMime ? new MediaRecorder(stream, { mimeType: preferredMime }) : new MediaRecorder(stream);
            }

            // Lightweight client VAD: auto-stops after ~1.15s of silence following detected speech
            const AudioCtx = window.AudioContext || window.webkitAudioContext;
            if (AudioCtx) {
                try {
                    const vadCtx = new AudioCtx();
                    const srcNode = vadCtx.createMediaStreamSource(stream);
                    const analyser = vadCtx.createAnalyser();
                    analyser.fftSize = 512;
                    srcNode.connect(analyser);
                    const timeBuf = new Float32Array(analyser.fftSize);
                    const recStartedAt = Date.now();
                    let speechSeen = false;
                    let silenceStartAt = 0;

                    const vadTimer = setInterval(() => {
                        if (recorder.state !== "recording") return;
                        analyser.getFloatTimeDomainData(timeBuf);
                        let sumSq = 0;
                        for (let i = 0; i < timeBuf.length; i += 2) {
                            sumSq += timeBuf[i] * timeBuf[i];
                        }
                        const rms = Math.sqrt(sumSq / (timeBuf.length / 2));
                        if (rms > 0.022) {
                            speechSeen = true;
                            silenceStartAt = 0;
                        } else if (speechSeen && Date.now() - recStartedAt > 750) {
                            if (silenceStartAt === 0) {
                                silenceStartAt = Date.now();
                            } else if (Date.now() - silenceStartAt >= 1150) {
                                try { recorder.stop(); } catch {}
                                if (mountedRef.current) setIsRecording(false);
                            }
                        }
                    }, 90);

                    vadCleanupRef.current = () => {
                        clearInterval(vadTimer);
                        try { srcNode.disconnect(); } catch {}
                        try { vadCtx.close(); } catch {}
                    };
                } catch {
                    vadCleanupRef.current = null;
                }
            }

            const chunks = [];
            recorder.ondataavailable = (e) => {
                if (e.data && e.data.size > 0) chunks.push(e.data);
            };
            recorder.onstop = async () => {
                if (vadCleanupRef.current) {
                    vadCleanupRef.current();
                    vadCleanupRef.current = null;
                }
                stream.getTracks().forEach((t) => t.stop());
                mediaStreamRef.current = null;
                if (recordingTimerRef.current) {
                    clearInterval(recordingTimerRef.current);
                    recordingTimerRef.current = null;
                }

                const mimeOut = recorder.mimeType || preferredMime || "audio/webm";
                const ext = mimeOut.includes("mp4") ? "m4a" : (mimeOut.includes("ogg") ? "ogg" : "webm");
                const blob = new Blob(chunks, { type: mimeOut });

                if (!blob || blob.size < 128) {
                    if (mountedRef.current) {
                        setMicStatus("error");
                        setMicStatusText("No speech captured. Please hold or tap mic cleanly.");
                    }
                    return;
                }

                if (mountedRef.current) {
                    setMicStatus("processing");
                    setMicStatusText("Transcribing voice...");
                }

                const formData = new FormData();
                formData.append("audio", blob, `voice.${ext}`);
                formData.append("language", language);

                try {
                    const token = Cookies.get("authToken") || localStorage.getItem(Tokens.ADMIN);
                    const resp = await fetch(`${environment.URL}/api/ai/voice/transcribe`, {
                        method: "POST",
                        headers: {
                            Accept: "application/json",
                            Authorization: `Bearer ${token}`,
                        },
                        body: formData,
                    });
                    const json = await resp.json().catch(() => ({}));
                    if (!resp.ok) {
                        throw new Error(json?.message || "Voice transcription failed.");
                    }
                    const transcript = String(json?.data?.text || "").trim();
                    if (!transcript) {
                        if (mountedRef.current) {
                            setMicStatus("error");
                            setMicStatusText("Could not hear clear speech. Please try again.");
                        }
                        return;
                    }
                    if (mountedRef.current) {
                        setMicStatus("idle");
                        setMicStatusText("");
                        await sendText(transcript, { voiceMode: true });
                    }
                } catch (err) {
                    if (mountedRef.current) {
                        setMicStatus("error");
                        setMicStatusText(err?.message || "Voice transcription failed. Please type your message.");
                    }
                }
            };

            mediaRecorderRef.current = recorder;
            recorder.start(250);
            setIsRecording(true);
            setRecordingSeconds(0);
            setMicStatus("recording");
            setMicStatusText("Listening... tap mic to finish");
            recordingTimerRef.current = setInterval(() => {
                if (mountedRef.current) setRecordingSeconds((s) => s + 1);
            }, 1000);
        } catch {
            setMicStatus("error");
            setMicStatusText("Microphone permission denied.");
        }
    };

    const startLiveVoice = async () => {
        if (!canUseVoice || !isOnline || liveMode) return;
        stopSpeech();
        if (isRecording && mediaRecorderRef.current) {
            mediaRecorderRef.current.stop();
            setIsRecording(false);
        }

        setLiveMode(true);
        setLiveMuted(false);
        setLiveCaptions([]);
        setLiveProposals([]);
        setLiveStatus("connecting");
        setLiveStatusText("Starting Live Voice...");

        try {
            const uuid = await ensureConversation();
            const client = new LiveVoiceClient({
                getToken: () => Cookies.get("authToken") || localStorage.getItem(Tokens.ADMIN),
                language,
                conversationUuid: uuid,
                onStatus: (st, label) => {
                    if (!mountedRef.current) return;
                    setLiveStatus(st);
                    setLiveStatusText(label || "");
                },
                onTranscript: ({ role, text, partial }) => {
                    if (!mountedRef.current || !text) return;
                    setLiveCaptions((prev) => {
                        const next = [...prev];
                        const last = next[next.length - 1];
                        if (last && last.role === role && last.partial) {
                            next[next.length - 1] = { id: last.id, role, text, partial };
                        } else {
                            next.push({ id: `cap-${Date.now()}-${Math.random()}`, role, text, partial });
                        }
                        return next.slice(-6);
                    });
                },
                onActionProposal: (prop) => {
                    if (!mountedRef.current || !prop) return;
                    setLiveProposals((prev) => [...prev, prop]);
                },
                onLevel: (lvl) => {
                    if (mountedRef.current) setLiveLevel(lvl);
                },
                onError: (msg) => {
                    if (mountedRef.current) {
                        setLiveStatus("error");
                        setLiveStatusText(msg || "Live Voice error");
                    }
                },
                onEnded: () => {
                    if (!mountedRef.current) return;
                    setLiveLevel(0);
                    loadConversations();
                    if (uuid) loadConversation(uuid);
                },
            });
            liveClientRef.current = client;
            await client.start();
        } catch (err) {
            if (mountedRef.current) {
                setLiveStatus("error");
                setLiveStatusText(err?.message || "Unable to connect Live Voice.");
            }
        }
    };

    const endLiveVoice = async () => {
        const client = liveClientRef.current;
        liveClientRef.current = null;
        if (client) {
            await client.stop("user_ended");
        }
        if (mountedRef.current) {
            setLiveMode(false);
            setLiveStatus("idle");
            setLiveStatusText("");
            setLiveMuted(false);
            setLiveLevel(0);
        }
    };

    const toggleLiveMute = () => {
        if (!liveClientRef.current) return;
        const next = !liveMuted;
        setLiveMuted(next);
        liveClientRef.current.setMuted(next);
    };

    const interruptLiveVoice = () => {
        liveClientRef.current?.interrupt();
    };

    const lastUserMessage = [...messages].reverse().find((m) => m.role === "user")?.content || "";
    const activeLanguageLabel = HEADER_LANGUAGE_LABELS[normalizePreferredLanguage(language)] || "Auto";

    return (
        <div
            id="sm-copilot-panel"
            className={`sm-copilot-panel ${isOpen ? "is-open" : ""}`}
            hidden={!isOpen}
            role="dialog"
            aria-label="StockMate AI Copilot"
        >
            <div className="sm-copilot-head">
                <div className="sm-copilot-head-brand">
                    <div
                        className={`sm-copilot-head-avatar ${
                            isSpeaking
                                ? "is-speaking"
                                : isBusy
                                    ? "is-thinking"
                                    : ""
                        }`}
                        aria-hidden="true"
                    >
                        <img
                            src={MASCOT_STATIC_URL}
                            alt=""
                            className="sm-copilot-head-avatar-img"
                            draggable={false}
                        />
                    </div>
                    <div className="sm-copilot-head-meta">
                        <h2 className="sm-copilot-head-title">StockMate AI</h2>
                        <div className="sm-copilot-head-sub">
                            <span style={{ color: isOnline ? "#10B981" : "#EF4444" }}>●</span>
                            <span>{isOnline ? "Online" : "Offline"}</span>
                        </div>
                    </div>
                </div>
                <div className="sm-copilot-head-toolbar">
                    <span
                        className="sm-copilot-lang-badge"
                        role="status"
                        aria-label={`Active store language: ${activeLanguageLabel}`}
                        title="Language mode is managed in Store AI Preferences"
                    >
                        <FontAwesomeIcon icon={faGlobe} className="sm-copilot-lang-globe" aria-hidden="true" />
                        <span>{activeLanguageLabel}</span>
                    </span>
                    {canUseVoice && (
                        <button
                            type="button"
                            className={`sm-copilot-head-btn ${voiceAutoPlay ? "is-active" : ""}`}
                            title={voiceAutoPlay ? "Disable voice auto-play" : "Enable voice auto-play"}
                            aria-label="Toggle voice replies"
                            aria-pressed={voiceAutoPlay}
                            onClick={() => {
                                if (voiceAutoPlay && audioRef.current) audioRef.current.pause();
                                setVoiceAutoPlay((v) => !v);
                            }}
                        >
                            <FontAwesomeIcon icon={faVolumeUp} />
                        </button>
                    )}
                    {effectiveCanEditStoreSettings && (
                        <button
                            type="button"
                            className={`sm-copilot-head-btn ${showSettings ? "is-active" : ""}`}
                            title="Store AI Settings"
                            aria-label="Store AI settings"
                            aria-pressed={showSettings}
                            onClick={() => {
                                const next = !showSettings;
                                setShowSettings(next);
                                if (next) {
                                    setShowHistory(false);
                                    loadStoreSettings();
                                    if (effectiveCanManageUserAccess) {
                                        loadTeamAccess();
                                    }
                                }
                            }}
                        >
                            <FontAwesomeIcon icon={faCog} />
                        </button>
                    )}
                    <button
                        type="button"
                        className={`sm-copilot-head-btn ${showHistory ? "is-active" : ""}`}
                        title="History"
                        aria-label="Conversation history"
                        aria-pressed={showHistory}
                        onClick={() => {
                            const next = !showHistory;
                            setShowHistory(next);
                            if (next) setShowSettings(false);
                        }}
                    >
                        <FontAwesomeIcon icon={faHistory} />
                    </button>
                    <button type="button" className="sm-copilot-head-btn" title="New conversation" aria-label="New conversation" onClick={handleNewChat}>
                        <FontAwesomeIcon icon={faPlus} />
                    </button>
                    <button type="button" className="sm-copilot-head-btn" title="Close" aria-label="Close AI Copilot" onClick={onClose}>
                        <FontAwesomeIcon icon={faTimes} />
                    </button>
                </div>
            </div>

            {showSettings && effectiveCanEditStoreSettings ? (
                <form className="sm-copilot-log sm-copilot-settings-pane" onSubmit={saveStoreSettings}>
                    <div className="sm-copilot-settings-card">
                        <div className="sm-copilot-settings-head">
                            <div className="sm-copilot-settings-icon" aria-hidden="true">
                                <FontAwesomeIcon icon={faCog} />
                            </div>
                            <div className="sm-copilot-settings-head-text">
                                <div className="sm-copilot-settings-title">
                                    Store AI Preferences
                                </div>
                                <div className="sm-copilot-settings-sub">
                                    Configure language, tone, and voice defaults for this store.
                                </div>
                            </div>
                        </div>

                        {storeSettingsLoading ? (
                            <div className="sm-copilot-settings-loading">
                                Loading store AI settings...
                            </div>
                        ) : (
                            <div className="sm-copilot-settings-body">
                                <div className="sm-copilot-field">
                                    <label className="sm-copilot-setting-label" htmlFor="sm-store-ai-lang">
                                        Default Language
                                    </label>
                                    <AiSelect
                                        id="sm-store-ai-lang"
                                        ariaLabel="Default Language"
                                        size="md"
                                        prefixIcon={faGlobe}
                                        value={normalizePreferredLanguage(storeSettingsForm.preferred_language)}
                                        options={STORE_LANGUAGE_OPTIONS}
                                        onChange={(val) =>
                                            setStoreSettingsForm({
                                                ...storeSettingsForm,
                                                preferred_language: normalizePreferredLanguage(val),
                                            })
                                        }
                                    />
                                    <div className="sm-copilot-setting-help">
                                        Auto detects English or বাংলা per message. English/বাংলা sets default reply language while still understanding both.
                                    </div>
                                </div>

                                <div className="sm-copilot-field">
                                    <label className="sm-copilot-setting-label" htmlFor="sm-store-ai-tone">
                                        Response Preference (Tone)
                                    </label>
                                    <AiSelect
                                        id="sm-store-ai-tone"
                                        ariaLabel="Response Preference (Tone)"
                                        size="md"
                                        value={storeSettingsForm.tone}
                                        options={STORE_TONE_OPTIONS}
                                        onChange={(val) =>
                                            setStoreSettingsForm({ ...storeSettingsForm, tone: val })
                                        }
                                    />
                                    <div className="sm-copilot-setting-help">
                                        Shapes how Copilot structures sales, stock, and financial explanations.
                                    </div>
                                </div>

                                {canUseVoice && (
                                    <div className="sm-copilot-setting-switch">
                                        <div className="sm-copilot-switch-copy">
                                            <div className="sm-copilot-switch-title-row">
                                                <span className="sm-copilot-setting-label mb-0">
                                                    Auto-Play Voice Replies
                                                </span>
                                                <span
                                                    className={`sm-copilot-state-pill ${
                                                        storeSettingsForm.voice_auto_play ? "is-on" : "is-off"
                                                    }`}
                                                >
                                                    {storeSettingsForm.voice_auto_play ? "Enabled" : "Off"}
                                                </span>
                                            </div>
                                            <div className="sm-copilot-setting-help m-0">
                                                Automatically read Copilot replies aloud in this store.
                                            </div>
                                        </div>
                                        <button
                                            type="button"
                                            role="switch"
                                            aria-label="Auto-Play Voice Replies"
                                            aria-checked={Boolean(storeSettingsForm.voice_auto_play)}
                                            className={`sm-copilot-toggle-btn ${
                                                storeSettingsForm.voice_auto_play ? "is-checked" : ""
                                            }`}
                                            onClick={() =>
                                                setStoreSettingsForm({
                                                    ...storeSettingsForm,
                                                    voice_auto_play: !storeSettingsForm.voice_auto_play,
                                                })
                                            }
                                        >
                                            <span className="sm-copilot-toggle-thumb" />
                                        </button>
                                    </div>
                                )}

                                {effectiveCanUseCustomInstructions ? (
                                    <div className="sm-copilot-field">
                                        <div className="sm-copilot-field-head">
                                            <label className="sm-copilot-setting-label mb-0" htmlFor="sm-store-ai-instructions">
                                                Store Custom Instructions
                                            </label>
                                            <span
                                                className={`sm-copilot-char-badge ${
                                                    (storeSettingsForm.custom_instructions || "").length >= 1800
                                                        ? "is-near-limit"
                                                        : ""
                                                }`}
                                            >
                                                {(storeSettingsForm.custom_instructions || "").length} / 2,000
                                            </span>
                                        </div>
                                        <textarea
                                            id="sm-store-ai-instructions"
                                            rows={3}
                                            maxLength={2000}
                                            className="sm-copilot-settings-textarea"
                                            placeholder="e.g., Always quote prices in BDT and highlight items below 7 days of stock."
                                            value={storeSettingsForm.custom_instructions}
                                            onChange={(e) =>
                                                setStoreSettingsForm({
                                                    ...storeSettingsForm,
                                                    custom_instructions: e.target.value,
                                                })
                                            }
                                        />
                                    </div>
                                ) : (
                                    <div className="sm-copilot-setting-note">
                                        Custom store prompt instructions require the <code>ai_custom_instructions</code> plan feature.
                                    </div>
                                )}

                                {storeSettingsStatus?.text && (
                                    <div
                                        role="status"
                                        className={`sm-copilot-setting-alert ${
                                            storeSettingsStatus.type === "error" ? "is-error" : "is-success"
                                        }`}
                                    >
                                        <FontAwesomeIcon
                                            icon={storeSettingsStatus.type === "error" ? faExclamationCircle : faCheckCircle}
                                            className="sm-copilot-alert-icon"
                                            aria-hidden="true"
                                        />
                                        <span>{storeSettingsStatus.text}</span>
                                    </div>
                                )}

                                <div className="sm-copilot-settings-actions">
                                    <button
                                        type="button"
                                        className="sm-copilot-btn sm-copilot-btn-secondary"
                                        disabled={storeSettingsSaving}
                                        onClick={() => setShowSettings(false)}
                                    >
                                        <FontAwesomeIcon icon={faArrowLeft} aria-hidden="true" />
                                        <span>Back to Chat</span>
                                    </button>
                                    <button
                                        type="submit"
                                        className="sm-copilot-btn sm-copilot-btn-primary"
                                        disabled={storeSettingsSaving}
                                    >
                                        {storeSettingsSaving ? (
                                            <span>Saving...</span>
                                        ) : (
                                            <>
                                                <FontAwesomeIcon icon={faCheck} aria-hidden="true" />
                                                <span>Save Preferences</span>
                                            </>
                                        )}
                                    </button>
                                </div>
                            </div>
                        )}
                    </div>

                    {effectiveCanManageUserAccess && (
                        <div className="sm-copilot-settings-card">
                            <div className="sm-copilot-settings-head">
                                <div className="sm-copilot-settings-icon is-navy" aria-hidden="true">
                                    <FontAwesomeIcon icon={faUsers} />
                                </div>
                                <div className="sm-copilot-settings-head-text">
                                    <div className="sm-copilot-settings-title">
                                        Team User AI Access
                                    </div>
                                    <div className="sm-copilot-settings-sub">
                                        Restrict Copilot, Voice AI, or custom instructions per staff member within plan limits.
                                    </div>
                                </div>
                            </div>

                            {teamLoading ? (
                                <div className="sm-copilot-settings-loading">Loading store users...</div>
                            ) : teamUsers.length > 0 ? (
                                <div className="sm-copilot-settings-body">
                                    <div className="sm-copilot-field">
                                        <label className="sm-copilot-setting-label" htmlFor="sm-store-team-user">
                                            Select Staff Member
                                        </label>
                                        <AiSelect
                                            id="sm-store-team-user"
                                            ariaLabel="Select Staff Member"
                                            size="md"
                                            value={selectedTeamUserId}
                                            options={teamUsers.map((u) => ({
                                                value: String(u.id),
                                                label: `${u.name} (${u.role_name || "no_role"})`,
                                            }))}
                                            onChange={(uid) => {
                                                setSelectedTeamUserId(uid);
                                                setTeamStatus(null);
                                                const found = teamUsers.find((u) => String(u.id) === String(uid));
                                                if (found) {
                                                    setTeamPolicy({
                                                        copilot_enabled: found.policy?.copilot_enabled ?? null,
                                                        voice_enabled: found.policy?.voice_enabled ?? null,
                                                        custom_instructions_enabled:
                                                            found.policy?.custom_instructions_enabled ?? null,
                                                    });
                                                }
                                            }}
                                        />
                                    </div>

                                    <div className="sm-copilot-setting-switch">
                                        <div className="sm-copilot-switch-copy">
                                            <div className="sm-copilot-switch-title-row">
                                                <span className="sm-copilot-setting-label mb-0">Allow AI Copilot</span>
                                                <span
                                                    className={`sm-copilot-state-pill ${
                                                        teamPolicy.copilot_enabled !== false ? "is-on" : "is-off"
                                                    }`}
                                                >
                                                    {teamPolicy.copilot_enabled !== false ? "Allowed" : "Restricted"}
                                                </span>
                                            </div>
                                        </div>
                                        <button
                                            type="button"
                                            role="switch"
                                            aria-label="Allow AI Copilot"
                                            aria-checked={teamPolicy.copilot_enabled !== false}
                                            className={`sm-copilot-toggle-btn ${
                                                teamPolicy.copilot_enabled !== false ? "is-checked" : ""
                                            }`}
                                            onClick={() =>
                                                setTeamPolicy({
                                                    ...teamPolicy,
                                                    copilot_enabled: teamPolicy.copilot_enabled === false,
                                                })
                                            }
                                        >
                                            <span className="sm-copilot-toggle-thumb" />
                                        </button>
                                    </div>

                                    {teamPlanCaps?.ai_voice !== false && (
                                        <div className="sm-copilot-setting-switch">
                                            <div className="sm-copilot-switch-copy">
                                                <div className="sm-copilot-switch-title-row">
                                                    <span className="sm-copilot-setting-label mb-0">Allow Voice AI</span>
                                                    <span
                                                        className={`sm-copilot-state-pill ${
                                                            teamPolicy.voice_enabled !== false ? "is-on" : "is-off"
                                                        }`}
                                                    >
                                                        {teamPolicy.voice_enabled !== false ? "Allowed" : "Restricted"}
                                                    </span>
                                                </div>
                                            </div>
                                            <button
                                                type="button"
                                                role="switch"
                                                aria-label="Allow Voice AI"
                                                aria-checked={teamPolicy.voice_enabled !== false}
                                                className={`sm-copilot-toggle-btn ${
                                                    teamPolicy.voice_enabled !== false ? "is-checked" : ""
                                                }`}
                                                onClick={() =>
                                                    setTeamPolicy({
                                                        ...teamPolicy,
                                                        voice_enabled: teamPolicy.voice_enabled === false,
                                                    })
                                                }
                                            >
                                                <span className="sm-copilot-toggle-thumb" />
                                            </button>
                                        </div>
                                    )}

                                    {teamStatus?.text && (
                                        <div
                                            role="status"
                                            className={`sm-copilot-setting-alert ${
                                                teamStatus.type === "error" ? "is-error" : "is-success"
                                            }`}
                                        >
                                            <FontAwesomeIcon
                                                icon={teamStatus.type === "error" ? faExclamationCircle : faCheckCircle}
                                                className="sm-copilot-alert-icon"
                                                aria-hidden="true"
                                            />
                                            <span>{teamStatus.text}</span>
                                        </div>
                                    )}

                                    <div className="sm-copilot-settings-actions is-single">
                                        <button
                                            type="button"
                                            className="sm-copilot-btn sm-copilot-btn-navy-outline"
                                            disabled={teamSaving}
                                            onClick={saveTeamPolicy}
                                        >
                                            {teamSaving ? "Updating..." : "Update User AI Access"}
                                        </button>
                                    </div>
                                </div>
                            ) : (
                                <div className="sm-copilot-settings-loading">No team members found in this store.</div>
                            )}
                        </div>
                    )}
                </form>
            ) : showHistory ? (
                <div className="sm-copilot-log">
                    <input
                        type="search"
                        className="form-control form-control-sm mb-2"
                        placeholder="Search conversations..."
                        value={historySearch}
                        onChange={(e) => {
                            setHistorySearch(e.target.value);
                            loadConversations(e.target.value);
                        }}
                    />
                    {conversations.map((c) => (
                        <button key={c.uuid} type="button" className="sm-copilot-chip" onClick={() => loadConversation(c.uuid)}>
                            {c.title || "Untitled conversation"}
                        </button>
                    ))}
                    {conversations.length === 0 && (
                        <div className="text-muted text-center fs-8 mt-3">No saved conversations yet.</div>
                    )}
                </div>
            ) : (
                <div ref={logRef} className="sm-copilot-log" role="log" aria-live="polite">
                    {messages.length === 0 && !streamingText && (
                        <div className="bg-white p-3 rounded-3 border">
                            <div className="sm-copilot-welcome-header">
                                <img
                                    src={MASCOT_STATIC_URL}
                                    alt=""
                                    className="sm-copilot-welcome-avatar"
                                    draggable={false}
                                    aria-hidden="true"
                                />
                                <div>
                                    <div className="fw-bold" style={{ color: "#092B48" }}>
                                        Welcome to StockMate AI Copilot
                                    </div>
                                    <div className="fs-8" style={{ color: "#10B981" }}>
                                        Online • Ready to assist
                                    </div>
                                </div>
                            </div>
                            <p className="text-muted fs-8 mb-2">
                                Ask real-time questions about your store sales, stock alerts, profit & loss, expenses, or request drafts.
                            </p>
                            <div className="d-flex flex-column gap-2">
                                {suggestions.map((s) => (
                                    <button key={s} type="button" className="sm-copilot-chip" onClick={() => sendText(s)}>
                                        {s}
                                    </button>
                                ))}
                            </div>
                        </div>
                    )}

                    {messages.map((m) => (
                        <div key={m.id} className={`sm-copilot-msg ${m.role}`}>
                            <div>{stripThinkBlocks(m.content)}</div>
                            {m.role === "error" && m.retryText && (
                                <div className="sm-copilot-error-actions">
                                    <button
                                        type="button"
                                        className="sm-copilot-retry-btn"
                                        disabled={isBusy}
                                        onClick={() => sendText(m.retryText, { skipOptimisticUser: true, replaceErrorId: m.id })}
                                    >
                                        <FontAwesomeIcon icon={faRotateRight} className="me-1" /> Retry
                                    </button>
                                </div>
                            )}
                            {Array.isArray(m.metadata?.action_proposals) &&
                                m.metadata.action_proposals.map((prop) => (
                                    <div key={prop.uuid} className="mt-2 p-2 rounded border bg-light">
                                        <div className="fw-bold fs-8 text-dark">{prop.title || prop.tool_name}</div>
                                        <div className="fs-8 text-muted mb-2">{prop.summary}</div>
                                        {(!prop.status || prop.status === "pending") ? (
                                            <div className="d-flex gap-2">
                                                <button type="button" className="btn btn-sm btn-primary py-0 px-2" onClick={() => handleConfirmAction(prop.uuid, "confirm")}>
                                                    Confirm
                                                </button>
                                                <button type="button" className="btn btn-sm btn-outline-secondary py-0 px-2" onClick={() => handleConfirmAction(prop.uuid, "cancel")}>
                                                    Cancel
                                                </button>
                                            </div>
                                        ) : (
                                            <span className="badge bg-secondary text-uppercase">{prop.status}</span>
                                        )}
                                    </div>
                                ))}
                            {m.role === "assistant" && (
                                <div className="sm-copilot-msg-actions">
                                    <button
                                        type="button"
                                        className="sm-copilot-msg-action"
                                        onClick={() => {
                                            navigator.clipboard?.writeText(m.content);
                                            setCopiedId(m.id);
                                            setTimeout(() => setCopiedId(null), 1500);
                                        }}
                                    >
                                        <FontAwesomeIcon icon={copiedId === m.id ? faCheck : faCopy} className="me-1" />
                                        {copiedId === m.id ? "Copied" : "Copy"}
                                    </button>
                                    {lastUserMessage && (
                                        <button type="button" className="sm-copilot-msg-action" onClick={() => sendText(lastUserMessage)}>
                                            <FontAwesomeIcon icon={faRotateRight} className="me-1" /> Regenerate
                                        </button>
                                    )}
                                    {canUseVoice && (
                                        <button
                                            type="button"
                                            className={`sm-copilot-msg-action ${playingMsgId === m.id && audioState === "playing" ? "is-active" : ""}`}
                                            onClick={() => {
                                                if (playingMsgId === m.id && (audioState === "playing" || audioState === "paused")) {
                                                    togglePauseSpeech();
                                                } else {
                                                    speakText(m.content, m.id);
                                                }
                                            }}
                                        >
                                            <FontAwesomeIcon
                                                icon={playingMsgId === m.id && audioState === "playing" ? faPause : faVolumeUp}
                                                className="me-1"
                                            />
                                            {playingMsgId === m.id && audioState === "playing"
                                                ? "Pause"
                                                : playingMsgId === m.id && audioState === "paused"
                                                    ? "Resume"
                                                    : "Listen"}
                                        </button>
                                    )}
                                    <button
                                        type="button"
                                        className={`sm-copilot-msg-action ${m.feedback === "up" ? "is-active" : ""}`}
                                        aria-label="Helpful"
                                        onClick={() => handleFeedback(m, "up")}
                                    >
                                        <FontAwesomeIcon icon={faThumbsUp} />
                                    </button>
                                    <button
                                        type="button"
                                        className={`sm-copilot-msg-action ${m.feedback === "down" ? "is-active" : ""}`}
                                        aria-label="Not helpful"
                                        onClick={() => handleFeedback(m, "down")}
                                    >
                                        <FontAwesomeIcon icon={faThumbsDown} />
                                    </button>
                                </div>
                            )}
                        </div>
                    ))}

                    {streamingText && <div className="sm-copilot-msg assistant">{streamingText}</div>}

                    {isBusy && !streamingText && (
                        <div className="sm-copilot-msg assistant">
                            <div className="fs-8 fw-semibold mb-1" style={{ color: "#EA580C" }}>
                                {statusLabel || "Thinking..."}
                            </div>
                            <div className="sm-copilot-thinking-dots" aria-hidden="true">
                                <span /><span /><span />
                            </div>
                        </div>
                    )}
                </div>
            )}

            {liveMode && (
                <div className="sm-copilot-live-stage" role="region" aria-label="Live Voice Conversation">
                    <div className={`sm-copilot-live-orb is-${liveStatus}`} style={{ transform: `scale(${1 + liveLevel * 0.14})` }}>
                        <img src={MASCOT_STATIC_URL} alt="" className="sm-copilot-live-mascot" draggable={false} />
                    </div>
                    <div className="sm-copilot-live-state">
                        <span className={`sm-copilot-live-dot is-${liveStatus}`} />
                        <span>{liveStatusText || "Live Voice Ready"}</span>
                    </div>

                    {liveCaptions.length > 0 && (
                        <div className="sm-copilot-live-captions">
                            {liveCaptions.map((cap) => (
                                <div key={cap.id} className={`sm-copilot-live-cap ${cap.role}`}>
                                    <strong>{cap.role === "user" ? "You" : "AI"}:</strong> {cap.text}
                                </div>
                            ))}
                        </div>
                    )}

                    {liveProposals.length > 0 && (
                        <div className="sm-copilot-live-proposals">
                            {liveProposals.map((prop) => (
                                <div key={prop.uuid} className="p-2 rounded border bg-white text-start">
                                    <div className="fw-bold fs-8 text-dark">{prop.title || prop.tool_name}</div>
                                    <div className="fs-8 text-muted mb-2">{prop.summary}</div>
                                    {(!prop.status || prop.status === "pending") ? (
                                        <div className="d-flex gap-2">
                                            <button
                                                type="button"
                                                className="btn btn-sm btn-primary py-0 px-2"
                                                onClick={() => {
                                                    handleConfirmAction(prop.uuid, "confirm");
                                                    setLiveProposals((p) => p.map((item) => item.uuid === prop.uuid ? { ...item, status: "executed" } : item));
                                                }}
                                            >
                                                Confirm
                                            </button>
                                            <button
                                                type="button"
                                                className="btn btn-sm btn-outline-secondary py-0 px-2"
                                                onClick={() => {
                                                    handleConfirmAction(prop.uuid, "cancel");
                                                    setLiveProposals((p) => p.map((item) => item.uuid === prop.uuid ? { ...item, status: "cancelled" } : item));
                                                }}
                                            >
                                                Cancel
                                            </button>
                                        </div>
                                    ) : (
                                        <span className="badge bg-secondary text-uppercase">{prop.status}</span>
                                    )}
                                </div>
                            ))}
                        </div>
                    )}

                    <div className="sm-copilot-live-controls">
                        <button
                            type="button"
                            className={`sm-copilot-live-ctrl ${liveMuted ? "is-muted" : ""}`}
                            onClick={toggleLiveMute}
                            aria-label={liveMuted ? "Unmute microphone" : "Mute microphone"}
                        >
                            <FontAwesomeIcon icon={liveMuted ? faMicrophoneSlash : faMicrophone} />
                            <span>{liveMuted ? "Unmute" : "Mute"}</span>
                        </button>
                        {liveStatus === "speaking" && (
                            <button
                                type="button"
                                className="sm-copilot-live-ctrl is-interrupt"
                                onClick={interruptLiveVoice}
                                aria-label="Interrupt AI response"
                            >
                                <FontAwesomeIcon icon={faHand} />
                                <span>Interrupt</span>
                            </button>
                        )}
                        <button
                            type="button"
                            className="sm-copilot-live-ctrl is-end"
                            onClick={endLiveVoice}
                            aria-label="End live voice conversation"
                        >
                            <FontAwesomeIcon icon={faPhoneSlash} />
                            <span>End</span>
                        </button>
                    </div>
                </div>
            )}

            {!liveMode && !showSettings && (
                <form
                    className="sm-copilot-form"
                    onSubmit={(e) => {
                        e.preventDefault();
                        sendText(input);
                    }}
                >
                    {canUseVoice && (micStatus !== "idle" || audioState !== "idle") && (
                        <div className="sm-copilot-voice-bar" role="status" aria-live="polite">
                            {micStatus !== "idle" ? (
                                <div className={`sm-copilot-voice-pill is-${micStatus}`}>
                                    <span>
                                        {micStatus === "recording"
                                            ? `${micStatusText} (${Math.floor(recordingSeconds / 60)}:${String(recordingSeconds % 60).padStart(2, "0")})`
                                            : micStatusText}
                                    </span>
                                </div>
                            ) : (
                                <div className="sm-copilot-voice-pill">
                                    <span>
                                        {audioState === "buffering"
                                            ? "Preparing voice reply..."
                                            : audioState === "playing"
                                                ? "Playing voice reply"
                                                : audioState === "paused"
                                                    ? "Voice reply paused"
                                                    : "Voice playback unavailable"}
                                    </span>
                                    {(audioState === "playing" || audioState === "paused") && (
                                        <span className="d-inline-flex gap-1 ms-2">
                                            <button type="button" className="sm-copilot-voice-mini-btn" onClick={togglePauseSpeech} aria-label={audioState === "playing" ? "Pause audio" : "Resume audio"}>
                                                <FontAwesomeIcon icon={audioState === "playing" ? faPause : faPlay} />
                                            </button>
                                            <button type="button" className="sm-copilot-voice-mini-btn" onClick={stopSpeech} aria-label="Stop audio">
                                                <FontAwesomeIcon icon={faStop} />
                                            </button>
                                        </span>
                                    )}
                                </div>
                            )}
                        </div>
                    )}
                    <div className="sm-copilot-input-box">
                        <textarea
                            ref={inputRef}
                            rows={1}
                            maxLength={4000}
                            className="sm-copilot-textarea"
                            placeholder={language === "bn" ? "আপনার স্টোর সম্পর্কে জিজ্ঞাসা করুন..." : "Ask about sales, stock, profit..."}
                            value={input}
                            disabled={!isOnline}
                            onChange={(e) => setInput(e.target.value)}
                            onKeyDown={(e) => {
                                if (e.key === "Enter" && !e.shiftKey) {
                                    e.preventDefault();
                                    sendText(input);
                                }
                            }}
                        />
                        {canUseVoice && (
                            <>
                                <button
                                    type="button"
                                    className="sm-copilot-live-btn"
                                    aria-label="Start Live Voice conversation"
                                    title="Live Voice Mode (Real-Time Audio)"
                                    disabled={!isOnline || isBusy}
                                    onClick={startLiveVoice}
                                >
                                    <FontAwesomeIcon icon={faHeadset} />
                                </button>
                                <button
                                    type="button"
                                    className={`sm-copilot-mic-btn ${isRecording ? "is-recording" : ""} ${micStatus === "processing" ? "is-processing" : ""}`}
                                    aria-label={isRecording ? "Stop recording" : "Voice input"}
                                    disabled={!isOnline || micStatus === "processing"}
                                    onClick={toggleVoiceRecord}
                                >
                                    <FontAwesomeIcon icon={isRecording ? faStop : faMicrophone} />
                                </button>
                            </>
                        )}
                        {isBusy ? (
                            <button type="button" className="sm-copilot-send-btn" aria-label="Stop response" onClick={handleStop}>
                                <FontAwesomeIcon icon={faStop} />
                            </button>
                        ) : (
                            <button type="submit" className="sm-copilot-send-btn" aria-label="Send message" disabled={!input.trim() || !isOnline}>
                                <FontAwesomeIcon icon={faPaperPlane} />
                            </button>
                        )}
                    </div>
                </form>
            )}
        </div>
    );
};

export default CopilotDrawer;
