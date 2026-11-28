import React, { useEffect, useState } from "react";
import { connect } from "react-redux";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import {
    faShieldHalved,
    faCheckCircle,
    faCircleExclamation,
    faInfoCircle
} from "@fortawesome/free-solid-svg-icons";
import {
    getFormattedMessage,
    placeholderText
} from "../../../shared/sharedMethod";
import {
    fetchAdminSettings,
    updateAdminSettings
} from "../../../store/action/admin/adminSettingsAction";

const AuthSecuritySettings = ({
    fetchAdminSettings,
    adminSetting,
    updateAdminSettings
}) => {
    const [emailVerification, setEmailVerification] = useState(true);
    const [disable, setDisable] = useState(true);
    const [saving, setSaving] = useState(false);

    useEffect(() => {
        fetchAdminSettings();
    }, []);

    useEffect(() => {
        if (adminSetting?.attributes) {
            const rawVal = adminSetting.attributes.email_verification;
            const isEnabled = rawVal === "1" || rawVal === "true" || rawVal === true || rawVal === undefined;
            setEmailVerification(isEnabled);
            setDisable(true);
        }
    }, [adminSetting]);

    const handleToggle = (e) => {
        const checked = e.target.checked;
        setEmailVerification(checked);

        const serverVal = adminSetting?.attributes?.email_verification;
        const currentServerState = serverVal === "1" || serverVal === "true" || serverVal === true || serverVal === undefined;
        setDisable(checked === currentServerState);
    };

    const onSubmit = (e) => {
        e.preventDefault();
        setSaving(true);
        const formData = new FormData();
        formData.append("email_verification", emailVerification ? "1" : "0");

        updateAdminSettings(formData);
        setDisable(true);
        setSaving(false);
    };

    return (
        <div className="card border-0 shadow-sm rounded-3">
            <div className="card-header border-bottom py-4 px-6 d-flex align-items-center justify-content-between">
                <div className="d-flex align-items-center">
                    <div className="symbol symbol-45px me-4 bg-light-primary p-3 rounded-2 text-primary">
                        <FontAwesomeIcon icon={faShieldHalved} className="fs-2 text-primary" />
                    </div>
                    <div>
                        <h3 className="card-title fw-bold text-dark m-0 fs-4">
                            {getFormattedMessage("auth-security.title")}
                        </h3>
                        <p className="text-muted fs-7 mb-0 mt-1">
                            {getFormattedMessage("auth-security.subtitle")}
                        </p>
                    </div>
                </div>
            </div>

            <div className="card-body p-6">
                <form onSubmit={onSubmit}>
                    {/* Email Verification Section Card */}
                    <div className="p-5 border rounded-3 bg-light-subtle mb-6">
                        <div className="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between pb-3 border-bottom">
                            <div className="mb-3 mb-sm-0">
                                <div className="d-flex align-items-center">
                                    <h4 className="fw-semibold text-dark fs-5 mb-0">
                                        {getFormattedMessage("email-verification.title")}
                                    </h4>
                                    {emailVerification ? (
                                        <span className="badge bg-light-success text-success fw-bold fs-8 ms-3 px-3 py-2 rounded-pill">
                                            <FontAwesomeIcon icon={faCheckCircle} className="me-1" />
                                            {getFormattedMessage("email-verification.enabled.badge")}
                                        </span>
                                    ) : (
                                        <span className="badge bg-light-warning text-warning fw-bold fs-8 ms-3 px-3 py-2 rounded-pill">
                                            <FontAwesomeIcon icon={faCircleExclamation} className="me-1" />
                                            {getFormattedMessage("email-verification.disabled.badge")}
                                        </span>
                                    )}
                                </div>
                                <p className="text-gray-600 fs-7 mt-2 mb-0">
                                    {getFormattedMessage("email-verification.description")}
                                </p>
                            </div>

                            {/* Switch toggle */}
                            <div className="form-check form-switch form-check-custom form-check-solid ms-sm-4">
                                <input
                                    className="form-check-input cursor-pointer"
                                    type="checkbox"
                                    id="emailVerificationSwitch"
                                    checked={emailVerification}
                                    onChange={handleToggle}
                                    style={{ width: "3.25rem", height: "1.75rem" }}
                                />
                                <label className="form-check-label visually-hidden" htmlFor="emailVerificationSwitch">
                                    {getFormattedMessage("email-verification.title")}
                                </label>
                            </div>
                        </div>

                        {/* Informative Guidance Callout */}
                        <div className={`mt-4 p-4 rounded-2 d-flex align-items-start ${
                            emailVerification ? "bg-light-primary text-primary" : "bg-light-warning text-warning"
                        }`}>
                            <FontAwesomeIcon
                                icon={faInfoCircle}
                                className={`fs-5 mt-1 me-3 ${emailVerification ? "text-primary" : "text-warning"}`}
                            />
                            <div className="fs-7 text-gray-700">
                                {emailVerification ? (
                                    <div>
                                        <strong className="d-block text-dark mb-1">
                                            Strict Verification Enforcement Active
                                        </strong>
                                        Users must verify their email address before accessing the application. 
                                        Unverified users will be prevented from logging in until their email is verified.
                                    </div>
                                ) : (
                                    <div>
                                        <strong className="d-block text-dark mb-1">
                                            Instant Access Active (Verification Bypassed)
                                        </strong>
                                        Users can log in and access application features immediately without email verification. 
                                        Existing email verification timestamps remain completely intact and will be enforced if re-enabled.
                                    </div>
                                )}
                            </div>
                        </div>
                    </div>

                    {/* Action buttons */}
                    <div className="d-flex justify-content-end">
                        <button
                            type="submit"
                            className="btn btn-primary px-6"
                            disabled={disable || saving}
                        >
                            {saving ? (
                                <span>{placeholderText("globally.loading.label")}</span>
                            ) : (
                                <span>{placeholderText("globally.save-btn")}</span>
                            )}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    );
};

const mapStateToProps = (state) => {
    const { adminSetting } = state;
    return { adminSetting };
};

export default connect(mapStateToProps, {
    fetchAdminSettings,
    updateAdminSettings
})(AuthSecuritySettings);
