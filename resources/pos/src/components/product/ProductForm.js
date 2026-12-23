import React, { useCallback, useEffect, useState } from "react";
import { connect, useDispatch, useSelector } from "react-redux";
import { useNavigate } from "react-router-dom";
import Form from "react-bootstrap/Form";
import { Alert, InputGroup, Button } from "react-bootstrap-v5";
import MultipleImage from "./MultipleImage";
import { fetchUnits } from "../../store/action/unitsAction";
import { addProductCategory, fetchAllProductCategories } from "../../store/action/productCategoryAction";
import { addBrand, fetchAllBrands } from "../../store/action/brandsAction";
import {
    editMainProduct,
    fetchProduct,
} from "../../store/action/productAction";
import { productUnitDropdown } from "../../store/action/productUnitAction";
import {
    decimalValidate,
    generateBarCode,
    getFormattedMessage,
    getFormattedOptions,
    placeholderText,
} from "../../shared/sharedMethod";
import taxes from "../../shared/option-lists/taxType.json";
import barcodes from "../../shared/option-lists/barcode.json";
import ModelFooter from "../../shared/components/modelFooter";
import ReactSelect from "../../shared/select/reactSelect";
import ThemedSelect from "../../shared/select/ThemedSelect";
import {
    productTypesOptions,
    taxMethodOptions,
    purchaseStatusOptions,
} from "../../constants";
import { fetchAllWarehouses } from "../../store/action/warehouseAction";
import { fetchAllSuppliers } from "../../store/action/supplierAction";
import moment from "moment";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import { faPlus, faWandMagicSparkles } from "@fortawesome/free-solid-svg-icons";
import UnitsForm from "../units/UnitsForm";
import { addUnit } from "../../store/action/unitsAction";
import { fetchAllVariations } from "../../store/action/variationAction";
import ReactMultiSelect from "../../shared/select/ReactMultiSelect";
import BrandsForm from "../brands/BrandsForm";
import ProductCategoryForm from "../productCategory/ProductCategoryForm";
import ReactDatePicker from "../../shared/datepicker/ReactDatePicker";
import useFormFieldConfig from "../../hooks/useFormFieldConfig";
import { canViewProductCost } from "./productPriceHelpers";
import {
    PACK_SIZE_UNITS,
    formatPackSizeLabel,
} from "./productWarehouseStockHelpers";
import { useProductTranslator } from "./productI18n";
import {
    isHishnaForcedPiecesStore,
    findCanonicalPieceBaseUnit,
    findCanonicalPieceUnit,
} from "../../shared/hishnaPiecesUnitHelper";

const ProductForm = (props) => {
    const t = useProductTranslator();
    const {
        addProductData,
        warehouses,
        suppliers,
        id,
        editMainProduct,
        singleProduct,
        brands,
        fetchAllBrands,
        fetchAllProductCategories,
        productCategories,
        fetchUnits,
        productUnits,
        productUnitDropdown,
        frontSetting,
        fetchAllWarehouses,
        fetchAllSuppliers,
        addUnit,
        baseUnits,
        productUnit,
        config,
        addBrand,
        addProductCategory,
        initialCategoryId
    } = props;

    const dispatch = useDispatch();
    const navigate = useNavigate();
    const variations = useSelector((state) => state.variations);
    const stores = useSelector((state) => state.stores);
    const loginUser = useSelector((state) => state.loginUser);
    const isHishnaForcedPieces = isHishnaForcedPiecesStore({ stores, loginUser });
    const { isVisible, isRequired, getLabel, getHelpText } = useFormFieldConfig('product');
    const showProductCost = canViewProductCost(config);
    const [productValue, setProductValue] = useState({
        date: new Date(),
        name: "",
        code: "",
        product_category_id: "",
        brand_id: "",
        barcode_symbol: singleProduct?.[0]?.barcode_symbol
            ? barcodes.find((b) => String(b.value) === String(singleProduct[0].barcode_symbol)) || barcodes[0]
            : barcodes[0],
        product_unit: "",
        sale_unit: "",
        purchase_unit: "",
        pack_size: "",
        pack_size_unit: "g",
        sale_quantity_limit: "",
        notes: "",
        images: [],
        warehouse_id: "",
        supplier_id: "",
        product_type: "",
        variation: "",
        variation_type: [],
        status_id: {
            label: getFormattedMessage("status.filter.received.label"),
            value: 1,
        },
        isEdit: false,
        expiry_date: null,
    });
    const [variationTypesData, setVariationTypesData] = useState([]);
    const [singleProductTypeData, setSingleProductTypeData] = useState({
        product_cost: "",
        product_price: "",
        showroom_price: "",
        wholesale_price: "",
        stock_alert: "",
        order_tax: "",
        tax_type: {
            value: 1,
            label: getFormattedMessage("tax-type.filter.exclusive.label"),
        },
        add_stock: "",
        product_variation_code: "",
    });

    const [unitModel, setUnitModel] = useState(false);
    const [brandModel, setBrandModel] = useState(false);
    const [productCategoryModel, setProductCategoryModel] = useState(false);
    const [removedImage, setRemovedImage] = useState([]);
    const [isClearDropdown, setIsClearDropdown] = useState(true);
    const [isDropdown, setIsDropdown] = useState(true);
    const [multipleFiles, setMultipleFiles] = useState([]);
    const [galleryState, setGalleryState] = useState({
        files: [],
        existingUrls: [],
        removedMediaIds: [],
        imageOrder: [],
        dirty: false,
    });
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [submitError, setSubmitError] = useState("");
    const [errors, setErrors] = useState({});

    useEffect(() => {
        fetchAllBrands();
        fetchAllProductCategories();
        fetchUnits();
        fetchAllWarehouses();
        fetchAllSuppliers();
    }, []);

    useEffect(() => {
        if (singleProduct && productUnit && productUnit[0]?.id) {
            productUnitDropdown(productUnit[0].id);
            const resolvedLabel = productUnit[0]?.attributes?.name || '';
            setProductValue((prev) => {
                const existingVal = prev.product_unit?.value || prev.product_unit?.[0]?.value;
                const existingLabel = prev.product_unit?.label || prev.product_unit?.[0]?.label;
                if (existingVal && existingLabel) {
                    return prev;
                }
                return {
                    ...prev,
                    product_unit: {
                        value: productUnit[0].id,
                        label: resolvedLabel,
                    },
                };
            });
        }
    }, [productUnit?.[0]?.id, productUnit?.[0]?.attributes?.name]);

    useEffect(() => {
        if (!isHishnaForcedPieces || singleProduct) {
            return;
        }
        const pieceBaseUnit = findCanonicalPieceBaseUnit(baseUnits);
        if (pieceBaseUnit && !extractUnitId(productValue.product_unit)) {
            productUnitDropdown(pieceBaseUnit.id);
            setProductValue((prev) => {
                if (extractUnitId(prev.product_unit)) {
                    return prev;
                }
                return {
                    ...prev,
                    product_unit: {
                        value: pieceBaseUnit.id,
                        label: pieceBaseUnit?.attributes?.name || "piece",
                    },
                };
            });
        }
    }, [isHishnaForcedPieces, singleProduct, baseUnits]);

    useEffect(() => {
        if (!isHishnaForcedPieces || singleProduct) {
            return;
        }
        const pieceUnit = findCanonicalPieceUnit(productUnits);
        if (
            pieceUnit &&
            (!extractUnitId(productValue.sale_unit) ||
                !extractUnitId(productValue.purchase_unit))
        ) {
            const option = {
                value: pieceUnit.id,
                label: pieceUnit?.attributes?.name || "Piece",
            };
            setIsClearDropdown(true);
            setIsDropdown(true);
            setProductValue((prev) => ({
                ...prev,
                sale_unit: extractUnitId(prev.sale_unit) ? prev.sale_unit : option,
                purchase_unit: extractUnitId(prev.purchase_unit) ? prev.purchase_unit : option,
            }));
        }
    }, [isHishnaForcedPieces, singleProduct, productUnits]);

    useEffect(() => {
        if (productValue.variation !== "" && productValue.isEdit === false) {
            setProductValue((prev) => ({
                ...prev,
                variation_type: "",
            }));
            setVariationTypesData([]);
        }
    }, [productValue.variation]);

    const variationsOptions =
        variations?.length > 0
            ? variations?.map((variation) => ({
                id: variation.id,
                name: variation.attributes.name,
            }))
            : [];

    const variationTypesOptions = variations
        ?.filter(
            (variation) => variation?.id === productValue.variation?.value
        )[0]
        ?.attributes?.variation_types?.map((variationType) => ({
            value: variationType.id,
            label: variationType.name,
        }));

    const newTax =
        singleProduct &&
        taxes.filter((tax) => singleProduct[0].tax_type === tax.value);

    const newBarcode =
        singleProduct && singleProduct[0]?.barcode_symbol
            ? barcodes.filter(
                (barcode) =>
                    singleProduct[0].barcode_symbol.toString() === barcode.value
            )
            : [];
    const extractUnitIdSafe = (unit) =>
        unit && (Array.isArray(unit) ? (unit[0]?.value ?? unit[0]?.id ?? unit[0]) : (unit?.value ?? unit?.id ?? unit));

    const disabled =
        galleryState.dirty || multipleFiles.length !== 0
            ? false
            : Boolean(
                singleProduct &&
                singleProduct[0] &&
                String(extractUnitIdSafe(productValue.product_unit) ?? "") === String(singleProduct[0].product_unit ?? "") &&
                String(extractUnitIdSafe(productValue.sale_unit) ?? "") === String(extractUnitIdSafe(singleProduct[0].sale_unit) ?? "") &&
                String(extractUnitIdSafe(productValue.purchase_unit) ?? "") === String(extractUnitIdSafe(singleProduct[0].purchase_unit) ?? "") &&
                String(extractUnitIdSafe(productValue.barcode_symbol) ?? "") === String(singleProduct[0]?.barcode_symbol ?? "") &&
                String(singleProduct[0].name ?? "") === String(productValue.name ?? "") &&
                String(singleProduct[0].notes === "null" || singleProduct[0].notes == null ? "" : singleProduct[0].notes) ===
                    String(productValue.notes === "null" || productValue.notes == null ? "" : productValue.notes) &&
                String(singleProduct[0].code ?? "") === String(productValue.code ?? "") &&
                String(singleProduct[0].pack_size ?? "") === String(productValue.pack_size ?? "") &&
                String(singleProduct[0].pack_size_unit ?? "g") === String(productValue.pack_size_unit ?? "g") &&
                String(singleProduct[0].quantity_limit ?? "") === String(productValue.sale_quantity_limit ?? "") &&
                String(singleProduct[0]?.brand_id?.value ?? "") === String(productValue?.brand_id?.value ?? "") &&
                String(singleProduct[0]?.product_category_id?.value ?? "") === String(productValue?.product_category_id?.value ?? "") &&
                String(singleProduct[0]?.expiry_date ? moment(singleProduct[0].expiry_date).format("YYYY-MM-DD") : "") ===
                    String(productValue?.expiry_date ? moment(productValue.expiry_date).format("YYYY-MM-DD") : "")
            );

    const [selectedBrand] = useState(
        singleProduct && singleProduct[0] && singleProduct[0].brand_id
            ? [
                {
                    label: singleProduct[0].brand_id.label,
                    value: singleProduct[0].brand_id.value,
                },
            ]
            : null
    );

    const [selectedBarcode] = useState(
        newBarcode && newBarcode[0]
            ? [
                {
                    label: newBarcode[0].label,
                    value: newBarcode[0].value,
                },
            ]
            : null
    );

    const [selectedProductCategory] = useState(
        singleProduct && singleProduct[0]
            ? [
                {
                    label: singleProduct[0].product_category_id.label,
                    value: singleProduct[0].product_category_id.value,
                },
            ]
            : null
    );

    const saleUnitOption =
        productUnits &&
        productUnits.length &&
        productUnits.map((productUnit) => {
            return {
                value: productUnit?.id,
                label: productUnit.attributes.name,
            };
        });

    useEffect(() => {
        if (
            !singleProduct &&
            initialCategoryId &&
            !productValue.product_category_id &&
            Array.isArray(productCategories) &&
            productCategories.length > 0
        ) {
            const matched = productCategories.find(
                (cat) => String(cat.id) === String(initialCategoryId)
            );
            if (matched) {
                setProductValue((prev) => ({
                    ...prev,
                    product_category_id: {
                        value: matched.id,
                        label: matched.attributes?.name || matched.name || "",
                    },
                }));
            }
        }
    }, [singleProduct, initialCategoryId, productCategories]);

    useEffect(() => {
        if (singleProduct && singleProduct[0]) {
            const sp = singleProduct[0];
            const matchedBarcode = sp.barcode_symbol
                ? barcodes.filter((b) => String(sp.barcode_symbol) === String(b.value))
                : [barcodes[0]];
            setProductValue({
                name: sp.name ?? "",
                code: sp.code ?? "",
                expiry_date:
                    sp.expiry_date === null || sp.expiry_date === undefined
                        ? null
                        : moment(sp.expiry_date).toDate(),
                product_category_id: sp.product_category_id ?? "",
                brand_id: sp.brand_id ?? "",
                barcode_symbol: matchedBarcode?.[0]
                    ? [{ label: matchedBarcode[0].label, value: matchedBarcode[0].value }]
                    : [barcodes[0]],
                product_unit: sp.product_unit
                    ? {
                        value: productUnit?.[0]?.id ?? sp.product_unit,
                        label: productUnit?.[0]?.attributes?.name || sp.product_unit_label || "",
                    }
                    : "",
                sale_unit: sp.sale_unit ?? "",
                purchase_unit: sp.purchase_unit ?? "",
                pack_size: sp.pack_size ?? "",
                pack_size_unit: sp.pack_size_unit || "g",
                product_type: sp.product_type ?? 1,
                stock_alert: sp.stock_alert ?? 0,
                sale_quantity_limit: sp.quantity_limit ?? "",
                notes: sp.notes === "null" || sp.notes === null || sp.notes === undefined ? "" : sp.notes,
                images: sp.images ?? "",
                isEdit: sp.isEdit ?? sp.is_Edit ?? true,
            });
            setSubmitError("");
            setErrors({});
        }
    }, [singleProduct?.[0]?.id]);

    const onChangeFiles = useCallback((fileList) => {
        setMultipleFiles(Array.isArray(fileList) ? fileList : []);
    }, []);

    const transferImage = useCallback((item) => {
        setRemovedImage(item);
    }, []);

    const handleGalleryChange = useCallback((nextGallery) => {
        setGalleryState(nextGallery);
        setMultipleFiles(Array.isArray(nextGallery?.files) ? nextGallery.files : []);
        setErrors((prev) => {
            if (!prev?.images) return prev;
            const copy = { ...prev };
            delete copy.images;
            return copy;
        });
    }, []);

    const extractUnitId = (unit) => unit && (Array.isArray(unit) ? (unit[0]?.value ?? unit[0]?.id ?? unit[0]) : (unit?.value ?? unit?.id ?? unit));

    const handleProductUnitChange = (obj) => {
        productUnitDropdown(obj.value);
        setIsClearDropdown(false);
        setIsDropdown(false);
        setProductValue({ ...productValue, product_unit: obj });
        setErrors({});
    };

    const handleSaleUnitChange = (obj) => {
        setIsClearDropdown(true);
        const newSaleId = obj?.value ?? obj?.id ?? obj;
        const currentPurchaseId = extractUnitId(productValue.purchase_unit);

        let updatedPurchaseUnit = productValue.purchase_unit;
        if (!currentPurchaseId || isDropdown === false) {
            updatedPurchaseUnit = obj;
            setIsDropdown(true);
        }

        setProductValue({
            ...productValue,
            sale_unit: obj,
            purchase_unit: updatedPurchaseUnit
        });

        const effectivePurchaseId = extractUnitId(updatedPurchaseUnit);
        if (effectivePurchaseId && newSaleId && String(effectivePurchaseId) !== String(newSaleId)) {
            setErrors({
                sale_unit: "Purchase Unit and Sale Unit must match. Unit conversion is not currently supported."
            });
        } else {
            setErrors({});
        }
    };

    const handlePurchaseUnitChange = (obj) => {
        setIsDropdown(true);
        const newPurchaseId = obj?.value ?? obj?.id ?? obj;
        const currentSaleId = extractUnitId(productValue.sale_unit);

        let updatedSaleUnit = productValue.sale_unit;
        if (!currentSaleId || isClearDropdown === false) {
            updatedSaleUnit = obj;
            setIsClearDropdown(true);
        }

        setProductValue({
            ...productValue,
            purchase_unit: obj,
            sale_unit: updatedSaleUnit
        });

        const effectiveSaleId = extractUnitId(updatedSaleUnit);
        if (effectiveSaleId && newPurchaseId && String(effectiveSaleId) !== String(newPurchaseId)) {
            setErrors({
                sale_unit: "Purchase Unit and Sale Unit must match. Unit conversion is not currently supported."
            });
        } else {
            setErrors({});
        }
    };

    const onBrandChange = (obj) => {
        setProductValue((productValue) => ({ ...productValue, brand_id: obj }));
        setErrors({});
    };

    const onBarcodeChange = (obj) => {
        setProductValue((productValue) => ({
            ...productValue,
            barcode_symbol: obj,
        }));
        setErrors({});
    };

    const onProductCategoryChange = (obj) => {
        setProductValue((productValue) => ({
            ...productValue,
            product_category_id: obj,
        }));
        setErrors({});
    };

    const productTypesOptionsObj = getFormattedOptions(productTypesOptions);

    // tax type dropdown functionality
    const taxTypeFilterOptions = getFormattedOptions(taxMethodOptions);

    const defaultTaxType = singleProduct
        ? singleProduct[0].tax_type === "1"
            ? {
                value: 1,
                label: getFormattedMessage("tax-type.filter.exclusive.label"),
            }
            : {
                value: 2,
                label: getFormattedMessage("tax-type.filter.inclusive.label"),
            } || singleProduct[0].tax_type === "2"
                ? {
                    value: 2,
                    label: getFormattedMessage("tax-type.filter.inclusive.label"),
                }
                : {
                    value: 1,
                    label: getFormattedMessage("tax-type.filter.exclusive.label"),
                }
        : {
            value: 1,
            label: getFormattedMessage("tax-type.filter.exclusive.label"),
        };

    const onTaxTypeChange = (obj, variation_type_id) => {
        if (variation_type_id) {
            setVariationTypesData((prev) =>
                prev.map((variationTypeData) => {
                    if (
                        variationTypeData.variation_type_id ===
                        variation_type_id
                    ) {
                        return {
                            ...variationTypeData,
                            tax_type: obj,
                        };
                    } else {
                        return variationTypeData;
                    }
                })
            );
        } else {
            setSingleProductTypeData((prev) => ({
                ...prev,
                tax_type: obj,
            }));
        }
        setErrors({});
    };

    const onProductTypeChange = (obj) => {
        setProductValue((productValue) => ({
            ...productValue,
            product_type: obj,
        }));
        if (obj.value === 2) {
            dispatch(fetchAllVariations());
        }
        setErrors({});
    };

    const onVariationChange = (obj) => {
        setProductValue((productValue) => ({
            ...productValue,
            variation: obj,
        }));
        setErrors({});
    };

    const onVariationTypesChange = (array) => {
        setProductValue((productValue) => ({
            ...productValue,
            variation_type: array,
        }));
        if (variationTypesData.length <= 0) {
            setVariationTypesData(
                array?.map((variationType) => ({
                    variation_id: productValue.variation?.value,
                    variation_type_id: variationType?.value,
                    variation_type: variationType?.label,
                    product_cost: "",
                    product_price: "",
                    showroom_price: "",
                    wholesale_price: "",
                    stock_alert: 0,
                    order_tax: 0,
                    tax_type: defaultTaxType,
                    add_stock: "",
                    product_variation_code: "",
                }))
            );
        } else {
            const foundVariationTypeId = array.map((item) => item.value);
            const commonVariationTypes = variationTypesData.filter((item) =>
                foundVariationTypeId.includes(item.variation_type_id)
            );
            const commonVariationTypesIds = commonVariationTypes.map(
                (item) => item.variation_type_id
            );
            const newVariationType = array.filter(
                (variationType) =>
                    !commonVariationTypesIds.includes(variationType.value)
            );
            if (newVariationType.length > 0) {
                setVariationTypesData([
                    ...commonVariationTypes,
                    {
                        variation_id: productValue.variation?.value,
                        variation_type_id: newVariationType[0]?.value,
                        variation_type: newVariationType[0]?.label,
                        product_cost: "",
                        product_price: "",
                        showroom_price: "",
                        wholesale_price: "",
                        stock_alert: 0,
                        order_tax: 0,
                        tax_type: "",
                        add_stock: "",
                        product_variation_code: "",
                    },
                ]);
            } else {
                setVariationTypesData(commonVariationTypes);
            }
        }

        setErrors({});
    };

    const onWarehouseChange = (obj) => {
        setProductValue((inputs) => ({ ...inputs, warehouse_id: obj }));
        setErrors({});
    };

    const onSupplierChange = (obj) => {
        setProductValue((inputs) => ({ ...inputs, supplier_id: obj }));
        setErrors({});
    };

    const onStatusChange = (obj) => {
        setProductValue((inputs) => ({ ...inputs, status_id: obj }));
    };

    const statusFilterOptions = getFormattedOptions(purchaseStatusOptions);
    const statusDefaultValue = statusFilterOptions.map((option) => {
        return {
            value: option.id,
            label: option.name,
        };
    });

    const validateVariationTypesData = () => {
        const error = {};
        const codeFrequency = variationTypesData.reduce((acc, variationType) => {
            acc[variationType.product_variation_code] = (acc[variationType.product_variation_code] || 0) + 1;
            return acc;
        }, {});
        variationTypesData.forEach((variationType) => {
            if (
                showProductCost &&
                isVisible("product_cost") &&
                Object.keys(error).length <= 0 &&
                (variationType.product_cost === undefined ||
                    variationType.product_cost === null ||
                    String(variationType.product_cost).trim() === "")
            ) {
                error[`${variationType.variation_type_id}_product_cost`] =
                    getFormattedMessage(
                        "product.input.product-cost.validate.label"
                    );
            } else if (
                Object.keys(error).length <= 0 &&
                (!variationType.product_variation_code ||
                    String(variationType.product_variation_code).trim() === "")
            ) {
                error[
                    `${variationType.variation_type_id}_product_variation_code`
                ] = getFormattedMessage("product.input.code.validate.label");
            } else if (
                Object.keys(error).length <= 0 &&
                (variationType.product_variation_code === productValue.code)
            ) {
                error[
                    `${variationType.variation_type_id}_product_variation_code`
                ] = getFormattedMessage("code.must.unique.title");
            } else if (
                Object.keys(error).length <= 0 &&
                codeFrequency[variationType.product_variation_code] > 1
            ) {
                error[
                    `${variationType.variation_type_id}_product_variation_code`
                ] = getFormattedMessage("code.must.unique.title");
            }
            else if (
                Object.keys(error).length <= 0 &&
                isVisible("product_price") &&
                (variationType.product_price === undefined ||
                    variationType.product_price === null ||
                    String(variationType.product_price).trim() === "")
            ) {
                error[`${variationType.variation_type_id}_product_price`] =
                    getFormattedMessage(
                        "product.input.product-price.validate.label"
                    );
            } else if (
                Object.keys(error).length <= 0 &&
                isVisible("showroom_price") &&
                isRequired("showroom_price") &&
                (!variationType.showroom_price ||
                    variationType.showroom_price === "")
            ) {
                error[`${variationType.variation_type_id}_showroom_price`] =
                    "Please enter showroom price";
            } else if (
                Object.keys(error).length <= 0 &&
                isVisible("wholesale_price") &&
                isRequired("wholesale_price") &&
                (!variationType.wholesale_price ||
                    variationType.wholesale_price === "")
            ) {
                error[`${variationType.variation_type_id}_wholesale_price`] =
                    "Please enter wholesale price";
            } else if (
                Object.keys(error).length <= 0 &&
                (!variationType.tax_type || variationType.tax_type === "")
            ) {
                error[`${variationType.variation_type_id}_tax_type`] =
                    getFormattedMessage(
                        "product.input.tax-type.validate.label"
                    );
            } else if (
                Object.keys(error).length <= 0 &&
                (variationType.add_stock === undefined ||
                    variationType.add_stock === null ||
                    String(variationType.add_stock).trim() === "")
            ) {
                error[`${variationType.variation_type_id}_add_stock`] =
                    getFormattedMessage(
                        "purchase.product.quantity.validate.label"
                    );
            } else if (
                Object.keys(error).length <= 0 &&
                Number(variationType.order_tax) > 100
            ) {
                error[`${variationType.variation_type_id}_order_tax`] =
                    getFormattedMessage(
                        "globally.tax-length.validate.label"
                    );
            }
        });

        return error;
    };

    const handleValidation = () => {
        let errorss = {};
        let isValid = false;
        const codeRegex = /^[A-Z0-9]+$/;
        if (!productValue["name"] || productValue["name"].trim() === "") {
            errorss["name"] = getFormattedMessage(
                "globally.input.name.validate.label"
            );
        } else if (!productValue["code"] || String(productValue["code"]).trim() === "") {
            errorss["code"] = getFormattedMessage(
                "product.input.code.validate.label"
            );
        } else if (!productValue["product_category_id"]) {
            errorss["product_category_id"] = getFormattedMessage(
                "product.input.product-category.validate.label"
            );
        } else if (
            isVisible('brand_id') &&
            isRequired('brand_id') &&
            !productValue["brand_id"]
        ) {
            errorss["brand_id"] = getFormattedMessage(
                "product.input.brand.validate.label"
            );
        } else if (
            isVisible('barcode_symbol') &&
            isRequired('barcode_symbol') &&
            !productValue["barcode_symbol"]
        ) {
            errorss["barcode_symbol"] = getFormattedMessage(
                "product.input.barcode-symbology.validate.label"
            );
        } else if (
            isVisible('barcode_symbol') &&
            productValue &&
            productValue["code"] &&
            productValue.barcode_symbol?.value == 2 &&
            !codeRegex.test(productValue["code"])
        ) {
            errorss["code"] = getFormattedMessage(
                "barcode-symbol-uppercase-validation-message"
            );
        } else if (!extractUnitId(productValue["product_unit"])) {
            errorss["product_unit"] = getFormattedMessage(
                "product.input.product-unit.validate.label"
            );
        } else if (!extractUnitId(productValue["sale_unit"])) {
            errorss["sale_unit"] = getFormattedMessage(
                "product.input.sale-unit.validate.label"
            );
        } else if (isClearDropdown === false) {
            errorss["sale_unit"] = getFormattedMessage(
                "product.input.sale-unit.validate.label"
            );
        } else if (!extractUnitId(productValue["purchase_unit"])) {
            errorss["purchase_unit"] = getFormattedMessage(
                "product.input.purchase-unit.validate.label"
            );
        } else if (isDropdown === false) {
            errorss["purchase_unit"] = getFormattedMessage(
                "product.input.purchase-unit.validate.label"
            );
        } else if (
            extractUnitId(productValue["sale_unit"]) &&
            extractUnitId(productValue["purchase_unit"]) &&
            String(extractUnitId(productValue["sale_unit"])) !== String(extractUnitId(productValue["purchase_unit"]))
        ) {
            errorss["sale_unit"] = "Purchase Unit and Sale Unit must match. Unit conversion is not currently supported.";
        } else if (
            isVisible('notes') &&
            productValue["notes"] &&
            productValue["notes"].length > 100
        ) {
            errorss["notes"] = getFormattedMessage(
                "globally.input.notes.validate.label"
            );
        } else if (productValue["isEdit"] === false) {
            const variationValidationErrors =
                productValue.product_type?.value === 2 ? validateVariationTypesData() : {};

            if (
                !productValue.product_type ||
                (productValue.product_type === "" && !productValue.product_type.label)
            ) {
                errorss["product_type"] = getFormattedMessage(
                    "product.type.input.validation.error"
                );
            } else if (
                productValue.product_type.value === 2 &&
                (!productValue.variation || (productValue.variation === "" && !productValue.variation.label))
            ) {
                errorss["variation"] = getFormattedMessage(
                    "variation.select.validation.error.message"
                );
            } else if (
                productValue.product_type.value === 2 &&
                (!productValue.variation_type ||
                    productValue.variation_type === "" ||
                    (Array.isArray(productValue.variation_type) && productValue.variation_type.length === 0))
            ) {
                errorss["variation_type"] = getFormattedMessage(
                    "variation.type.select.validate.error.message"
                );
            } else if (!productValue["warehouse_id"]) {
                errorss["warehouse_id"] = getFormattedMessage(
                    "product.input.warehouse.validate.label"
                );
            } else if (!productValue["supplier_id"]) {
                errorss["supplier_id"] = getFormattedMessage(
                    "purchase.select.supplier.validate.label"
                );
            } else if (
                productValue.product_type.value === 1 &&
                (singleProductTypeData.add_stock === undefined ||
                    singleProductTypeData.add_stock === null ||
                    String(singleProductTypeData.add_stock).trim() === "")
            ) {
                errorss["add_stock"] = getFormattedMessage(
                    "purchase.product.quantity.validate.label"
                );
            } else if (!productValue["status_id"]) {
                errorss["status_id"] = getFormattedMessage(
                    "globally.status.validate.label"
                );
            } else if (
                productValue.product_type.value === 2 &&
                Object.keys(variationValidationErrors).length > 0
            ) {
                errorss = { ...errorss, ...variationValidationErrors };
            } else if (
                showProductCost &&
                isVisible("product_cost") &&
                productValue.product_type.value === 1 &&
                (singleProductTypeData.product_cost === undefined ||
                    singleProductTypeData.product_cost === null ||
                    String(singleProductTypeData.product_cost).trim() === "")
            ) {
                errorss["product_cost"] = getFormattedMessage(
                    "product.input.product-cost.validate.label"
                );
            } else if (
                productValue.product_type.value === 1 &&
                isVisible("product_price") &&
                (singleProductTypeData.product_price === undefined ||
                    singleProductTypeData.product_price === null ||
                    String(singleProductTypeData.product_price).trim() === "")
            ) {
                errorss["product_price"] = getFormattedMessage(
                    "product.input.product-price.validate.label"
                );
            } else if (
                productValue.product_type.value === 1 &&
                isVisible("showroom_price") &&
                isRequired("showroom_price") &&
                (!singleProductTypeData.showroom_price ||
                    singleProductTypeData.showroom_price === "")
            ) {
                errorss["showroom_price"] = "Please enter showroom price";
            } else if (
                productValue.product_type.value === 1 &&
                isVisible("wholesale_price") &&
                isRequired("wholesale_price") &&
                (!singleProductTypeData.wholesale_price ||
                    singleProductTypeData.wholesale_price === "")
            ) {
                errorss["wholesale_price"] = "Please enter wholesale price";
            } else if (
                productValue.product_type.value === 1 &&
                (!singleProductTypeData.tax_type ||
                    singleProductTypeData.tax_type === "")
            ) {
                errorss["tax_type"] = getFormattedMessage(
                    "product.input.tax-type.validate.label"
                );
            } else if (
                productValue.product_type.value === 1 &&
                singleProductTypeData.order_tax &&
                Number(singleProductTypeData.order_tax) > 100
            ) {
                errorss["order_tax"] = getFormattedMessage(
                    "globally.tax-length.validate.label"
                );
            } else {
                isValid = true;
            }
        } else {
            isValid = true;
        }
        setErrors(errorss);
        return isValid;
    };

    const onChangeInput = (e) => {
        const { name, value } = e.target;
        if (name === "sale_quantity_limit" && value.includes(".")) {
            const [, decimal] = value.split(".");
            if (decimal?.length > 2) {
                return;
            }
        }
        setProductValue((inputs) => ({ ...inputs, [name]: value }));
        setSubmitError("");
        setErrors((prev) => {
            if (!prev || Object.keys(prev).length === 0) return prev;
            const next = { ...prev };
            delete next[name];
            return next;
        });
    };

    const handleCallback = (date) => {
        setProductValue((inputs) => ({
            ...inputs,
            expiry_date: date,
        }));
        setErrors("");
    };

    const generateCode = (e) => {
        setProductValue((inputs) => ({
            ...inputs,
            code: generateBarCode(),
        }));
        setErrors({});
    };

    const onChangeVariationTypesData = (e, variation_type_id) => {
        setErrors({});
        setVariationTypesData((prev) =>
            prev.map((variationTypeData) => {
                if (variationTypeData.variation_type_id === variation_type_id) {
                    return {
                        ...variationTypeData,
                        [e.target.name]: e.target.value,
                    };
                } else {
                    return variationTypeData;
                }
            })
        );
    };

    const generateVariationCode = (variation_type_id) => {
        setVariationTypesData((prev) =>
            prev.map((variationTypeData) => {
                if (variationTypeData.variation_type_id === variation_type_id) {
                    return {
                        ...variationTypeData,
                        product_variation_code: generateBarCode(),
                    };
                } else {
                    return variationTypeData;
                }
            })
        );
        setErrors({});
    };

    const onSingleProductDataChange = (e) => {
        setSingleProductTypeData((prev) => ({
            ...prev,
            [e.target.name]: e.target.value,
        }));
        setErrors({});
    };

    const showUnitModel = (val) => {
        setUnitModel(val);
    };

    const addUnitsData = (productValue) => {
        addUnit(productValue);
    };

    const addBrandsData = (productValue) => {
        addBrand(productValue, setProductValue);
    };

    const addProductCategoryData = (productValue) => {
        addProductCategory(productValue, setProductValue);
    };

    const isSingleProduct =
        Number(
            singleProduct?.[0]?.product_type ??
                productValue.product_type?.value ??
                productValue.product_type
        ) === 1;

    const prepareFormData = () => {
        const formData = new FormData();
        formData.append("name", (productValue.name || "").trim());
        formData.append("product_code", (productValue.code || "").trim());
        if (productValue.expiry_date) {
            formData.append("expiry_date", moment(productValue.expiry_date).locale('en').format("YYYY-MM-DD"));
        }
        const resolvedProductType =
            singleProduct?.[0]?.product_type ??
            productValue.product_type?.value ??
            productValue.product_type ??
            1;
        formData.append("product_type", String(resolvedProductType));
        formData.append(
            "product_category_id",
            productValue.product_category_id?.value ?? productValue.product_category_id ?? ""
        );
        if (productValue.brand_id && productValue.brand_id.value) {
            formData.append("brand_id", productValue.brand_id.value);
        } else if (productValue.brand_id && (typeof productValue.brand_id === 'string' || typeof productValue.brand_id === 'number')) {
            formData.append("brand_id", productValue.brand_id);
        } else {
            formData.append("brand_id", "");
        }
        if (productValue.barcode_symbol) {
            if (productValue.barcode_symbol[0]) {
                formData.append(
                    "barcode_symbol",
                    productValue.barcode_symbol[0].value
                );
            } else if (productValue.barcode_symbol.value) {
                formData.append(
                    "barcode_symbol",
                    productValue.barcode_symbol.value
                );
            } else {
                formData.append(
                    "barcode_symbol",
                    productValue.barcode_symbol
                );
            }
        } else {
            formData.append("barcode_symbol", "1");
        }
        formData.append(
            "product_unit",
            extractUnitId(productValue.product_unit) || ""
        );
        formData.append(
            "sale_unit",
            extractUnitId(productValue.sale_unit) || ""
        );
        formData.append(
            "purchase_unit",
            extractUnitId(productValue.purchase_unit) || ""
        );
        if (isSingleProduct) {
            formData.append("pack_size", productValue.pack_size ?? "");
            formData.append(
                "pack_size_unit",
                productValue.pack_size ? (productValue.pack_size_unit || "g") : ""
            );
        }
        formData.append(
            "quantity_limit",
            productValue.sale_quantity_limit
                ? productValue.sale_quantity_limit
                : ""
        );

        const safeNotes =
            productValue.notes === null ||
            productValue.notes === undefined ||
            productValue.notes === "null"
                ? ""
                : productValue.notes;
        formData.append("notes", safeNotes);
        if (productValue.isEdit === false) {
            formData.append(
                "purchase_supplier_id",
                productValue.supplier_id.value
            );
            formData.append(
                "purchase_warehouse_id",
                productValue.warehouse_id.value
            );
            formData.append(
                "purchase_date",
                moment(productValue.date).locale('en').format("YYYY-MM-DD")
            );

            formData.append("purchase_status", productValue.status_id.value);

            if (Number(resolvedProductType) === 1) {
                formData.append("code", (productValue.code || "").trim());
                if (showProductCost && isVisible("product_cost")) {
                    formData.append(
                        "product_cost",
                        singleProductTypeData.product_cost
                    );
                }
                if (isVisible("product_price")) {
                    formData.append(
                        "product_price",
                        singleProductTypeData.product_price
                    );
                }
                if (isVisible("showroom_price")) {
                    formData.append(
                        "showroom_price",
                        singleProductTypeData.showroom_price ?? ""
                    );
                }
                if (isVisible("wholesale_price")) {
                    formData.append(
                        "wholesale_price",
                        singleProductTypeData.wholesale_price ?? ""
                    );
                }
                formData.append(
                    "stock_alert",
                    singleProductTypeData.stock_alert
                        ? singleProductTypeData.stock_alert
                        : ""
                );
                formData.append(
                    "order_tax",
                    singleProductTypeData.order_tax
                        ? singleProductTypeData.order_tax
                        : ""
                );
                formData.append(
                    "tax_type",
                    singleProductTypeData.tax_type?.value
                        ? singleProductTypeData.tax_type.value
                        : 1
                );
                formData.append(
                    "purchase_quantity",
                    singleProductTypeData.add_stock
                );
            } else {
                formData.append(
                    "variation_data",
                    JSON.stringify(
                        variationTypesData.map((variationType) => ({
                            ...variationType,
                            tax_type: variationType.tax_type?.value || 1,
                            purchase_quantity: variationType.add_stock,
                            code: (variationType.product_variation_code || "").trim(),
                        }))
                    )
                );
            }
        } else {
            if (Array.isArray(galleryState.removedMediaIds) && galleryState.removedMediaIds.length > 0) {
                galleryState.removedMediaIds.forEach((mediaId, index) => {
                    formData.append(`removed_image_ids[${index}]`, String(mediaId));
                });
            }
            if (Array.isArray(galleryState.imageOrder) && galleryState.imageOrder.length > 0) {
                galleryState.imageOrder.forEach((token, index) => {
                    formData.append(`image_order[${index}]`, String(token));
                });
            }
        }
        const uploadFiles = galleryState.files?.length > 0 ? galleryState.files : multipleFiles;
        if (uploadFiles && uploadFiles.length > 0) {
            uploadFiles.forEach((image, index) => {
                formData.append(`images[${index}]`, image);
            });
        }

        return formData;
    };

    const mapServerErrorsToFields = (serverErrors) => {
        if (!serverErrors || typeof serverErrors !== "object") {
            return {};
        }
        const mapped = {};
        Object.entries(serverErrors).forEach(([key, msgs]) => {
            const firstMsg = Array.isArray(msgs) ? msgs[0] : String(msgs);
            if (key === "product_code" || key === "code") {
                mapped.code = firstMsg;
            } else if (key.startsWith("images")) {
                mapped.images = firstMsg;
            } else {
                mapped[key] = firstMsg;
            }
        });
        return mapped;
    };

    const onSubmit = async (event) => {
        event.preventDefault();
        if (isSubmitting) {
            return;
        }
        setSubmitError("");
        const valid = handleValidation();
        if (!valid) {
            return;
        }

        const uploadFiles = galleryState.files?.length > 0 ? galleryState.files : multipleFiles;
        const nextProductValue = { ...productValue, images: uploadFiles };

        if (singleProduct && isClearDropdown === true && isDropdown === true) {
            if (disabled) {
                return;
            }
            setIsSubmitting(true);
            try {
                const res = await editMainProduct(id, prepareFormData(), navigate);
                if (res && res.ok === false) {
                    const fieldErrs = mapServerErrorsToFields(res.errors);
                    if (Object.keys(fieldErrs).length > 0) {
                        setErrors((prev) => ({ ...prev, ...fieldErrs }));
                    }
                    setSubmitError(res.message || "Failed to save product changes.");
                }
            } finally {
                setIsSubmitting(false);
            }
        } else if (!singleProduct) {
            setProductValue(nextProductValue);
            setIsSubmitting(true);
            try {
                const res = await addProductData(prepareFormData());
                if (res && res.ok === false) {
                    const fieldErrs = mapServerErrorsToFields(res.errors);
                    if (Object.keys(fieldErrs).length > 0) {
                        setErrors((prev) => ({ ...prev, ...fieldErrs }));
                    }
                    setSubmitError(res.message || "Failed to create product.");
                }
            } finally {
                setIsSubmitting(false);
            }
        }
    };


    return (
        <div className="card">
            <div className="card-body">
                {submitError && (
                    <Alert variant="danger" className="mb-3 py-2" role="alert" data-testid="product-form-submit-error">
                        {submitError}
                    </Alert>
                )}
                <Form onSubmit={onSubmit}>
                    <div className="row">
                        <div className="col-xl-8">
                            <div className="card">
                                <div className="row">
                                    <div className="col-md-6 mb-3">
                                        <label className="form-label">
                                            {getFormattedMessage(
                                                "globally.input.name.label"
                                            )}
                                            :{" "}
                                        </label>
                                        <span className="required" />
                                        <input
                                            type="text"
                                            name="name"
                                            value={productValue.name}
                                            placeholder={placeholderText(
                                                "globally.input.name.placeholder.label"
                                            )}
                                            className="form-control"
                                            autoFocus={true}
                                            onChange={(e) => onChangeInput(e)}
                                        />
                                        <span className="text-danger d-block fw-400 fs-small mt-2">
                                            {errors["name"]
                                                ? errors["name"]
                                                : null}
                                        </span>
                                    </div>
                                    <div className="col-md-6 mb-3">
                                        <label className="form-label">
                                            {getFormattedMessage("sku.barcode.title")}:{" "}
                                        </label>
                                        <span className="required" />
                                        <div className="input-group mb-3">
                                            <input
                                                type="text"
                                                name="code"
                                                className=" form-control"
                                                placeholder={placeholderText(
                                                    "product.input.code.placeholder.label"
                                                )}
                                                onChange={(e) => onChangeInput(e)}
                                                value={productValue.code}
                                            />
                                            <button
                                                className="input-group-text border rounded-end px-4"
                                                type="button"
                                                onClick={generateCode}
                                            >
                                                <FontAwesomeIcon icon={faWandMagicSparkles} />
                                            </button>
                                        </div>
                                        <span className="text-danger d-block fw-400 fs-small mt-2">
                                            {errors["code"]
                                                ? errors["code"]
                                                : null}
                                        </span>
                                    </div>
                                    <div className="col-md-6 mb-3">
                                        <InputGroup className="flex-nowrap dropdown-side-btn">
                                            <ReactSelect
                                                title={getFormattedMessage(
                                                    "product-category.title"
                                                )}
                                                placeholder={placeholderText(
                                                    "product.input.product-category.placeholder.label"
                                                )}
                                                defaultValue={
                                                    selectedProductCategory
                                                }
                                                value={
                                                    productValue.product_category_id
                                                }
                                                data={productCategories}
                                                onChange={onProductCategoryChange}
                                                errors={
                                                    errors["product_category_id"]
                                                }
                                            />
                                            {config?.includes("manage_product_categories") && <Button
                                                type="button"
                                                onClick={() => setProductCategoryModel(true)}
                                                className="position-absolute model-dtn"
                                            >
                                                <FontAwesomeIcon icon={faPlus} />
                                            </Button>}
                                        </InputGroup>
                                    </div>
                                    {isVisible('brand_id') && (
                                        <div className="col-md-6 mb-3">
                                            <InputGroup className="flex-nowrap dropdown-side-btn">
                                                <ReactSelect
                                                    title={getLabel('brand_id', getFormattedMessage("brand.title"))}
                                                    placeholder={placeholderText("product.input.brand.placeholder.label")}
                                                    defaultValue={selectedBrand}
                                                    errors={errors["brand_id"]}
                                                    data={brands}
                                                    onChange={onBrandChange}
                                                    value={productValue.brand_id}
                                                    isRequired={!isRequired('brand_id')}
                                                />

                                                {config?.includes("manage_brands") && <Button
                                                    type="button"
                                                    onClick={() => setBrandModel(true)}
                                                    className="position-absolute model-dtn"
                                                >
                                                    <FontAwesomeIcon icon={faPlus} />
                                                </Button>}
                                            </InputGroup>
                                            {getHelpText('brand_id') && (
                                                <small className="text-muted d-block mt-1 fs-8">
                                                    {getHelpText('brand_id')}
                                                </small>
                                            )}
                                        </div>
                                    )}
                                    {isVisible('barcode_symbol') && (
                                        <div className="col-md-6 mb-3">
                                            <ReactSelect
                                                title={getLabel('barcode_symbol', getFormattedMessage("product.input.barcode-symbology.label"))}
                                                placeholder={placeholderText("product.input.barcode-symbology.placeholder.label")}
                                                defaultValue={selectedBarcode}
                                                errors={errors["barcode_symbol"]}
                                                data={barcodes}
                                                onChange={onBarcodeChange}
                                                value={productValue.barcode_symbol}
                                                isRequired={!isRequired('barcode_symbol')}
                                            />
                                            {getHelpText('barcode_symbol') && (
                                                <small className="text-muted d-block mt-1 fs-8">
                                                    {getHelpText('barcode_symbol')}
                                                </small>
                                            )}
                                        </div>
                                    )}
                                    <div className="col-md-6 mb-3">
                                        <InputGroup className="flex-nowrap dropdown-side-btn">
                                            <ReactSelect
                                                className="position-relative"
                                                title={getFormattedMessage(
                                                    "product.input.product-unit.label"
                                                )}
                                                placeholder={placeholderText(
                                                    "product.input.product-unit.placeholder.label"
                                                )}
                                                defaultValue={
                                                    productValue.product_unit
                                                }
                                                value={
                                                    productValue.product_unit
                                                }
                                                data={baseUnits}
                                                errors={errors["product_unit"]}
                                                onChange={
                                                    handleProductUnitChange
                                                }
                                            />
                                            <Button
                                                type="button"
                                                onClick={() =>
                                                    showUnitModel(true)
                                                }
                                                className="position-absolute model-dtn"
                                            >
                                                <FontAwesomeIcon
                                                    icon={faPlus}
                                                />
                                            </Button>
                                        </InputGroup>
                                    </div>
                                    <div className="col-md-6 mb-3">
                                        <ReactSelect
                                            className="position-relative"
                                            title={getFormattedMessage(
                                                "product.input.sale-unit.label"
                                            )}
                                            placeholder={placeholderText(
                                                "product.input.sale-unit.placeholder.label"
                                            )}
                                            value={
                                                isClearDropdown === false
                                                    ? ""
                                                    : productValue.sale_unit
                                            }
                                            data={saleUnitOption}
                                            errors={errors["sale_unit"]}
                                            onChange={handleSaleUnitChange}
                                        />
                                    </div>
                                    <div className="col-md-6 mb-3">
                                        <ReactSelect
                                            className="position-relative"
                                            title={getFormattedMessage(
                                                "product.input.purchase-unit.label"
                                            )}
                                            placeholder={placeholderText(
                                                "product.input.purchase-unit.placeholder.label"
                                            )}
                                            value={
                                                isDropdown === false
                                                    ? ""
                                                    : productValue.purchase_unit
                                            }
                                            data={saleUnitOption}
                                            errors={errors["purchase_unit"]}
                                            onChange={handlePurchaseUnitChange}
                                        />
                                    </div>
                                    {isSingleProduct && (
                                        <div className="col-md-12 mb-3">
                                            <div
                                                className="p-3 rounded border"
                                                style={{ backgroundColor: "#fffaf5", borderColor: "#fed7aa" }}
                                                data-testid="single-product-pack-size-section"
                                            >
                                                <div className="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                                                    <span className="fw-semibold text-gray-800">
                                                        {t("product.pack-size.section.title", "Pack Size / Net Weight (Optional)")}
                                                    </span>
                                                    {formatPackSizeLabel(
                                                        productValue.pack_size,
                                                        productValue.pack_size_unit
                                                    ) && (
                                                        <span
                                                            className="badge"
                                                            style={{
                                                                backgroundColor: "#fff7ed",
                                                                color: "#c2410c",
                                                                border: "1px solid #fed7aa",
                                                            }}
                                                            data-testid="pack-size-preview-label"
                                                        >
                                                            {t("product.pack-size.display.label", "Display Label")}:{" "}
                                                            {formatPackSizeLabel(
                                                                productValue.pack_size,
                                                                productValue.pack_size_unit
                                                            )}
                                                        </span>
                                                    )}
                                                </div>
                                                <div className="row g-3">
                                                    <div className="col-md-4">
                                                        <label
                                                            htmlFor="product-pack-size-input"
                                                            className="form-label small"
                                                        >
                                                            {t("product.pack-size.label", "Pack Size")}
                                                        </label>
                                                        <input
                                                            id="product-pack-size-input"
                                                            type="number"
                                                            min="0"
                                                            step="any"
                                                            name="pack_size"
                                                            className="form-control"
                                                            placeholder={t("product.pack-size.placeholder", "e.g. 100, 250, 1000")}
                                                            value={productValue.pack_size ?? ""}
                                                            onChange={(e) => {
                                                                const nextPackSize = e.target.value;
                                                                setProductValue((prev) => ({
                                                                    ...prev,
                                                                    pack_size: nextPackSize,
                                                                }));
                                                            }}
                                                        />
                                                    </div>
                                                    <div className="col-md-4">
                                                        <label
                                                            htmlFor="product-pack-size-unit"
                                                            className="form-label small"
                                                        >
                                                            {t("product.pack-size.unit.label", "Pack Size Unit")}
                                                        </label>
                                                        <ThemedSelect
                                                            inputId="product-pack-size-unit"
                                                            value={productValue.pack_size_unit || "g"}
                                                            options={PACK_SIZE_UNITS}
                                                            isSearchable={false}
                                                            isClearable={false}
                                                            onChange={(val) => {
                                                                const nextPackUnit = val || "g";
                                                                setProductValue((prev) => ({
                                                                    ...prev,
                                                                    pack_size_unit: nextPackUnit,
                                                                }));
                                                            }}
                                                        />
                                                    </div>
                                                    <div className="col-md-4 d-flex align-items-end">
                                                        <small className="text-muted">
                                                            {t("product.pack-size.helper", "Descriptive label shown on POS cards & search. Does not multiply stock quantities.")}
                                                        </small>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    )}
                                    <div className="col-md-6 mb-3">
                                        <div className="col-md-12 mb-3">
                                            <label className="form-label">
                                                {getFormattedMessage(
                                                    "product.input.quantity-limitation.label"
                                                )}
                                                :{" "}
                                            </label>
                                            <input
                                                type="number"
                                                name="sale_quantity_limit"
                                                className="form-control"
                                                placeholder={placeholderText(
                                                    "product.input.quantity-limitation.placeholder"
                                                )}
                                                onKeyPress={(event) =>
                                                    decimalValidate(event)
                                                }
                                                onChange={(e) => onChangeInput(e)}
                                                value={
                                                    productValue.sale_quantity_limit
                                                }
                                                min={1}
                                            />
                                            <span className="text-danger d-block fw-400 fs-small mt-2">
                                                {errors["stock_alert"]
                                                    ? errors["stock_alert"]
                                                    : null}
                                            </span>
                                        </div>
                                        <div className="col-md-12 mb-3">
                                            <label className="form-label">
                                                {getFormattedMessage("expiry.date.title")}
                                                :{" "}
                                            </label>
                                            <ReactDatePicker
                                                onChangeDate={handleCallback}
                                                newStartDate={productValue.expiry_date}
                                                readOnlyref={false}
                                                disablePast={true}
                                                disableFuture={false}
                                                placeholder={placeholderText("expiry.date.placeholder.title")}
                                            />
                                            <span className="text-danger d-block fw-400 fs-small mt-2">
                                                {errors["expiry_date"]
                                                    ? errors["expiry_date"]
                                                    : null}
                                            </span>
                                        </div>
                                    </div>
                                    {isVisible('notes') && (
                                        <div className="col-md-6 mb-3">
                                            <label className="form-label">
                                                {getLabel('notes', getFormattedMessage("globally.input.note.label"))}:{" "}
                                            </label>
                                            {isRequired('notes') && <span className='required' />}
                                            <textarea
                                                className="form-control product-notes"
                                                name="notes"
                                                rows={3}
                                                placeholder={placeholderText(
                                                    "globally.input.note.placeholder.label"
                                                )}
                                                onChange={(e) => onChangeInput(e)}
                                                value={
                                                    productValue.notes
                                                        ? productValue.notes ===
                                                            "null"
                                                            ? ""
                                                            : productValue.notes
                                                        : ""
                                                }
                                            />
                                            {getHelpText('notes') && (
                                                <small className="text-muted d-block mt-1 fs-8">
                                                    {getHelpText('notes')}
                                                </small>
                                            )}
                                            <span className="text-danger d-block fw-400 fs-small mt-2">
                                                {errors["notes"]
                                                    ? errors["notes"]
                                                    : null}
                                            </span>
                                        </div>
                                    )}
                                </div>
                            </div>
                        </div>
                        <div className="col-xl-4">
                            <div className="card sm-product-media-card p-4 mb-4">
                                <label className="form-label fw-bold text-gray-900 mb-2">
                                    {getFormattedMessage(
                                        "product.input.multiple-image.label"
                                    )}
                                </label>
                                <MultipleImage
                                    product={singleProduct}
                                    fetchFiles={onChangeFiles}
                                    transferImage={transferImage}
                                    deferSavedDeletion={Boolean(singleProduct)}
                                    onGalleryChange={handleGalleryChange}
                                />
                                {errors["images"] && (
                                    <span className="text-danger d-block fw-400 fs-small mt-2">
                                        {errors["images"]}
                                    </span>
                                )}
                            </div>
                            {singleProduct ? (
                                ""
                            ) : (
                                <div className="card sm-product-media-card p-4">
                                    <div className="col-md-12 mb-3">
                                        <h5 className="fw-bold text-gray-900 mb-0">
                                            {getFormattedMessage(
                                                "add-stock.title"
                                            )}
                                        </h5>
                                    </div>
                                    <div className="col-md-12 mb-3">
                                        <ReactSelect
                                            data={warehouses}
                                            onChange={onWarehouseChange}
                                            defaultValue={
                                                productValue.warehouse_id
                                            }
                                            isWarehouseDisable={true}
                                            title={getFormattedMessage(
                                                "warehouse.title"
                                            )}
                                            errors={errors["warehouse_id"]}
                                            placeholder={placeholderText(
                                                "product.input.warehouse.placeholder.label"
                                            )}
                                        />
                                    </div>
                                    <div className="col-md-12 mb-3">
                                        <ReactSelect
                                            data={suppliers}
                                            onChange={onSupplierChange}
                                            defaultValue={
                                                productValue.supplier_id
                                            }
                                            title={getFormattedMessage(
                                                "supplier.title"
                                            )}
                                            errors={errors["supplier_id"]}
                                            placeholder={placeholderText(
                                                "purchase.select.supplier.placeholder.label"
                                            )}
                                        />
                                    </div>

                                    <div className="col-md-12 mb-3">
                                        <ReactSelect
                                            multiLanguageOption={
                                                statusFilterOptions
                                            }
                                            onChange={onStatusChange}
                                            name="status"
                                            title={getFormattedMessage(
                                                "globally.detail.status"
                                            )}
                                            value={productValue.status_id}
                                            errors={errors["status_id"]}
                                            defaultValue={statusDefaultValue[0]}
                                            placeholder={getFormattedMessage(
                                                "globally.detail.status"
                                            )}
                                        />
                                    </div>
                                </div>
                            )}
                        </div>
                        {!singleProduct && (
                            <div className="row border-top pt-4">
                                <div className="col-md-4 mb-3">
                                    {!singleProduct ? (
                                        <ReactSelect
                                            title={getFormattedMessage(
                                                "product.type.label"
                                            )}
                                            multiLanguageOption={
                                                productTypesOptionsObj
                                            }
                                            onChange={onProductTypeChange}
                                            value={productValue.product_type}
                                            errors={errors["product_type"]}
                                            placeholder={placeholderText(
                                                "product.type.placeholder.label"
                                            )}
                                        />
                                    ) : (
                                        <>
                                            <label className="form-label">
                                                {getFormattedMessage(
                                                    "product.type.label"
                                                )}
                                            </label>
                                            <input
                                                type="text"
                                                className="form-control"
                                                value={
                                                    productValue.product_type
                                                        .label
                                                }
                                                disabled
                                            />
                                        </>
                                    )}
                                </div>
                                {typeof productValue.product_type !==
                                    "string" &&
                                    productValue.product_type?.value === 2 &&
                                    (!singleProduct ? (
                                        <div className="col-md-4 mb-3">
                                            <ReactSelect
                                                title={getFormattedMessage(
                                                    "variations.title"
                                                )}
                                                value={productValue.variation}
                                                multiLanguageOption={
                                                    variationsOptions
                                                }
                                                onChange={onVariationChange}
                                                errors={errors["variation"]}
                                            />
                                        </div>
                                    ) : (
                                        <div className="col-md-4 mb-3">
                                            <label className="form-label">
                                                {getFormattedMessage(
                                                    "variations.title"
                                                )}
                                            </label>
                                            <input
                                                type="text"
                                                className="form-control"
                                                value={
                                                    productValue.variation.label
                                                }
                                                disabled
                                            />
                                        </div>
                                    ))}
                                {typeof productValue.product_type !==
                                    "string" &&
                                    productValue.product_type?.value === 2 &&
                                    typeof productValue.variation !==
                                    "string" && (
                                        <div className="col-md-4 mb-3">
                                            <ReactMultiSelect
                                                title={getFormattedMessage(
                                                    "variation.types.title"
                                                )}
                                                value={
                                                    productValue.variation_type
                                                }
                                                option={variationTypesOptions}
                                                onChange={
                                                    onVariationTypesChange
                                                }
                                                errors={
                                                    errors["variation_type"]
                                                }
                                            />
                                        </div>
                                    )}
                            </div>
                        )}
                        {typeof productValue.product_type !== "string" &&
                            !singleProduct &&
                            productValue.product_type?.value === 1 ? (
                            <div className="row border-top pt-3">
                                {showProductCost && isVisible("product_cost") && (
                                <div className="col-md-3 mb-3">
                                    <label className="form-label">
                                        {getLabel(
                                            "product_cost",
                                            getFormattedMessage("product.input.product-cost.label")
                                        )}
                                        :{" "}
                                    </label>
                                    {isRequired("product_cost") && <span className="required" />}
                                    <InputGroup>
                                        <input
                                            type="text"
                                            name="product_cost"
                                            min={0}
                                            className="form-control"
                                            placeholder={placeholderText(
                                                "product.input.product-cost.placeholder.label"
                                            )}
                                            onKeyPress={(event) =>
                                                decimalValidate(event)
                                            }
                                            onChange={(e) =>
                                                onSingleProductDataChange(e)
                                            }
                                            value={
                                                singleProductTypeData.product_cost
                                            }
                                        />
                                        <InputGroup.Text>
                                            {frontSetting.value &&
                                                frontSetting.value
                                                    .currency_symbol}
                                        </InputGroup.Text>
                                    </InputGroup>
                                    <span className="text-danger d-block fw-400 fs-small mt-2">
                                        {errors["product_cost"]
                                            ? errors["product_cost"]
                                            : null}
                                    </span>
                                </div>
                                )}
                                {isVisible("product_price") && (
                                <div className="col-md-3 mb-3">
                                    <label className="form-label">
                                        {getLabel(
                                            "product_price",
                                            getFormattedMessage("product.input.product-price.label")
                                        )}{" "}
                                        (MRP):{" "}
                                    </label>
                                    {isRequired("product_price") && <span className="required" />}
                                    <InputGroup>
                                        <input
                                            type="text"
                                            name="product_price"
                                            min={0}
                                            className="form-control"
                                            placeholder={placeholderText(
                                                "product.input.product-price.placeholder.label"
                                            )}
                                            onKeyPress={(event) =>
                                                decimalValidate(event)
                                            }
                                            onChange={(e) =>
                                                onSingleProductDataChange(e)
                                            }
                                            value={
                                                singleProductTypeData.product_price
                                            }
                                        />
                                        <InputGroup.Text>
                                            {frontSetting.value &&
                                                frontSetting.value
                                                    .currency_symbol}
                                        </InputGroup.Text>
                                    </InputGroup>
                                    <span className="text-danger d-block fw-400 fs-small mt-2">
                                        {errors["product_price"]
                                            ? errors["product_price"]
                                            : null}
                                    </span>
                                </div>
                                )}
                                {isVisible("showroom_price") && (
                                <div className="col-md-3 mb-3">
                                    <label className="form-label">
                                        {getLabel("showroom_price", "Showroom Price")}:{" "}
                                    </label>
                                    {isRequired("showroom_price") && <span className="required" />}
                                    <InputGroup>
                                        <input
                                            type="text"
                                            name="showroom_price"
                                            min={0}
                                            className="form-control"
                                            placeholder="Enter Showroom Price"
                                            onKeyPress={(event) =>
                                                decimalValidate(event)
                                            }
                                            onChange={(e) =>
                                                onSingleProductDataChange(e)
                                            }
                                            value={
                                                singleProductTypeData.showroom_price
                                            }
                                        />
                                        <InputGroup.Text>
                                            {frontSetting.value &&
                                                frontSetting.value
                                                    .currency_symbol}
                                        </InputGroup.Text>
                                    </InputGroup>
                                    <span className="text-danger d-block fw-400 fs-small mt-2">
                                        {errors["showroom_price"]
                                            ? errors["showroom_price"]
                                            : null}
                                    </span>
                                </div>
                                )}
                                {isVisible("wholesale_price") && (
                                <div className="col-md-3 mb-3">
                                    <label className="form-label">
                                        {getLabel("wholesale_price", "Wholesale Price")}:{" "}
                                    </label>
                                    {isRequired("wholesale_price") && <span className="required" />}
                                    <InputGroup>
                                        <input
                                            type="text"
                                            name="wholesale_price"
                                            min={0}
                                            className="form-control"
                                            placeholder="Enter Wholesale Price"
                                            onKeyPress={(event) =>
                                                decimalValidate(event)
                                            }
                                            onChange={(e) =>
                                                onSingleProductDataChange(e)
                                            }
                                            value={
                                                singleProductTypeData.wholesale_price
                                            }
                                        />
                                        <InputGroup.Text>
                                            {frontSetting.value &&
                                                frontSetting.value
                                                    .currency_symbol}
                                        </InputGroup.Text>
                                    </InputGroup>
                                    <span className="text-danger d-block fw-400 fs-small mt-2">
                                        {errors["wholesale_price"]
                                            ? errors["wholesale_price"]
                                            : null}
                                    </span>
                                </div>
                                )}
                                {isVisible('stock_alert') && (
                                    <div className="col-md-3 mb-3">
                                        <label className="form-label">
                                            {getLabel('stock_alert', getFormattedMessage("dashboard.stockAlert.title"))}:{" "}
                                        </label>
                                        {isRequired('stock_alert') && <span className='required' />}
                                        <input
                                            type="number"
                                            name="stock_alert"
                                            className="form-control"
                                            placeholder={placeholderText(
                                                "product.input.stock-alert.placeholder.label"
                                            )}
                                            onKeyPress={(event) =>
                                                decimalValidate(event)
                                            }
                                            onChange={(e) =>
                                                onSingleProductDataChange(e)
                                            }
                                            value={
                                                singleProductTypeData.stock_alert
                                            }
                                            min={0}
                                        />
                                        {getHelpText('stock_alert') && (
                                            <small className="text-muted d-block mt-1 fs-8">
                                                {getHelpText('stock_alert')}
                                            </small>
                                        )}
                                    </div>
                                )}
                                {isVisible('order_tax') && (
                                    <div className="col-md-3 mb-3">
                                        <label className="form-label">
                                            {getLabel('order_tax', getFormattedMessage("globally.detail.order.tax"))}:{" "}
                                        </label>
                                        {isRequired('order_tax') && <span className='required' />}
                                        <InputGroup>
                                            <input
                                                type="text"
                                                name="order_tax"
                                                className="form-control"
                                                placeholder={placeholderText(
                                                    "product.input.order-tax.placeholder.label"
                                                )}
                                                onKeyPress={(event) =>
                                                    decimalValidate(event)
                                                }
                                                onChange={(e) =>
                                                    onSingleProductDataChange(e)
                                                }
                                                min={0}
                                                pattern="[0-9]*"
                                                value={
                                                    singleProductTypeData.order_tax
                                                }
                                            />
                                            <InputGroup.Text>%</InputGroup.Text>
                                        </InputGroup>
                                        {getHelpText('order_tax') && (
                                            <small className="text-muted d-block mt-1 fs-8">
                                                {getHelpText('order_tax')}
                                            </small>
                                        )}
                                        <span className="text-danger d-block fw-400 fs-small mt-2">
                                            {errors["order_tax"]
                                                ? errors["order_tax"]
                                                : null}
                                        </span>
                                    </div>
                                )}
                                {isVisible('tax_type') && (
                                    <div className="col-md-3 mb-3">
                                        <ReactSelect
                                            title={getLabel('tax_type', getFormattedMessage("product.input.tax-type.label"))}
                                            multiLanguageOption={
                                                taxTypeFilterOptions
                                            }
                                            value={singleProductTypeData.tax_type}
                                            onChange={(data) =>
                                                onTaxTypeChange(data)
                                            }
                                            errors={errors["tax_type"]}
                                            defaultValue={defaultTaxType}
                                            placeholder={placeholderText(
                                                "product.input.tax-type.placeholder.label"
                                            )}
                                            isRequired={!isRequired('tax_type')}
                                        />
                                        {getHelpText('tax_type') && (
                                            <small className="text-muted d-block mt-1 fs-8">
                                                {getHelpText('tax_type')}
                                            </small>
                                        )}
                                    </div>
                                )}
                                {!singleProduct && (
                                    <div className="col-md-3 mb-3">
                                        <label className="form-label">
                                            {getFormattedMessage(
                                                "product-quantity.add.title"
                                            )}
                                            :
                                        </label>
                                        <span className="required" />
                                        <input
                                            type="number"
                                            name="add_stock"
                                            className="form-control"
                                            placeholder={placeholderText(
                                                "product-quantity.add.title"
                                            )}
                                            onKeyPress={(event) =>
                                                decimalValidate(event)
                                            }
                                            onChange={(e) =>
                                                onSingleProductDataChange(e)
                                            }
                                            value={
                                                singleProductTypeData.add_stock
                                            }
                                            min={1}
                                        />
                                        <span className="text-danger d-block fw-400 fs-small mt-2">
                                            {errors["add_stock"]
                                                ? errors["add_stock"]
                                                : null}
                                        </span>
                                    </div>
                                )}
                            </div>
                        ) : (
                            productValue.product_type?.value === 2 &&
                            typeof productValue.variation !== "string" &&
                            typeof productValue.variation_type !== "string" &&
                            variationTypesData?.map((variation) => (
                                <div
                                    className="row border-top pt-3"
                                    key={variation.variation_type_id}
                                >
                                    <div className="col-md-3 mb-3">
                                        <label className="form-label">
                                            {getFormattedMessage(
                                                "variation.type.title"
                                            )}
                                            :
                                        </label>
                                        <input
                                            type="text"
                                            name="variation_type"
                                            className="form-control"
                                            value={variation.variation_type}
                                            disabled
                                            readOnly
                                        />
                                    </div>
                                    {showProductCost && isVisible("product_cost") && (
                                    <div className="col-md-3 mb-3">
                                        <label className="form-label">
                                            {getLabel(
                                                "product_cost",
                                                getFormattedMessage("product.input.product-cost.label")
                                            )}
                                            :{" "}
                                        </label>
                                        {isRequired("product_cost") && <span className="required" />}
                                        <InputGroup>
                                            <input
                                                type="text"
                                                name="product_cost"
                                                min={0}
                                                className="form-control"
                                                placeholder={placeholderText(
                                                    "product.input.product-cost.placeholder.label"
                                                )}
                                                onKeyPress={(event) =>
                                                    decimalValidate(event)
                                                }
                                                onChange={(e) =>
                                                    onChangeVariationTypesData(
                                                        e,
                                                        variation.variation_type_id
                                                    )
                                                }
                                                value={variation.product_cost}
                                            />
                                            <InputGroup.Text>
                                                {frontSetting.value &&
                                                    frontSetting.value
                                                        .currency_symbol}
                                            </InputGroup.Text>
                                        </InputGroup>
                                        <span className="text-danger d-block fw-400 fs-small mt-2">
                                            {errors[
                                                `${variation.variation_type_id}_product_cost`
                                            ]
                                                ? errors[
                                                `${variation.variation_type_id}_product_cost`
                                                ]
                                                : null}
                                        </span>
                                    </div>
                                    )}
                                    <div className="col-md-3 mb-3">
                                        <label className="form-label">
                                            {getFormattedMessage("sku.barcode.title")}:{" "}
                                        </label>
                                        <span className="required" />
                                        <div className="input-group mb-3">
                                            <input
                                                type="text"
                                                name="product_variation_code"
                                                className=" form-control"
                                                placeholder={placeholderText(
                                                    "product.input.code.placeholder.label"
                                                )}
                                                onChange={(e) =>
                                                    onChangeVariationTypesData(
                                                        e,
                                                        variation.variation_type_id
                                                    )
                                                }
                                                value={
                                                    variation.product_variation_code
                                                }
                                            />
                                            <button
                                                className="input-group-text border rounded-end px-4"
                                                type="button"
                                                onClick={() => generateVariationCode(variation.variation_type_id)}
                                            >
                                                <FontAwesomeIcon icon={faWandMagicSparkles} />
                                            </button>
                                        </div>
                                        <span className="text-danger d-block fw-400 fs-small mt-2">
                                            {errors[
                                                `${variation.variation_type_id}_product_variation_code`
                                            ]
                                                ? errors[
                                                `${variation.variation_type_id}_product_variation_code`
                                                ]
                                                : null}
                                        </span>
                                    </div>
                                    {isVisible("product_price") && (
                                    <div className="col-md-3 mb-3">
                                        <label className="form-label">
                                            {getLabel(
                                                "product_price",
                                                getFormattedMessage("product.input.product-price.label")
                                            )}{" "}
                                            (MRP):{" "}
                                        </label>
                                        {isRequired("product_price") && <span className="required" />}
                                        <InputGroup>
                                            <input
                                                type="text"
                                                name="product_price"
                                                min={0}
                                                className="form-control"
                                                placeholder={placeholderText(
                                                    "product.input.product-price.placeholder.label"
                                                )}
                                                onKeyPress={(event) =>
                                                    decimalValidate(event)
                                                }
                                                onChange={(e) =>
                                                    onChangeVariationTypesData(
                                                        e,
                                                        variation.variation_type_id
                                                    )
                                                }
                                                value={variation.product_price}
                                            />
                                            <InputGroup.Text>
                                                {frontSetting.value &&
                                                    frontSetting.value
                                                        .currency_symbol}
                                            </InputGroup.Text>
                                        </InputGroup>
                                        <span className="text-danger d-block fw-400 fs-small mt-2">
                                            {errors[
                                                `${variation.variation_type_id}_product_price`
                                            ]
                                                ? errors[
                                                `${variation.variation_type_id}_product_price`
                                                ]
                                                : null}
                                        </span>
                                    </div>
                                    )}
                                    {isVisible("showroom_price") && (
                                    <div className="col-md-3 mb-3">
                                        <label className="form-label">
                                            {getLabel("showroom_price", "Showroom Price")}:{" "}
                                        </label>
                                        {isRequired("showroom_price") && <span className="required" />}
                                        <InputGroup>
                                            <input
                                                type="text"
                                                name="showroom_price"
                                                min={0}
                                                className="form-control"
                                                placeholder="Enter Showroom Price"
                                                onKeyPress={(event) =>
                                                    decimalValidate(event)
                                                }
                                                onChange={(e) =>
                                                    onChangeVariationTypesData(
                                                        e,
                                                        variation.variation_type_id
                                                    )
                                                }
                                                value={variation.showroom_price ?? ""}
                                            />
                                            <InputGroup.Text>
                                                {frontSetting.value &&
                                                    frontSetting.value
                                                        .currency_symbol}
                                            </InputGroup.Text>
                                        </InputGroup>
                                        <span className="text-danger d-block fw-400 fs-small mt-2">
                                            {errors[`${variation.variation_type_id}_showroom_price`]
                                                ? errors[`${variation.variation_type_id}_showroom_price`]
                                                : null}
                                        </span>
                                    </div>
                                    )}
                                    {isVisible("wholesale_price") && (
                                    <div className="col-md-3 mb-3">
                                        <label className="form-label">
                                            {getLabel("wholesale_price", "Wholesale Price")}:{" "}
                                        </label>
                                        {isRequired("wholesale_price") && <span className="required" />}
                                        <InputGroup>
                                            <input
                                                type="text"
                                                name="wholesale_price"
                                                min={0}
                                                className="form-control"
                                                placeholder="Enter Wholesale Price"
                                                onKeyPress={(event) =>
                                                    decimalValidate(event)
                                                }
                                                onChange={(e) =>
                                                    onChangeVariationTypesData(
                                                        e,
                                                        variation.variation_type_id
                                                    )
                                                }
                                                value={variation.wholesale_price ?? ""}
                                            />
                                            <InputGroup.Text>
                                                {frontSetting.value &&
                                                    frontSetting.value
                                                        .currency_symbol}
                                            </InputGroup.Text>
                                        </InputGroup>
                                        <span className="text-danger d-block fw-400 fs-small mt-2">
                                            {errors[`${variation.variation_type_id}_wholesale_price`]
                                                ? errors[`${variation.variation_type_id}_wholesale_price`]
                                                : null}
                                        </span>
                                    </div>
                                    )}
                                    {isVisible('stock_alert') && (
                                        <div className="col-md-3 mb-3">
                                            <label className="form-label">
                                                {getLabel('stock_alert', getFormattedMessage("dashboard.stockAlert.title"))}:{" "}
                                            </label>
                                            {isRequired('stock_alert') && <span className='required' />}
                                            <input
                                                type="number"
                                                name="stock_alert"
                                                className="form-control"
                                                placeholder={placeholderText(
                                                    "product.input.stock-alert.placeholder.label"
                                                )}
                                                onKeyPress={(event) =>
                                                    decimalValidate(event)
                                                }
                                                onChange={(e) =>
                                                    onChangeVariationTypesData(
                                                        e,
                                                        variation.variation_type_id
                                                    )
                                                }
                                                value={variation.stock_alert}
                                                min={0}
                                            />
                                        </div>
                                    )}
                                    {isVisible('order_tax') && (
                                        <div className="col-md-3 mb-3">
                                            <label className="form-label">
                                                {getLabel('order_tax', getFormattedMessage("globally.detail.order.tax"))}:{" "}
                                            </label>
                                            {isRequired('order_tax') && <span className='required' />}
                                            <InputGroup>
                                                <input
                                                    type="text"
                                                    name="order_tax"
                                                    className="form-control"
                                                    placeholder={placeholderText(
                                                        "product.input.order-tax.placeholder.label"
                                                    )}
                                                    onKeyPress={(event) =>
                                                        decimalValidate(event)
                                                    }
                                                    onChange={(e) =>
                                                        onChangeVariationTypesData(
                                                            e,
                                                            variation.variation_type_id
                                                        )
                                                    }
                                                    min={0}
                                                    pattern="[0-9]*"
                                                    value={variation.order_tax}
                                                />
                                                <InputGroup.Text>%</InputGroup.Text>
                                            </InputGroup>
                                            <span className="text-danger d-block fw-400 fs-small mt-2">
                                                {errors[
                                                    `${variation.variation_type_id}_order_tax`
                                                ]
                                                    ? errors[
                                                    `${variation.variation_type_id}_order_tax`
                                                    ]
                                                    : null}
                                            </span>
                                        </div>
                                    )}
                                    {isVisible('tax_type') && (
                                        <div className="col-md-3 mb-3">
                                            <ReactSelect
                                                title={getLabel('tax_type', getFormattedMessage("product.input.tax-type.label"))}
                                                multiLanguageOption={
                                                    taxTypeFilterOptions
                                                }
                                                value={variation.tax_type}
                                                onChange={(data) =>
                                                    onTaxTypeChange(
                                                        data,
                                                        variation.variation_type_id
                                                    )
                                                }
                                                errors={
                                                    errors[
                                                    `${variation.variation_type_id}_tax_type`
                                                    ]
                                                }
                                                defaultValue={defaultTaxType}
                                                placeholder={placeholderText(
                                                    "product.input.tax-type.placeholder.label"
                                                )}
                                                isRequired={!isRequired('tax_type')}
                                            />
                                        </div>
                                    )}
                                    {!singleProduct && (
                                        <div className="col-md-3 mb-3">
                                            <label className="form-label">
                                                {getFormattedMessage(
                                                    "product-quantity.add.title"
                                                )}
                                                :
                                            </label>
                                            <span className="required" />
                                            <input
                                                type="number"
                                                name="add_stock"
                                                className="form-control"
                                                placeholder={placeholderText(
                                                    "product-quantity.add.title"
                                                )}
                                                onKeyPress={(event) =>
                                                    decimalValidate(event)
                                                }
                                                onChange={(e) =>
                                                    onChangeVariationTypesData(
                                                        e,
                                                        variation.variation_type_id
                                                    )
                                                }
                                                value={variation.add_stock}
                                                min={1}
                                            />
                                            <span className="text-danger d-block fw-400 fs-small mt-2">
                                                {errors[
                                                    `${variation.variation_type_id}_add_stock`
                                                ]
                                                    ? errors[
                                                    `${variation.variation_type_id}_add_stock`
                                                    ]
                                                    : null}
                                            </span>
                                        </div>
                                    )}
                                </div>
                            ))
                        )}

                        <ModelFooter
                            onEditRecord={singleProduct}
                            onSubmit={onSubmit}
                            editDisabled={disabled || isSubmitting}
                            link="/user/products"
                            addDisabled={!productValue.name || isSubmitting}
                        />
                    </div>
                </Form>
            </div>
            {unitModel && (
                <UnitsForm
                    addProductData={addUnitsData}
                    product_unit={productValue.product_unit}
                    title={getFormattedMessage("unit.create.title")}
                    show={unitModel}
                    hide={setUnitModel}
                />
            )}
            {brandModel && (
                <BrandsForm
                    addBrandData={addBrandsData}
                    title={getFormattedMessage("brand.create.title")}
                    show={brandModel}
                    handleClose={setBrandModel}
                />
            )}
            {productCategoryModel && (
                <ProductCategoryForm
                    addProductData={addProductCategoryData}
                    handleClose={setProductCategoryModel}
                    show={productCategoryModel}
                    title={getFormattedMessage('product-category.create.title')}/>
            )}
        </div>
    );
};
const mapStateToProps = (state) => {
    const {
        brands,
        productCategories,
        units,
        totalRecord,
        suppliers,
        warehouses,
        productUnits,
        frontSetting,
        config
    } = state;
    return {
        brands,
        productCategories,
        units,
        totalRecord,
        suppliers,
        warehouses,
        productUnits,
        frontSetting,
        config
    };
};

export default connect(mapStateToProps, {
    fetchProduct,
    editMainProduct,
    fetchAllBrands,
    fetchAllProductCategories,
    fetchUnits,
    productUnitDropdown,
    fetchAllWarehouses,
    fetchAllSuppliers,
    addUnit,
    addBrand,
    addProductCategory
})(ProductForm);
