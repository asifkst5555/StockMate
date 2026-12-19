import React, { useState } from "react";
import { useDispatch, useSelector } from "react-redux";
import { useNavigate } from "react-router-dom";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import {
    faLock,
    faRightFromBracket,
    faRotateRight,
    faUserShield,
    faHouse,
} from "@fortawesome/free-solid-svg-icons";
import { Tokens } from "../../constants";
import { logoutAction } from "../../store/action/authAction";
import { fetchConfig } from "../../store/action/configAction";

const PendingRoleAssignmentPage = ({
    mode = "pending_role",
    fallbackPath = null,
}) => {
    const dispatch = useDispatch();
    const navigate = useNavigate();
    const { loginUser } = useSelector((state) => state);
    const [refreshing, setRefreshing] = useState(false);

    const token = localStorage.getItem(Tokens.ADMIN);
    const storedEmail = localStorage.getItem(Tokens.USER) || loginUser?.user?.email || "";
    const firstName = localStorage.getItem(Tokens.FIRST_NAME) || loginUser?.user?.first_name || "";
    const lastName = localStorage.getItem(Tokens.LAST_NAME) || loginUser?.user?.last_name || "";
    const displayName = `${firstName} ${lastName}`.trim() || storedEmail || "User";

    const isAccessDenied = mode === "access_denied";
    const isNoPermissions = mode === "no_permissions";

    const title = isAccessDenied
        ? "Access Denied"
        : isNoPermissions
            ? "No Active Permissions Assigned"
            : "Role Assignment Pending";

    const description = isAccessDenied
        ? "Your current role does not have permission to view this page. Contact your Store Administrator if you believe you need access."
        : isNoPermissions
            ? "Your account has a role assigned, but no active module permissions are currently enabled for your account. Please ask your Store Administrator to update your role permissions."
            : "Your account does not have an active role assigned yet. For security, workspace access is restricted until a Store Administrator assigns a role to your account.";

    const handleRefreshAccess = async () => {
        setRefreshing(true);
        try {
            await dispatch(fetchConfig());
        } finally {
            setRefreshing(false);
        }
    };

    const handleSignOut = () => {
        dispatch(logoutAction(token, navigate));
    };

    return (
        <div
            className="min-vh-100 d-flex align-items-center justify-content-center p-4"
            style={{
                background: "linear-gradient(135deg, #fff7ed 0%, #f8fafc 55%, #ffedd5 100%)",
            }}
            data-testid="pending-role-assignment-page"
        >
            <div
                className="card border-0 shadow-lg w-100"
                style={{ maxWidth: "520px", borderRadius: "18px" }}
            >
                <div className="card-body p-4 p-md-5 text-center">
                    <div
                        className="d-inline-flex align-items-center justify-content-center rounded-circle mb-4"
                        style={{
                            width: "72px",
                            height: "72px",
                            backgroundColor: isAccessDenied ? "#fee2e2" : "#fff7ed",
                            color: isAccessDenied ? "#dc2626" : "#ea580c",
                        }}
                    >
                        <FontAwesomeIcon
                            icon={isAccessDenied ? faLock : faUserShield}
                            className="fs-1"
                        />
                    </div>

                    <span
                        className={`badge mb-3 px-3 py-2 rounded-pill ${
                            isAccessDenied ? "bg-light-danger text-danger" : "bg-light-warning text-warning"
                        }`}
                    >
                        {isAccessDenied ? "403 • Restricted Route" : "Account Access Restricted"}
                    </span>

                    <h2 className="fw-bold text-gray-900 mb-3">{title}</h2>
                    <p className="text-muted fs-6 mb-4" style={{ lineHeight: 1.6 }}>
                        {description}
                    </p>

                    <div
                        className="rounded-3 p-3 mb-4 text-start"
                        style={{ backgroundColor: "#f8fafc", border: "1px solid #e2e8f0" }}
                    >
                        <div className="small text-muted mb-1">Signed-in Account</div>
                        <div className="fw-semibold text-gray-900">{displayName}</div>
                        {storedEmail && (
                            <div className="small text-muted text-break">{storedEmail}</div>
                        )}
                    </div>

                    <div className="d-flex flex-column flex-sm-row gap-2 justify-content-center">
                        {isAccessDenied && fallbackPath && (
                            <button
                                type="button"
                                className="btn btn-primary d-inline-flex align-items-center justify-content-center gap-2"
                                onClick={() => navigate(fallbackPath)}
                            >
                                <FontAwesomeIcon icon={faHouse} />
                                <span>Go to Allowed Workspace</span>
                            </button>
                        )}
                        <button
                            type="button"
                            className="btn btn-outline-primary d-inline-flex align-items-center justify-content-center gap-2"
                            onClick={handleRefreshAccess}
                            disabled={refreshing}
                        >
                            <FontAwesomeIcon icon={faRotateRight} spin={refreshing} />
                            <span>{refreshing ? "Checking..." : "Check Access Again"}</span>
                        </button>
                        <button
                            type="button"
                            className="btn btn-danger d-inline-flex align-items-center justify-content-center gap-2"
                            onClick={handleSignOut}
                        >
                            <FontAwesomeIcon icon={faRightFromBracket} />
                            <span>Sign Out</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    );
};

export default PendingRoleAssignmentPage;
