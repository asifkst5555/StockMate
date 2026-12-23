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
    faArrowRight,
    faSliders,
    faSort,
} from "@fortawesome/free-solid-svg-icons";
import "../navigation/ModuleSecondaryNav.css";

const settingCards = [
    {
        title: "General Settings",
        desc: "Company details, currency, email, default customer, warehouse & regional formats",
        to: "/user/settings",
        icon: faGear,
    },
    {
        title: "Prefixes",
        desc: "Invoice, sale, purchase, quotation, expense and return reference prefixes",
        to: "/user/prefixes",
        icon: faQuoteRight,
    },
    {
        title: "Receipt Settings",
        desc: "Thermal receipt layout, logo visibility, header/footer notes and printing parameters",
        to: "/user/receipt-settings",
        icon: faPrint,
    },
    {
        title: "Taxes",
        desc: "Tax rates, sales tax percentages, tax types and multi-tax configuration",
        to: "/user/taxes",
        icon: faPercent,
    },
    {
        title: "POS Settings",
        desc: "POS terminal behavior, cashier defaults, barcode scanner options & keyboard shortcuts",
        to: "/user/pos-settings",
        icon: faTableColumns,
    },
    {
        title: "POS Display Order",
        desc: "Store-wise custom POS category order and per-category product display sequence",
        to: "/user/pos-display-order",
        icon: faSort,
    },
    {
        title: "Backup & Restore",
        desc: "Automated snapshot scheduling, database & media backup archives, and recovery audits",
        to: "/user/backup-restore",
        icon: faShieldHalved,
    },
    {
        title: "Dashboard Preferences",
        desc: "Personal default date range, warehouse filter, layout density, widget visibility & auto-refresh",
        to: "/user/dashboard-preferences",
        icon: faSliders,
    },
    {
        title: "Dashboard Customization",
        desc: "Store-specific hero banner, custom promotions and dynamic dashboard categories (Max 8)",
        to: "/user/dashboard-customization",
        icon: faSliders,
    },
    {
        title: "Form Field Settings",
        desc: "Store-wise custom field visibility, mandatory requirements, and custom labels",
        to: "/user/form-field-settings",
        icon: faSliders,
    },
];

const SettingsDashboardCards = () => {
    const location = useLocation();

    return (
        <div className="sm-settings-dashboard-grid">
            {settingCards.map((card) => {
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
    );
};

export default SettingsDashboardCards;
