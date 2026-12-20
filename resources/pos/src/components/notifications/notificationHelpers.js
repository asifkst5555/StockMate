import {
    faBell,
    faBoxesStacked,
    faCartShopping,
    faCoins,
    faCreditCard,
    faDatabase,
    faFileImport,
    faGear,
    faShoppingBag,
    faUsers,
    faUserTag,
} from "@fortawesome/free-solid-svg-icons";
import moment from "moment";

export const NOTIFICATION_CATEGORIES = [
    { key: "all", label: "All Categories" },
    { key: "sales", label: "Sales & POS" },
    { key: "inventory", label: "Inventory" },
    { key: "purchases", label: "Purchases" },
    { key: "customers", label: "Customers" },
    { key: "finance", label: "Finance" },
    { key: "users", label: "Users & Security" },
    { key: "imports", label: "Imports & Exports" },
    { key: "backup", label: "Backups" },
    { key: "subscription", label: "Subscription" },
    { key: "system", label: "System" },
];

export const CATEGORY_ICON_MAP = {
    sales: { icon: faCartShopping, color: "#ea580c", bg: "#ffedd5" },
    inventory: { icon: faBoxesStacked, color: "#d97706", bg: "#fef3c7" },
    purchases: { icon: faShoppingBag, color: "#ea580c", bg: "#ffedd5" },
    customers: { icon: faUserTag, color: "#0f172a", bg: "#f1f5f9" },
    finance: { icon: faCoins, color: "#16a34a", bg: "#dcfce7" },
    users: { icon: faUsers, color: "#c2410c", bg: "#fff7ed" },
    imports: { icon: faFileImport, color: "#334155", bg: "#f1f5f9" },
    backup: { icon: faDatabase, color: "#475569", bg: "#f1f5f9" },
    subscription: { icon: faCreditCard, color: "#db2777", bg: "#fce7f3" },
    system: { icon: faGear, color: "#4b5563", bg: "#f3f4f6" },
};

export function getCategoryMeta(category) {
    return CATEGORY_ICON_MAP[category] || { icon: faBell, color: "#4b5563", bg: "#f3f4f6" };
}

export function getPriorityBadge(priority) {
    switch (priority) {
        case "critical":
            return { label: "Critical", className: "bg-danger text-white" };
        case "high":
            return { label: "High", className: "bg-warning text-dark" };
        case "low":
            return { label: "Low", className: "bg-light text-muted border" };
        default:
            return { label: "Normal", className: "bg-light-primary text-primary" };
    }
}

export function formatNotificationTime(isoDate) {
    if (!isoDate) return "";
    const m = moment(isoDate);
    if (!m.isValid()) return "";
    return m.fromNow();
}

let sharedUnreadCount = 0;
const unreadListeners = new Set();

export function getSharedUnreadCount() {
    return sharedUnreadCount;
}

export function setSharedUnreadCount(count) {
    const normalized = Math.max(0, Number(count) || 0);
    sharedUnreadCount = normalized;
    unreadListeners.forEach((listener) => {
        try {
            listener(normalized);
        } catch {
            // Ignore listener errors
        }
    });
}

export function subscribeUnreadCount(listener) {
    if (typeof listener !== "function") {
        return () => {};
    }
    unreadListeners.add(listener);
    listener(sharedUnreadCount);
    return () => {
        unreadListeners.delete(listener);
    };
}

export function broadcastNotificationSync(unreadCount) {
    if (typeof unreadCount === "number" && !Number.isNaN(unreadCount)) {
        setSharedUnreadCount(unreadCount);
    }
    try {
        if (typeof window !== "undefined" && typeof CustomEvent !== "undefined") {
            window.dispatchEvent(
                new CustomEvent("stockmate:notifications-sync", {
                    detail: { unreadCount: sharedUnreadCount },
                })
            );
        }
        if (typeof BroadcastChannel !== "undefined") {
            const ch = new BroadcastChannel("stockmate_notifications");
            ch.postMessage({ type: "sync", unreadCount: sharedUnreadCount, ts: Date.now() });
            ch.close();
        }
        localStorage.setItem(
            "stockmate_notif_sync",
            JSON.stringify({ unreadCount: sharedUnreadCount, ts: Date.now() })
        );
    } catch {
        // Ignore storage/channel errors in restricted environments
    }
}
