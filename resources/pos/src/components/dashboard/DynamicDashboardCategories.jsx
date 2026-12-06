import React, { useEffect, useState, useCallback } from "react";
import { Link, useNavigate } from "react-router-dom";
import { useSelector } from "react-redux";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import {
    faSliders,
    faBoxes,
    faPlus,
    faLeaf,
    faShoppingBasket,
    faGlassWater,
    faStore,
    faTruck,
    faReceipt,
    faTag,
    faStar,
    faFire,
    faCube,
} from "@fortawesome/free-solid-svg-icons";
import apiConfig from "../../config/apiConfig";
import { Permissions, ROLES } from "../../constants";
import { getPermission } from "../../shared/sharedMethod";
import "./DynamicDashboardCategories.css";

const CategoryIcon = ({ type }) => {
    switch (type) {
        case "shopping-basket":
            return <FontAwesomeIcon icon={faShoppingBasket} className="fm-promo-tile-icon" />;
        case "cup-soda":
        case "glass-water":
            return <FontAwesomeIcon icon={faGlassWater} className="fm-promo-tile-icon" />;
        case "house":
        case "store":
            return <FontAwesomeIcon icon={faStore} className="fm-promo-tile-icon" />;
        case "truck":
            return <FontAwesomeIcon icon={faTruck} className="fm-promo-tile-icon" />;
        case "receipt":
            return <FontAwesomeIcon icon={faReceipt} className="fm-promo-tile-icon" />;
        case "tag":
            return <FontAwesomeIcon icon={faTag} className="fm-promo-tile-icon" />;
        case "star":
            return <FontAwesomeIcon icon={faStar} className="fm-promo-tile-icon" />;
        case "fire":
            return <FontAwesomeIcon icon={faFire} className="fm-promo-tile-icon" />;
        case "boxes":
            return <FontAwesomeIcon icon={faBoxes} className="fm-promo-tile-icon" />;
        case "leaf":
        default:
            return <FontAwesomeIcon icon={faLeaf} className="fm-promo-tile-icon" />;
    }
};

const DynamicDashboardCategories = () => {
    const navigate = useNavigate();
    const { stores, loginUser, allConfigData } = useSelector((state) => state);
    const [dashboardConfig, setDashboardConfig] = useState(null);
    const [isLoading, setIsLoading] = useState(true);

    const activeStore = stores?.find((s) => s?.attributes?.active);
    const canManage =
        loginUser?.roles === ROLES.SUPER_ADMIN ||
        loginUser?.roles === ROLES.ADMIN ||
        getPermission(allConfigData?.permissions, Permissions.MANAGE_SETTING) ||
        getPermission(allConfigData?.permissions, Permissions.MANAGE_DASHBOARD);

    const fetchConfig = useCallback(async (storeId) => {
        setIsLoading(true);
        try {
            const url = storeId
                ? `dashboard-store-config?store_id=${storeId}`
                : "dashboard-store-config";
            const response = await apiConfig.get(url);
            if (response?.data?.data) {
                setDashboardConfig(response.data.data);
            }
        } catch (error) {
            // Graceful fallback: endpoint may not be configured on current environment
            if (error?.response?.status === 404) {
                setDashboardConfig(null);
            } else {
                console.warn("Store dashboard configuration unavailable, using fallback:", error?.message || error);
            }
        } finally {
            setIsLoading(false);
        }
    }, []);

    useEffect(() => {
        if (activeStore?.id) {
            fetchConfig(activeStore.id);
        } else {
            fetchConfig();
        }
    }, [activeStore?.id, fetchConfig]);

    const defaultBanner = {
        banner_title: activeStore?.attributes?.name || "StockMate POS Essentials",
        banner_description: "Real-time store inventory management with live multi-currency pricing and POS checkout.",
        banner_eyebrow: activeStore?.attributes?.name || "StockMate POS",
        banner_image_url: "/uploads/northstar/banners/banner-northstar-hero.webp",
        show_browse_catalog_btn: true,
        browse_catalog_btn_text: "Browse Catalog",
        browse_catalog_btn_url: "/user/products",
        show_open_pos_btn: true,
        open_pos_btn_text: "Open POS",
        open_pos_btn_url: "/user/pos",
    };

    const banner = dashboardConfig?.banner || defaultBanner;
    const categories = dashboardConfig?.categories || [];

    const handleCategoryClick = (e, cat) => {
        e.preventDefault();
        if (cat.product_category_id) {
            navigate(`/user/products?category_id=${cat.product_category_id}`);
        } else {
            navigate("/user/products");
        }
    };

    return (
        <section className="fm-promo-section mb-4" aria-label="Store Highlights & Quick Categories">
            {/* Custom Store Banner */}
            <div className="fm-hero-banner">
                <img
                    src={banner?.banner_image_url || "/uploads/northstar/banners/banner-northstar-hero.webp"}
                    alt={banner?.banner_title || "Store Banner"}
                    className="fm-hero-banner-bg"
                    loading="lazy"
                />
                <div className="fm-hero-banner-overlay">
                    <div className="fm-hero-text-block">
                        {banner?.banner_eyebrow && (
                            <span className="fm-hero-eyebrow">{banner.banner_eyebrow}</span>
                        )}
                        <h3 className="fm-hero-title">
                            {banner?.banner_title || activeStore?.attributes?.name || "StockMate POS Essentials"}
                        </h3>
                        <p className="fm-hero-sub">
                            {banner?.banner_description ||
                                "Real-time store inventory management with live multi-currency pricing and POS checkout."}
                        </p>
                    </div>

                    <div className="d-flex flex-wrap align-items-center gap-2 mt-2 mt-md-0">
                        {banner?.show_browse_catalog_btn && (
                            <Link
                                to={banner.browse_catalog_btn_url || "/user/products"}
                                className="btn btn-primary btn-sm px-3 shadow-sm"
                            >
                                {banner.browse_catalog_btn_text || "Browse Catalog"}
                            </Link>
                        )}
                        {banner?.show_open_pos_btn && (
                            <Link
                                to={banner.open_pos_btn_url || "/user/pos"}
                                className="btn btn-light btn-sm px-3 fw-semibold shadow-sm"
                            >
                                {banner.open_pos_btn_text || "Open POS"}
                            </Link>
                        )}
                        {canManage && (
                            <Link
                                to="/user/dashboard-customization"
                                className="btn btn-sm px-3 ms-md-1 fm-hero-btn-customize"
                                title="Customize this store's dashboard banner and categories"
                            >
                                <FontAwesomeIcon icon={faSliders} className="me-1" />
                                <span>Customize</span>
                            </Link>
                        )}
                    </div>
                </div>
            </div>

            {/* Dynamic Dashboard Categories Grid (Max 8 cards, 4 per row on desktop) */}
            {categories.length > 0 ? (
                <div className="fm-promo-grid">
                    {categories.map((tile) => (
                        <a
                            key={tile.id}
                            href={`/user/products?category_id=${tile.product_category_id}`}
                            onClick={(e) => handleCategoryClick(e, tile)}
                            className="fm-promo-tile"
                            title={`View products in ${tile.display_title}`}
                        >
                            <img
                                src={tile.image_url || "/uploads/northstar/categories/cat-fresh-produce.webp"}
                                alt={tile.display_title}
                                loading="lazy"
                            />
                            <div className="fm-promo-tile-scrim">
                                <div className="fm-promo-tile-heading">
                                    <CategoryIcon type={tile.icon} />
                                    <p className="fm-promo-tile-title">{tile.display_title}</p>
                                </div>
                                {tile.description && (
                                    <p className="fm-promo-tile-sub">{tile.description}</p>
                                )}
                            </div>
                        </a>
                    ))}
                </div>
            ) : (
                !isLoading && (
                    <div className="stockmate-empty-categories text-center p-4 mt-3 bg-white rounded-3 shadow-sm border">
                        <div className="empty-state-icon-wrap mx-auto mb-2 text-warning">
                            <FontAwesomeIcon icon={faBoxes} className="fs-1" />
                        </div>
                        <h5 className="fw-bold text-dark mb-1">
                            No Dashboard Categories Configured
                        </h5>
                        <p className="text-muted small mb-3 max-w-md mx-auto">
                            Visual shortcuts have not been configured for{" "}
                            <strong>{activeStore?.attributes?.name || "this store"}</strong> yet. You can add up to 8 category shortcuts for fast POS &amp; product access.
                        </p>
                        {canManage && (
                            <Link
                                to="/user/dashboard-customization"
                                className="btn btn-primary btn-sm px-4"
                            >
                                <FontAwesomeIcon icon={faPlus} className="me-1" />
                                <span>Configure Dashboard Categories</span>
                            </Link>
                        )}
                    </div>
                )
            )}
        </section>
    );
};

export default DynamicDashboardCategories;
