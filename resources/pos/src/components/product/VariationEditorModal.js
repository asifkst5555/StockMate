import React, { useEffect, useRef, useState } from "react";
import { Alert, Button, Form, Modal, Spinner } from "react-bootstrap-v5";
import { useDispatch } from "react-redux";
import apiConfig from "../../config/apiConfig";
import { toastType } from "../../constants";
import { addToast } from "../../store/action/toastAction";
import { canViewProductCost } from "./productPriceHelpers";
import { PACK_SIZE_UNITS, formatPackSizeLabel } from "./productWarehouseStockHelpers";
import { useProductTranslator } from "./productI18n";
import ThemedSelect from "../../shared/select/ThemedSelect";
import ImageCropUpload from "../../shared/image-upload/ImageCropUpload";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import { faTrash } from "@fortawesome/free-solid-svg-icons";

const toStr = (v) => (v === null || v === undefined ? "" : String(v));

const VariationEditorModal = ({
    show,
    handleClose,
    mainProduct,
    variation,
    config,
    onSaved,
}) => {
    const dispatch = useDispatch();
    const t = useProductTranslator();
    const isEdit = Boolean(variation?.id);
    const showCost = canViewProductCost(config);

    const [variationName, setVariationName] = useState("");
    const [code, setCode] = useState("");
    const [productCode, setProductCode] = useState("");
    const [productCost, setProductCost] = useState("");
    const [productPrice, setProductPrice] = useState("");
    const [showroomPrice, setShowroomPrice] = useState("");
    const [wholesalePrice, setWholesalePrice] = useState("");
    const [packSize, setPackSize] = useState("");
    const [packSizeUnit, setPackSizeUnit] = useState("g");
    const [isActive, setIsActive] = useState(true);
    const [imageFile, setImageFile] = useState(null);
    const [imagePreview, setImagePreview] = useState("");
    const [existingOwnImage, setExistingOwnImage] = useState("");
    const [removeImage, setRemoveImage] = useState(false);
    const [saving, setSaving] = useState(false);
    const [errorMsg, setErrorMsg] = useState("");
    const previewUrlRef = useRef(null);

    const revokePreviewUrl = () => {
        if (previewUrlRef.current && previewUrlRef.current.startsWith("blob:") && typeof URL.revokeObjectURL === "function") {
            URL.revokeObjectURL(previewUrlRef.current);
        }
        previewUrlRef.current = null;
    };

    useEffect(() => {
        if (!show) {
            revokePreviewUrl();
            return;
        }
        setErrorMsg("");
        setImageFile(null);
        setRemoveImage(false);
        revokePreviewUrl();
        if (variation) {
            setVariationName(
                variation?.variation_product?.variation_type_name ||
                    variation?.variation_type_name ||
                    ""
            );
            setCode(toStr(variation.code));
            setProductCode(toStr(variation.product_code || variation.code));
            setProductCost(toStr(variation.product_cost));
            setProductPrice(toStr(variation.product_price));
            setShowroomPrice(toStr(variation.showroom_price));
            setWholesalePrice(toStr(variation.wholesale_price));
            setPackSize(toStr(variation.pack_size));
            setPackSizeUnit(toStr(variation.pack_size_unit) || "g");
            setIsActive(variation.is_active !== false);
            const ownUrl = variation?.has_own_image
                ? variation?.images?.imageUrls?.[0] || ""
                : "";
            const fallbackDisplayUrl = variation?.images?.imageUrls?.[0] || "";
            setExistingOwnImage(ownUrl);
            setImagePreview(ownUrl || fallbackDisplayUrl);
        } else {
            setVariationName("");
            setCode("");
            setProductCode("");
            setProductCost("");
            setProductPrice("");
            setShowroomPrice("");
            setWholesalePrice("");
            setPackSize("");
            setPackSizeUnit("g");
            setIsActive(true);
            setExistingOwnImage("");
            setImagePreview("");
        }
    }, [show, variation]);

    useEffect(() => () => revokePreviewUrl(), []);

    const handleVariationCropComplete = ({ file, previewUrl }) => {
        revokePreviewUrl();
        if (previewUrl && previewUrl.startsWith("blob:")) {
            previewUrlRef.current = previewUrl;
        }
        setImageFile(file);
        setRemoveImage(false);
        setImagePreview(previewUrl || "");
        setErrorMsg("");
    };

    const handleRemoveVariationImage = () => {
        revokePreviewUrl();
        setImageFile(null);
        setImagePreview("");
        setRemoveImage(true);
    };

    const handleSubmit = async (e) => {
        e.preventDefault();
        setErrorMsg("");

        if (!variationName.trim()) {
            setErrorMsg("Variation name is required.");
            return;
        }
        if (!code.trim()) {
            setErrorMsg("SKU / Code is required.");
            return;
        }
        if (productPrice === "" || Number(productPrice) < 0 || Number.isNaN(Number(productPrice))) {
            setErrorMsg("Valid non-negative MRP is required.");
            return;
        }

        if (packSize.trim() !== "") {
            const parsedPack = Number(packSize);
            if (!Number.isFinite(parsedPack) || parsedPack <= 0) {
                setErrorMsg(t("product.pack-size.validate.positive", "Pack size must be greater than 0."));
                return;
            }
            if (!packSizeUnit.trim()) {
                setErrorMsg(t("product.pack-size.validate.unit", "Please select a pack size unit."));
                return;
            }
        }

        const formData = new FormData();
        formData.append("variation_name", variationName.trim());
        formData.append("code", code.trim());
        formData.append("product_code", (productCode.trim() || code.trim()));
        formData.append("product_price", String(Number(productPrice)));
        formData.append(
            "showroom_price",
            showroomPrice.trim() === "" ? "" : String(Number(showroomPrice))
        );
        formData.append(
            "wholesale_price",
            wholesalePrice.trim() === "" ? "" : String(Number(wholesalePrice))
        );
        formData.append("pack_size", packSize.trim() === "" ? "" : String(Number(packSize)));
        formData.append("pack_size_unit", packSize.trim() === "" ? "" : packSizeUnit.trim());
        formData.append("is_active", isActive ? "1" : "0");
        if (showCost && productCost.trim() !== "") {
            formData.append("product_cost", String(Number(productCost)));
        }
        if (imageFile) {
            formData.append("image", imageFile);
        } else if (isEdit && removeImage && existingOwnImage) {
            formData.append("remove_image", "1");
        }

        setSaving(true);
        try {
            if (isEdit) {
                await apiConfig.post(`products/${variation.id}/variation`, formData);
                dispatch(addToast({ text: "Variation updated successfully." }));
            } else {
                await apiConfig.post(
                    `main-products/${mainProduct.id}/variations`,
                    formData
                );
                dispatch(addToast({ text: "New variation added successfully." }));
            }
            if (typeof onSaved === "function") {
                onSaved();
            }
            handleClose();
        } catch (err) {
            const errors = err?.response?.data?.errors;
            const firstErr = errors
                ? Object.values(errors).flat()[0]
                : err?.response?.data?.message;
            const msg = firstErr || "Failed to save variation.";
            setErrorMsg(msg);
            dispatch(addToast({ text: msg, type: toastType.ERROR }));
        } finally {
            setSaving(false);
        }
    };

    return (
        <Modal show={show} onHide={handleClose} size="lg" centered>
            <Modal.Header closeButton>
                <Modal.Title>
                    {isEdit
                        ? `${t("product.variations.modal.edit.title", "Edit Variation")} — ${mainProduct?.attributes?.name || ""}`
                        : `${t("product.variations.modal.add.title", "Add New Variation")} — ${mainProduct?.attributes?.name || ""}`}
                </Modal.Title>
            </Modal.Header>
            <Form onSubmit={handleSubmit}>
                <Modal.Body>
                    {errorMsg && (
                        <Alert variant="danger" className="py-2">
                            {errorMsg}
                        </Alert>
                    )}

                    <div className="row g-3">
                        <div className="col-md-6">
                            <Form.Group>
                                <Form.Label htmlFor="var-modal-name">
                                    {t("product.variations.field.name", "Variation Name / Size")} <span className="text-danger">*</span>
                                </Form.Label>
                                <Form.Control
                                    id="var-modal-name"
                                    type="text"
                                    placeholder={t("product.variations.field.name.placeholder", "e.g. ১০০ গ্রাম, 500ml, Large")}
                                    value={variationName}
                                    onChange={(e) => setVariationName(e.target.value)}
                                    required
                                />
                            </Form.Group>
                        </div>

                        <div className="col-md-3">
                            <Form.Group>
                                <Form.Label htmlFor="var-modal-sku">
                                    SKU <span className="text-danger">*</span>
                                </Form.Label>
                                <Form.Control
                                    id="var-modal-sku"
                                    type="text"
                                    placeholder="e.g. HAF-0004"
                                    value={code}
                                    onChange={(e) => setCode(e.target.value)}
                                    required
                                />
                            </Form.Group>
                        </div>

                        <div className="col-md-3">
                            <Form.Group>
                                <Form.Label htmlFor="var-modal-barcode">{t("product.variations.field.barcode", "Barcode")}</Form.Label>
                                <Form.Control
                                    id="var-modal-barcode"
                                    type="text"
                                    placeholder="Optional (defaults to SKU)"
                                    value={productCode}
                                    onChange={(e) => setProductCode(e.target.value)}
                                />
                            </Form.Group>
                        </div>

                        {showCost && (
                            <div className="col-md-3">
                                <Form.Group>
                                    <Form.Label htmlFor="var-modal-cost">Costing</Form.Label>
                                    <Form.Control
                                        id="var-modal-cost"
                                        type="number"
                                        step="any"
                                        min="0"
                                        value={productCost}
                                        onChange={(e) => setProductCost(e.target.value)}
                                    />
                                </Form.Group>
                            </div>
                        )}

                        <div className="col-md-3">
                            <Form.Group>
                                <Form.Label htmlFor="var-modal-mrp">
                                    {t("product.variations.col.mrp", "MRP")} <span className="text-danger">*</span>
                                </Form.Label>
                                <Form.Control
                                    id="var-modal-mrp"
                                    type="number"
                                    step="any"
                                    min="0"
                                    value={productPrice}
                                    onChange={(e) => setProductPrice(e.target.value)}
                                    required
                                />
                            </Form.Group>
                        </div>

                        <div className="col-md-3">
                            <Form.Group>
                                <Form.Label htmlFor="var-modal-showroom">
                                    {t("product.variations.col.showroom", "Showroom Price")}
                                </Form.Label>
                                <Form.Control
                                    id="var-modal-showroom"
                                    type="number"
                                    step="any"
                                    min="0"
                                    value={showroomPrice}
                                    onChange={(e) => setShowroomPrice(e.target.value)}
                                />
                            </Form.Group>
                        </div>

                        <div className="col-md-3">
                            <Form.Group>
                                <Form.Label htmlFor="var-modal-wholesale">
                                    {t("product.variations.col.wholesale", "Wholesale Price")}
                                </Form.Label>
                                <Form.Control
                                    id="var-modal-wholesale"
                                    type="number"
                                    step="any"
                                    min="0"
                                    value={wholesalePrice}
                                    onChange={(e) => setWholesalePrice(e.target.value)}
                                />
                            </Form.Group>
                        </div>

                        <div className="col-12">
                            <div className="p-3 rounded border" style={{ backgroundColor: "#fffaf5", borderColor: "#fed7aa" }}>
                                <div className="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                                    <span className="fw-semibold small text-gray-800">
                                        {t("product.pack-size.section.title", "Pack Size / Net Weight (Optional)")}
                                    </span>
                                    {formatPackSizeLabel(packSize, packSizeUnit) && (
                                        <span className="badge bg-warning text-dark" data-testid="variation-pack-size-preview">
                                            {t("product.pack-size.display.label", "Display Label")}:{" "}
                                            {formatPackSizeLabel(packSize, packSizeUnit)}
                                        </span>
                                    )}
                                </div>
                                <div className="row g-2">
                                    <div className="col-md-6">
                                        <Form.Label htmlFor="var-modal-pack-size" className="small">
                                            {t("product.pack-size.label", "Pack Size")}
                                        </Form.Label>
                                        <Form.Control
                                            id="var-modal-pack-size"
                                            type="number"
                                            step="any"
                                            min="0"
                                            placeholder={t("product.pack-size.placeholder", "e.g. 100, 250, 500")}
                                            value={packSize}
                                            onChange={(e) => setPackSize(e.target.value)}
                                        />
                                    </div>
                                    <div className="col-md-6">
                                        <Form.Label htmlFor="var-modal-pack-unit" className="small">
                                            {t("product.pack-size.unit.label", "Unit")}
                                        </Form.Label>
                                        <ThemedSelect
                                            inputId="var-modal-pack-unit"
                                            value={packSizeUnit}
                                            options={PACK_SIZE_UNITS}
                                            isSearchable={false}
                                            isClearable={false}
                                            onChange={(val) => setPackSizeUnit(val || "")}
                                        />
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div className="col-md-6">
                            <Form.Group>
                                <Form.Label htmlFor="var-modal-status">{t("product.variations.col.status", "Status")}</Form.Label>
                                <ThemedSelect
                                    inputId="var-modal-status"
                                    value={isActive ? "active" : "archived"}
                                    options={[
                                        {
                                            value: "active",
                                            label: t("product.variations.status.active-pos", "Active (Visible in POS)"),
                                        },
                                        {
                                            value: "archived",
                                            label: t("product.variations.status.archived-pos", "Archived (Hidden from POS)"),
                                        },
                                    ]}
                                    isSearchable={false}
                                    isClearable={false}
                                    onChange={(val) => setIsActive(val === "active")}
                                />
                            </Form.Group>
                        </div>

                        <div className="col-12">
                            <Form.Group>
                                <div className="d-flex justify-content-between align-items-center mb-2">
                                    <Form.Label className="mb-0 fw-semibold">
                                        {t("product.variations.field.image", "Variation Image (1:1 Square Crop, Optional)")}
                                    </Form.Label>
                                    {(imageFile || (!removeImage && existingOwnImage)) && (
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline-danger"
                                            onClick={handleRemoveVariationImage}
                                            disabled={saving}
                                            data-testid="remove-variation-image-btn"
                                        >
                                            <FontAwesomeIcon icon={faTrash} className="me-1" />
                                            Remove Image
                                        </Button>
                                    )}
                                </div>
                                <ImageCropUpload
                                    key={`var-img-${variation?.id || "new"}-${removeImage ? "cleared" : "kept"}`}
                                    label=""
                                    outputProfile="square"
                                    previewShape="square"
                                    initialImage={imagePreview}
                                    disabled={saving}
                                    helperText={
                                        imageFile
                                            ? "Cropped variation image ready — click Save Variation to persist."
                                            : isEdit && !existingOwnImage && imagePreview
                                              ? "Currently inheriting parent product image. Upload & crop to set a variation-specific image."
                                              : "Drag & drop or browse a variation image (1:1 square crop, JPEG/PNG/WebP/BMP)"
                                    }
                                    onCropComplete={handleVariationCropComplete}
                                />
                            </Form.Group>
                        </div>
                    </div>
                </Modal.Body>
                <Modal.Footer>
                    <Button variant="secondary" onClick={handleClose} disabled={saving}>
                        {t("globally.cancel-btn", "Cancel")}
                    </Button>
                    <Button
                        type="submit"
                        disabled={saving}
                        style={{ backgroundColor: "#f97316", borderColor: "#f97316" }}
                    >
                        {saving ? (
                            <>
                                <Spinner animation="border" size="sm" className="me-2" />
                                ...
                            </>
                        ) : isEdit ? (
                            t("product.variations.update.btn", "Save Variation")
                        ) : (
                            t("product.variations.save.btn", "Add Variation")
                        )}
                    </Button>
                </Modal.Footer>
            </Form>
        </Modal>
    );
};

export default VariationEditorModal;
