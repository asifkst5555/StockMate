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
} from "@fortawesome/free-solid-svg-icons";
import "./ModuleSecondaryNav.css";

const settingsNavItems = [
    {
        title: "Settings",
        to: "/user/settings",
        icon: faGear,
    },
    {
        title: "Prefixes",
        to: "/user/prefixes",
        icon: faQuoteRight,
    },
    {
        title: "Receipt Settings",
        to: "/user/receipt-settings",
        icon: faPrint,
    },
    {
        title: "Taxes",
        to: "/user/taxes",
        icon: faPercent,
    },
    {
        title: "POS settings",
        to: "/user/pos-settings",
        icon: faTableColumns,
    },
    {
        title: "POS Display Order",
        to: "/user/pos-display-order",
        icon: faSort,
    },
    {
        title: "Backup & Restore",
        to: "/user/backup-restore",
        icon: faShieldHalved,
    },
    {
        title: "Dashboard Preferences",
        to: "/user/dashboard-preferences",
        icon: faSliders,
    },
    {
        title: "Dashboard Customization",
        to: "/user/dashboard-customization",
        icon: faSliders,
    },
];

const SettingsSecondaryNav = () => {
    const location = useLocation();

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

                {/* CENTER: 6 Settings Navigation Links */}
                <div className="sm-secondary-nav-center">
                    {settingsNavItems.map((item) => {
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
