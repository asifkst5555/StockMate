import React, { useMemo, useState } from "react";
import { Col, Modal, Row } from "react-bootstrap-v5";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import {
    faCheckCircle,
    faClipboardList,
    faEdit,
    faLock,
    faSearch,
    faShieldHalved,
    faUsers,
    faUserShield,
} from "@fortawesome/free-solid-svg-icons";
import AiSelect from "../../../AI/AiSelect";

const RISK_BADGE_MAP = {
    READ_ONLY: { cls: "sm-ai-badge--green", label: "READ_ONLY" },
    DRAFT: { cls: "sm-ai-badge--blue", label: "DRAFT" },
    CONFIRMATION_REQUIRED: { cls: "sm-ai-badge--orange", label: "CONFIRMATION_REQUIRED" },
    HIGH_RISK: { cls: "sm-ai-badge--red", label: "HIGH_RISK" },
};

const REPORT_LABELS = {
    sales: "Sales Reports",
    profit_loss: "Profit & Loss",
    expenses: "Expense Reports",
    inventory: "Inventory & Valuation",
    customers_suppliers: "Customers & Suppliers",
    shifts: "POS Shifts",
};

const triStateOptions = (inheritLabel) => [
    { value: "inherit", label: inheritLabel },
    { value: "allow", label: "Allow (Within Plan)" },
    { value: "deny", label: "Restrict / Disable" },
];

const fromTriState = (val) => (val === "allow" ? true : val === "deny" ? false : null);
const toTriState = (val) => (val === true ? "allow" : val === false ? "deny" : "inherit");

const AiPermissionsTab = ({
    permissionsData,
    onSaveRolePermissions,
    onSaveUserAccess,
}) => {
    const roles = permissionsData?.roles || [];
    const capabilities = permissionsData?.capabilities || {};
    const tools = permissionsData?.tools || [];
    const permissions = permissionsData?.permissions || [];
    const reportKeys = permissionsData?.report_keys || Object.keys(REPORT_LABELS);
    const users = permissionsData?.users || [];
    const auditLogs = permissionsData?.audit_logs || [];

    const [permSearch, setPermSearch] = useState("");
    const [capFilter, setCapFilter] = useState("");
    const [userSearch, setUserSearch] = useState("");

    const [editingRole, setEditingRole] = useState(null);
    const [rolePermSelection, setRolePermSelection] = useState([]);
    const [rolePermSearch, setRolePermSearch] = useState("");
    const [roleSaving, setRoleSaving] = useState(false);
    const [roleFeedback, setRoleFeedback] = useState(null);

    const [selectedUserId, setSelectedUserId] = useState("");
    const [userPolicyForm, setUserPolicyForm] = useState(null);
    const [userSaving, setUserSaving] = useState(false);
    const [userFeedback, setUserFeedback] = useState(null);

    const capabilityEntries = useMemo(() => Object.entries(capabilities), [capabilities]);

    const capabilityOptions = useMemo(
        () => [
            { value: "", label: "All Capabilities" },
            ...capabilityEntries.map(([key, meta]) => ({
                value: key,
                label: `${meta.label}`,
            })),
        ],
        [capabilityEntries]
    );

    const filteredPermissions = useMemo(() => {
        const q = permSearch.trim().toLowerCase();
        return permissions.filter((p) => {
            if (capFilter && !(p.capability_keys || []).includes(capFilter)) {
                return false;
            }
            if (!q) return true;
            return (
                String(p.name || "").toLowerCase().includes(q) ||
                String(p.display_name || "").toLowerCase().includes(q) ||
                String(p.description || "").toLowerCase().includes(q) ||
                String(p.category || "").toLowerCase().includes(q)
            );
        });
    }, [permissions, permSearch, capFilter]);

    const filteredUsers = useMemo(() => {
        const q = userSearch.trim().toLowerCase();
        if (!q) return users;
        return users.filter(
            (u) =>
                String(u.name || "").toLowerCase().includes(q) ||
                String(u.email || "").toLowerCase().includes(q) ||
                String(u.role_name || "").toLowerCase().includes(q) ||
                String(u.store_name || "").toLowerCase().includes(q)
        );
    }, [users, userSearch]);

    const selectedUser = useMemo(
        () => users.find((u) => String(u.id) === String(selectedUserId)) || filteredUsers[0] || null,
        [users, filteredUsers, selectedUserId]
    );

    const openUserEditor = (u) => {
        if (!u) return;
        setSelectedUserId(String(u.id));
        setUserFeedback(null);
        const pol = u.policy || {};
        setUserPolicyForm({
            copilot_enabled: toTriState(pol.copilot_enabled),
            voice_enabled: toTriState(pol.voice_enabled),
            custom_instructions_enabled: toTriState(pol.custom_instructions_enabled),
            customCapabilitiesMode: Array.isArray(pol.allowed_capabilities),
            allowed_capabilities: Array.isArray(pol.allowed_capabilities)
                ? pol.allowed_capabilities
                : (u.effective?.allowed_capabilities || []),
            customToolsMode: Array.isArray(pol.allowed_tools),
            allowed_tools: Array.isArray(pol.allowed_tools)
                ? pol.allowed_tools
                : (u.effective?.allowed_tools || []),
            customReportsMode: Array.isArray(pol.report_access),
            report_access: Array.isArray(pol.report_access)
                ? pol.report_access
                : (u.effective?.report_access || []),
        });
    };

    const activePolicyForm = useMemo(() => {
        if (userPolicyForm) return userPolicyForm;
        if (!selectedUser) return null;
        const pol = selectedUser.policy || {};
        return {
            copilot_enabled: toTriState(pol.copilot_enabled),
            voice_enabled: toTriState(pol.voice_enabled),
            custom_instructions_enabled: toTriState(pol.custom_instructions_enabled),
            customCapabilitiesMode: Array.isArray(pol.allowed_capabilities),
            allowed_capabilities: Array.isArray(pol.allowed_capabilities)
                ? pol.allowed_capabilities
                : (selectedUser.effective?.allowed_capabilities || []),
            customToolsMode: Array.isArray(pol.allowed_tools),
            allowed_tools: Array.isArray(pol.allowed_tools)
                ? pol.allowed_tools
                : (selectedUser.effective?.allowed_tools || []),
            customReportsMode: Array.isArray(pol.report_access),
            report_access: Array.isArray(pol.report_access)
                ? pol.report_access
                : (selectedUser.effective?.report_access || []),
        };
    }, [userPolicyForm, selectedUser]);

    const handleOpenRoleEditor = (role) => {
        setEditingRole(role);
        setRolePermSelection(Array.isArray(role.permissions) ? role.permissions : []);
        setRolePermSearch("");
        setRoleFeedback(null);
    };

    const handleSaveRole = async (e) => {
        e.preventDefault();
        if (!editingRole) return;
        if (rolePermSelection.length === 0) {
            setRoleFeedback({ type: "error", text: "Please keep at least one canonical permission on the role." });
            return;
        }
        setRoleSaving(true);
        setRoleFeedback(null);
        const res = await onSaveRolePermissions(editingRole.id, { permissions: rolePermSelection });
        setRoleSaving(false);
        if (res?.ok) {
            setRoleFeedback({ type: "success", text: res.message || "Role permissions updated." });
            setEditingRole(null);
        } else {
            setRoleFeedback({ type: "error", text: res?.message || "Failed to update role permissions." });
        }
    };

    const handleSaveUser = async (e) => {
        e.preventDefault();
        if (!selectedUser || !activePolicyForm) return;
        setUserSaving(true);
        setUserFeedback(null);
        const payload = {
            copilot_enabled: fromTriState(activePolicyForm.copilot_enabled),
            voice_enabled: fromTriState(activePolicyForm.voice_enabled),
            custom_instructions_enabled: fromTriState(activePolicyForm.custom_instructions_enabled),
            allowed_capabilities: activePolicyForm.customCapabilitiesMode
                ? activePolicyForm.allowed_capabilities
                : null,
            allowed_tools: activePolicyForm.customToolsMode
                ? activePolicyForm.allowed_tools
                : null,
            report_access: activePolicyForm.customReportsMode
                ? activePolicyForm.report_access
                : null,
        };
        const res = await onSaveUserAccess(selectedUser.id, payload);
        setUserSaving(false);
        if (res?.ok) {
            setUserFeedback({ type: "success", text: res.message || "User AI access updated." });
        } else {
            setUserFeedback({ type: "error", text: res?.message || "Unable to update user AI access." });
        }
    };

    const editableModalPermissions = useMemo(() => {
        const q = rolePermSearch.trim().toLowerCase();
        return permissions.filter((p) => {
            if (!p.exists_in_db) return false;
            if (!q) return true;
            return (
                String(p.name || "").toLowerCase().includes(q) ||
                String(p.display_name || "").toLowerCase().includes(q) ||
                String(p.description || "").toLowerCase().includes(q)
            );
        });
    }, [permissions, rolePermSearch]);

    return (
        <div className="d-flex flex-column gap-3">
            {/* 1. Role-Wise AI Permission Overview */}
            <div className="sm-ai-card">
                <div className="sm-ai-card-head">
                    <div>
                        <h5 className="sm-ai-card-title">
                            <FontAwesomeIcon icon={faUserShield} style={{ color: "var(--sm-ai-orange)" }} />
                            Role-Wise AI Permission Overview
                        </h5>
                        <p className="sm-ai-card-sub">
                            Effective AI capabilities derived strictly from assigned Spatie permissions in existing RBAC roles (never granted by role name shortcuts). System templates remain protected; custom tenant roles can be edited below.
                        </p>
                    </div>
                </div>

                <div className="sm-ai-table-wrap">
                    <table className="sm-ai-table">
                        <thead>
                            <tr>
                                <th>Role</th>
                                <th>Scope / Store</th>
                                <th>Type</th>
                                <th>Users</th>
                                <th>Permissions</th>
                                <th>AI Capabilities Granted</th>
                                <th style={{ textAlign: "right" }}>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            {roles.map((r) => (
                                <tr key={r.id}>
                                    <td>
                                        <div className="fw-bold">{r.display_name}</div>
                                        <div className="fs-8" style={{ color: "var(--sm-ai-text-muted)" }}>
                                            <code>{r.name}</code>
                                        </div>
                                    </td>
                                    <td className="fs-8">{r.store_name || "Global"}</td>
                                    <td>
                                        {r.is_system_preset ? (
                                            <span className="sm-ai-badge sm-ai-badge--blue">System Template</span>
                                        ) : r.is_system ? (
                                            <span className="sm-ai-badge sm-ai-badge--gray">Root System</span>
                                        ) : (
                                            <span className="sm-ai-badge sm-ai-badge--orange">Custom Role</span>
                                        )}
                                    </td>
                                    <td className="fw-semibold">{r.users_count}</td>
                                    <td className="fw-semibold">{r.permission_count}</td>
                                    <td>
                                        <div className="d-flex flex-wrap gap-1">
                                            {(r.granted_capabilities || []).slice(0, 6).map((c) => (
                                                <span key={c} className="sm-ai-badge sm-ai-badge--green">
                                                    {capabilities[c]?.label || c}
                                                </span>
                                            ))}
                                            {(r.granted_capabilities || []).length > 6 && (
                                                <span className="sm-ai-badge sm-ai-badge--gray">
                                                    +{r.granted_capabilities.length - 6} more
                                                </span>
                                            )}
                                        </div>
                                    </td>
                                    <td style={{ textAlign: "right" }}>
                                        {r.is_editable ? (
                                            <button
                                                type="button"
                                                className="sm-ai-btn sm-ai-btn--outline sm-ai-btn--sm"
                                                onClick={() => handleOpenRoleEditor(r)}
                                            >
                                                <FontAwesomeIcon icon={faEdit} /> Edit Permissions
                                            </button>
                                        ) : (
                                            <span className="fs-8 d-inline-flex align-items-center gap-1" style={{ color: "var(--sm-ai-text-muted)" }}>
                                                <FontAwesomeIcon icon={faLock} /> Protected
                                            </span>
                                        )}
                                    </td>
                                </tr>
                            ))}
                            {roles.length === 0 && (
                                <tr>
                                    <td colSpan={7} className="text-center py-4" style={{ color: "var(--sm-ai-text-muted)" }}>
                                        No roles found.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>
            </div>

            {/* 2. Centralized Capability & Risk Matrix + Searchable Permission Catalog */}
            <Row className="g-3">
                <Col lg={6}>
                    <div className="sm-ai-card h-100">
                        <div className="sm-ai-card-head">
                            <div>
                                <h5 className="sm-ai-card-title">
                                    <FontAwesomeIcon icon={faShieldHalved} style={{ color: "var(--sm-ai-orange)" }} />
                                    AI Capabilities &amp; Action Risk Matrix
                                </h5>
                                <p className="sm-ai-card-sub">
                                    All AI capabilities and tool calls mapped to required StockMate permissions, SaaS plan features, and risk classifications.
                                </p>
                            </div>
                        </div>
                        <div className="sm-ai-table-wrap">
                            <table className="sm-ai-table">
                                <thead>
                                    <tr>
                                        <th>Capability / Tools</th>
                                        <th>Risk</th>
                                        <th>Plan</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {capabilityEntries.map(([key, meta]) => {
                                        const risk = RISK_BADGE_MAP[meta.risk_level] || RISK_BADGE_MAP.READ_ONLY;
                                        return (
                                            <tr key={key}>
                                                <td>
                                                    <div className="fw-bold">{meta.label}</div>
                                                    <div className="fs-8" style={{ color: "var(--sm-ai-text-muted)" }}>
                                                        {meta.section} — {meta.description}
                                                    </div>
                                                    {(meta.required_permissions || []).length > 0 && (
                                                        <div className="fs-8 mt-1">
                                                            Requires: <code>{meta.required_permissions.slice(0, 4).join(", ")}</code>
                                                            {meta.required_permissions.length > 4 ? " ..." : ""}
                                                        </div>
                                                    )}
                                                </td>
                                                <td>
                                                    <span className={`sm-ai-badge ${risk.cls}`}>{risk.label}</span>
                                                </td>
                                                <td>
                                                    <span className="sm-ai-badge sm-ai-badge--gray">
                                                        {meta.superadmin_only ? "superadmin" : (meta.plan_feature || "core")}
                                                    </span>
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>
                    </div>
                </Col>

                <Col lg={6}>
                    <div className="sm-ai-card h-100">
                        <div className="sm-ai-card-head">
                            <div>
                                <h5 className="sm-ai-card-title">
                                    <FontAwesomeIcon icon={faCheckCircle} style={{ color: "var(--sm-ai-orange)" }} />
                                    Canonical Permissions Directory ({filteredPermissions.length})
                                </h5>
                                <p className="sm-ai-card-sub">
                                    Search and filter permissions by AI capability to inspect exact scope descriptions.
                                </p>
                            </div>
                        </div>

                        <Row className="g-2 mb-3">
                            <Col md={7}>
                                <div className="position-relative">
                                    <FontAwesomeIcon
                                        icon={faSearch}
                                        style={{
                                            position: "absolute",
                                            left: "12px",
                                            top: "50%",
                                            transform: "translateY(-50%)",
                                            color: "var(--sm-ai-text-muted)",
                                            fontSize: "0.8rem",
                                        }}
                                    />
                                    <input
                                        type="search"
                                        className="sm-ai-input sm-ai-input--sm"
                                        style={{ paddingLeft: "34px" }}
                                        placeholder="Search permission name or description..."
                                        value={permSearch}
                                        onChange={(e) => setPermSearch(e.target.value)}
                                    />
                                </div>
                            </Col>
                            <Col md={5}>
                                <AiSelect
                                    size="sm"
                                    value={capFilter}
                                    options={capabilityOptions}
                                    ariaLabel="Filter permissions by capability"
                                    onChange={setCapFilter}
                                />
                            </Col>
                        </Row>

                        <div className="sm-ai-table-wrap" style={{ maxHeight: "420px", overflowY: "auto" }}>
                            <table className="sm-ai-table">
                                <thead>
                                    <tr>
                                        <th>Permission</th>
                                        <th>Category</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {filteredPermissions.map((p) => (
                                        <tr key={p.name}>
                                            <td>
                                                <div className="fw-bold">{p.display_name}</div>
                                                <div className="fs-8"><code>{p.name}</code></div>
                                                <div className="fs-8 mt-1" style={{ color: "var(--sm-ai-text-muted)" }}>
                                                    {p.description}
                                                </div>
                                            </td>
                                            <td>
                                                <span className="sm-ai-badge sm-ai-badge--gray">{p.category}</span>
                                            </td>
                                        </tr>
                                    ))}
                                    {filteredPermissions.length === 0 && (
                                        <tr>
                                            <td colSpan={2} className="text-center py-4" style={{ color: "var(--sm-ai-text-muted)" }}>
                                                No permissions match the active filter.
                                            </td>
                                        </tr>
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </div>
                </Col>
            </Row>

            {/* 3. User-Wise AI Access Configuration */}
            <div className="sm-ai-card">
                <div className="sm-ai-card-head">
                    <div>
                        <h5 className="sm-ai-card-title">
                            <FontAwesomeIcon icon={faUsers} style={{ color: "var(--sm-ai-orange)" }} />
                            User-Wise AI Access Controls
                        </h5>
                        <p className="sm-ai-card-sub">
                            Restrict or tailor Copilot availability, Voice AI, capabilities, business tools, reports, and custom instructions per user without overriding role RBAC or subscription plan caps.
                        </p>
                    </div>
                </div>

                <Row className="g-3">
                    <Col lg={5}>
                        <input
                            type="search"
                            className="sm-ai-input sm-ai-input--sm mb-2"
                            placeholder="Filter user by name, email, role, or store..."
                            value={userSearch}
                            onChange={(e) => setUserSearch(e.target.value)}
                        />
                        <div className="d-flex flex-column gap-2" style={{ maxHeight: "360px", overflowY: "auto" }}>
                            {filteredUsers.map((u) => {
                                const isSel = selectedUser && Number(selectedUser.id) === Number(u.id);
                                return (
                                    <button
                                        key={u.id}
                                        type="button"
                                        onClick={() => openUserEditor(u)}
                                        className="text-start p-2 rounded-3"
                                        style={{
                                            border: isSel ? "1.5px solid var(--sm-ai-orange)" : "1px solid var(--sm-ai-border)",
                                            background: isSel ? "rgba(249,115,22,0.06)" : "#FFFFFF",
                                            cursor: "pointer",
                                        }}
                                    >
                                        <div className="d-flex justify-content-between align-items-center gap-2">
                                            <span className="fw-bold" style={{ color: "var(--sm-ai-navy)", fontSize: "0.85rem" }}>
                                                {u.name}
                                            </span>
                                            <span className={`sm-ai-badge ${u.effective?.copilot_enabled ? "sm-ai-badge--green" : "sm-ai-badge--red"}`}>
                                                {u.effective?.copilot_enabled ? "Copilot On" : "Blocked"}
                                            </span>
                                        </div>
                                        <div className="fs-8" style={{ color: "var(--sm-ai-text-muted)" }}>
                                            {u.email} • <code>{u.role_name || "no_role"}</code> • {u.store_name}
                                        </div>
                                    </button>
                                );
                            })}
                        </div>
                    </Col>

                    <Col lg={7}>
                        {selectedUser && activePolicyForm ? (
                            <form onSubmit={handleSaveUser} className="p-3 rounded-3" style={{ border: "1px solid var(--sm-ai-border)", background: "#FAFBFC" }}>
                                <div className="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
                                    <div>
                                        <h6 className="fw-bold mb-0" style={{ color: "var(--sm-ai-navy)" }}>
                                            {selectedUser.name} ({selectedUser.role_name || "Unassigned"})
                                        </h6>
                                        <div className="fs-8" style={{ color: "var(--sm-ai-text-muted)" }}>
                                            {selectedUser.store_name} • Effective Tools: {(selectedUser.effective?.allowed_tools || []).length}
                                        </div>
                                    </div>
                                    <button
                                        type="button"
                                        className="sm-ai-btn sm-ai-btn--outline sm-ai-btn--sm"
                                        onClick={() =>
                                            setUserPolicyForm({
                                                copilot_enabled: "inherit",
                                                voice_enabled: "inherit",
                                                custom_instructions_enabled: "inherit",
                                                customCapabilitiesMode: false,
                                                allowed_capabilities: selectedUser.effective?.allowed_capabilities || [],
                                                customToolsMode: false,
                                                allowed_tools: selectedUser.effective?.allowed_tools || [],
                                                customReportsMode: false,
                                                report_access: selectedUser.effective?.report_access || [],
                                            })
                                        }
                                    >
                                        Inherit Role &amp; Plan
                                    </button>
                                </div>

                                <Row className="g-2 mb-3">
                                    <Col md={4}>
                                        <label className="sm-ai-field-label">AI Copilot Access</label>
                                        <AiSelect
                                            size="sm"
                                            value={activePolicyForm.copilot_enabled}
                                            options={triStateOptions("Inherit Plan + Role")}
                                            ariaLabel="User AI Copilot access"
                                            onChange={(val) =>
                                                setUserPolicyForm({ ...activePolicyForm, copilot_enabled: val })
                                            }
                                        />
                                    </Col>
                                    <Col md={4}>
                                        <label className="sm-ai-field-label">Voice AI Access</label>
                                        <AiSelect
                                            size="sm"
                                            value={activePolicyForm.voice_enabled}
                                            options={triStateOptions("Inherit ai_voice")}
                                            ariaLabel="User Voice AI access"
                                            onChange={(val) =>
                                                setUserPolicyForm({ ...activePolicyForm, voice_enabled: val })
                                            }
                                        />
                                        {!selectedUser.plan_entitlements?.ai_voice && !selectedUser.is_super_admin && (
                                            <div className="sm-ai-field-help">Disabled by subscription plan (ai_voice).</div>
                                        )}
                                    </Col>
                                    <Col md={4}>
                                        <label className="sm-ai-field-label">Custom Instructions</label>
                                        <AiSelect
                                            size="sm"
                                            value={activePolicyForm.custom_instructions_enabled}
                                            options={triStateOptions("Inherit Plan")}
                                            ariaLabel="User custom instructions entitlement"
                                            onChange={(val) =>
                                                setUserPolicyForm({ ...activePolicyForm, custom_instructions_enabled: val })
                                            }
                                        />
                                    </Col>
                                </Row>

                                <div className="mb-3">
                                    <label className="d-flex align-items-center gap-2 sm-ai-field-label">
                                        <input
                                            type="checkbox"
                                            checked={Boolean(activePolicyForm.customReportsMode)}
                                            onChange={(e) =>
                                                setUserPolicyForm({ ...activePolicyForm, customReportsMode: e.target.checked })
                                            }
                                        />
                                        Restrict Report Scopes (narrower than role)
                                    </label>
                                    {activePolicyForm.customReportsMode && (
                                        <div className="d-flex flex-wrap gap-2 mt-1">
                                            {reportKeys.map((rk) => {
                                                const checked = activePolicyForm.report_access.includes(rk);
                                                return (
                                                    <label key={rk} className="sm-ai-tool-option" style={{ minWidth: "165px" }}>
                                                        <input
                                                            type="checkbox"
                                                            checked={checked}
                                                            onChange={(e) => {
                                                                const next = e.target.checked
                                                                    ? Array.from(new Set([...activePolicyForm.report_access, rk]))
                                                                    : activePolicyForm.report_access.filter((x) => x !== rk);
                                                                setUserPolicyForm({ ...activePolicyForm, report_access: next });
                                                            }}
                                                        />
                                                        <span className="fw-semibold">{REPORT_LABELS[rk] || rk}</span>
                                                    </label>
                                                );
                                            })}
                                        </div>
                                    )}
                                </div>

                                <div className="mb-3">
                                    <label className="d-flex align-items-center gap-2 sm-ai-field-label">
                                        <input
                                            type="checkbox"
                                            checked={Boolean(activePolicyForm.customToolsMode)}
                                            onChange={(e) =>
                                                setUserPolicyForm({ ...activePolicyForm, customToolsMode: e.target.checked })
                                            }
                                        />
                                        Restrict Specific Business Tools ({activePolicyForm.allowed_tools.length} selected)
                                    </label>
                                    {activePolicyForm.customToolsMode && (
                                        <div className="sm-ai-tool-picker mt-1" style={{ maxHeight: "170px" }}>
                                            {tools.map((t) => {
                                                const checked = activePolicyForm.allowed_tools.includes(t.name);
                                                return (
                                                    <label key={t.name} className="sm-ai-tool-option">
                                                        <input
                                                            type="checkbox"
                                                            checked={checked}
                                                            onChange={(e) => {
                                                                const next = e.target.checked
                                                                    ? Array.from(new Set([...activePolicyForm.allowed_tools, t.name]))
                                                                    : activePolicyForm.allowed_tools.filter((x) => x !== t.name);
                                                                setUserPolicyForm({ ...activePolicyForm, allowed_tools: next });
                                                            }}
                                                        />
                                                        <span>
                                                            <code>{t.name}</code> ({t.risk_level})
                                                        </span>
                                                    </label>
                                                );
                                            })}
                                        </div>
                                    )}
                                </div>

                                {userFeedback?.text && (
                                    <div
                                        role="status"
                                        className={`sm-ai-alert mb-2 ${
                                            userFeedback.type === "error" ? "sm-ai-alert--error" : "sm-ai-alert--success"
                                        }`}
                                    >
                                        {userFeedback.text}
                                    </div>
                                )}

                                <div className="d-flex justify-content-end">
                                    <button type="submit" className="sm-ai-btn sm-ai-btn--primary" disabled={userSaving}>
                                        {userSaving ? "Saving..." : "Save User AI Access"}
                                    </button>
                                </div>
                            </form>
                        ) : (
                            <div className="text-muted text-center py-4">Select a user to view or customize AI access.</div>
                        )}
                    </Col>
                </Row>
            </div>

            {/* 4. Permission & AI Access Audit History */}
            <div className="sm-ai-card">
                <div className="sm-ai-card-head">
                    <div>
                        <h5 className="sm-ai-card-title">
                            <FontAwesomeIcon icon={faClipboardList} style={{ color: "var(--sm-ai-orange)" }} />
                            Permission &amp; AI Access Audit History
                        </h5>
                        <p className="sm-ai-card-sub">
                            Immutable RBAC &amp; user AI access policy changes recorded in rbac_audit_logs.
                        </p>
                    </div>
                </div>
                <div className="sm-ai-table-wrap">
                    <table className="sm-ai-table">
                        <thead>
                            <tr>
                                <th>Timestamp</th>
                                <th>Event</th>
                                <th>Actor</th>
                                <th>Target</th>
                                <th>Details</th>
                            </tr>
                        </thead>
                        <tbody>
                            {auditLogs.map((a) => (
                                <tr key={a.id}>
                                    <td className="fs-8" style={{ color: "var(--sm-ai-text-muted)", whiteSpace: "nowrap" }}>
                                        {String(a.created_at || "").slice(0, 19).replace("T", " ")}
                                    </td>
                                    <td>
                                        <span className="sm-ai-badge sm-ai-badge--orange">{a.event_type}</span>
                                    </td>
                                    <td className="fw-semibold fs-8">{a.actor}</td>
                                    <td className="fs-8">
                                        {a.target_role_id ? `Role #${a.target_role_id}` : a.target_user_id ? `User #${a.target_user_id}` : "—"}
                                    </td>
                                    <td className="fs-8">
                                        <code>{a.payload ? JSON.stringify(a.payload) : "—"}</code>
                                    </td>
                                </tr>
                            ))}
                            {auditLogs.length === 0 && (
                                <tr>
                                    <td colSpan={5} className="text-center py-3" style={{ color: "var(--sm-ai-text-muted)" }}>
                                        No recent RBAC or user AI access changes recorded yet.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>
            </div>

            {/* Role Permission Editor Modal */}
            <Modal show={Boolean(editingRole)} onHide={() => setEditingRole(null)} size="lg" centered>
                <form onSubmit={handleSaveRole}>
                    <Modal.Header closeButton>
                        <Modal.Title className="fs-5 fw-bold" style={{ color: "var(--sm-ai-navy)" }}>
                            Edit Permissions: {editingRole?.display_name}
                        </Modal.Title>
                    </Modal.Header>
                    <Modal.Body>
                        <div className="mb-2 d-flex justify-content-between align-items-center flex-wrap gap-2">
                            <input
                                type="search"
                                className="sm-ai-input sm-ai-input--sm"
                                style={{ maxWidth: "320px" }}
                                placeholder="Search permissions..."
                                value={rolePermSearch}
                                onChange={(e) => setRolePermSearch(e.target.value)}
                            />
                            <span className="fs-8 fw-semibold" style={{ color: "var(--sm-ai-navy)" }}>
                                Selected: {rolePermSelection.length}
                            </span>
                        </div>

                        {roleFeedback?.text && (
                            <div
                                className={`sm-ai-alert mb-2 ${
                                    roleFeedback.type === "error" ? "sm-ai-alert--error" : "sm-ai-alert--success"
                                }`}
                            >
                                {roleFeedback.text}
                            </div>
                        )}

                        <div className="sm-ai-tool-picker" style={{ maxHeight: "340px" }}>
                            {editableModalPermissions.map((p) => {
                                const checked = rolePermSelection.includes(p.name);
                                return (
                                    <label key={p.name} className="sm-ai-tool-option">
                                        <input
                                            type="checkbox"
                                            checked={checked}
                                            onChange={(e) => {
                                                const next = e.target.checked
                                                    ? Array.from(new Set([...rolePermSelection, p.name]))
                                                    : rolePermSelection.filter((x) => x !== p.name);
                                                setRolePermSelection(next);
                                            }}
                                        />
                                        <div>
                                            <div className="fw-semibold">{p.display_name} (<code>{p.name}</code>)</div>
                                            <div className="fs-8" style={{ color: "var(--sm-ai-text-muted)" }}>{p.description}</div>
                                        </div>
                                    </label>
                                );
                            })}
                        </div>
                    </Modal.Body>
                    <Modal.Footer>
                        <button
                            type="button"
                            className="sm-ai-btn sm-ai-btn--outline"
                            disabled={roleSaving}
                            onClick={() => setEditingRole(null)}
                        >
                            Cancel
                        </button>
                        <button type="submit" className="sm-ai-btn sm-ai-btn--primary" disabled={roleSaving}>
                            {roleSaving ? "Saving..." : "Save Role Permissions"}
                        </button>
                    </Modal.Footer>
                </form>
            </Modal>
        </div>
    );
};

export default AiPermissionsTab;
