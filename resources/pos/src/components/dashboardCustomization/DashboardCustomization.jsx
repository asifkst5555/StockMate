import React, { useEffect, useState, useCallback } from "react";
import { useSelector, useDispatch } from "react-redux";
import { Modal, Button, Form, Spinner } from "react-bootstrap";
import ImageCropUpload from "../../shared/image-upload/ImageCropUpload";
import ThemedSelect from "../../shared/select/ThemedSelect";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import {
    faSliders,
    faPlus,
    faEdit,
    faTrash,
    faImage,
    faEye,
    faCheck,
    faTimes,
    faStore,
    faBoxes,
    faLeaf,
    faShoppingBasket,
    faGlassWater,
    faTruck,
    faReceipt,
    faTag,
    faStar,
    faFire,
} from "@fortawesome/free-solid-svg-icons";
import MasterLayout from "../MasterLayout";
import TabTitle from "../../shared/tab-title/TabTitle";
import TopProgressBar from "../../shared/components/loaders/TopProgressBar";
import apiConfig from "../../config/apiConfig";
import { addToast } from "../../store/action/toastAction";
import { useInteraction } from "../../shared/interaction/InteractionProvider";
import { toastType } from "../../constants";
import "./DashboardCustomization.css";

const AVAILABLE_ICONS = [
    { value: "leaf", label: "Leaf / Produce", icon: faLeaf },
    { value: "shopping-basket", label: "Basket / Grocery", icon: faShoppingBasket },
    { value: "cup-soda", label: "Beverage / Drink", icon: faGlassWater },
    { value: "house", label: "Store / Household", icon: faStore },
    { value: "truck", label: "Truck / Logistics", icon: faTruck },
    { value: "receipt", label: "Receipt / Orders", icon: faReceipt },
    { value: "tag", label: "Tag / Discount", icon: faTag },
    { value: "star", label: "Star / Featured", icon: faStar },
    { value: "fire", label: "Fire / Hot Deals", icon: faFire },
    { value: "boxes", label: "Boxes / Inventory", icon: faBoxes },
];

const CategoryIconPreview = ({ type }) => {
    const found = AVAILABLE_ICONS.find((i) => i.value === type);
    const icon = found ? found.icon : faLeaf;
    return <FontAwesomeIcon icon={icon} className="me-2 text-warning" />;
};

const DashboardCustomization = () => {
    const dispatch = useDispatch();
    const { stores } = useSelector((state) => state);

    const activeStore = stores?.find((s) => s?.attributes?.active) || stores?.[0];
    const [selectedStoreId, setSelectedStoreId] = useState(activeStore?.id || "");

    const [activeTab, setActiveTab] = useState("categories"); // 'categories' or 'banner'
    const [isLoading, setIsLoading] = useState(true);
    const [customData, setCustomData] = useState(null);

    // Banner Form State
    const [bannerForm, setBannerForm] = useState({
        banner_title: "",
        banner_description: "",
        banner_eyebrow: "",
        show_browse_catalog_btn: true,
        browse_catalog_btn_text: "Browse Catalog",
        browse_catalog_btn_url: "/user/products",
        show_open_pos_btn: true,
        open_pos_btn_text: "Open POS",
        open_pos_btn_url: "/user/pos",
    });
    const [bannerImageFile, setBannerImageFile] = useState(null);
    const [bannerImagePreview, setBannerImagePreview] = useState(null);
    const [isSavingBanner, setIsSavingBanner] = useState(false);

    // Category Modal State
    const [showCatModal, setShowCatModal] = useState(false);
    const [editingCategory, setEditingCategory] = useState(null);
    const [catForm, setCatForm] = useState({
        product_category_id: "",
        display_title: "",
        description: "",
        icon: "leaf",
        sort_order: 1,
        is_active: true,
    });
    const [catImageFile, setCatImageFile] = useState(null);
    const [catImagePreview, setCatImagePreview] = useState(null);
    const [isSavingCat, setIsSavingCat] = useState(false);

    // Load customization data
    const loadCustomization = useCallback(async (storeId) => {
        if (!storeId) return;
        setIsLoading(true);
        try {
            const res = await apiConfig.get(`dashboard-customization?store_id=${storeId}`);
            if (res?.data?.data) {
                const data = res.data.data;
                setCustomData(data);
                if (data.banner) {
                    setBannerForm({
                        banner_title: data.banner.banner_title || "",
                        banner_description: data.banner.banner_description || "",
                        banner_eyebrow: data.banner.banner_eyebrow || "",
                        show_browse_catalog_btn: Boolean(data.banner.show_browse_catalog_btn),
                        browse_catalog_btn_text: data.banner.browse_catalog_btn_text || "Browse Catalog",
                        browse_catalog_btn_url: data.banner.browse_catalog_btn_url || "/user/products",
                        show_open_pos_btn: Boolean(data.banner.show_open_pos_btn),
                        open_pos_btn_text: data.banner.open_pos_btn_text || "Open POS",
                        open_pos_btn_url: data.banner.open_pos_btn_url || "/user/pos",
                    });
                    setBannerImagePreview(data.banner.banner_image_url);
                }
            }
        } catch (err) {
            dispatch(
                addToast({
                    text: err?.response?.data?.message || "Failed to load customization data",
                    type: toastType.ERROR,
                })
            );
        } finally {
            setIsLoading(false);
        }
    }, [dispatch]);

    useEffect(() => {
        if (activeStore?.id && !selectedStoreId) {
            setSelectedStoreId(activeStore.id);
        }
    }, [activeStore?.id, selectedStoreId]);

    useEffect(() => {
        if (selectedStoreId) {
            loadCustomization(selectedStoreId);
        }
    }, [selectedStoreId, loadCustomization]);

    // Handle Store Switch in UI
    const handleStoreChange = (e) => {
        const newId = e.target.value;
        setSelectedStoreId(newId);
    };

    // Save Banner
    const handleSaveBanner = async (e) => {
        e.preventDefault();
        setIsSavingBanner(true);
        try {
            const formData = new FormData();
            formData.append("store_id", selectedStoreId);
            formData.append("banner_title", bannerForm.banner_title);
            formData.append("banner_description", bannerForm.banner_description);
            formData.append("banner_eyebrow", bannerForm.banner_eyebrow);
            formData.append("show_browse_catalog_btn", bannerForm.show_browse_catalog_btn ? "1" : "0");
            formData.append("browse_catalog_btn_text", bannerForm.browse_catalog_btn_text);
            formData.append("browse_catalog_btn_url", bannerForm.browse_catalog_btn_url);
            formData.append("show_open_pos_btn", bannerForm.show_open_pos_btn ? "1" : "0");
            formData.append("open_pos_btn_text", bannerForm.open_pos_btn_text);
            formData.append("open_pos_btn_url", bannerForm.open_pos_btn_url);

            if (bannerImageFile) {
                formData.append("banner_image", bannerImageFile);
            }

            const res = await apiConfig.post("dashboard-customization/banner", formData, {
                headers: { "Content-Type": "multipart/form-data" },
            });

            dispatch(
                addToast({
                    text: res?.data?.message || "Store banner updated successfully",
                    type: toastType.SUCCESS,
                })
            );
            loadCustomization(selectedStoreId);
        } catch (err) {
            dispatch(
                addToast({
                    text: err?.response?.data?.message || "Failed to save banner",
                    type: toastType.ERROR,
                })
            );
        } finally {
            setIsSavingBanner(false);
        }
    };

    // Open Add Modal
    const handleOpenAddCat = () => {
        setEditingCategory(null);
        setCatForm({
            product_category_id: customData?.available_product_categories?.[0]?.id || "",
            display_title: customData?.available_product_categories?.[0]?.name || "",
            description: "",
            icon: "leaf",
            sort_order: (customData?.categories?.length || 0) + 1,
            is_active: true,
        });
        setCatImageFile(null);
        setCatImagePreview(null);
        setShowCatModal(true);
    };

    // Open Edit Modal
    const handleOpenEditCat = (cat) => {
        setEditingCategory(cat);
        setCatForm({
            product_category_id: cat.product_category_id,
            display_title: cat.display_title,
            description: cat.description || "",
            icon: cat.icon || "leaf",
            sort_order: cat.sort_order || 1,
            is_active: Boolean(cat.is_active),
        });
        setCatImageFile(null);
        setCatImagePreview(cat.image_url);
        setShowCatModal(true);
    };

    // Save Category (Create / Update)
    const handleSaveCategory = async (e) => {
        e.preventDefault();
        if (!catForm.product_category_id) {
            dispatch(addToast({ text: "Please select a main product category", type: toastType.ERROR }));
            return;
        }
        if (!catForm.display_title.trim()) {
            dispatch(addToast({ text: "Display title is required", type: toastType.ERROR }));
            return;
        }

        setIsSavingCat(true);
        try {
            const formData = new FormData();
            formData.append("store_id", selectedStoreId);
            formData.append("product_category_id", catForm.product_category_id);
            formData.append("display_title", catForm.display_title);
            formData.append("description", catForm.description);
            formData.append("icon", catForm.icon);
            formData.append("sort_order", catForm.sort_order);
            formData.append("is_active", catForm.is_active ? "1" : "0");

            if (catImageFile) {
                formData.append("image", catImageFile);
            }

            let res;
            if (editingCategory) {
                res = await apiConfig.post(`dashboard-customization/categories/${editingCategory.id}`, formData, {
                    headers: { "Content-Type": "multipart/form-data" },
                });
            } else {
                res = await apiConfig.post("dashboard-customization/categories", formData, {
                    headers: { "Content-Type": "multipart/form-data" },
                });
            }

            dispatch(
                addToast({
                    text: res?.data?.message || "Category saved successfully",
                    type: toastType.SUCCESS,
                })
            );
            setShowCatModal(false);
            loadCustomization(selectedStoreId);
        } catch (err) {
            dispatch(
                addToast({
                    text: err?.response?.data?.message || "Failed to save category",
                    type: toastType.ERROR,
                })
            );
        } finally {
            setIsSavingCat(false);
        }
    };

    // Delete Category
    const { confirmAction } = useInteraction();
    const handleDeleteCat = async (catId) => {
        await confirmAction({
            title: "Remove Dashboard Shortcut?",
            message: "Are you sure you want to remove this dashboard category shortcut? (Underlying product category will NOT be deleted).",
            variant: "danger",
            confirmText: "Yes, Remove",
            cancelText: "Cancel",
            onConfirm: async () => {
                try {
                    const res = await apiConfig.delete(`dashboard-customization/categories/${catId}`);
                    dispatch(addToast({ text: res?.data?.message || "Shortcut removed", type: toastType.SUCCESS }));
                    loadCustomization(selectedStoreId);
                } catch (err) {
                    const msg = err?.response?.data?.message || "Failed to delete shortcut";
                    dispatch(addToast({ text: msg, type: toastType.ERROR }));
                    throw new Error(msg);
                }
            },
        });
    };

    // Toggle Active Status
    const handleToggleStatus = async (catId) => {
        try {
            const res = await apiConfig.post(`dashboard-customization/categories/${catId}/toggle-status`);
            dispatch(addToast({ text: res?.data?.message || "Status updated", type: toastType.SUCCESS }));
            loadCustomization(selectedStoreId);
        } catch (err) {
            dispatch(addToast({ text: err?.response?.data?.message || "Failed to update status", type: toastType.ERROR }));
        }
    };

    const categoriesCount = customData?.categories?.length || 0;
    const canAddMore = categoriesCount < 8;

    return (
        <MasterLayout>
            <TopProgressBar />
            <TabTitle title="Dashboard Customization | StockMate" />

            <div className="dc-container">
                {/* Store Header & Switcher */}
                <div className="dc-header d-flex flex-wrap align-items-center justify-content-between gap-3">
                    <div className="d-flex align-items-center gap-3">
                        <div className="p-2 bg-light-primary rounded-3 text-primary">
                            <FontAwesomeIcon icon={faSliders} className="fs-3" />
                        </div>
                        <div>
                            <h4 className="fw-bold text-dark mb-0">Dashboard Customization</h4>
                            <p className="text-muted small mb-0">
                                Configure store-specific hero banner and dynamic category shortcuts (Max 8).
                            </p>
                        </div>
                    </div>

                    <div className="d-flex align-items-center gap-2">
                        <span className="text-muted small fw-semibold">Target Store:</span>
                        <div style={{ minWidth: "220px" }}>
                            <ThemedSelect
                                size="sm"
                                ariaLabel="Target store"
                                value={String(selectedStoreId || "")}
                                onChange={(val) => setSelectedStoreId(val)}
                                options={
                                    Array.isArray(stores)
                                        ? stores.map((s) => ({
                                              value: String(s.id),
                                              label: s?.attributes?.name || `Store #${s.id}`,
                                          }))
                                        : []
                                }
                            />
                        </div>
                    </div>
                </div>

                {/* Navigation Tabs */}
                <div className="dc-nav-tabs">
                    <button
                        type="button"
                        className={`dc-tab-btn ${activeTab === "categories" ? "active" : ""}`}
                        onClick={() => setActiveTab("categories")}
                    >
                        <FontAwesomeIcon icon={faBoxes} />
                        <span>Dashboard Categories ({categoriesCount}/8)</span>
                    </button>
                    <button
                        type="button"
                        className={`dc-tab-btn ${activeTab === "banner" ? "active" : ""}`}
                        onClick={() => setActiveTab("banner")}
                    >
                        <FontAwesomeIcon icon={faImage} />
                        <span>Store Hero Banner</span>
                    </button>
                </div>

                {isLoading ? (
                    <div className="text-center py-5">
                        <Spinner animation="border" variant="primary" />
                        <p className="text-muted mt-2">Loading store configuration...</p>
                    </div>
                ) : (
                    <>
                        {/* TAB 1: CATEGORIES */}
                        {activeTab === "categories" && (
                            <div className="dc-card">
                                <div className="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
                                    <div>
                                        <h5 className="dc-card-title mb-1">
                                            <FontAwesomeIcon icon={faBoxes} className="text-primary" />
                                            <span>Dynamic Category Shortcuts</span>
                                            <span className="badge bg-light-primary text-primary ms-2 fs-8">
                                                {categoriesCount} of 8 Configured
                                            </span>
                                        </h5>
                                        <p className="dc-card-desc mb-0">
                                            Visual shortcut cards displayed on this store's dashboard. Clicking a card opens the product list filtered by that category.
                                        </p>
                                    </div>

                                    <Button
                                        variant="primary"
                                        size="sm"
                                        disabled={!canAddMore}
                                        onClick={handleOpenAddCat}
                                        className="d-flex align-items-center gap-2"
                                    >
                                        <FontAwesomeIcon icon={faPlus} />
                                        <span>Add Dashboard Category</span>
                                    </Button>
                                </div>

                                {!canAddMore && (
                                    <div className="alert alert-info py-2 px-3 small mb-3">
                                        You have reached the maximum limit of 8 dashboard categories for this store. To add a new one, please remove or edit an existing one.
                                    </div>
                                )}

                                {categoriesCount === 0 ? (
                                    <div className="text-center py-5 border rounded-3 bg-light">
                                        <FontAwesomeIcon icon={faBoxes} className="fs-1 text-muted mb-2" />
                                        <h6 className="fw-bold text-dark">No Categories Configured for This Store</h6>
                                        <p className="text-muted small mb-3">
                                            Add up to 8 visual category cards to personalize your dashboard.
                                        </p>
                                        <Button variant="primary" size="sm" onClick={handleOpenAddCat}>
                                            <FontAwesomeIcon icon={faPlus} className="me-1" />
                                            <span>Add First Category</span>
                                        </Button>
                                    </div>
                                ) : (
                                    <div className="dc-categories-grid">
                                        {customData.categories.map((cat) => (
                                            <div
                                                key={cat.id}
                                                className={`dc-category-item ${!cat.is_active ? "is-inactive" : ""}`}
                                            >
                                                {/* Card Preview Area */}
                                                <div className="dc-cat-preview">
                                                    <img
                                                        src={cat.image_url || "/uploads/northstar/categories/cat-fresh-produce.webp"}
                                                        alt={cat.display_title}
                                                    />
                                                    <div className="dc-cat-preview-overlay">
                                                        <div className="d-flex align-items-center gap-1">
                                                            <CategoryIconPreview type={cat.icon} />
                                                            <p className="dc-cat-preview-title">{cat.display_title}</p>
                                                        </div>
                                                        {cat.description && (
                                                            <p className="dc-cat-preview-sub">{cat.description}</p>
                                                        )}
                                                    </div>
                                                </div>

                                                {/* Meta Info & Actions */}
                                                <div className="dc-category-body">
                                                    <div className="dc-meta-row">
                                                        <span>Linked Category:</span>
                                                        <span className="fw-semibold text-dark">{cat.category_name}</span>
                                                    </div>
                                                    <div className="dc-meta-row">
                                                        <span>Sort Order:</span>
                                                        <span className="badge bg-light-info text-info">#{cat.sort_order}</span>
                                                    </div>
                                                    <div className="dc-meta-row">
                                                        <span>Status:</span>
                                                        <span
                                                            className={`badge ${
                                                                cat.is_active ? "bg-light-success text-success" : "bg-light-danger text-danger"
                                                            }`}
                                                        >
                                                            {cat.is_active ? "Active" : "Disabled"}
                                                        </span>
                                                    </div>

                                                    <div className="dc-actions-row">
                                                        <Button
                                                            variant="link"
                                                            size="sm"
                                                            className="p-0 text-muted"
                                                            onClick={() => handleToggleStatus(cat.id)}
                                                            title={cat.is_active ? "Click to disable" : "Click to enable"}
                                                        >
                                                            <FontAwesomeIcon
                                                                icon={cat.is_active ? faTimes : faCheck}
                                                                className={cat.is_active ? "text-danger" : "text-success"}
                                                            />{" "}
                                                            <span className="small">{cat.is_active ? "Disable" : "Enable"}</span>
                                                        </Button>

                                                        <div className="d-flex gap-2">
                                                            <Button
                                                                variant="outline-primary"
                                                                size="sm"
                                                                className="px-2 py-1"
                                                                onClick={() => handleOpenEditCat(cat)}
                                                                title="Edit"
                                                            >
                                                                <FontAwesomeIcon icon={faEdit} />
                                                            </Button>
                                                            <Button
                                                                variant="outline-danger"
                                                                size="sm"
                                                                className="px-2 py-1"
                                                                onClick={() => handleDeleteCat(cat.id)}
                                                                title="Delete shortcut"
                                                            >
                                                                <FontAwesomeIcon icon={faTrash} />
                                                            </Button>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        ))}
                                    </div>
                                )}
                            </div>
                        )}

                        {/* TAB 2: HERO BANNER */}
                        {activeTab === "banner" && (
                            <div className="dc-card">
                                <h5 className="dc-card-title mb-1">
                                    <FontAwesomeIcon icon={faImage} className="text-primary" />
                                    <span>Store Hero Banner Configuration</span>
                                </h5>
                                <p className="dc-card-desc">
                                    Customize the hero banner displayed at the top of this store's dashboard.
                                </p>

                                <Form onSubmit={handleSaveBanner}>
                                    <div className="row g-3">
                                        <div className="col-12 col-md-6">
                                            <Form.Group className="mb-3">
                                                <Form.Label className="fw-semibold">Banner Eyebrow Badge</Form.Label>
                                                <Form.Control
                                                    type="text"
                                                    placeholder="e.g. NorthStar Market • NYC"
                                                    value={bannerForm.banner_eyebrow}
                                                    onChange={(e) =>
                                                        setBannerForm({ ...bannerForm, banner_eyebrow: e.target.value })
                                                    }
                                                />
                                            </Form.Group>

                                            <Form.Group className="mb-3">
                                                <Form.Label className="fw-semibold">Banner Main Title</Form.Label>
                                                <Form.Control
                                                    type="text"
                                                    placeholder="e.g. NorthStar Market – Everyday American Essentials"
                                                    value={bannerForm.banner_title}
                                                    onChange={(e) =>
                                                        setBannerForm({ ...bannerForm, banner_title: e.target.value })
                                                    }
                                                />
                                            </Form.Group>

                                            <Form.Group className="mb-3">
                                                <Form.Label className="fw-semibold">Banner Description / Subtitle</Form.Label>
                                                <Form.Control
                                                    as="textarea"
                                                    rows={3}
                                                    placeholder="Enter store description or promotional highlights..."
                                                    value={bannerForm.banner_description}
                                                    onChange={(e) =>
                                                        setBannerForm({ ...bannerForm, banner_description: e.target.value })
                                                    }
                                                />
                                            </Form.Group>
                                        </div>

                                        <div className="col-12 col-md-6">
                                            <Form.Group className="mb-3">
                                                <ImageCropUpload
                                                    label="Custom Banner Background Image"
                                                    outputProfile="landscape"
                                                    initialImage={bannerImagePreview}
                                                    helperText="Recommended size: 1200×320px. Max 5MB (JPG, PNG, WEBP)."
                                                    onCropComplete={({ file, previewUrl }) => {
                                                        setBannerImageFile(file);
                                                        setBannerImagePreview(previewUrl);
                                                    }}
                                                />
                                            </Form.Group>

                                            <div className="row g-2">
                                                <div className="col-12 col-sm-6">
                                                    <Form.Check
                                                        type="switch"
                                                        id="show-browse-catalog"
                                                        label="Show 'Browse Catalog' Button"
                                                        checked={bannerForm.show_browse_catalog_btn}
                                                        onChange={(e) =>
                                                            setBannerForm({
                                                                ...bannerForm,
                                                                show_browse_catalog_btn: e.target.checked,
                                                            })
                                                        }
                                                        className="fw-semibold mb-2"
                                                    />
                                                    <Form.Control
                                                        type="text"
                                                        size="sm"
                                                        placeholder="Button text"
                                                        value={bannerForm.browse_catalog_btn_text}
                                                        onChange={(e) =>
                                                            setBannerForm({
                                                                ...bannerForm,
                                                                browse_catalog_btn_text: e.target.value,
                                                            })
                                                        }
                                                        disabled={!bannerForm.show_browse_catalog_btn}
                                                    />
                                                </div>

                                                <div className="col-12 col-sm-6">
                                                    <Form.Check
                                                        type="switch"
                                                        id="show-open-pos"
                                                        label="Show 'Open POS' Button"
                                                        checked={bannerForm.show_open_pos_btn}
                                                        onChange={(e) =>
                                                            setBannerForm({
                                                                ...bannerForm,
                                                                show_open_pos_btn: e.target.checked,
                                                            })
                                                        }
                                                        className="fw-semibold mb-2"
                                                    />
                                                    <Form.Control
                                                        type="text"
                                                        size="sm"
                                                        placeholder="Button text"
                                                        value={bannerForm.open_pos_btn_text}
                                                        onChange={(e) =>
                                                            setBannerForm({
                                                                ...bannerForm,
                                                                open_pos_btn_text: e.target.value,
                                                            })
                                                        }
                                                        disabled={!bannerForm.show_open_pos_btn}
                                                    />
                                                </div>
                                            </div>
                                        </div>

                                        {/* Live Banner Preview Box */}
                                        <div className="col-12 mt-4">
                                            <h6 className="fw-bold text-dark mb-2">Live Banner Preview:</h6>
                                            <div className="fm-hero-banner" style={{ minHeight: "130px" }}>
                                                <img
                                                    src={bannerImagePreview || "/uploads/northstar/banners/banner-northstar-hero.webp"}
                                                    alt="Preview"
                                                    className="fm-hero-banner-bg"
                                                />
                                                <div className="fm-hero-banner-overlay" style={{ minHeight: "130px" }}>
                                                    <div className="fm-hero-text-block">
                                                        {bannerForm.banner_eyebrow && (
                                                            <span className="fm-hero-eyebrow">{bannerForm.banner_eyebrow}</span>
                                                        )}
                                                        <h4 className="fm-hero-title mb-1">
                                                            {bannerForm.banner_title || "Store Title"}
                                                        </h4>
                                                        <p className="fm-hero-sub">
                                                            {bannerForm.banner_description || "Store description preview..."}
                                                        </p>
                                                    </div>
                                                    <div className="d-flex gap-2">
                                                        {bannerForm.show_browse_catalog_btn && (
                                                            <span className="btn btn-primary btn-sm px-3 disabled">
                                                                {bannerForm.browse_catalog_btn_text || "Browse Catalog"}
                                                            </span>
                                                        )}
                                                        {bannerForm.show_open_pos_btn && (
                                                            <span className="btn btn-light btn-sm px-3 fw-semibold disabled">
                                                                {bannerForm.open_pos_btn_text || "Open POS"}
                                                            </span>
                                                        )}
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <div className="col-12 text-end mt-4">
                                            <Button
                                                type="submit"
                                                variant="primary"
                                                disabled={isSavingBanner}
                                                className="px-4"
                                            >
                                                {isSavingBanner ? "Saving..." : "Save Banner Configuration"}
                                            </Button>
                                        </div>
                                    </div>
                                </Form>
                            </div>
                        )}
                    </>
                )}
            </div>

            {/* ADD / EDIT CATEGORY MODAL */}
            <Modal show={showCatModal} onHide={() => setShowCatModal(false)} centered size="lg">
                <Modal.Header closeButton>
                    <Modal.Title className="fw-bold">
                        {editingCategory ? "Edit Dashboard Category" : "Add Dashboard Category Shortcut"}
                    </Modal.Title>
                </Modal.Header>
                <Form onSubmit={handleSaveCategory}>
                    <Modal.Body>
                        <div className="row g-3">
                            <div className="col-12 col-md-6">
                                <Form.Group className="mb-3">
                                    <Form.Label className="fw-semibold">
                                        Linked Main Product Category <span className="text-danger">*</span>
                                    </Form.Label>
                                    <ThemedSelect
                                        value={String(catForm.product_category_id || "")}
                                        onChange={(id) => {
                                            const selectedCat = customData?.available_product_categories?.find(
                                                (c) => String(c.id) === String(id)
                                            );
                                            setCatForm({
                                                ...catForm,
                                                product_category_id: id,
                                                display_title: catForm.display_title || selectedCat?.name || "",
                                            });
                                        }}
                                        placeholder="-- Select Main Category --"
                                        options={[
                                            { value: "", label: "-- Select Main Category --" },
                                            ...(customData?.available_product_categories || []).map((c) => ({
                                                value: String(c.id),
                                                label: c.name,
                                            })),
                                        ]}
                                    />
                                    <Form.Text className="text-muted">
                                        Links to an existing category for product filtering.
                                    </Form.Text>
                                </Form.Group>

                                <Form.Group className="mb-3">
                                    <Form.Label className="fw-semibold">
                                        Dashboard Display Title <span className="text-danger">*</span>
                                    </Form.Label>
                                    <Form.Control
                                        type="text"
                                        placeholder="e.g. Fresh Produce & Organic"
                                        value={catForm.display_title}
                                        onChange={(e) =>
                                            setCatForm({ ...catForm, display_title: e.target.value })
                                        }
                                        required
                                    />
                                </Form.Group>

                                <Form.Group className="mb-3">
                                    <Form.Label className="fw-semibold">Short Description / Subtitle</Form.Label>
                                    <Form.Control
                                        type="text"
                                        placeholder="e.g. Apples, bananas, avocados & greens"
                                        value={catForm.description}
                                        onChange={(e) =>
                                            setCatForm({ ...catForm, description: e.target.value })
                                        }
                                    />
                                </Form.Group>
                            </div>

                            <div className="col-12 col-md-6">
                                <Form.Group className="mb-3">
                                    <Form.Label className="fw-semibold">Card Icon Decoration</Form.Label>
                                    <ThemedSelect
                                        value={catForm.icon}
                                        onChange={(val) => setCatForm({ ...catForm, icon: val })}
                                        options={AVAILABLE_ICONS.map((i) => ({
                                            value: i.value,
                                            label: i.label,
                                        }))}
                                    />
                                </Form.Group>

                                <div className="row g-2 mb-3">
                                    <div className="col-6">
                                        <Form.Label className="fw-semibold">Display Order (1-8)</Form.Label>
                                        <Form.Control
                                            type="number"
                                            min={1}
                                            max={8}
                                            value={catForm.sort_order}
                                            onChange={(e) =>
                                                setCatForm({ ...catForm, sort_order: parseInt(e.target.value) || 1 })
                                            }
                                        />
                                    </div>
                                    <div className="col-6 d-flex align-items-center mt-4">
                                        <Form.Check
                                            type="switch"
                                            id="cat-active-switch"
                                            label="Active on Dashboard"
                                            checked={catForm.is_active}
                                            onChange={(e) =>
                                                setCatForm({ ...catForm, is_active: e.target.checked })
                                            }
                                            className="fw-semibold"
                                        />
                                    </div>
                                </div>

                                <Form.Group className="mb-3">
                                    <ImageCropUpload
                                        label="Custom Dashboard Card Image (Independent)"
                                        outputProfile="square"
                                        initialImage={catImagePreview}
                                        helperText="Independent of main category image (1:1 square crop). Changing this will not affect the catalog."
                                        onCropComplete={({ file, previewUrl }) => {
                                            setCatImageFile(file);
                                            setCatImagePreview(previewUrl);
                                        }}
                                    />
                                </Form.Group>
                            </div>

                            {/* Live Card Preview Box in Modal */}
                            <div className="col-12">
                                <h6 className="fw-bold text-dark mb-1">Live Card Preview:</h6>
                                <div className="dc-preview-box">
                                    <div style={{ maxWidth: "340px" }}>
                                        <div className="fm-promo-tile" style={{ pointerEvents: "none" }}>
                                            <img
                                                src={
                                                    catImagePreview ||
                                                    "/uploads/northstar/categories/cat-fresh-produce.webp"
                                                }
                                                alt="Preview"
                                            />
                                            <div className="fm-promo-tile-scrim">
                                                <div className="fm-promo-tile-heading">
                                                    <CategoryIconPreview type={catForm.icon} />
                                                    <p className="fm-promo-tile-title">
                                                        {catForm.display_title || "Category Title"}
                                                    </p>
                                                </div>
                                                {catForm.description && (
                                                    <p className="fm-promo-tile-sub">{catForm.description}</p>
                                                )}
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </Modal.Body>
                    <Modal.Footer>
                        <Button variant="secondary" onClick={() => setShowCatModal(false)}>
                            Cancel
                        </Button>
                        <Button variant="primary" type="submit" disabled={isSavingCat}>
                            {isSavingCat ? "Saving..." : editingCategory ? "Update Shortcut" : "Create Shortcut"}
                        </Button>
                    </Modal.Footer>
                </Form>
            </Modal>
        </MasterLayout>
    );
};

export default DashboardCustomization;
