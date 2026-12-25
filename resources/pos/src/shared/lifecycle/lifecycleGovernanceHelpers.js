export const LIFECYCLE_ENTITY_OPTIONS = [
    { value: "sale", label: "Sale" },
    { value: "sales_payment", label: "Sales Payment" },
    { value: "sale_return", label: "Sale Return" },
    { value: "purchase", label: "Purchase" },
    { value: "purchase_return", label: "Purchase Return" },
    { value: "adjustment", label: "Stock Adjustment" },
    { value: "transfer", label: "Stock Transfer" },
    { value: "expense", label: "Expense" },
    { value: "quotation", label: "Quotation" },
    { value: "hold", label: "POS Hold" },
    { value: "pos_register_shift", label: "POS Register Shift" },
    { value: "product", label: "Product Variant" },
    { value: "main_product", label: "Main Product" },
    { value: "customer", label: "Customer" },
    { value: "supplier", label: "Supplier" },
    { value: "warehouse", label: "Warehouse" },
    { value: "store", label: "Store" },
    { value: "user", label: "User" },
    { value: "role", label: "Role" },
    { value: "payment_method", label: "Payment Method" },
    { value: "tax", label: "Tax" },
    { value: "coupon_code", label: "Coupon Code" },
];

export const LIFECYCLE_AUDIT_ACTION_OPTIONS = [
    { value: "reverse", label: "Reverse" },
    { value: "void", label: "Void" },
    { value: "archive", label: "Archive" },
    { value: "restore", label: "Restore" },
    { value: "hard_delete", label: "Hard Delete" },
    { value: "correct", label: "Correct" },
    { value: "approval_requested", label: "Approval Requested" },
    { value: "approval_approved", label: "Approval Approved" },
    { value: "approval_rejected", label: "Approval Rejected" },
    { value: "reconcile_reconciled", label: "Shift Reconciled" },
    { value: "reconcile_disputed", label: "Shift Disputed" },
    { value: "resolve_disputed_shift", label: "Dispute Resolved" },
];

export const formatEntityLabel = (entityType) => {
    if (!entityType) return "Unknown";
    return String(entityType)
        .replace(/_/g, " ")
        .replace(/\b\w/g, (ch) => ch.toUpperCase());
};

export const formatActionLabel = (action) => {
    if (!action) return "Unknown";
    return String(action)
        .replace(/_/g, " ")
        .replace(/\b\w/g, (ch) => ch.toUpperCase());
};

export const formatRoleLabel = (role) => {
    if (!role) return "—";
    return String(role)
        .split(",")
        .map((part) =>
            part
                .trim()
                .replace(/^system_preset_/, "")
                .replace(/_/g, " ")
                .replace(/\b\w/g, (ch) => ch.toUpperCase())
        )
        .filter(Boolean)
        .join(", ");
};

export const formatUserDisplay = (userObj, fallbackId = null, fallbackLabel = "User") => {
    if (userObj && (userObj.first_name || userObj.last_name || userObj.email)) {
        const full = `${userObj.first_name || ""} ${userObj.last_name || ""}`.trim();
        return full || userObj.email;
    }
    return fallbackId ? `${fallbackLabel} #${fallbackId}` : "System";
};

export const formatTimestamp = (value) => {
    if (!value) return "—";
    const str = String(value);
    if (/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}/.test(str)) {
        return str.replace("T", " ").slice(0, 19);
    }
    return str;
};

export const getApprovalStatusMeta = (status) => {
    switch (String(status || "").toLowerCase()) {
        case "approved":
            return { label: "Approved", pillClass: "sm-lg-pill--approved" };
        case "rejected":
            return { label: "Rejected", pillClass: "sm-lg-pill--rejected" };
        case "expired":
            return { label: "Expired", pillClass: "sm-lg-pill--expired" };
        case "cancelled":
            return { label: "Cancelled", pillClass: "sm-lg-pill--cancelled" };
        case "pending":
        default:
            return { label: "Pending", pillClass: "sm-lg-pill--pending" };
    }
};

export const getActionPillClass = (action) => {
    const val = String(action || "").toLowerCase();
    if (val === "hard_delete" || val === "approval_rejected" || val === "reconcile_disputed") {
        return "sm-lg-pill--action-danger";
    }
    if (val === "reverse" || val === "void" || val === "archive" || val === "approval_requested") {
        return "sm-lg-pill--action-warning";
    }
    if (val === "restore" || val === "approval_approved" || val === "reconcile_reconciled" || val === "resolve_disputed_shift") {
        return "sm-lg-pill--action-success";
    }
    return "sm-lg-pill--action-neutral";
};

export const resolveCurrentUserId = (loginUser) => {
    const rawId = loginUser?.user?.id ?? loginUser?.id ?? null;
    if (rawId === null || rawId === undefined || rawId === "") return null;
    const parsed = Number(rawId);
    return Number.isFinite(parsed) && parsed > 0 ? parsed : null;
};

export const resolveCanDecideApprovals = (allConfigData, loginUser) => {
    const permissions = Array.isArray(allConfigData?.permissions)
        ? allConfigData.permissions
        : [];
    if (permissions.includes("approve_sensitive_operations")) {
        return true;
    }

    if (allConfigData?.is_super_admin || allConfigData?.is_account_owner) {
        return true;
    }

    const roleValues = [
        allConfigData?.role,
        loginUser?.roles,
        ...(Array.isArray(allConfigData?.roles) ? allConfigData.roles : []),
    ]
        .filter(Boolean)
        .map((r) => String(r).toLowerCase());

    return roleValues.includes("super_admin") || roleValues.includes("admin");
};
