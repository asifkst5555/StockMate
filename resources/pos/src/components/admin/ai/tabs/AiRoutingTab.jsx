import React, { useEffect, useState } from "react";
import { Col, Form, Row } from "react-bootstrap-v5";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import { faBolt, faCogs, faMicrophone, faRoute, faSave } from "@fortawesome/free-solid-svg-icons";
import AiSelect from "../../../AI/AiSelect";

const VOICE_LANG_OPTIONS = [
    { value: "auto", label: "Auto-Detect (EN / বাংলা)" },
    { value: "en", label: "English (EN)" },
    { value: "bn", label: "Bangla (বাংলা)" },
];

const RESPONSE_TONE_OPTIONS = [
    { value: "professional", label: "Professional", sublabel: "Executive & structured" },
    { value: "friendly", label: "Friendly", sublabel: "Warm & approachable" },
    { value: "concise", label: "Concise", sublabel: "Direct bullets & numbers" },
];

const VOICE_PRESET_OPTIONS = [
    { value: "Kore", label: "Kore (Clear Balanced)" },
    { value: "Aoede", label: "Aoede (Warm / Expressive)" },
    { value: "Puck", label: "Puck (Upbeat Conversational)" },
    { value: "Charon", label: "Charon (Calm Deep)" },
    { value: "Fenrir", label: "Fenrir (Energetic)" },
    { value: "Leda", label: "Leda (Soft Natural)" },
    { value: "Orus", label: "Orus (Firm Clear)" },
    { value: "Zephyr", label: "Zephyr (Bright Neutral)" },
];

const VOICE_SPEED_OPTIONS = [
    { value: "0.75", label: "0.75x (Slow)" },
    { value: "0.85", label: "0.85x (Relaxed)" },
    { value: "1.0", label: "1.0x (Normal)" },
    { value: "1.15", label: "1.15x (Brisk)" },
    { value: "1.25", label: "1.25x (Fast)" },
    { value: "1.5", label: "1.5x (Rapid)" },
];

const SAFE_SETTING_DEFAULTS = {
    ai_copilot_enabled: "1",
    ai_streaming_enabled: "1",
    ai_default_language: "auto",
    ai_default_tone: "professional",
    ai_default_temperature: "0.3",
    ai_default_max_tokens: "1200",
    ai_default_timeout: "30",
    ai_voice_enabled: "1",
    ai_live_voice_enabled: "1",
    ai_voice_auto_play_default: "0",
    ai_voice_default_language: "auto",
    ai_voice_default_voice: "Kore",
    ai_voice_speaking_speed: "1.0",
    ai_voice_max_seconds: "60",
    ai_voice_max_audio_kb: "10240",
    ai_voice_max_tts_chars: "1500",
    ai_voice_max_session_seconds: "300",
    ai_voice_max_concurrent_sessions: "100",
    ai_security_max_input_chars: "4000",
    ai_security_max_tool_hops: "5",
    ai_security_chat_rate_limit: "20",
    ai_security_retention_days: "90",
    ai_security_redaction_enabled: "1",
    ai_security_action_ttl_minutes: "15",
};

const VOICE_CAPABILITY_BY_ROUTE = {
    voice_stt: "stt",
    voice_tts: "tts",
    voice_live: "live_voice",
};

const AiRoutingTab = ({
    routes = [],
    models = [],
    providers = [],
    globalSettings = {},
    setGlobalSettings,
    settingsFeedback = null,
    setSettingsFeedback,
    onUpdateRoute,
    onSaveSettings,
    onTestVoice,
}) => {
    const [draftRoutes, setDraftRoutes] = useState({});
    const [savingKey, setSavingKey] = useState(null);
    const [testingVoiceKey, setTestingVoiceKey] = useState(null);
    const [savingSettings, setSavingSettings] = useState(false);

    useEffect(() => {
        const next = {};
        routes.forEach((r) => {
            next[r.feature_key] = {
                primary_model_id: r.primary_model_id || "",
                fallback_model_ids: r.fallback_model_ids || [],
                temperature: r.temperature ?? 0.3,
                max_tokens: r.max_tokens ?? 1200,
                streaming_enabled: Boolean(r.streaming_enabled),
                is_active: Boolean(r.is_active),
            };
        });
        setDraftRoutes(next);
    }, [routes]);

    const activeModels = models.filter((m) => m.is_active);
    const modelOptions = [
        { value: "", label: "Use Provider Default" },
        ...activeModels.map((m) => ({
            value: m.id,
            label: m.model_key,
            sublabel: `${m.provider?.name || "Provider"}${m.display_name ? ` · ${m.display_name}` : ""}`,
        })),
    ];

    const fallbackModelOptions = [
        { value: "", label: "No Fallback" },
        ...activeModels.map((m) => ({
            value: m.id,
            label: m.model_key,
            sublabel: `${m.provider?.name || "Provider"}${m.display_name ? ` · ${m.display_name}` : ""}`,
        })),
    ];

    const getModelLabel = (id) => {
        const found = models.find((m) => Number(m.id) === Number(id));
        return found ? found.model_key : `#${id}`;
    };

    const handlePatchDraft = (featureKey, patch) => {
        setDraftRoutes((prev) => ({
            ...prev,
            [featureKey]: {
                ...(prev[featureKey] || {}),
                ...patch,
            },
        }));
    };

    const handleSaveRow = async (featureKey) => {
        const draft = draftRoutes[featureKey];
        if (!draft) return;
        setSavingKey(featureKey);
        try {
            await onUpdateRoute({
                feature_key: featureKey,
                primary_model_id: draft.primary_model_id ? Number(draft.primary_model_id) : null,
                fallback_model_ids: draft.fallback_model_ids || [],
                temperature: Number(draft.temperature),
                max_tokens: Number(draft.max_tokens),
                streaming_enabled: Boolean(draft.streaming_enabled),
                is_active: Boolean(draft.is_active),
            });
        } finally {
            setSavingKey(null);
        }
    };

    return (
        <Row className="g-3">
            <Col xl={7}>
                <div className="sm-ai-card h-100">
                    <div className="sm-ai-card-head">
                        <div>
                            <h5 className="sm-ai-card-title">
                                <FontAwesomeIcon icon={faRoute} style={{ color: "var(--sm-ai-orange)" }} />
                                Feature-Specific Model Routing
                            </h5>
                            <p className="sm-ai-card-sub">
                                Assign primary models, fallback priorities, temperature, and token budgets per AI capability.
                            </p>
                        </div>
                    </div>

                    {routes.length > 0 ? (
                        <div className="d-flex flex-column gap-2">
                            {routes.map((r) => {
                                const draft = draftRoutes[r.feature_key] || {};
                                const fallbacks = r.fallback_model_ids || [];
                                return (
                                    <div key={r.id} className="sm-ai-provider-row flex-column align-items-stretch gap-2">
                                        <div className="d-flex flex-wrap align-items-center justify-content-between gap-2">
                                            <div>
                                                <span className="fw-semibold" style={{ color: "var(--sm-ai-navy)" }}>
                                                    {r.feature_key}
                                                </span>
                                                {fallbacks.length > 0 && (
                                                    <span className="fs-8 ms-2" style={{ color: "var(--sm-ai-text-muted)" }}>
                                                        Fallback: {fallbacks.map(getModelLabel).join(" → ")}
                                                    </span>
                                                )}
                                            </div>
                                            <div className="d-flex align-items-center gap-2 flex-wrap">
                                                <Form.Check
                                                    type="switch"
                                                    label="Active"
                                                    aria-label={`Enable ${r.feature_key}`}
                                                    checked={Boolean(draft.is_active)}
                                                    onChange={(e) =>
                                                        handlePatchDraft(r.feature_key, {
                                                            is_active: e.target.checked,
                                                        })
                                                    }
                                                />
                                                {VOICE_CAPABILITY_BY_ROUTE[r.feature_key] && onTestVoice && (
                                                    <button
                                                        type="button"
                                                        className="sm-ai-btn sm-ai-btn--outline sm-ai-btn--sm"
                                                        disabled={testingVoiceKey === r.feature_key}
                                                        onClick={async () => {
                                                            const primaryModel = models.find(
                                                                (m) => Number(m.id) === Number(draft.primary_model_id)
                                                            );
                                                            const providerId = primaryModel?.ai_provider_id
                                                                || providers.find((p) => p.is_active && p.api_key_configured)?.id;
                                                            if (!providerId) return;
                                                            setTestingVoiceKey(r.feature_key);
                                                            try {
                                                                await onTestVoice(
                                                                    providerId,
                                                                    VOICE_CAPABILITY_BY_ROUTE[r.feature_key],
                                                                    primaryModel?.id || null
                                                                );
                                                            } finally {
                                                                setTestingVoiceKey(null);
                                                            }
                                                        }}
                                                    >
                                                        <FontAwesomeIcon icon={faBolt} />
                                                        {testingVoiceKey === r.feature_key ? "Testing..." : "Test Voice"}
                                                    </button>
                                                )}
                                                <button
                                                    type="button"
                                                    className="sm-ai-btn sm-ai-btn--outline sm-ai-btn--sm"
                                                    disabled={savingKey === r.feature_key}
                                                    onClick={() => handleSaveRow(r.feature_key)}
                                                >
                                                    <FontAwesomeIcon icon={faSave} />
                                                    {savingKey === r.feature_key ? "Saving..." : "Save"}
                                                </button>
                                            </div>
                                        </div>
                                        <Row className="g-2 align-items-end">
                                            <Col sm={4}>
                                                <label className="sm-ai-field-label">Primary Model</label>
                                                <AiSelect
                                                    size="sm"
                                                    portal
                                                    ariaLabel={`Primary model for ${r.feature_key}`}
                                                    value={draft.primary_model_id ?? ""}
                                                    options={modelOptions}
                                                    onChange={(val) =>
                                                        handlePatchDraft(r.feature_key, { primary_model_id: val })
                                                    }
                                                />
                                            </Col>
                                            <Col sm={4}>
                                                <label className="sm-ai-field-label">Fallback Model</label>
                                                <AiSelect
                                                    size="sm"
                                                    portal
                                                    ariaLabel={`Fallback model for ${r.feature_key}`}
                                                    value={(draft.fallback_model_ids && draft.fallback_model_ids[0]) || ""}
                                                    options={fallbackModelOptions}
                                                    onChange={(val) => {
                                                        const rest = (draft.fallback_model_ids || []).slice(1).filter((id) => Number(id) !== Number(val));
                                                        handlePatchDraft(r.feature_key, {
                                                            fallback_model_ids: val ? [Number(val), ...rest] : rest,
                                                        });
                                                    }}
                                                />
                                            </Col>
                                            <Col xs={6} sm={2}>
                                                <label className="sm-ai-field-label">Temp</label>
                                                <input
                                                    type="number"
                                                    step="0.05"
                                                    min={0}
                                                    max={1}
                                                    aria-label={`Temperature for ${r.feature_key}`}
                                                    className="sm-ai-input sm-ai-input--sm"
                                                    value={draft.temperature ?? 0.3}
                                                    onChange={(e) =>
                                                        handlePatchDraft(r.feature_key, {
                                                            temperature: e.target.value,
                                                        })
                                                    }
                                                />
                                            </Col>
                                            <Col xs={6} sm={2}>
                                                <label className="sm-ai-field-label">Max Tokens</label>
                                                <input
                                                    type="number"
                                                    min={0}
                                                    max={32000}
                                                    aria-label={`Max tokens for ${r.feature_key}`}
                                                    className="sm-ai-input sm-ai-input--sm"
                                                    value={draft.max_tokens ?? 1200}
                                                    onChange={(e) =>
                                                        handlePatchDraft(r.feature_key, {
                                                            max_tokens: e.target.value,
                                                        })
                                                    }
                                                />
                                            </Col>
                                        </Row>
                                    </div>
                                );
                            })}
                        </div>
                    ) : (
                        <div className="sm-ai-empty">
                            <div className="sm-ai-empty-icon"><FontAwesomeIcon icon={faRoute} /></div>
                            <div className="sm-ai-empty-title">No Feature Routes Configured</div>
                            <p className="sm-ai-empty-sub">Routes will populate once AI feature mappings are seeded.</p>
                        </div>
                    )}
                </div>
            </Col>

            <Col xl={5}>
                <div className="sm-ai-card h-100">
                    <div className="sm-ai-card-head">
                        <div>
                            <h5 className="sm-ai-card-title">
                                <FontAwesomeIcon icon={faCogs} style={{ color: "var(--sm-ai-orange)" }} />
                                Global, Voice & Security Defaults
                            </h5>
                            <p className="sm-ai-card-sub">
                                Platform-wide switches, voice limits, retention, and security guardrails.
                            </p>
                        </div>
                    </div>

                    <Form
                        onSubmit={async (e) => {
                            e.preventDefault();
                            setSavingSettings(true);
                            try {
                                await onSaveSettings(e);
                            } finally {
                                setSavingSettings(false);
                            }
                        }}
                    >
                        <div className="sm-ai-section-divider" style={{ marginTop: 0, borderTop: 0, paddingTop: 0 }}>
                            Core Copilot & Response Preferences
                        </div>
                        <div className="sm-ai-switch-row">
                            <div>
                                <span className="sm-ai-switch-label">Enable StockMate AI Copilot Globally</span>
                                <div className="sm-ai-field-help">Master switch for all tenant Copilot endpoints (preserves history).</div>
                            </div>
                            <Form.Check
                                type="switch"
                                aria-label="Enable StockMate AI Copilot Globally"
                                checked={globalSettings.ai_copilot_enabled === "1"}
                                onChange={(e) =>
                                    setGlobalSettings({ ...globalSettings, ai_copilot_enabled: e.target.checked ? "1" : "0" })
                                }
                            />
                        </div>
                        <div className="sm-ai-switch-row mb-2">
                            <div>
                                <span className="sm-ai-switch-label">Enable Real-Time Streaming (SSE)</span>
                                <div className="sm-ai-field-help">Stream incremental tokens to the Copilot drawer as they generate.</div>
                            </div>
                            <Form.Check
                                type="switch"
                                aria-label="Enable Streaming (SSE)"
                                checked={globalSettings.ai_streaming_enabled === "1"}
                                onChange={(e) =>
                                    setGlobalSettings({ ...globalSettings, ai_streaming_enabled: e.target.checked ? "1" : "0" })
                                }
                            />
                        </div>
                        <Row className="g-2 mb-2">
                            <Col sm={6}>
                                <label className="sm-ai-field-label" htmlFor="ai-default-lang">Default Copilot Language</label>
                                <AiSelect
                                    id="ai-default-lang"
                                    size="sm"
                                    value={globalSettings.ai_default_language || "auto"}
                                    options={VOICE_LANG_OPTIONS}
                                    onChange={(val) =>
                                        setGlobalSettings({ ...globalSettings, ai_default_language: val })
                                    }
                                />
                                <div className="sm-ai-field-help">Default text language when a store has no custom override.</div>
                            </Col>
                            <Col sm={6}>
                                <label className="sm-ai-field-label" htmlFor="ai-default-tone">Default Response Tone</label>
                                <AiSelect
                                    id="ai-default-tone"
                                    size="sm"
                                    value={globalSettings.ai_default_tone || "professional"}
                                    options={RESPONSE_TONE_OPTIONS}
                                    onChange={(val) =>
                                        setGlobalSettings({ ...globalSettings, ai_default_tone: val })
                                    }
                                />
                                <div className="sm-ai-field-help">Default style applied unless overridden by the store owner.</div>
                            </Col>
                            <Col xs={4}>
                                <label className="sm-ai-field-label" htmlFor="ai-default-temp">Temperature</label>
                                <input
                                    id="ai-default-temp"
                                    type="number"
                                    step="0.05"
                                    min={0}
                                    max={1}
                                    className="sm-ai-input sm-ai-input--sm"
                                    value={globalSettings.ai_default_temperature ?? "0.3"}
                                    onChange={(e) =>
                                        setGlobalSettings({ ...globalSettings, ai_default_temperature: e.target.value })
                                    }
                                />
                            </Col>
                            <Col xs={4}>
                                <label className="sm-ai-field-label" htmlFor="ai-default-tokens">Max Tokens</label>
                                <input
                                    id="ai-default-tokens"
                                    type="number"
                                    min={64}
                                    max={8192}
                                    className="sm-ai-input sm-ai-input--sm"
                                    value={globalSettings.ai_default_max_tokens ?? "1200"}
                                    onChange={(e) =>
                                        setGlobalSettings({ ...globalSettings, ai_default_max_tokens: e.target.value })
                                    }
                                />
                            </Col>
                            <Col xs={4}>
                                <label className="sm-ai-field-label" htmlFor="ai-default-timeout">Timeout (s)</label>
                                <input
                                    id="ai-default-timeout"
                                    type="number"
                                    min={5}
                                    max={120}
                                    className="sm-ai-input sm-ai-input--sm"
                                    value={globalSettings.ai_default_timeout ?? "30"}
                                    onChange={(e) =>
                                        setGlobalSettings({ ...globalSettings, ai_default_timeout: e.target.value })
                                    }
                                />
                            </Col>
                        </Row>

                        <div className="sm-ai-section-divider">
                            <FontAwesomeIcon icon={faMicrophone} className="me-1" style={{ color: "var(--sm-ai-orange)" }} />
                            Voice AI (STT, TTS & Live Voice)
                        </div>
                        <div className="sm-ai-switch-row">
                            <span className="sm-ai-switch-label">Enable Voice Input & TTS Replies</span>
                            <Form.Check
                                type="switch"
                                aria-label="Enable Voice AI"
                                checked={globalSettings.ai_voice_enabled === "1"}
                                onChange={(e) =>
                                    setGlobalSettings({ ...globalSettings, ai_voice_enabled: e.target.checked ? "1" : "0" })
                                }
                            />
                        </div>
                        <div className="sm-ai-switch-row">
                            <span className="sm-ai-switch-label">Enable Real-Time Live Voice Mode</span>
                            <Form.Check
                                type="switch"
                                aria-label="Enable Live Voice Mode"
                                checked={globalSettings.ai_live_voice_enabled === "1"}
                                onChange={(e) =>
                                    setGlobalSettings({ ...globalSettings, ai_live_voice_enabled: e.target.checked ? "1" : "0" })
                                }
                            />
                        </div>
                        <div className="sm-ai-switch-row">
                            <div>
                                <span className="sm-ai-switch-label">Default Voice Auto-Play</span>
                                <div className="sm-ai-field-help">Automatically speak new replies for stores without a custom setting.</div>
                            </div>
                            <Form.Check
                                type="switch"
                                aria-label="Default Voice Auto-Play"
                                checked={globalSettings.ai_voice_auto_play_default === "1"}
                                onChange={(e) =>
                                    setGlobalSettings({ ...globalSettings, ai_voice_auto_play_default: e.target.checked ? "1" : "0" })
                                }
                            />
                        </div>
                        <Row className="g-2 mb-2 mt-1">
                            <Col sm={6}>
                                <label className="sm-ai-field-label" htmlFor="ai-voice-lang">Default Voice Language</label>
                                <AiSelect
                                    id="ai-voice-lang"
                                    size="sm"
                                    value={globalSettings.ai_voice_default_language || "auto"}
                                    options={VOICE_LANG_OPTIONS}
                                    onChange={(val) =>
                                        setGlobalSettings({ ...globalSettings, ai_voice_default_language: val })
                                    }
                                />
                            </Col>
                            <Col sm={6}>
                                <label className="sm-ai-field-label" htmlFor="ai-voice-preset">Default Voice</label>
                                <AiSelect
                                    id="ai-voice-preset"
                                    size="sm"
                                    value={globalSettings.ai_voice_default_voice || "Kore"}
                                    options={VOICE_PRESET_OPTIONS}
                                    onChange={(val) =>
                                        setGlobalSettings({ ...globalSettings, ai_voice_default_voice: val })
                                    }
                                />
                            </Col>
                            <Col xs={6}>
                                <label className="sm-ai-field-label" htmlFor="ai-voice-speed">Speaking Speed</label>
                                <AiSelect
                                    id="ai-voice-speed"
                                    size="sm"
                                    value={String(globalSettings.ai_voice_speaking_speed || "1.0")}
                                    options={VOICE_SPEED_OPTIONS}
                                    onChange={(val) =>
                                        setGlobalSettings({ ...globalSettings, ai_voice_speaking_speed: val })
                                    }
                                />
                                <div className="sm-ai-field-help">Supported range: 0.5x–2.0x.</div>
                            </Col>
                            <Col xs={6}>
                                <label className="sm-ai-field-label" htmlFor="ai-voice-sec">Max Recording (sec)</label>
                                <input
                                    id="ai-voice-sec"
                                    type="number"
                                    min={5}
                                    max={300}
                                    className="sm-ai-input sm-ai-input--sm"
                                    value={globalSettings.ai_voice_max_seconds || "60"}
                                    onChange={(e) =>
                                        setGlobalSettings({ ...globalSettings, ai_voice_max_seconds: e.target.value })
                                    }
                                />
                                <div className="sm-ai-field-help">5–300 seconds.</div>
                            </Col>
                            <Col xs={6}>
                                <label className="sm-ai-field-label" htmlFor="ai-voice-kb">Max Audio Upload (KB)</label>
                                <input
                                    id="ai-voice-kb"
                                    type="number"
                                    min={256}
                                    max={20480}
                                    className="sm-ai-input sm-ai-input--sm"
                                    value={globalSettings.ai_voice_max_audio_kb || "10240"}
                                    onChange={(e) =>
                                        setGlobalSettings({ ...globalSettings, ai_voice_max_audio_kb: e.target.value })
                                    }
                                />
                                <div className="sm-ai-field-help">256–20,480 KB.</div>
                            </Col>
                            <Col xs={6}>
                                <label className="sm-ai-field-label" htmlFor="ai-voice-tts-chars">Max TTS Chars</label>
                                <input
                                    id="ai-voice-tts-chars"
                                    type="number"
                                    min={100}
                                    max={4000}
                                    className="sm-ai-input sm-ai-input--sm"
                                    value={globalSettings.ai_voice_max_tts_chars || "1500"}
                                    onChange={(e) =>
                                        setGlobalSettings({ ...globalSettings, ai_voice_max_tts_chars: e.target.value })
                                    }
                                />
                                <div className="sm-ai-field-help">100–4,000 characters.</div>
                            </Col>
                            <Col xs={6}>
                                <label className="sm-ai-field-label" htmlFor="ai-voice-live-sec">Max Live Session (sec)</label>
                                <input
                                    id="ai-voice-live-sec"
                                    type="number"
                                    min={30}
                                    max={1800}
                                    className="sm-ai-input sm-ai-input--sm"
                                    value={globalSettings.ai_voice_max_session_seconds || "300"}
                                    onChange={(e) =>
                                        setGlobalSettings({ ...globalSettings, ai_voice_max_session_seconds: e.target.value })
                                    }
                                />
                                <div className="sm-ai-field-help">30–1,800 seconds.</div>
                            </Col>
                            <Col xs={6}>
                                <label className="sm-ai-field-label" htmlFor="ai-voice-conc">Concurrent Live Sessions</label>
                                <input
                                    id="ai-voice-conc"
                                    type="number"
                                    min={1}
                                    max={500}
                                    className="sm-ai-input sm-ai-input--sm"
                                    value={globalSettings.ai_voice_max_concurrent_sessions || "100"}
                                    onChange={(e) =>
                                        setGlobalSettings({ ...globalSettings, ai_voice_max_concurrent_sessions: e.target.value })
                                    }
                                />
                                <div className="sm-ai-field-help">Platform cap (1–500).</div>
                            </Col>
                        </Row>

                        <div className="sm-ai-section-divider">Limits & Retention</div>
                        <Row className="g-2 mb-2">
                            <Col xs={6}>
                                <label className="sm-ai-field-label" htmlFor="ai-sec-retention">Retention (Days)</label>
                                <input
                                    id="ai-sec-retention"
                                    type="number"
                                    min={1}
                                    max={3650}
                                    className="sm-ai-input sm-ai-input--sm"
                                    value={globalSettings.ai_security_retention_days || "90"}
                                    onChange={(e) =>
                                        setGlobalSettings({ ...globalSettings, ai_security_retention_days: e.target.value })
                                    }
                                />
                            </Col>
                            <Col xs={6}>
                                <label className="sm-ai-field-label" htmlFor="ai-sec-rate">Chat Rate Limit (/min)</label>
                                <input
                                    id="ai-sec-rate"
                                    type="number"
                                    min={5}
                                    max={500}
                                    className="sm-ai-input sm-ai-input--sm"
                                    value={globalSettings.ai_security_chat_rate_limit || "20"}
                                    onChange={(e) =>
                                        setGlobalSettings({ ...globalSettings, ai_security_chat_rate_limit: e.target.value })
                                    }
                                />
                            </Col>
                            <Col xs={4}>
                                <label className="sm-ai-field-label" htmlFor="ai-sec-chars">Max Input Chars</label>
                                <input
                                    id="ai-sec-chars"
                                    type="number"
                                    min={200}
                                    max={32000}
                                    className="sm-ai-input sm-ai-input--sm"
                                    value={globalSettings.ai_security_max_input_chars || "4000"}
                                    onChange={(e) =>
                                        setGlobalSettings({ ...globalSettings, ai_security_max_input_chars: e.target.value })
                                    }
                                />
                            </Col>
                            <Col xs={4}>
                                <label className="sm-ai-field-label" htmlFor="ai-sec-hops">Max Tool Hops</label>
                                <input
                                    id="ai-sec-hops"
                                    type="number"
                                    min={1}
                                    max={10}
                                    className="sm-ai-input sm-ai-input--sm"
                                    value={globalSettings.ai_security_max_tool_hops || "5"}
                                    onChange={(e) =>
                                        setGlobalSettings({ ...globalSettings, ai_security_max_tool_hops: e.target.value })
                                    }
                                />
                            </Col>
                            <Col xs={4}>
                                <label className="sm-ai-field-label" htmlFor="ai-sec-ttl">Action TTL (min)</label>
                                <input
                                    id="ai-sec-ttl"
                                    type="number"
                                    min={5}
                                    max={1440}
                                    className="sm-ai-input sm-ai-input--sm"
                                    value={globalSettings.ai_security_action_ttl_minutes || "15"}
                                    onChange={(e) =>
                                        setGlobalSettings({ ...globalSettings, ai_security_action_ttl_minutes: e.target.value })
                                    }
                                />
                            </Col>
                        </Row>
                        <div className="sm-ai-switch-row mb-3">
                            <span className="sm-ai-switch-label">PII & Secret Redaction in Logs</span>
                            <Form.Check
                                type="switch"
                                aria-label="PII & Secret Redaction"
                                checked={globalSettings.ai_security_redaction_enabled === "1"}
                                onChange={(e) =>
                                    setGlobalSettings({ ...globalSettings, ai_security_redaction_enabled: e.target.checked ? "1" : "0" })
                                }
                            />
                        </div>

                        {settingsFeedback?.text && (
                            <div
                                role="status"
                                className={`sm-ai-alert mb-3 ${settingsFeedback.type === "error" ? "sm-ai-alert--error" : "sm-ai-alert--success"}`}
                            >
                                {settingsFeedback.text}
                            </div>
                        )}

                        <div className="d-flex justify-content-between align-items-center gap-2 flex-wrap">
                            <button
                                type="button"
                                className="sm-ai-btn sm-ai-btn--outline sm-ai-btn--sm"
                                disabled={savingSettings}
                                onClick={() => {
                                    setGlobalSettings({ ...globalSettings, ...SAFE_SETTING_DEFAULTS });
                                    setSettingsFeedback?.(null);
                                }}
                            >
                                Reset to Defaults
                            </button>
                            <button type="submit" className="sm-ai-btn sm-ai-btn--primary" disabled={savingSettings}>
                                <FontAwesomeIcon icon={faSave} />
                                {savingSettings ? "Saving..." : "Save Settings"}
                            </button>
                        </div>
                    </Form>
                </div>
            </Col>
        </Row>
    );
};

export default AiRoutingTab;
