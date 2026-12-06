import React, { useEffect, useState } from "react";
import { connect, useDispatch, useSelector } from "react-redux";
import { useNavigate } from "react-router-dom";
import Form from "react-bootstrap/Form";
import { InputGroup, Button } from "react-bootstrap-v5";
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
        barcode_symbol: "",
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
        tax_type: "",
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
            setProductValue((prev) => {
                if (prev.product_unit && (prev.product_unit.value || prev.product_unit[0]?.value)) {
                    return prev;
                }
                return {
                    ...prev,
                    product_unit: {
                        value: productUnit[0].id,
                        label: productUnit[0]?.attributes?.name || '',
                    },
                };
            });
        }
    }, [productUnit?.[0]?.id]);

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
    const disabled =
        multipleFiles.length !== 0
            ? false
            : singleProduct &&
            productValue.product_unit[0] &&
            productValue.product_unit[0].value ===
            singleProduct[0].product_unit &&
            productValue.barcode_symbol[0] &&
            productValue.barcode_symbol[0].value ===
            singleProduct[0]?.barcode_symbol?.toString() &&
            singleProduct[0].name === productValue.name &&
            singleProduct[0].notes === productValue.notes &&
            singleProduct[0].product_price === productValue.product_price &&
            singleProduct[0]?.stock_alert?.toString() ===
            productValue.stock_alert &&
            singleProduct[0].product_cost === productValue.product_cost &&
            singleProduct[0].code === productValue.code &&
            JSON.stringify(singleProduct[0].order_tax) ===
            productValue.order_tax &&
            singleProduct[0].quantity_limit ===
            productValue.sale_quantity_limit &&
            singleProduct[0]?.brand_id?.value === productValue?.brand_id?.value &&
            newTax.length === productValue.tax_type.length &&
            singleProduct[0]?.product_category_id?.value ===
            productValue?.product_category_id?.value &&
            JSON.stringify(singleProduct[0].images.imageUrls) ===
            JSON.stringify(removedImage);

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
        if (singleProduct) {
            setProductValue({
                name: singleProduct ? singleProduct[0].name : "",
                code: singleProduct ? singleProduct[0].code : "",
                expiry_date: singleProduct
                    ? singleProduct[0].expiry_date === null
                        ? null
                        : moment(singleProduct[0].expiry_date).toDate()
                    : null,
                product_category_id: singleProduct
                    ? singleProduct[0].product_category_id
                    : "",
                brand_id: singleProduct ? singleProduct[0].brand_id : "",
                barcode_symbol: selectedBarcode,
                product_unit: singleProduct
                    ? {
                        value: productUnit?.[0]?.id,
                        label: productUnit?.[0]?.attributes?.name,
                    }
                    : "",
                sale_unit: singleProduct ? singleProduct[0].sale_unit : "",
                purchase_unit: singleProduct
                    ? singleProduct[0].purchase_unit &&
                    singleProduct[0].purchase_unit
                    : "",
                pack_size: singleProduct ? (singleProduct[0].pack_size ?? "") : "",
                pack_size_unit: singleProduct ? (singleProduct[0].pack_size_unit || "g") : "g",
                product_type: singleProduct ? singleProduct[0].product_type : "",
                stock_alert: singleProduct
                    ? singleProduct[0].stock_alert
                        ? singleProduct[0].stock_alert
                        : 0
                    : 0,
                sale_quantity_limit: singleProduct
                    ? singleProduct[0].quantity_limit
                        ? singleProduct[0].quantity_limit
                        : ""
                    : "",
                notes: singleProduct ? singleProduct[0].notes : "",
                images: singleProduct ? singleProduct[0].images : "",
                isEdit: singleProduct ? singleProduct[0].is_Edit : false,
            });
        }
    }, []);

    const onChangeFiles = (file) => {
        setMultipleFiles(file);
    };

    const transferImage = (item) => {
        setRemovedImage(item);
        setMultipleFiles([]);
    };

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
                    tax_type: "",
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
        let invalid = true;
        let error = {};
        const codeFrequency = variationTypesData.reduce((acc, variationType) => {
            acc[variationType.product_variation_code] = (acc[variationType.product_variation_code] || 0) + 1;
            return acc;
        }, {});
        variationTypesData.map((variationType) => {
            if (
                showProductCost &&
                isVisible("product_cost") &&
                Object.keys(error).length <= 0 &&
                (!variationType.product_cost ||
                    variationType.product_cost === "")
            ) {
                error[`${variationType.variation_type_id}_product_cost`] =
                    getFormattedMessage(
                        "product.input.product-cost.validate.label"
                    );
            } else if (
                Object.keys(error).length <= 0 &&
                (!variationType.product_variation_code ||
                    variationType.product_variation_code === "")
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
                (!variationType.product_price ||
                    variationType.product_price === "")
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
                (!variationType.add_stock || variationType.add_stock === "")
            ) {
                error[`${variationType.variation_type_id}_add_stock`] =
                    getFormattedMessage(
                        "purchase.product.quantity.validate.label"
                    );
            } else if (
                Object.keys(error).length <= 0 &&
                variationType.order_tax > 100
            ) {
                error[`${variationType.variation_type_id}_order_tax`] =
                    getFormattedMessage(
                        "globally.tax-length.validate.label"
                    );
            }
        });

        if (Object.keys(error).length <= 0) {
            invalid = false;
        }

        // Don't Remove thi setTimeout. !!! SetTimeout is placed here because js uses synchronously and so the set function cannot wait until the map loop on the array, so by putting setTimeout the set method is made a bit slower than the loop.
        setTimeout(() => {
            setErrors(error);
        }, 0);

        return invalid;
    };

    const handleValidation = () => {
        let errorss = {};
        let isValid = false;
        const codeRegex = /^[A-Z0-9]+$/;
        if (!productValue["name"] || productValue["name"].trim() === "") {
            errorss["name"] = getFormattedMessage(
                "globally.input.name.validate.label"
            );
        } else if (!productValue["code"]) {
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
        } else if (!productValue["product_unit"]) {
            errorss["product_unit"] = getFormattedMessage(
                "product.input.product-unit.validate.label"
            );
        } else if (!productValue["sale_unit"]) {
            errorss["sale_unit"] = getFormattedMessage(
                "product.input.sale-unit.validate.label"
            );
        } else if (isClearDropdown === false) {
            errorss["sale_unit"] = getFormattedMessage(
                "product.input.sale-unit.validate.label"
            );
        } else if (!productValue["purchase_unit"]) {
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
            if (
                productValue.product_type === "" &&
                !productValue.product_type.label
            ) {
                errorss["product_type"] = getFormattedMessage(
                    "product.type.input.validation.error"
                );
            } else if (
                productValue.product_type.value === 2 &&
                productValue.variation === "" &&
                !productValue.variation.label
            ) {
                errorss["variation"] = getFormattedMessage(
                    "variation.select.validation.error.message"
                );
            } else if (
                productValue.product_type.value === 2 &&
                productValue.variation_type === "" &&
                !productValue.variation_type.label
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
                (!singleProductTypeData.add_stock ||
                    singleProductTypeData.add_stock === "")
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
                validateVariationTypesData()
            ) {
            } else if (
                showProductCost &&
                isVisible("product_cost") &&
                productValue.product_type.value === 1 &&
                (!singleProductTypeData.product_cost ||
                    singleProductTypeData.product_cost === "")
            ) {
                errorss["product_cost"] = getFormattedMessage(
                    "product.input.product-cost.validate.label"
                );
            } else if (
                productValue.product_type.value === 1 &&
                isVisible("product_price") &&
                (!singleProductTypeData.product_price ||
                    singleProductTypeData.product_price === "")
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
                singleProductTypeData.order_tax > 100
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
        e.preventDefault();
        const { value } = e.target;
        if (value.match(/\./g) && e.target.name !== "name") {
            const [, decimal] = value.split(".");
            if (decimal?.length > 2) {
                return;
            }
        }
        setProductValue((inputs) => ({ ...inputs, [e.target.name]: value }));
        setErrors({});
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
        formData.append("name", productValue.name);
        formData.append("product_code", productValue.code);
        if (productValue.expiry_date) {
            formData.append("expiry_date", moment(productValue.expiry_date).locale('en').format("YYYY-MM-DD"));
        }
        formData.append("product_type", productValue.product_type?.value);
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

        formData.append("notes", productValue.notes);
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

            if (productValue.product_type.value === 1) {
                formData.append("code", productValue.code);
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
                    singleProductTypeData.tax_type.value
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
                            tax_type: variationType.tax_type.value,
                            purchase_quantity: variationType.add_stock,
                            code: variationType.product_variation_code,
                        }))
                    )
                );
            }
        }
        if (multipleFiles) {
            multipleFiles.forEach((image, index) => {
                formData.append(`images[${index}]`, image);
            });
        }

        return formData;
    };

    const onSubmit = (event) => {
        event.preventDefault();
        const valid = handleValidation();
        productValue.images = multipleFiles;
        if (
            singleProduct &&
            valid &&
            isClearDropdown === true &&
            isDropdown === true
        ) {
            if (!disabled) {
                editMainProduct(id, prepareFormData(), navigate);
            }
        } else {
            if (valid) {
                productValue.images = multipleFiles;
                setProductValue(productValue);
                addProductData(prepareFormData());
            }
        }
    };


    return (
        <div className="card">
            <div className="card-body">
                <Form>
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
                                />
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
                            editDisabled={disabled}
                            link="/user/products"
                            addDisabled={!productValue.name}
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
                    show={productCategories}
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
