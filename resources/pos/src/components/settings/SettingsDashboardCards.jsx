import React, { useState } from "react";
import { Link, useLocation } from "react-router-dom";
import { useSelector } from "react-redux";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import {
    faGear,
    faQuoteRight,
    faPrint,
    faPercent,
    faTableColumns,
    faShieldHalved,
    faArrowRight,
    faSliders,
    faSort,
    faDisplay,
    faMoneyCheck,
    faChevronDown,
    faChevronUp,
} from "@fortawesome/free-solid-svg-icons";
import { Permissions } from "../../constants";
import { isMenuEntryAllowed } from "../../config/asideConfig";
import "../navigation/ModuleSecondaryNav.css";

const settingCards = [
    {
        title: "General Settings",
        desc: "Company details, currency, email, default customer, warehouse & regional formats",
        to: "/user/settings",
        icon: faGear,
        permission: Permissions.MANAGE_SETTING,
    },
    {
        title: "Prefixes",
        desc: "Invoice, sale, purchase, quotation, expense and return reference prefixes",
        to: "/user/prefixes",
        icon: faQuoteRight,
        permission: Permissions.MANAGE_SETTING,
    },
    {
        title: "Receipt Settings",
        desc: "Thermal receipt layout, logo visibility, header/footer notes and printing parameters",
        to: "/user/receipt-settings",
        icon: faPrint,
        permission: Permissions.MANAGE_SETTING,
    },
    {
        title: "Taxes",
        desc: "Tax rates, sales tax percentages, tax types and multi-tax configuration",
        to: "/user/taxes",
        icon: faPercent,
        permission: Permissions.MANAGE_SETTING,
    },
    {
        title: "POS Settings",
        desc: "POS terminal behavior, cashier defaults, barcode scanner options & keyboard shortcuts",
        to: "/user/pos-settings",
        icon: faTableColumns,
        planFeature: "pos_management",
        permission: Permissions.MANAGE_SETTING,
    },
    {
        title: "POS Display Order",
        desc: "Store-wise custom POS category order and per-category product display sequence",
        to: "/user/pos-display-order",
        icon: faSort,
        planFeature: "pos_management",
        permission: Permissions.MANAGE_SETTING,
    },
    {
        title: "Dual Screen Settings",
        desc: "Customer-facing secondary display header text and promotional image carousel",
        to: "/user/dual-screen-settings",
        icon: faDisplay,
        planFeature: "pos_management",
        permission: Permissions.MANAGE_SETTING,
    },
    {
        title: "Payment Methods",
        desc: "Configure accepted store payment tender types and active/archived status",
        to: "/user/payment-methods",
        icon: faMoneyCheck,
        adminOnly: true,
        accountOwnerOnly: true,
        permission: "",
    },
    {
        title: "Form Field Settings",
        desc: "Store-wise custom field visibility, mandatory requirements, and custom labels",
        to: "/user/form-field-settings",
        icon: faSliders,
        permission: Permissions.MANAGE_SETTING,
    },
    {
        title: "Dashboard Customization",
        desc: "Store-specific hero banner, custom promotions and dynamic dashboard categories (Max 8)",
        to: "/user/dashboard-customization",
        icon: faSliders,
        permission: [Permissions.MANAGE_DASHBOARD, Permissions.MANAGE_SETTING],
    },
    {
        title: "Dashboard Preferences",
        desc: "Personal default date range, warehouse filter, layout density, widget visibility & auto-refresh",
        to: "/user/dashboard-preferences",
        icon: faSliders,
        permission: Permissions.MANAGE_SETTING,
    },
    {
        title: "Backup & Restore",
        desc: "Automated snapshot scheduling, database & media backup archives, and recovery audits",
        to: "/user/backup-restore",
        icon: faShieldHalved,
        accountOwnerOnly: true,
        permission: Permissions.MANAGE_SETTING,
    },
];

const SettingsDashboardCards = () => {
    const location = useLocation();
    const [expanded, setExpanded] = useState(false);
    const { config, allConfigData, loginUser } = useSelector((state) => state);
    const permissions = Array.isArray(config) ? config : allConfigData?.permissions || [];
    const allowedCards = settingCards.filter((card) =>
        isMenuEntryAllowed(card, permissions, allConfigData, loginUser)
    );

    if (allowedCards.length === 0) {
        return null;
    }

    return (
        <div className="mb-4">
            <div className="d-flex align-items-center justify-content-between mb-2">
                <button
                    type="button"
                    className="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-2"
                    onClick={() => setExpanded((prev) => !prev)}
                    aria-expanded={expanded}
                >
                    <FontAwesomeIcon icon={faSliders} />
                    <span>All Settings Modules ({allowedCards.length})</span>
                    <FontAwesomeIcon icon={expanded ? faChevronUp : faChevronDown} />
                </button>
            </div>
            {expanded && (
                <div className="sm-settings-dashboard-grid">
                    {allowedCards.map((card) => {
                        const isCurrent =
                            location.pathname === card.to ||
                            (card.to === "/user/settings" &&
                                location.pathname === "/user/settings");

                        return (
                            <Link
                                key={card.to}
                                to={card.to}
                                className={`sm-settings-card ${isCurrent ? "is-current" : ""}`}
                            >
                                <div className="sm-settings-card-header">
                                    <div className="sm-settings-card-icon-wrap">
                                        <FontAwesomeIcon icon={card.icon} />
                                    </div>
                                    <h3 className="sm-settings-card-title">{card.title}</h3>
                                </div>
                                <p className="sm-settings-card-desc">{card.desc}</p>
                                <div className="sm-settings-card-footer">
                                    <span>{isCurrent ? "Active Page" : "Configure"}</span>
                                    <FontAwesomeIcon icon={faArrowRight} className="ms-1 fs-7" />
                                </div>
                            </Link>
                        );
                    })}
                </div>
            )}
        </div>
    );
};

export default SettingsDashboardCards;
