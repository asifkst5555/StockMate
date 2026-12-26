import React from "react";
import { Link, useLocation } from "react-router-dom";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import {
    faGear,
    faQuoteRight,
    faPrint,
    faPercent,
    faTableColumns,
    faShieldHalved,
    faSliders,
    faSort,
    faDisplay,
    faMoneyCheck,
} from "@fortawesome/free-solid-svg-icons";
import { useSelector } from "react-redux";
import { Permissions } from "../../constants";
import { isMenuEntryAllowed } from "../../config/asideConfig";
import "./ModuleSecondaryNav.css";

const settingsNavItems = [
    {
        title: "Settings",
        to: "/user/settings",
        icon: faGear,
        permission: Permissions.MANAGE_SETTING,
    },
    {
        title: "Prefixes",
        to: "/user/prefixes",
        icon: faQuoteRight,
        permission: Permissions.MANAGE_SETTING,
    },
    {
        title: "Receipt Settings",
        to: "/user/receipt-settings",
        icon: faPrint,
        permission: Permissions.MANAGE_SETTING,
    },
    {
        title: "Taxes",
        to: "/user/taxes",
        icon: faPercent,
        permission: Permissions.MANAGE_SETTING,
    },
    {
        title: "POS Settings",
        to: "/user/pos-settings",
        icon: faTableColumns,
        planFeature: "pos_management",
        permission: Permissions.MANAGE_SETTING,
    },
    {
        title: "POS Display Order",
        to: "/user/pos-display-order",
        icon: faSort,
        planFeature: "pos_management",
        permission: Permissions.MANAGE_SETTING,
    },
    {
        title: "Dual Screen Settings",
        to: "/user/dual-screen-settings",
        icon: faDisplay,
        planFeature: "pos_management",
        permission: Permissions.MANAGE_SETTING,
    },
    {
        title: "Payment Methods",
        to: "/user/payment-methods",
        icon: faMoneyCheck,
        adminOnly: true,
        accountOwnerOnly: true,
        permission: "",
    },
    {
        title: "Backup & Restore",
        to: "/user/backup-restore",
        icon: faShieldHalved,
        accountOwnerOnly: true,
        permission: Permissions.MANAGE_SETTING,
    },
    {
        title: "Dashboard Preferences",
        to: "/user/dashboard-preferences",
        icon: faSliders,
        permission: Permissions.MANAGE_SETTING,
    },
    {
        title: "Dashboard Customization",
        to: "/user/dashboard-customization",
        icon: faSliders,
        permission: [Permissions.MANAGE_DASHBOARD, Permissions.MANAGE_SETTING],
    },
    {
        title: "Form Field Settings",
        to: "/user/form-field-settings",
        icon: faSliders,
        permission: Permissions.MANAGE_SETTING,
    },
];

const SettingsSecondaryNav = () => {
    const location = useLocation();
    const { config, allConfigData, loginUser } = useSelector((state) => state);
    const permissions = Array.isArray(config) ? config : allConfigData?.permissions || [];
    const allowedSettingsItems = settingsNavItems.filter((item) =>
        isMenuEntryAllowed(item, permissions, allConfigData, loginUser)
    );

    return (
        <div className="sm-secondary-nav-container">
            <div className="sm-secondary-nav-bar sm-settings-secondary-nav">
                {/* LEFT: Settings Module Badge */}
                <div className="sm-secondary-nav-left">
                    <div className="sm-secondary-nav-badge">
                        <FontAwesomeIcon
                            icon={faSliders}
                            className="sm-secondary-nav-badge-icon"
                        />
                        <span className="sm-badge-text">Configuration</span>
                    </div>
                </div>

                {/* CENTER: Settings Navigation Links */}
                <div className="sm-secondary-nav-center">
                    {allowedSettingsItems.map((item) => {
                        const isActive =
                            location.pathname === item.to ||
                            (item.to === "/user/settings"
                                ? location.pathname === "/user/settings"
                                : location.pathname.startsWith(item.to));

                        return (
                            <Link
                                key={item.to}
                                to={item.to}
                                className={`sm-secondary-nav-link ${
                                    isActive ? "is-active" : ""
                                }`}
                            >
                                <FontAwesomeIcon
                                    icon={item.icon}
                                    className="sm-secondary-nav-link-icon"
                                />
                                <span>{item.title}</span>
                            </Link>
                        );
                    })}
                </div>
            </div>
        </div>
    );
};

export default SettingsSecondaryNav;
