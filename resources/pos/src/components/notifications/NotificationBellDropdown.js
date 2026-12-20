import React, { useCallback, useEffect, useRef, useState } from "react";
import { Dropdown, Spinner } from "react-bootstrap";
import { Link, useNavigate } from "react-router-dom";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import { faBell, faCheckDouble, faGear } from "@fortawesome/free-solid-svg-icons";
import apiConfig from "../../config/apiConfig";
import { getFormattedMessage } from "../../shared/sharedMethod";
import "./notifications.css";
import {
    broadcastNotificationSync,
    formatNotificationTime,
    getCategoryMeta,
    getPriorityBadge,
    getSharedUnreadCount,
    setSharedUnreadCount,
} from "./notificationHelpers";

const POLL_INTERVAL_MS = 60000;
const MIN_BACKGROUND_FETCH_INTERVAL_MS = 15000;

const NotificationBellDropdown = () => {
    const navigate = useNavigate();
    const [isOpen, setIsOpen] = useState(false);
    const [unreadCount, setUnreadCount] = useState(() => getSharedUnreadCount());
    const [items, setItems] = useState([]);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState(null);
    const isMountedRef = useRef(true);
    const lastUnreadFetchAtRef = useRef(0);
    const unreadInflightRef = useRef(null);

    const updateUnread = useCallback((count) => {
        const normalized = Math.max(0, Number(count) || 0);
        setUnreadCount(normalized);
        setSharedUnreadCount(normalized);
    }, []);

    const fetchUnreadCount = useCallback(async (force = false) => {
        if (unreadInflightRef.current) {
            return unreadInflightRef.current;
        }
        const now = Date.now();
        if (!force && lastUnreadFetchAtRef.current > 0 && now - lastUnreadFetchAtRef.current < MIN_BACKGROUND_FETCH_INTERVAL_MS) {
            return;
        }
        const requestPromise = (async () => {
            try {
                lastUnreadFetchAtRef.current = Date.now();
                const res = await apiConfig.get("notifications/unread-count");
                if (isMountedRef.current) {
                    updateUnread(res?.data?.data?.unread_count ?? 0);
                }
            } catch {
                // Silent on background poll to avoid toast spam
            } finally {
                unreadInflightRef.current = null;
            }
        })();
        unreadInflightRef.current = requestPromise;
        return requestPromise;
    }, [updateUnread]);

    const fetchRecent = useCallback(async () => {
        setLoading(true);
        setError(null);
        try {
            const res = await apiConfig.get("notifications?per_page=8");
            if (isMountedRef.current) {
                setItems(res?.data?.data?.items || []);
                updateUnread(res?.data?.data?.unread_count ?? 0);
                lastUnreadFetchAtRef.current = Date.now();
            }
        } catch (err) {
            if (isMountedRef.current) {
                setError(err?.response?.data?.message || "Failed to load notifications.");
            }
        } finally {
            if (isMountedRef.current) {
                setLoading(false);
            }
        }
    }, [updateUnread]);

    useEffect(() => {
        isMountedRef.current = true;
        fetchUnreadCount(true);

        const interval = setInterval(() => {
            if (typeof document === "undefined" || document.visibilityState === "visible") {
                fetchUnreadCount(false);
            }
        }, POLL_INTERVAL_MS);

        const handleVisibility = () => {
            if (document.visibilityState === "visible") {
                fetchUnreadCount(false);
            }
        };

        const handleStorage = (e) => {
            if (e.key === "stockmate_notif_sync") {
                try {
                    const parsed = e.newValue ? JSON.parse(e.newValue) : null;
                    if (isMountedRef.current && parsed && typeof parsed.unreadCount === "number") {
                        updateUnread(parsed.unreadCount);
                        return;
                    }
                } catch {
                    // Fallback to background fetch for legacy scalar sync values
                }
                fetchUnreadCount(false);
            }
        };

        const handleLocalSync = (e) => {
            if (isMountedRef.current && typeof e?.detail?.unreadCount === "number") {
                setUnreadCount(e.detail.unreadCount);
            }
        };

        let channel = null;
        if (typeof BroadcastChannel !== "undefined") {
            channel = new BroadcastChannel("stockmate_notifications");
            channel.onmessage = (event) => {
                if (isMountedRef.current && typeof event?.data?.unreadCount === "number") {
                    updateUnread(event.data.unreadCount);
                    return;
                }
                fetchUnreadCount(false);
            };
        }

        document.addEventListener("visibilitychange", handleVisibility);
        window.addEventListener("storage", handleStorage);
        window.addEventListener("stockmate:notifications-sync", handleLocalSync);

        return () => {
            isMountedRef.current = false;
            clearInterval(interval);
            document.removeEventListener("visibilitychange", handleVisibility);
            window.removeEventListener("storage", handleStorage);
            window.removeEventListener("stockmate:notifications-sync", handleLocalSync);
            if (channel) channel.close();
        };
    }, [fetchUnreadCount]);

    const handleToggle = (nextOpen) => {
        setIsOpen(nextOpen);
        if (nextOpen) {
            fetchRecent();
        }
    };

    const handleItemClick = async (notif) => {
        if (!notif.is_read) {
            try {
                const res = await apiConfig.patch(`notifications/${notif.id}/read`);
                const nextUnread = Number(
                    res?.data?.data?.unread_count ?? Math.max(0, unreadCount - 1)
                );
                updateUnread(nextUnread);
                setItems((prev) =>
                    prev.map((n) => (n.id === notif.id ? { ...n, is_read: true } : n))
                );
                broadcastNotificationSync(nextUnread);
            } catch {
                // Non-blocking
            }
        }
        setIsOpen(false);
        if (notif.action_url) {
            navigate(notif.action_url);
        } else {
            navigate("/user/notifications");
        }
    };

    const handleMarkAllRead = async (e) => {
        e.preventDefault();
        e.stopPropagation();
        try {
            await apiConfig.post("notifications/mark-all-read");
            updateUnread(0);
            setItems((prev) => prev.map((n) => ({ ...n, is_read: true })));
            broadcastNotificationSync(0);
        } catch {
            // Ignore
        }
    };

    return (
        <Dropdown align="end" show={isOpen} onToggle={handleToggle}>
            <Dropdown.Toggle
                as="button"
                type="button"
                id="sm-notifications-toggle"
                className="sm-header-icon-btn sm-bell-btn position-relative"
                title="Notifications"
                aria-label={`Notifications${unreadCount > 0 ? ` (${unreadCount} unread)` : ""}`}
            >
                <FontAwesomeIcon icon={faBell} />
                {unreadCount > 0 && (
                    <span
                        className="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger"
                        style={{ fontSize: "0.65rem", padding: "0.25em 0.45em" }}
                        data-testid="notif-unread-badge"
                    >
                        {unreadCount > 99 ? "99+" : unreadCount}
                    </span>
                )}
            </Dropdown.Toggle>

            <Dropdown.Menu className="sm-notif-menu shadow-lg border-0">
                <div className="sm-notif-dropdown-header">
                    <span className="sm-notif-dropdown-title">
                        <span>{getFormattedMessage("notifications.title")}</span>
                        {unreadCount > 0 && (
                            <span className="badge rounded-pill bg-danger">
                                {unreadCount > 99 ? "99+" : unreadCount}
                            </span>
                        )}
                    </span>
                    <div className="sm-notif-dropdown-actions">
                        {unreadCount > 0 && (
                            <button
                                type="button"
                                className="sm-notif-mark-all-btn"
                                onClick={handleMarkAllRead}
                                title="Mark all as read"
                            >
                                <FontAwesomeIcon icon={faCheckDouble} className="me-1" />
                                Mark all read
                            </button>
                        )}
                        <Link
                            to="/user/notification-settings"
                            className="sm-notif-settings-link"
                            title="Notification Settings"
                            aria-label="Notification Settings"
                            onClick={() => setIsOpen(false)}
                        >
                            <FontAwesomeIcon icon={faGear} />
                        </Link>
                    </div>
                </div>

                <div className="sm-notif-dropdown-body">
                    {loading ? (
                        <div className="p-4 text-center text-muted">
                            <Spinner animation="border" size="sm" className="me-2" />
                            Loading notifications...
                        </div>
                    ) : error ? (
                        <div className="p-3 text-center">
                            <div className="text-danger fs-7 mb-2">{error}</div>
                            <button
                                type="button"
                                className="btn btn-sm btn-outline-primary"
                                onClick={fetchRecent}
                            >
                                Retry
                            </button>
                        </div>
                    ) : items.length === 0 ? (
                        <div className="p-4 text-center text-muted fs-7">
                            You&apos;re all caught up. No notifications yet.
                        </div>
                    ) : (
                        items.map((notif) => {
                            const catMeta = getCategoryMeta(notif.category);
                            const priMeta = getPriorityBadge(notif.priority);
                            return (
                                <button
                                    key={notif.id}
                                    type="button"
                                    onClick={() => handleItemClick(notif)}
                                    className={`sm-notif-dropdown-item ${
                                        !notif.is_read ? "is-unread" : ""
                                    }`}
                                >
                                    <span
                                        className="sm-notif-item-icon"
                                        style={{
                                            backgroundColor: catMeta.bg,
                                            color: catMeta.color,
                                        }}
                                    >
                                        <FontAwesomeIcon icon={catMeta.icon} />
                                    </span>
                                    <div className="sm-notif-item-content">
                                        <div className="sm-notif-item-title-row">
                                            <span
                                                className={`sm-notif-item-title ${
                                                    !notif.is_read ? "fw-bold" : "fw-semibold"
                                                }`}
                                            >
                                                {notif.title}
                                            </span>
                                            {notif.priority && notif.priority !== "normal" && (
                                                <span
                                                    className={`badge flex-shrink-0 ${priMeta.className}`}
                                                    style={{ fontSize: "0.65rem" }}
                                                >
                                                    {priMeta.label}
                                                </span>
                                            )}
                                            {!notif.is_read && (
                                                <span
                                                    className="sm-notif-unread-dot"
                                                    aria-label="Unread"
                                                />
                                            )}
                                        </div>
                                        <div className="sm-notif-item-desc">{notif.message}</div>
                                        <div className="sm-notif-item-meta">
                                            <span>{formatNotificationTime(notif.created_at)}</span>
                                        </div>
                                    </div>
                                </button>
                            );
                        })
                    )}
                </div>

                <div className="sm-notif-dropdown-footer">
                    <Link
                        to="/user/notifications"
                        className="btn btn-sm sm-notif-view-all-btn"
                        onClick={() => setIsOpen(false)}
                    >
                        View All Notifications
                    </Link>
                </div>
            </Dropdown.Menu>
        </Dropdown>
    );
};

export default NotificationBellDropdown;
