import React, { useCallback, useEffect, useState } from "react";
import { Link, useNavigate } from "react-router-dom";
import { Button, Card, Form, Spinner } from "react-bootstrap-v5";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import {
    faCheck,
    faCheckDouble,
    faGear,
    faSearch,
    faTrash,
} from "@fortawesome/free-solid-svg-icons";
import MasterLayout from "../MasterLayout";
import TabTitle from "../../shared/tab-title/TabTitle";
import { getFormattedMessage, placeholderText } from "../../shared/sharedMethod";
import apiConfig from "../../config/apiConfig";
import { useInteraction } from "../../shared/interaction/InteractionProvider";
import ThemedSelect from "../../shared/select/ThemedSelect";
import "./notifications.css";
import {
    NOTIFICATION_CATEGORIES,
    broadcastNotificationSync,
    formatNotificationTime,
    getCategoryMeta,
    getPriorityBadge,
    setSharedUnreadCount,
} from "./notificationHelpers";

const NotificationsPage = () => {
    const navigate = useNavigate();
    const { confirmAction, showNotification } = useInteraction();

    const [items, setItems] = useState([]);
    const [unreadCount, setUnreadCount] = useState(0);
    const [pagination, setPagination] = useState({ current_page: 1, last_page: 1, total: 0 });
    const [statusFilter, setStatusFilter] = useState("all");
    const [categoryFilter, setCategoryFilter] = useState("all");
    const [searchQuery, setSearchQuery] = useState("");
    const [page, setPage] = useState(1);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState(null);

    const loadNotifications = useCallback(async () => {
        setLoading(true);
        setError(null);
        try {
            const params = new URLSearchParams({
                page: String(page),
                per_page: "15",
                status: statusFilter,
                category: categoryFilter,
            });
            if (searchQuery.trim()) {
                params.set("search", searchQuery.trim());
            }
            const res = await apiConfig.get(`notifications?${params.toString()}`);
            const data = res?.data?.data || {};
            setItems(data.items || []);
            const nextUnread = Number(data.unread_count ?? 0);
            setUnreadCount(nextUnread);
            setSharedUnreadCount(nextUnread);
            setPagination(data.pagination || { current_page: 1, last_page: 1, total: 0 });
        } catch (err) {
            setError(err?.response?.data?.message || "Failed to load notifications.");
        } finally {
            setLoading(false);
        }
    }, [page, statusFilter, categoryFilter, searchQuery]);

    useEffect(() => {
        loadNotifications();
    }, [loadNotifications]);

    const handleMarkAsRead = async (notif) => {
        try {
            const res = await apiConfig.patch(`notifications/${notif.id}/read`);
            const nextUnread = Number(res?.data?.data?.unread_count ?? 0);
            setUnreadCount(nextUnread);
            setItems((prev) =>
                prev.map((n) => (n.id === notif.id ? { ...n, is_read: true } : n))
            );
            broadcastNotificationSync(nextUnread);
        } catch (err) {
            showNotification({
                type: "error",
                message: err?.response?.data?.message || "Failed to mark notification as read.",
            });
        }
    };

    const handleMarkAllRead = async () => {
        try {
            await apiConfig.post("notifications/mark-all-read");
            setUnreadCount(0);
            setItems((prev) => prev.map((n) => ({ ...n, is_read: true })));
            broadcastNotificationSync(0);
            showNotification({ type: "success", message: "All notifications marked as read." });
        } catch (err) {
            showNotification({
                type: "error",
                message: err?.response?.data?.message || "Failed to mark all as read.",
            });
        }
    };

    const handleDeleteOne = async (notifId) => {
        try {
            const res = await apiConfig.delete(`notifications/${notifId}`);
            const nextUnread = Number(res?.data?.data?.unread_count ?? 0);
            setUnreadCount(nextUnread);
            setItems((prev) => prev.filter((n) => n.id !== notifId));
            broadcastNotificationSync(nextUnread);
            showNotification({ type: "success", message: "Notification deleted." });
        } catch (err) {
            showNotification({
                type: "error",
                message: err?.response?.data?.message || "Failed to delete notification.",
            });
        }
    };

    const handleClearAll = async () => {
        await confirmAction({
            title: "Clear All Notifications?",
            message: "This will permanently remove all notifications from your Notification Center.",
            variant: "danger",
            confirmText: "Yes, Clear All",
            cancelText: "Cancel",
            onConfirm: async () => {
                await apiConfig.delete("notifications");
                setItems([]);
                setUnreadCount(0);
                setPagination({ current_page: 1, last_page: 1, total: 0 });
                broadcastNotificationSync(0);
                showNotification({ type: "success", message: "All notifications cleared." });
            },
        });
    };

    return (
        <MasterLayout>
            <TabTitle title={placeholderText("notifications.title")} />
            <div className="container-fluid py-3">
                <div className="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
                    <div>
                        <h3 className="fw-bold mb-1">
                            Notification Center{" "}
                            {unreadCount > 0 && (
                                <span className="badge bg-danger ms-2">{unreadCount} Unread</span>
                            )}
                        </h3>
                        <p className="text-muted mb-0 fs-7">
                            Stay informed about sales, inventory alerts, backups, and security updates.
                        </p>
                    </div>
                    <div className="d-flex flex-wrap gap-2">
                        <Button
                            variant="outline-primary"
                            size="sm"
                            disabled={unreadCount === 0}
                            onClick={handleMarkAllRead}
                        >
                            <FontAwesomeIcon icon={faCheckDouble} className="me-1" />
                            Mark All Read
                        </Button>
                        <Button
                            variant="outline-danger"
                            size="sm"
                            disabled={items.length === 0}
                            onClick={handleClearAll}
                        >
                            <FontAwesomeIcon icon={faTrash} className="me-1" />
                            Clear All
                        </Button>
                        <Link to="/user/notification-settings" className="btn btn-light btn-sm border">
                            <FontAwesomeIcon icon={faGear} className="me-1" />
                            Preferences
                        </Link>
                    </div>
                </div>

                <Card className="mb-4 shadow-sm border-0">
                    <Card.Body className="py-3">
                        <div className="row g-2 align-items-center">
                            <div className="col-12 col-md-4">
                                <div className="btn-group w-100" role="group" aria-label="Status filter">
                                    {["all", "unread", "read"].map((st) => (
                                        <button
                                            key={st}
                                            type="button"
                                            className={`btn btn-sm ${
                                                statusFilter === st ? "btn-primary" : "btn-outline-secondary"
                                            }`}
                                            onClick={() => {
                                                setStatusFilter(st);
                                                setPage(1);
                                            }}
                                        >
                                            {st.charAt(0).toUpperCase() + st.slice(1)}
                                        </button>
                                    ))}
                                </div>
                            </div>
                            <div className="col-12 col-md-4">
                                <ThemedSelect
                                    size="sm"
                                    ariaLabel="Category filter"
                                    value={categoryFilter}
                                    onChange={(val) => {
                                        setCategoryFilter(val);
                                        setPage(1);
                                    }}
                                    options={NOTIFICATION_CATEGORIES.map((c) => ({
                                        value: c.key,
                                        label: c.label,
                                    }))}
                                />
                            </div>
                            <div className="col-12 col-md-4">
                                <div className="input-group input-group-sm">
                                    <span className="input-group-text bg-white">
                                        <FontAwesomeIcon icon={faSearch} className="text-muted" />
                                    </span>
                                    <Form.Control
                                        type="search"
                                        placeholder="Search notifications..."
                                        value={searchQuery}
                                        onChange={(e) => {
                                            setSearchQuery(e.target.value);
                                            setPage(1);
                                        }}
                                    />
                                </div>
                            </div>
                        </div>
                    </Card.Body>
                </Card>

                {loading ? (
                    <Card className="shadow-sm border-0">
                        <Card.Body className="p-5 text-center text-muted">
                            <Spinner animation="border" className="me-2" />
                            Loading notifications...
                        </Card.Body>
                    </Card>
                ) : error ? (
                    <Card className="shadow-sm border-0">
                        <Card.Body className="p-4 text-center">
                            <p className="text-danger mb-2">{error}</p>
                            <Button size="sm" variant="primary" onClick={loadNotifications}>
                                Retry
                            </Button>
                        </Card.Body>
                    </Card>
                ) : items.length === 0 ? (
                    <Card className="shadow-sm border-0">
                        <Card.Body className="p-5 text-center text-muted">
                            No notifications match the selected filters.
                        </Card.Body>
                    </Card>
                ) : (
                    <div className="d-flex flex-column gap-2">
                        {items.map((notif) => {
                            const catMeta = getCategoryMeta(notif.category);
                            const priMeta = getPriorityBadge(notif.priority);
                            return (
                                <Card
                                    key={notif.id}
                                    className="shadow-sm border-0 sm-notif-center-card"
                                    style={{
                                        borderLeft: !notif.is_read ? "4px solid #ea580c" : "4px solid transparent",
                                        backgroundColor: !notif.is_read ? "#fffaf5" : "#ffffff",
                                    }}
                                >
                                    <Card.Body className="py-3 px-3 d-flex flex-wrap flex-sm-nowrap justify-content-between align-items-start gap-3">
                                        <div className="d-flex align-items-start gap-3 sm-notif-center-content">
                                            <span
                                                className="rounded-circle d-inline-flex align-items-center justify-content-center flex-shrink-0"
                                                style={{
                                                    width: 42,
                                                    height: 42,
                                                    backgroundColor: catMeta.bg,
                                                    color: catMeta.color,
                                                }}
                                            >
                                                <FontAwesomeIcon icon={catMeta.icon} />
                                            </span>
                                            <div className="sm-notif-center-content">
                                                <div className="d-flex flex-wrap align-items-center gap-2 mb-1">
                                                    <span className="fw-bold text-gray-900 sm-notif-center-title">{notif.title}</span>
                                                    <span className={`badge ${priMeta.className}`}>{priMeta.label}</span>
                                                    <span className="badge bg-light text-dark border text-capitalize">
                                                        {notif.category || "system"}
                                                    </span>
                                                    {!notif.is_read && (
                                                        <span className="badge bg-warning text-dark">Unread</span>
                                                    )}
                                                </div>
                                                <p className="text-gray-700 mb-1 fs-7 sm-notif-center-message">{notif.message}</p>
                                                <div className="text-muted fs-8">
                                                    {formatNotificationTime(notif.created_at)}
                                                    {notif.action_url && (
                                                        <button
                                                            type="button"
                                                            className="btn btn-link btn-sm p-0 ms-3 text-decoration-none"
                                                            onClick={() => navigate(notif.action_url)}
                                                        >
                                                            View Record →
                                                        </button>
                                                    )}
                                                </div>
                                            </div>
                                        </div>

                                        <div className="d-flex align-items-center gap-2">
                                            {!notif.is_read && (
                                                <Button
                                                    variant="outline-success"
                                                    size="sm"
                                                    onClick={() => handleMarkAsRead(notif)}
                                                    title="Mark as read"
                                                >
                                                    <FontAwesomeIcon icon={faCheck} />
                                                </Button>
                                            )}
                                            <Button
                                                variant="outline-danger"
                                                size="sm"
                                                onClick={() => handleDeleteOne(notif.id)}
                                                title="Delete notification"
                                            >
                                                <FontAwesomeIcon icon={faTrash} />
                                            </Button>
                                        </div>
                                    </Card.Body>
                                </Card>
                            );
                        })}
                    </div>
                )}

                {pagination.last_page > 1 && (
                    <div className="d-flex justify-content-between align-items-center mt-3">
                        <span className="text-muted fs-8">
                            Page {pagination.current_page} of {pagination.last_page} ({pagination.total} total)
                        </span>
                        <div className="d-flex gap-2">
                            <Button
                                size="sm"
                                variant="outline-secondary"
                                disabled={pagination.current_page <= 1}
                                onClick={() => setPage((p) => Math.max(1, p - 1))}
                            >
                                Previous
                            </Button>
                            <Button
                                size="sm"
                                variant="outline-secondary"
                                disabled={pagination.current_page >= pagination.last_page}
                                onClick={() => setPage((p) => p + 1)}
                            >
                                Next
                            </Button>
                        </div>
                    </div>
                )}
            </div>
        </MasterLayout>
    );
};

export default NotificationsPage;
