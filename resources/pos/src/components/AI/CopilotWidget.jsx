import React, { useEffect, useState } from "react";
import { useSelector } from "react-redux";
import { useLocation } from "react-router-dom";
import CopilotLauncher from "./CopilotLauncher";
import CopilotDrawer from "./CopilotDrawer";
import { ROLES } from "../../constants";
import "./copilot.css";

const CopilotWidget = () => {
    const location = useLocation();
    const { allConfigData, config, loginUser } = useSelector((state) => state);
    const [isOpen, setIsOpen] = useState(false);
    const [aiState, setAiState] = useState("idle");
    const [isOnline, setIsOnline] = useState(
        typeof navigator !== "undefined" ? navigator.onLine : true
    );
    const [showBubble, setShowBubble] = useState(false);

    const isSuperAdmin =
        loginUser?.roles === ROLES.SUPER_ADMIN ||
        allConfigData?.is_super_admin === true;
    const aiAccess = allConfigData?.ai_access || null;
    const isCopilotEnabled =
        isSuperAdmin ||
        (allConfigData?.entitlements?.ai_copilot === true &&
            (aiAccess ? aiAccess.copilot_enabled !== false : true));
    const canUseVoice =
        isSuperAdmin ||
        (allConfigData?.entitlements?.ai_voice === true &&
            (aiAccess ? aiAccess.voice_enabled !== false : true));
    const canUseCustomInstructions =
        isSuperAdmin ||
        (allConfigData?.entitlements?.ai_custom_instructions === true &&
            (aiAccess ? aiAccess.custom_instructions_enabled !== false : true));
    const permissions = Array.isArray(config)
        ? config
        : allConfigData?.permissions || [];
    const canEditStoreSettings =
        aiAccess && typeof aiAccess.can_edit_store_settings === "boolean"
            ? aiAccess.can_edit_store_settings
            : (isSuperAdmin ||
                loginUser?.roles === ROLES.ADMIN ||
                allConfigData?.is_account_owner === true ||
                permissions.includes("manage_setting") ||
                permissions.includes("edit_setting"));
    const canManageUserAccess =
        aiAccess && typeof aiAccess.can_manage_user_access === "boolean"
            ? aiAccess.can_manage_user_access
            : (isSuperAdmin ||
                loginUser?.roles === ROLES.ADMIN ||
                allConfigData?.is_account_owner === true ||
                permissions.includes("manage_users") ||
                permissions.includes("edit_users") ||
                permissions.includes("manage_roles") ||
                permissions.includes("edit_roles") ||
                permissions.includes("manage_setting"));
    const allowedCapabilities = Array.isArray(aiAccess?.allowed_capabilities)
        ? aiAccess.allowed_capabilities
        : null;

    useEffect(() => {
        const onOnline = () => setIsOnline(true);
        const onOffline = () => setIsOnline(false);
        window.addEventListener("online", onOnline);
        window.addEventListener("offline", onOffline);
        return () => {
            window.removeEventListener("online", onOnline);
            window.removeEventListener("offline", onOffline);
        };
    }, []);

    useEffect(() => {
        if (!isCopilotEnabled || isOpen) {
            setShowBubble(false);
            return undefined;
        }
        const timer = setTimeout(() => setShowBubble(true), 4000);
        const hideTimer = setTimeout(() => setShowBubble(false), 10000);
        return () => {
            clearTimeout(timer);
            clearTimeout(hideTimer);
        };
    }, [isCopilotEnabled, isOpen]);

    useEffect(() => {
        const onKeyDown = (e) => {
            if (e.key === "Escape" && isOpen) {
                setIsOpen(false);
            }
        };
        document.addEventListener("keydown", onKeyDown);
        return () => document.removeEventListener("keydown", onKeyDown);
    }, [isOpen]);

    if (!isCopilotEnabled) {
        return null;
    }

    const effectiveAiState = isOpen ? aiState : "idle";

    return (
        <div className="sm-copilot-root">
            <CopilotLauncher
                isOpen={isOpen}
                isOnline={isOnline}
                aiState={effectiveAiState}
                showBubble={showBubble}
                onBubbleClick={() => {
                    setShowBubble(false);
                    setIsOpen(true);
                }}
                onToggle={() => setIsOpen((prev) => !prev)}
            />
            <CopilotDrawer
                isOpen={isOpen}
                isOnline={isOnline}
                currentPath={location.pathname}
                canUseVoice={canUseVoice}
                canEditStoreSettings={canEditStoreSettings}
                canUseCustomInstructions={canUseCustomInstructions}
                canManageUserAccess={canManageUserAccess}
                allowedCapabilities={allowedCapabilities}
                onStateChange={setAiState}
                onClose={() => setIsOpen(false)}
            />
        </div>
    );
};

export default CopilotWidget;
