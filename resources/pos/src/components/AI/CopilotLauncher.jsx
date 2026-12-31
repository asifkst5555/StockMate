import React, { useEffect, useRef, useState } from "react";

const MASCOT_LOTTIE_URL = "/images/ai/surma-robot-mascot.json?v=stockmate-orange";
const MASCOT_STATIC_URL = "/images/ai/stockmate-robot-static.png";

let cachedMascotPromise = null;

const loadMascotAnimationData = () => {
    if (typeof fetch !== "function") {
        return Promise.reject(new Error("Fetch API unavailable"));
    }
    if (!cachedMascotPromise) {
        cachedMascotPromise = fetch(MASCOT_LOTTIE_URL, { credentials: "same-origin" })
            .then((res) => {
                if (!res.ok) {
                    throw new Error(`Failed to load mascot asset (${res.status})`);
                }
                return res.json();
            })
            .catch((err) => {
                cachedMascotPromise = null;
                throw err;
            });
    }
    return cachedMascotPromise;
};

const CopilotLauncher = ({
    isOpen,
    isOnline,
    aiState = "idle",
    onToggle,
    showBubble,
    onBubbleClick,
}) => {
    const lottieRef = useRef(null);
    const animInstanceRef = useRef(null);
    const [bouncing, setBouncing] = useState(false);
    const [lottieReady, setLottieReady] = useState(false);
    const [prefersReducedMotion, setPrefersReducedMotion] = useState(() => {
        if (typeof window === "undefined" || !window.matchMedia) return false;
        return window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    });

    useEffect(() => {
        if (typeof window === "undefined" || !window.matchMedia) return undefined;
        const mq = window.matchMedia("(prefers-reduced-motion: reduce)");
        setPrefersReducedMotion(mq.matches);

        const onChange = (e) => setPrefersReducedMotion(e.matches);
        if (mq.addEventListener) {
            mq.addEventListener("change", onChange);
            return () => mq.removeEventListener("change", onChange);
        }
        if (mq.addListener) {
            mq.addListener(onChange);
            return () => mq.removeListener(onChange);
        }
        return undefined;
    }, []);

    useEffect(() => {
        let mounted = true;
        const container = lottieRef.current;

        if (!container || prefersReducedMotion) {
            setLottieReady(false);
            return undefined;
        }

        Promise.all([import("lottie-web"), loadMascotAnimationData()])
            .then(([mod, animationData]) => {
                if (!mounted || !lottieRef.current) return;
                const lottie = mod.default || mod;
                animInstanceRef.current = lottie.loadAnimation({
                    container: lottieRef.current,
                    renderer: "svg",
                    loop: true,
                    autoplay: !document.hidden,
                    animationData,
                    rendererSettings: {
                        preserveAspectRatio: "xMidYMid meet",
                        progressiveLoad: true,
                        hideOnTransparentPlay: true,
                    },
                });
                setLottieReady(true);
            })
            .catch(() => {
                if (mounted) setLottieReady(false);
            });

        const handleVisibility = () => {
            if (!animInstanceRef.current) return;
            if (document.hidden) {
                animInstanceRef.current.pause();
            } else {
                animInstanceRef.current.play();
            }
        };

        document.addEventListener("visibilitychange", handleVisibility);

        return () => {
            mounted = false;
            document.removeEventListener("visibilitychange", handleVisibility);
            if (animInstanceRef.current) {
                animInstanceRef.current.destroy();
                animInstanceRef.current = null;
            }
            setLottieReady(false);
        };
    }, [prefersReducedMotion]);

    useEffect(() => {
        const anim = animInstanceRef.current;
        if (!anim || typeof anim.setSpeed !== "function") return;
        if (aiState === "thinking") {
            anim.setSpeed(1.25);
        } else if (aiState === "speaking") {
            anim.setSpeed(1.15);
        } else {
            anim.setSpeed(1);
        }
    }, [aiState, lottieReady]);

    const handleClick = (e) => {
        e.stopPropagation();
        if (!prefersReducedMotion) {
            setBouncing(true);
            setTimeout(() => setBouncing(false), 380);
        }
        onToggle();
    };

    const isThinking = aiState === "thinking";
    const isSpeaking = aiState === "speaking";

    const wrapClassNames = [
        "sm-copilot-launcher-wrap",
        bouncing ? "is-clicked" : "",
        isOpen ? "is-open" : "",
        isThinking ? "is-thinking" : "",
        isSpeaking ? "is-speaking" : "",
    ]
        .filter(Boolean)
        .join(" ");

    return (
        <>
            {!isOpen && showBubble && (
                <div
                    className="sm-copilot-bubble is-visible"
                    role="button"
                    tabIndex={0}
                    onClick={(e) => {
                        e.stopPropagation();
                        onBubbleClick();
                    }}
                    onKeyDown={(e) => {
                        if (e.key === "Enter" || e.key === " ") {
                            e.preventDefault();
                            onBubbleClick();
                        }
                    }}
                >
                    <div className="sm-copilot-bubble-header">
                        <span className="sm-copilot-bubble-spark" aria-hidden="true" />
                        <span className="sm-copilot-bubble-title">StockMate AI Copilot</span>
                    </div>
                    <div className="sm-copilot-bubble-body">
                        Ask about sales, stock, profit or reports
                    </div>
                </div>
            )}

            <div className={wrapClassNames}>
                {isThinking && (
                    <span className="sm-copilot-state-badge is-thinking" aria-hidden="true">
                        <span className="sm-copilot-mini-dots">
                            <span />
                            <span />
                            <span />
                        </span>
                    </span>
                )}

                {isSpeaking && (
                    <span className="sm-copilot-state-badge is-speaking" aria-hidden="true">
                        <span className="sm-copilot-waveform">
                            <span />
                            <span />
                            <span />
                            <span />
                        </span>
                    </span>
                )}

                <button
                    type="button"
                    className="sm-copilot-launcher"
                    aria-expanded={isOpen}
                    aria-controls="sm-copilot-panel"
                    aria-label={
                        isOpen
                            ? "Close StockMate AI Assistant"
                            : "Open StockMate AI Assistant"
                    }
                    onClick={handleClick}
                >
                    {!prefersReducedMotion && (
                        <div
                            ref={lottieRef}
                            className={`sm-copilot-lottie ${lottieReady ? "is-ready" : ""}`}
                            aria-hidden="true"
                        />
                    )}
                    {(!lottieReady || prefersReducedMotion) && (
                        <img
                            src={MASCOT_STATIC_URL}
                            alt=""
                            className="sm-copilot-robot-img"
                            draggable={false}
                            aria-hidden="true"
                        />
                    )}
                </button>
            </div>
        </>
    );
};

export default CopilotLauncher;
