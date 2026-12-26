import React, { useState, useEffect, useRef } from "react";
import { Col, Container, Modal, Row, Table } from "react-bootstrap-v5";
import { connect, useDispatch, useSelector } from "react-redux";
import moment from "moment";
import { useReactToPrint } from "react-to-print";
import Category from "./Category";
import Brands from "./Brand";
import Product from "./product/Product";
import ProductCartList from "./cart-product/ProductCartList";
import {
    posSearchNameProduct,
    posSearchCodeProduct,
} from "../../store/action/pos/posfetchProductAction";
import ProductSearchbar from "./product/ProductSearchbar";
import { prepareCartArray } from "../shared/PrepareCartArray";
import ProductDetailsModel from "../shared/ProductDetailsModel";
import CartItemMainCalculation from "./cart-product/CartItemMainCalculation";
import PosHeader from "./header/PosHeader";
import { posCashPaymentAction } from "../../store/action/pos/posCashPaymentAction";
import { computeCashAndSplitAllocation, isCashPaymentDetail } from "../shared/cashPaymentAllocation";
import { hasPermissionAccess } from "../../config/asideConfig";
import { Permissions } from "../../constants";
import PaymentButton from "./cart-product/PaymentButton";
import CashPaymentModel from "./cart-product/paymentModel/CashPaymentModel";
import PrintData from "./printModal/PrintData";
import PaymentSlipModal from "./paymentSlipModal/PaymentSlipModal";
import { fetchSetting } from "../../store/action/settingAction";
import { calculateProductCost } from "../shared/SharedMethod";
import {
    fetchBrandClickable,
    posAllProduct,
} from "../../store/action/pos/posAllProductAction";
import TabTitle from "../../shared/tab-title/TabTitle";
import HeaderAllButton from "./header/HeaderAllButton";
import RegisterDetailsModel from "./register-detailsModal/RegisterDetailsModel";
import PrintRegisterDetailsData from "./printModal/PrintRegisterDetailsData";
import {
    closeRegisterAction,
    fetchTodaySaleOverAllReport,
    getAllRegisterDetailsAction,
} from "../../store/action/pos/posRegisterDetailsAction";
import {
    getFormattedMessage,
    getFormattedOptions,
} from "../../shared/sharedMethod";
import { discountType, paymentMethodOptions, productActionType, toastType } from "../../constants";
import TopProgressBar from "../../shared/components/loaders/TopProgressBar";
import CustomerForm from "./customerModel/CustomerForm";
import HoldListModal from "./holdListModal/HoldListModal";
import { fetchHoldLists } from "../../store/action/pos/HoldListAction";
import { useNavigate } from "react-router";
import PosCloseRegisterDetailsModel from "../../components/posRegister/PosCloseRegisterDetailsModel.js";
import { addToast } from "../../store/action/toastAction";
import PosRegisterModel from "../../components/posRegister/PosRegisterModel.js";
import ShiftOpeningModal from "../../components/cashDrawer/ShiftOpeningModal";
import CashInOutModal from "../../components/cashDrawer/CashInOutModal";
import ShiftClosingModal from "../../components/cashDrawer/ShiftClosingModal";
import {
    parseCashDrawerSettings,
    resolveCashDrawerPermissions,
} from "../shared/cashDrawerSettings";
import {
    fetchCurrentPosShift,
    fetchDenominations,
    generateCashDrawerIdempotencyKey,
    recordCashDrawerEvent,
} from "../../store/action/cashDrawerAction";
import { fetchTax } from "../../store/action/taxAction.js";
import { setCartProduct } from "../../store/action/cartAction.js";
import RecentSaleModal from "./recentSaleModal/RecentSaleModal.js";
import { fetchSales } from "../../store/action/salesAction.js";
import { fetchPaymentMethods } from "../../store/action/paymentMethodAction.js";
import { changeStore } from "../../store/action/storeAction.js";
import { fetchAllCustomer } from "../../store/action/customerAction.js";
import { fetchAllWarehouses } from "../../store/action/warehouseAction.js";
import { fetchAllProductCategories } from "../../store/action/productCategoryAction.js";
import { fetchAllBrands } from "../../store/action/brandsAction.js";
import { resolvePosDisplayOptions } from "../shared/posDisplaySettings";
import "./pos-redesign.css";

const PosMainPage = (props) => {
    const {
        onClickFullScreen,
        posAllProducts,
        customCart,
        posCashPaymentAction,
        frontSetting,
        settings,
        fetchSetting,
        paymentDetails,
        allConfigData,
        fetchBrandClickable,
        posAllTodaySaleOverAllReport,
        fetchHoldLists,
        holdListData,
        taxes,
        sales,
        fetchPaymentMethods,
        paymentMethods
    } = props;
    const componentRef = useRef();
    const registerDetailsRef = useRef();
    const [openCalculator, setOpenCalculator] = useState(false);
    const [quantity, setQuantity] = useState(1);
    const [updateProducts, setUpdateProducts] = useState([]);
    const [isOpenCartItemUpdateModel, setIsOpenCartItemUpdateModel] =
        useState(false);
    const [product, setProduct] = useState(null);
    const [cartProductIds, setCartProductIds] = useState([]);
    const [newCost, setNewCost] = useState("");
    const [paymentPrint, setPaymentPrint] = useState({});
    const [cashPayment, setCashPayment] = useState(false);
    const [isSubmittingCheckout, setIsSubmittingCheckout] = useState(false);
    const checkoutIdempotencyKeyRef = React.useRef(null);
    const [modalShowPaymentSlip, setModalShowPaymentSlip] = useState(false);
    const [modalShowCustomer, setModalShowCustomer] = useState(false);
    const [productMsg, setProductMsg] = useState(0);
    const [brandId, setBrandId] = useState();
    const [categoryId, setCategoryId] = useState();
    const [searchQuery, setSearchQuery] = useState("");
    const [filterNonce, setFilterNonce] = useState(0);
    const [selectedCustomerOption, setSelectedCustomerOption] = useState(null);
    const [selectedOption, setSelectedOption] = useState(null);
    const [updateHolList, setUpdateHoldList] = useState(false);
    const [hold_ref_no, setHold_ref_no] = useState("");
    const [page, setPage] = useState(1);
    const [salePage, setSalePage] = useState(1);
    const [cartItemValue, setCartItemValue] = useState({
        discount_type: discountType.FIXED,    // 0 = fixed, 1 = percentage
        discount_value: 0,
        discount: 0,
        tax: 0,
        shipping: 0,
    });
    const [cashPaymentValue, setCashPaymentValue] = useState({
        notes: "",
        payment_status: {
            label: getFormattedMessage("globally.detail.paid"),
            value: 1,
        },
        payment_details: [{
            amount: '',
            payment_type: ''
        }]
    });
    const [errors, setErrors] = useState({ notes: "" });
    const [changeReturn, setChangeReturn] = useState(0);
    const [showCloseDetailsModal, setShowCloseDetailsModal] = useState(false);
    const [showPosRegisterModel, setShowPosRegisterModel] = useState(false)
    const [isSwitchingStore, setIsSwitchingStore] = useState(false);
    const [pendingStoreTarget, setPendingStoreTarget] = useState(null);
    const [showStoreSwitchModal, setShowStoreSwitchModal] = useState(false);
    const { closeRegisterDetails } = useSelector((state) => state);
    const dispatch = useDispatch();
    const navigate = useNavigate();
    const displayOptions = resolvePosDisplayOptions(settings);

    // Phase B Cash Drawer & Shift Workflows
    const drawerSettings = React.useMemo(
        () => parseCashDrawerSettings(settings?.attributes),
        [settings?.attributes]
    );
    const cdPerms = React.useMemo(
        () => resolveCashDrawerPermissions(allConfigData),
        [allConfigData]
    );
    const [currentShift, setCurrentShift] = useState(null);
    const [drawerCurrency, setDrawerCurrency] = useState(null);
    const [drawerDenominations, setDrawerDenominations] = useState([]);
    const [tenderedDenomQuantities, setTenderedDenomQuantities] = useState({});
    const [tenderedDenomPayload, setTenderedDenomPayload] = useState([]);
    const [showCashInOutModal, setShowCashInOutModal] = useState(false);
    const [showShiftClosingModal, setShowShiftClosingModal] = useState(false);
    const [showManualOpenModal, setShowManualOpenModal] = useState(false);
    const [manualOpenReason, setManualOpenReason] = useState("");
    const [manualOpenSubmitting, setManualOpenSubmitting] = useState(false);
    const [manualOpenError, setManualOpenError] = useState("");

    useEffect(() => {
        if (!displayOptions.showCategoryFilter && categoryId !== undefined) {
            setCategoryId(undefined);
        }
    }, [displayOptions.showCategoryFilter, categoryId]);

    useEffect(() => {
        if (!displayOptions.showBrandFilter && brandId !== undefined) {
            setBrandId(undefined);
        }
    }, [displayOptions.showBrandFilter, brandId]);

    //total Qty on cart item
    const localCart = updateProducts.map((updateQty) =>
        Number(updateQty.quantity)
    );
    const totalQty =
     localCart.length > 0 && Number(localCart?.reduce((cart, current) => cart + current, 0)).toFixed(2);

    //subtotal on cart item
    const localTotal = updateProducts.map(
        (updateQty) =>
            Number((calculateProductCost(updateQty) * updateQty.quantity).toFixed(2))
    );
    const subTotal =
        localTotal.length > 0 &&
        localTotal?.reduce((cart, current) => {
            return cart + current;
        });

    const [holdListId, setHoldListValue] = useState({
        referenceNumber: "",
    });

    //grand total on cart item
        const discountTotal = subTotal - cartItemValue.discount;
    const taxTotal = (discountTotal * cartItemValue.tax) / 100;
    const mainTotal = discountTotal + taxTotal;
    const grandTotal = (
        Number(mainTotal) + Number(cartItemValue.shipping)
    ).toFixed(2);

    useEffect(() => {
        setPaymentPrint({
            ...paymentPrint,
            barcode_url:
                paymentDetails.attributes &&
                paymentDetails.attributes.barcode_url,
            reference_code:
                paymentDetails.attributes &&
                paymentDetails.attributes.reference_code,
            paid_amount:
                paymentDetails.attributes &&
                paymentDetails.attributes.paid_amount,
        });
    }, [paymentDetails]);

    useEffect(() => {
        setSelectedCustomerOption(
            settings.attributes && {
                value: Number(settings.attributes.default_customer),
                label: settings.attributes.customer_name,
            }
        );

        const attrs = settings?.attributes;
        const useDefaultWarehouse = attrs?.pos_use_default_warehouse !== "false";
        const defaultWarehouseId = Number(attrs?.default_warehouse || 0);
        const defaultWarehouseEnabled =
            attrs?.default_warehouse_pos_enabled !== "false";

        if (
            attrs &&
            useDefaultWarehouse &&
            defaultWarehouseEnabled &&
            defaultWarehouseId > 0
        ) {
            setSelectedOption({
                value: defaultWarehouseId,
                label: attrs.warehouse_name,
            });
        } else if (attrs) {
            setSelectedOption(null);
            dispatch({ type: productActionType.RESET_PRODUCT });
        }
    }, [settings]);

    const refreshCashDrawerContext = React.useCallback(async () => {
        if (!drawerSettings.pos_cash_drawer_enabled) {
            setCurrentShift(null);
            return;
        }
        const [shiftRes, denomRes] = await Promise.all([
            fetchCurrentPosShift(),
            fetchDenominations({ active_only: true }),
        ]);
        if (shiftRes.ok) {
            setCurrentShift(shiftRes.data?.shift || null);
        }
        if (denomRes.ok && denomRes.data) {
            setDrawerCurrency(denomRes.data.currency || null);
            setDrawerDenominations(denomRes.data.denominations || []);
        }
    }, [drawerSettings.pos_cash_drawer_enabled]);

    useEffect(() => {
        fetchSetting();
        fetchTodaySaleOverAllReport();
        fetchHoldLists();
        fetchPaymentMethods();
    }, []);

    useEffect(() => {
        refreshCashDrawerContext();
    }, [refreshCashDrawerContext]);

    useEffect(() => {
        if(allConfigData){
            setShowPosRegisterModel(allConfigData?.open_register)
        }
    },[allConfigData])

    useEffect(() => {
        if (updateHolList === true) {
            fetchHoldLists();
            setUpdateHoldList(false);
        }
    }, [updateHolList]);

    // payment type dropdown functionality
    const paymentTypeFilterOptions = paymentMethods.length > 0 && paymentMethods.filter(item => (item.attributes.status == 1));
    const paymentTypeDefaultValue = paymentTypeFilterOptions && paymentTypeFilterOptions?.map((option) => {
        return {
            value: option?.id,
            label: option?.attributes?.name,
            drawer_impact_type: option?.attributes?.drawer_impact_type,
        };
    });

    const [paymentValue, setPaymentValue] = useState({
        payment_type: paymentTypeDefaultValue && paymentTypeDefaultValue[0],
    });

    useEffect(() => {
        setUpdateProducts(updateProducts);
        setCashPaymentValue({
            ...cashPaymentValue,
            payment_details: [
                {
                    amount: grandTotal,
                    payment_type: paymentTypeDefaultValue[0],
                },
            ],
        })
        if (cashPayment) {
            setErrors('');
        }
    }, [quantity, grandTotal, cashPayment]);

    const handleValidation = () => {
        let errors = {};
        let isValid = false;
        if (
            cashPaymentValue["notes"] &&
            cashPaymentValue["notes"].length > 100
        ) {
            errors["notes"] =
                "The notes must not be greater than 100 characters";
        } 

        if (
            cashPaymentValue?.payment_status?.value == 1 ||
            cashPaymentValue?.payment_status?.value == 3
        ) {
            const paymentErrors = [];
            const isMultiplePayments = cashPaymentValue.payment_details?.length > 1;
            const allocation = computeCashAndSplitAllocation(
                cashPaymentValue.payment_details,
                grandTotal
            );

            if (!cashPaymentValue.payment_details || cashPaymentValue.payment_details.length === 0) {
                errors["payment_details"] = "At least one payment method is required";
            } else {
                cashPaymentValue.payment_details.forEach((item, idx) => {
                    const entryError = {};
                    const amount = parseFloat(item.amount);
                    const isCash = isCashPaymentDetail(item);
                    const allocatedRow = allocation.paymentDetailsPayload[idx];

                    if (!item.amount || isNaN(item.amount) || amount <= 0) {
                        entryError.amount = getFormattedMessage('expense.input.amount.validate.label');
                    } else if (
                        isMultiplePayments &&
                        allocation.nonCashExceedsTotal &&
                        !isCash
                    ) {
                        entryError.amount = getFormattedMessage('pos.payment.amount.exceeds.total.error');
                    } else if (
                        isCash &&
                        allocatedRow &&
                        allocatedRow.tendered_amount > 0 &&
                        allocatedRow.amount === 0
                    ) {
                        entryError.amount = 'Cash payment row is unnecessary because the invoice total is already covered.';
                    }

                    if (!item.payment_type || !item.payment_type.value) {
                        entryError.payment_type = getFormattedMessage('globally.payment.type.validate.label');
                    }

                    paymentErrors.push(entryError);
                });

                if (
                    cashPaymentValue?.payment_status?.value == 1 &&
                    Math.round((allocation.totalAppliedAmount || 0) * 100) < Math.round(Number(grandTotal || 0) * 100) &&
                    paymentErrors.length > 0
                ) {
                    paymentErrors[0] = {
                        ...(paymentErrors[0] || {}),
                        amount:
                            paymentErrors[0]?.amount ||
                            'Total applied payment amount is less than the grand total for a PAID sale.',
                    };
                }

                errors["payment_details"] = paymentErrors;
            }
        }

        const hasErrors = Object.keys(errors).some(key => {
            if (key === "payment_details" && Array.isArray(errors[key])) {
                return errors[key].some(error => Object.keys(error).length > 0);
            }
            return errors[key];
        });

        isValid = !hasErrors;
        setErrors(errors);
        return isValid;
    };

    //filter on category id
    const setCategory = (item) => {
        const hadActiveSearch = searchQuery.trim() !== "";
        setSearchQuery("");
        setCategoryId(item);
        if (hadActiveSearch && (item === categoryId || (item === 0 && !categoryId))) {
            setFilterNonce((prev) => prev + 1);
        }
    };

    const inStockOnly =
        settings?.attributes?.show_pos_stock_product !== undefined &&
        settings?.attributes?.show_pos_stock_product !== "true";

    useEffect(() => {
        if (selectedOption && selectedOption.value) {
            dispatch({
                type:productActionType.RESET_PRODUCT
            })
            setPage(1);
            fetchBrandClickable(
                brandId,
                categoryId,
                selectedOption.value,
                1,
                "",
                false,
                true,
                inStockOnly
            );
        } else {
            dispatch({
                type: productActionType.RESET_PRODUCT,
            });
        }
    }, [selectedOption, brandId, categoryId, inStockOnly, filterNonce]);

    //filter on brand id
    const setBrand = (item) => {
        const hadActiveSearch = searchQuery.trim() !== "";
        setSearchQuery("");
        setBrandId(item);
        if (hadActiveSearch && (item === brandId || (item === 0 && !brandId))) {
            setFilterNonce((prev) => prev + 1);
        }
    };

    const onChangeInput = (e) => {
        e.preventDefault();
        setCashPaymentValue((inputs) => ({
            ...inputs,
            [e.target.name]: e.target.value,
        }));
    };

    const onPaymentStatusChange = (obj) => {
        setCashPaymentValue(inputs => ({
            ...inputs,
            payment_status: obj,
            payment_details: (obj.value === 1 || obj.value === 3) ? [getEmptyPaymentDetail()] : []
        }));
    };

    const onChangeReturnChange = (change) => {
        setChangeReturn(change);
    };

    const getEmptyPaymentDetail = () => ({
        amount: '',
        payment_type: ''
    });

    const handlePaymentDetailChange = (index, name, value) => {
        const updatedDetails = [...cashPaymentValue.payment_details];
        updatedDetails[index][name] = value;
        setCashPaymentValue(prev => ({
            ...prev,
            payment_details: updatedDetails
        }));
        setPaymentValue({ ...paymentValue, payment_type: cashPaymentValue.payment_details[index].payment_type });
        setErrors('');
    };

    const handleAddPayment = () => {
        setCashPaymentValue(prev => ({
            ...prev,
            payment_details: [...prev.payment_details, getEmptyPaymentDetail()]
        }));
        setErrors('');
    };

    const handleRemovePayment = (index) => {
        const updatedDetails = cashPaymentValue.payment_details.filter((_, i) => i !== index);
        setCashPaymentValue(prev => ({
            ...prev,
            payment_details: updatedDetails
        }));
        setErrors('');
    };

    const onPaymentTypeChange = (obj) => {
        setPaymentValue({ ...paymentValue, payment_type: obj });
    };

    useEffect(() => {
        const newCartData = {
            cartProduct: updateProducts,
            customer: selectedCustomerOption,
            cartItemValue: cartItemValue,
            subTotal: Number(subTotal),
            grandTotal: Number(grandTotal),
            paymentMethod: paymentValue?.payment_type !== false ? paymentValue?.payment_type : paymentTypeDefaultValue && paymentTypeDefaultValue[0],
        };
        dispatch(setCartProduct(newCartData));
        localStorage.setItem('cart-sync', JSON.stringify(newCartData));
    }, [updateProducts, selectedCustomerOption, selectedOption, cartItemValue, subTotal, grandTotal, cashPaymentValue, paymentValue]);

    const onChangeCart = (event) => {
        if(updateProducts.length == 0){
            dispatch(addToast({text: getFormattedMessage("pos.cash-payment.product-error.message"), type: toastType.ERROR}))
            return;
        }
        const { value } = event.target;
        // check if value includes a decimal point
        if (value.match(/\./g)) {
            const [, decimal] = value.split(".");
            // restrict value to only 2 decimal places
            if (decimal?.length > 2) {
                // do nothing
                return;
            }
        }

        let discount = cartItemValue.discount;
        if (event.target.name == 'discount_value') {
            if (cartItemValue.discount_type == discountType.FIXED) {
                discount = value;
            } else {
                discount = (Number(subTotal) * Number(value)) / 100;
            }
        }
        if (event.target.name === 'discount_type') {
            if (value == discountType.FIXED) {
                discount = cartItemValue.discount_value;
            } else {
                discount = (Number(subTotal) * Number(cartItemValue.discount_value)) / 100;
            }
        }

        setCartItemValue((inputs) => ({
            ...inputs,
            discount: discount,
            [event.target.name]: value,
        }));
    };

    const onChangeTaxCart = (event) => {
        if(updateProducts.length == 0){
            dispatch(addToast({text: getFormattedMessage("pos.cash-payment.product-error.message"), type: toastType.ERROR}))
            return;
        }
        const min = 0;
        const max = 100;
        const { value } = event.target;
        const values = Math.max(min, Math.min(max, Number(value)));
        // check if value includes a decimal point
        if (value.match(/\./g)) {
            const [, decimal] = value.split(".");
            // restrict value to only 2 decimal places
            if (decimal?.length > 2) {
                // do nothing
                return;
            }
        }
        setCartItemValue((inputs) => ({
            ...inputs,
            [event.target.name]: values,
        }));
    };

    //payment slip model onchange
    const handleCashPayment = () => {
        checkoutIdempotencyKeyRef.current = null;
        setTenderedDenomQuantities({});
        setTenderedDenomPayload([]);
        setCashPaymentValue({
            notes: "",
            payment_status: {
                label: getFormattedMessage("globally.detail.paid"),
                value: 1,
            },
            payment_details: [{
                amount: '',
                payment_type: ''
            }]
        });
        setCashPayment(!cashPayment);
    };

    const updateCost = (item) => {
        setNewCost(item);
    };

    //product details model onChange
    const openProductDetailModal = () => {
        setIsOpenCartItemUpdateModel(!isOpenCartItemUpdateModel);
    };

    //product details model updated value
    const onClickUpdateItemInCart = (item) => {
        setProduct(item);
        setIsOpenCartItemUpdateModel(true);
    };

    const onProductUpdateInCart = () => {
        const localCart = updateProducts.slice();
        updateCart(localCart);
    };

    //updated Qty function
    const updatedQty = (qty) => {
        setQuantity(qty);
    };

    const updateCart = (cartProducts) => {
        setUpdateProducts(cartProducts);
    };

    //cart item delete
    const onDeleteCartItem = (productId) => {
        const existingCart = updateProducts.filter((e) => e.id !== productId);
        updateCart(existingCart);
    };

    //product add to cart function
    const addToCarts = (items) => {
        updateCart(items);
    };

    const onScrollCallAPI = (nextPage) => {
        if (!selectedOption?.value) return;
        const activeSearch = typeof searchQuery === "string" ? searchQuery : "";
        fetchBrandClickable(
            brandId,
            categoryId,
            selectedOption.value,
            nextPage,
            activeSearch,
            activeSearch.trim() !== "",
            true,
            inStockOnly
        );
    };

    const onSearchProduct = (search) => {
        if (!selectedOption?.value) return;
        const normalizedSearch = typeof search === "string" ? search : "";
        setSearchQuery(normalizedSearch);
        setPage(1);
        fetchBrandClickable(
            brandId,
            categoryId,
            selectedOption.value,
            1,
            normalizedSearch,
            normalizedSearch.trim() !== "",
            true,
            inStockOnly
        );
    };

    // create customer model
    const customerModel = (val) => {
        setModalShowCustomer(val);
    };

    //prepare data for print Model
    const preparePrintData = () => {
        const payStatusVal = cashPaymentValue?.payment_status?.value;
        const isUnpaid = payStatusVal === 2;
        const allocation = !isUnpaid
            ? computeCashAndSplitAllocation(cashPaymentValue.payment_details, grandTotal)
            : null;
        const paymentAllocations = allocation
            ? allocation.paymentDetailsPayload
                .filter((row) => Number(row.amount || 0) > 0 || Number(row.tendered_amount || 0) > 0)
                .map((row) => ({
                    payment_method_name: row.payment_type?.label || row.payment_type?.name || "Other",
                    amount_applied: Number(row.amount || 0),
                    cash_tendered: Number(row.tendered_amount || row.amount || 0),
                    change_returned: Number(row.change_amount || 0),
                }))
            : [];
        const methodSummary = paymentAllocations
            .map((a) => a.payment_method_name)
            .filter(Boolean)
            .filter((v, idx, arr) => arr.indexOf(v) === idx)
            .join(", ");

        const formValue = {
            products: updateProducts,
            discount: cartItemValue.discount ? cartItemValue.discount : 0,
            tax: cartItemValue.tax ? cartItemValue.tax : 0,
            cartItemPrint: cartItemValue,
            taxTotal: taxTotal,
            grandTotal: grandTotal,
            shipping: cartItemValue.shipping,
            subTotal: subTotal,
            frontSetting: frontSetting,
            customer_name: selectedCustomerOption,
            settings: settings,
            note: cashPaymentValue.notes,
            changeReturn: allocation ? allocation.totalChangeAmount : changeReturn,
            paid_amount: allocation ? allocation.totalAppliedAmount : 0,
            tendered_amount: allocation ? allocation.totalTenderedAmount : 0,
            received_amount: allocation ? allocation.totalTenderedAmount : 0,
            payment_method_summary: methodSummary || null,
            payment_allocations: paymentAllocations,
            tendered_denominations:
                drawerSettings.pos_cash_drawer_enabled &&
                drawerSettings.pos_cd_denomination_tracking &&
                Array.isArray(tenderedDenomPayload) &&
                tenderedDenomPayload.length > 0
                    ? tenderedDenomPayload
                    : [],
            payment_status: cashPaymentValue.payment_status,
        };
        return formValue;
    };

    //prepare data for payment api
    const prepareData = (updateProducts) => {
        const formValue = {
            date: moment(new Date()).locale('en').format("YYYY-MM-DD"),
            customer_id:
                selectedCustomerOption && selectedCustomerOption[0]
                    ? selectedCustomerOption[0].value
                    : selectedCustomerOption && selectedCustomerOption.value,
            warehouse_id:
                selectedOption && selectedOption[0]
                    ? selectedOption[0].value
                    : selectedOption && selectedOption.value,
            sale_items: updateProducts,
            grand_total: grandTotal, 
            ...(cashPaymentValue?.payment_status?.value == 1
                ? { payment_type: paymentValue?.payment_type?.value || paymentTypeDefaultValue && paymentTypeDefaultValue[0].value }
                : {}),
            discount: cartItemValue.discount,
            discount_type: parseInt(cartItemValue.discount_type),
            discount_value: parseFloat(cartItemValue.discount_value) || 0,
            shipping: cartItemValue.shipping,
            tax_rate: cartItemValue.tax,
            note: cashPaymentValue.notes,
            status: 1,
            hold_ref_no: hold_ref_no,
            payment_status: cashPaymentValue?.payment_status?.value,
            ...(() => {
                if (cashPaymentValue?.payment_status?.value != 1 && cashPaymentValue?.payment_status?.value != 3) {
                    return { payment_details: [] };
                }
                const allocation = computeCashAndSplitAllocation(cashPaymentValue.payment_details, grandTotal);
                return {
                    received_amount: allocation.totalTenderedAmount,
                    tendered_amount: allocation.totalTenderedAmount,
                    change_amount: allocation.totalChangeAmount,
                    payment_details: allocation.paymentDetailsPayload,
                    ...(drawerSettings.pos_cash_drawer_enabled &&
                    drawerSettings.pos_cd_denomination_tracking &&
                    tenderedDenomPayload.length > 0
                        ? { tendered_denominations: tenderedDenomPayload }
                        : {}),
                };
            })(),
        };
        return formValue;
    };

    const generateCheckoutIdempotencyKey = () => {
        if (typeof window !== "undefined" && window.crypto && typeof window.crypto.randomUUID === "function") {
            return `pos_${window.crypto.randomUUID()}`;
        }
        return `pos_${Date.now()}_${Math.random().toString(36).slice(2, 12)}`;
    };

    // Reset checkout idempotency key when cart items or order totals change (new checkout attempt)
    useEffect(() => {
        checkoutIdempotencyKeyRef.current = null;
    }, [updateProducts, cartItemValue, cashPaymentValue]);

    //cash payment method (C1.7 submit lock + idempotency key; C1.8 clear state only after confirmed 2xx)
    const onCashPayment = async (event, printSlip = false) => {
        event.preventDefault();
        if (isSubmittingCheckout) {
            return;
        }

        const valid = handleValidation();
        if (!valid) {
            return;
        }

        if (!checkoutIdempotencyKeyRef.current) {
            checkoutIdempotencyKeyRef.current = generateCheckoutIdempotencyKey();
        }
        const idempotencyKey = checkoutIdempotencyKeyRef.current;

        // Capture payment print data BEFORE checkout completes
        setPaymentPrint(preparePrintData);
        setIsSubmittingCheckout(true);

        try {
            await posCashPaymentAction(
                prepareData(updateProducts),
                setUpdateProducts,
                printSlip && setModalShowPaymentSlip,
                {
                    brandId,
                    categoryId,
                    selectedOption,
                },
                printSlip,
                true,
                {
                    idempotencyKey,
                    onSuccess: () => {
                        checkoutIdempotencyKeyRef.current = null;
                        setCashPayment(false);
                        setCartItemValue({
                            discount_type: discountType.FIXED,
                            discount_value: 0,
                            discount: 0,
                            tax: 0,
                            shipping: 0,
                        });
                        setCashPaymentValue({
                            notes: "",
                            payment_status: {
                                label: getFormattedMessage(
                                    "globally.detail.paid"
                                ),
                                value: 1,
                            },
                            payment_details: [{
                                amount: '',
                                payment_type: ''
                            }]
                        });
                        setTenderedDenomQuantities({});
                        setTenderedDenomPayload([]);
                        dispatch(fetchTax());
                        setCartProductIds("");
                        refreshCashDrawerContext();
                    },
                }
            );
        } finally {
            setIsSubmittingCheckout(false);
        }
    };

    const printPaymentReceiptPdf = () => {
        document.getElementById("printReceipt").click();
    };

    const printRegisterDetails = () => {
        document.getElementById("printRegisterDetailsId").click();
    };

    const handlePrint = useReactToPrint({
        content: () => componentRef.current,
    });

    const handleRegisterDetailsPrint = useReactToPrint({
        content: () => registerDetailsRef.current,
    });

    //payment print
    const loadPrintBlock = () => {
        return (
            <div className="d-none">
                <button id="printReceipt" onClick={handlePrint}>
                    Print this out!
                </button>
                <PrintData
                    ref={componentRef}
                    paymentType={paymentValue?.payment_type?.label || (paymentTypeDefaultValue && paymentTypeDefaultValue[0]?.label) || ""}
                    paymentTypeOption={paymentValue?.payment_type?.value}
                    allConfigData={allConfigData}
                    updateProducts={paymentPrint}
                    frontSetting={frontSetting}
                    settings={settings}
                    taxes={taxes}
                />
            </div>
        );
    };

    //Register details  slip
    const loadRegisterDetailsPrint = () => {
        return (
            <div className="d-none">
                <button
                    id="printRegisterDetailsId"
                    onClick={handleRegisterDetailsPrint}
                >
                    Print this out!
                </button>
                <PrintRegisterDetailsData
                    ref={registerDetailsRef}
                    allConfigData={allConfigData}
                    frontSetting={frontSetting}
                    posAllTodaySaleOverAllReport={posAllTodaySaleOverAllReport}
                    updateProducts={paymentPrint}
                    closeRegisterDetails={closeRegisterDetails}
                />
            </div>
        );
    };

    //payment slip
    const loadPaymentSlip = () => {
        return (
            <div className="d-none">
                <PaymentSlipModal
                    printPaymentReceiptPdf={printPaymentReceiptPdf}
                    setPaymentValue={setPaymentValue}
                    setModalShowPaymentSlip={setModalShowPaymentSlip}
                    settings={settings}
                    frontSetting={frontSetting}
                    modalShowPaymentSlip={modalShowPaymentSlip}
                    allConfigData={allConfigData}
                    paymentDetails={paymentDetails}
                    updateProducts={paymentPrint}
                    paymentType={paymentValue?.payment_type?.label || (paymentTypeDefaultValue && paymentTypeDefaultValue[0]?.label) || ""}
                    paymentTypeOption={paymentValue?.payment_type?.value}
                    paymentTypeDefaultValue={paymentTypeDefaultValue}
                    taxes={taxes}
                    paymentStatus={paymentPrint?.payment_status?.value || cashPaymentValue.payment_status.value}
                />
            </div>
        );
    };
    const [lgShow, setLgShow] = useState(false);
    const [holdShow, setHoldShow] = useState(false);
    const [recentSaleModal, setRecentSaleModal] = useState(false);

    const onClickDetailsModel = (isDetails = null) => {
        setLgShow(true);
    };

    const onClickHoldModel = (isDetails = null) => {
        setHoldShow(true);
    };

    const filters = {
        order_By: "created_at",
        direction: "desc",
        page: salePage,
        pageSize: 10,
    }
    
    const onClickRecentSalesModal = () => {
        setSalePage(1)
        dispatch(fetchSales({...filters, page: 1}));
        setRecentSaleModal(true);
    };

    const handleLoadMore = () => {
        setSalePage(salePage + 1);
        dispatch(fetchSales({...filters, page: salePage + 1}, true, true));
    };

    const handleClickCloseRegister = () => {
        if (
            drawerSettings.pos_cash_drawer_enabled &&
            drawerSettings.pos_cd_closing_cash_count &&
            currentShift?.id
        ) {
            setShowShiftClosingModal(true);
            return;
        }
        dispatch(getAllRegisterDetailsAction());
        setShowCloseDetailsModal(true);
    };

    const handleManualOpenDrawerSubmit = async (e) => {
        e.preventDefault();
        if (manualOpenSubmitting) return;
        const trimmed = manualOpenReason.trim();
        if (trimmed.length < 3) {
            setManualOpenError("Please enter a reason (at least 3 characters).");
            return;
        }
        setManualOpenSubmitting(true);
        setManualOpenError("");
        const res = await recordCashDrawerEvent(
            {
                shift_id: currentShift?.id,
                terminal_id: currentShift?.terminal_id,
                trigger_type: "manual_open",
                execution_mode: "manual",
                status: "manual_recorded",
                reason: trimmed,
            },
            generateCashDrawerIdempotencyKey("cdm_open")
        );
        setManualOpenSubmitting(false);
        if (res.ok) {
            setShowManualOpenModal(false);
            setManualOpenReason("");
            dispatch(addToast({ text: res.message || "Manual cash drawer open recorded." }));
        } else {
            setManualOpenError(res.message || "Unable to record manual drawer open.");
        }
    };

    const handleCloseRegisterDetails = (data) => {
        if (data.cash_in_hand_while_closing.toString().trim()?.length === 0) {
            dispatch(
                addToast({
                    text: getFormattedMessage(
                        "pos.cclose-register.enter-total-cash.message"
                    ),
                    type: toastType.ERROR,
                })
            );
        } else {
            setShowCloseDetailsModal(false);
            dispatch(closeRegisterAction(data, navigate));
        }
    };

    const executeStoreSwitch = async (targetStore) => {
        if (!targetStore || isSwitchingStore || isSubmittingCheckout) {
            return;
        }
        setIsSwitchingStore(true);
        setShowStoreSwitchModal(false);
        setPendingStoreTarget(null);

        try {
            const result = await dispatch(
                changeStore(
                    targetStore.id,
                    {
                        tenant_id: targetStore?.attributes?.tenant_id,
                        name: targetStore?.attributes?.name,
                    },
                    null,
                    null
                )
            );
            if (result?.ok) {
                setUpdateProducts([]);
                setCartProductIds([]);
                setHold_ref_no("");
                setHoldListValue({ referenceNumber: "" });
                setSelectedCustomerOption(null);
                setSelectedOption(null);
                setCategoryId(undefined);
                setBrandId(undefined);
                setSearchQuery("");
                setPage(1);
                setCartItemValue({
                    discount_type: discountType.FIXED,
                    discount_value: 0,
                    discount: 0,
                    tax: 0,
                    shipping: 0,
                });
                fetchSetting();
                dispatch(fetchAllCustomer());
                dispatch(fetchAllWarehouses());
                dispatch(fetchAllProductCategories(true));
                dispatch(fetchAllBrands());
                fetchHoldLists();
                fetchPaymentMethods();
                refreshCashDrawerContext();
                dispatch({ type: productActionType.RESET_PRODUCT });
            }
        } finally {
            setIsSwitchingStore(false);
        }
    };

    const handleRequestStoreSwitch = (targetStore) => {
        if (!targetStore || isSwitchingStore || isSubmittingCheckout) {
            return;
        }
        if (updateProducts && updateProducts.length > 0) {
            setPendingStoreTarget(targetStore);
            setShowStoreSwitchModal(true);
            return;
        }
        executeStoreSwitch(targetStore);
    };

    return (
        <Container className="pos-screen pos-redesigned px-3" fluid>
            <TabTitle title="POS" />
            {loadPrintBlock()}
            {loadPaymentSlip()}
            {loadRegisterDetailsPrint()}
            <TopProgressBar />

            {/* A. TOP POS TOOLBAR */}
            <header className="pos-topbar">
                <div className="pos-topbar__selectors">
                    <PosHeader
                        setSelectedCustomerOption={setSelectedCustomerOption}
                        selectedCustomerOption={selectedCustomerOption}
                        setSelectedOption={setSelectedOption}
                        selectedOption={selectedOption}
                        customerModel={customerModel}
                        updateCustomer={modalShowCustomer}
                        onRequestStoreSwitch={handleRequestStoreSwitch}
                        isSwitchingStore={isSwitchingStore}
                        isSubmittingCheckout={isSubmittingCheckout}
                    />
                </div>
                <div className="pos-topbar__search">
                    <ProductSearchbar
                        customCart={customCart}
                        setUpdateProducts={setUpdateProducts}
                        updateProducts={updateProducts}
                        selectedOption={selectedOption}
                        onSearchProduct={onSearchProduct}
                        settings={settings}
                    />
                </div>
                <div className="pos-topbar__actions">
                    <HeaderAllButton
                        holdListData={holdListData}
                        goToHoldScreen={onClickHoldModel}
                        goToDetailScreen={onClickDetailsModel}
                        onClickFullScreen={onClickFullScreen}
                        opneCalculator={openCalculator}
                        setOpneCalculator={setOpenCalculator}
                        handleClickCloseRegister={handleClickCloseRegister}
                        goToRecentSales={onClickRecentSalesModal}
                        cartCount={updateProducts ? updateProducts.length : 0}
                        drawerEnabled={drawerSettings.pos_cash_drawer_enabled}
                        cashInOutEnabled={drawerSettings.pos_cd_cash_in_out}
                        hasOpenShift={Boolean(currentShift?.id)}
                        canCashInOut={cdPerms.canCashInOut}
                        canManualOpenDrawer={cdPerms.canManualOpen}
                        onOpenCashInOut={() => setShowCashInOutModal(true)}
                        onRequestManualOpenDrawer={() => {
                            setManualOpenError("");
                            setManualOpenReason("");
                            setShowManualOpenModal(true);
                        }}
                    />
                </div>
            </header>

            {/* THREE-COLUMN DESKTOP WORKSPACE: LEFT CATEGORY | CENTER CATALOG | RIGHT CART */}
            <div
                className={`pos-workspace ${
                    !displayOptions.showCategoryFilter ? "pos-workspace--no-category" : ""
                }`}
            >
                {/* B. LEFT CATEGORY SIDEBAR */}
                {displayOptions.showCategoryFilter && (
                    <div className="pos-panel pos-left-category" data-testid="pos-category-column">
                        <Category
                            variant="sidebar"
                            setCategory={setCategory}
                            categoryId={categoryId}
                            brandId={brandId}
                            selectedOption={selectedOption}
                        />
                    </div>
                )}

                {/* C. CENTER PRODUCT CATALOG */}
                <div
                    className="pos-panel pos-catalog-panel right-content"
                    data-testid="pos-catalog-column"
                >
                    {displayOptions.showBrandFilter && (
                        <div className="pos-catalog-panel__brands">
                            <Brands
                                categoryId={categoryId}
                                setBrand={setBrand}
                                selectedOption={selectedOption}
                            />
                        </div>
                    )}
                    <Product
                        cartProducts={updateProducts}
                        updateCart={addToCarts}
                        customCart={customCart}
                        setCartProductIds={setCartProductIds}
                        cartProductIds={cartProductIds}
                        settings={settings}
                        productMsg={productMsg}
                        selectedOption={selectedOption}
                        onScrollCallAPI={onScrollCallAPI}
                        page={page}
                        setPage={setPage}
                    />
                </div>

                {/* D. RIGHT CART & CHECKOUT */}
                <div
                    className="pos-panel pos-cart-panel left-content custom-card"
                    data-testid="pos-cart-column"
                >
                    <div className="pos-cart-panel__header">
                        <h5 className="pos-cart-panel__title">
                            {getFormattedMessage("purchase.order-item.table.label")}
                        </h5>
                        <span className="badge bg-light-primary text-primary">
                            {updateProducts ? updateProducts.length : 0}
                        </span>
                    </div>
                    <div className="main-table overflow-auto">
                        <Table className="mb-0">
                            <thead className="position-sticky top-0">
                                <tr>
                                    <th>{getFormattedMessage("product.title")}</th>
                                    <th
                                        className={
                                            updateProducts && updateProducts.length
                                                ? "text-center"
                                                : ""
                                        }
                                    >
                                        {getFormattedMessage("pos-qty.title")}
                                    </th>
                                    <th>{getFormattedMessage("price.title")}</th>
                                    <th colSpan="2">
                                        {getFormattedMessage("pos.subtotal.small.title")}
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="border-0">
                                {updateProducts && updateProducts.length ? (
                                    updateProducts.map((updateProduct, index) => (
                                        <ProductCartList
                                            singleProduct={updateProduct}
                                            key={updateProduct.id || index + 1}
                                            index={index}
                                            posAllProducts={posAllProducts}
                                            onClickUpdateItemInCart={onClickUpdateItemInCart}
                                            updatedQty={updatedQty}
                                            updateCost={updateCost}
                                            onDeleteCartItem={onDeleteCartItem}
                                            quantity={quantity}
                                            frontSetting={frontSetting}
                                            newCost={newCost}
                                            allConfigData={allConfigData}
                                            setUpdateProducts={setUpdateProducts}
                                        />
                                    ))
                                ) : (
                                    <tr>
                                        <td
                                            colSpan={4}
                                            className="custom-text-center pos-empty-cart"
                                        >
                                            <div className="pos-empty-cart__content">
                                                <div className="pos-empty-cart__icon" aria-hidden="true">
                                                    <i className="bi bi-cart3" />
                                                </div>
                                                <div className="pos-empty-cart__title">
                                                    {getFormattedMessage("sale.product.table.no-data.label")}
                                                </div>
                                                <div className="pos-empty-cart__subtitle">
                                                    Select a product or scan a barcode to start an order.
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </Table>
                    </div>
                    <div className="pos-cart-panel__footer">
                        <CartItemMainCalculation
                            totalQty={totalQty}
                            subTotal={subTotal}
                            grandTotal={grandTotal}
                            cartItemValue={cartItemValue}
                            onChangeCart={onChangeCart}
                            allConfigData={allConfigData}
                            frontSetting={frontSetting}
                            onChangeTaxCart={onChangeTaxCart}
                        />
                        <PaymentButton
                            updateProducts={updateProducts}
                            updateCart={addToCarts}
                            setUpdateProducts={setUpdateProducts}
                            setCartItemValue={setCartItemValue}
                            setCashPayment={setCashPayment}
                            cartItemValue={cartItemValue}
                            grandTotal={grandTotal}
                            subTotal={subTotal}
                            selectedOption={selectedOption}
                            cashPaymentValue={cashPaymentValue}
                            holdListId={holdListId}
                            setHoldListValue={setHoldListValue}
                            selectedCustomerOption={selectedCustomerOption}
                            setUpdateHoldList={setUpdateHoldList}
                        />
                    </div>
                </div>
            </div>
            {isOpenCartItemUpdateModel && (
                <ProductDetailsModel
                    openProductDetailModal={openProductDetailModal}
                    productModelId={product.id}
                    onProductUpdateInCart={onProductUpdateInCart}
                    updateCost={updateCost}
                    cartProduct={product}
                    isOpenCartItemUpdateModel={isOpenCartItemUpdateModel}
                    frontSetting={frontSetting}
                />
            )}
            {cashPayment && (
                <CashPaymentModel
                    cashPayment={cashPayment}
                    totalQty={totalQty}
                    cartItemValue={cartItemValue}
                    onChangeInput={onChangeInput}
                    onPaymentStatusChange={onPaymentStatusChange}
                    cashPaymentValue={cashPaymentValue}
                    allConfigData={allConfigData}
                    subTotal={subTotal}
                    onPaymentTypeChange={onPaymentTypeChange}
                    grandTotal={grandTotal}
                    onCashPayment={onCashPayment}
                    taxTotal={taxTotal}
                    handleCashPayment={handleCashPayment}
                    settings={settings}
                    errors={errors}
                    paymentTypeDefaultValue={paymentTypeDefaultValue}
                    paymentTypeFilterOptions={paymentTypeFilterOptions}
                    onChangeReturnChange={onChangeReturnChange}
                    setPaymentValue={setPaymentValue}
                    handlePaymentDetailChange={handlePaymentDetailChange}
                    handleAddPayment={handleAddPayment}
                    handleRemovePayment={handleRemovePayment}
                    isSubmitting={isSubmittingCheckout}
                    drawerSettings={drawerSettings}
                    denominations={drawerDenominations}
                    tenderedDenominations={tenderedDenomQuantities}
                    onTenderedDenominationsChange={(qtyMap, summary) => {
                        setTenderedDenomQuantities(qtyMap);
                        setTenderedDenomPayload(summary.payload);
                    }}
                />
            )}
            {lgShow && (
                <RegisterDetailsModel
                    printRegisterDetails={printRegisterDetails}
                    frontSetting={frontSetting}
                    lgShow={lgShow}
                    setLgShow={setLgShow}
                />
            )}
            {holdShow && (
                <HoldListModal
                    setUpdateHoldList={setUpdateHoldList}
                    setCartItemValue={setCartItemValue}
                    setUpdateProducts={setUpdateProducts}
                    updateProduct={updateProducts}
                    printRegisterDetails={printRegisterDetails}
                    frontSetting={frontSetting}
                    holdListData={holdListData}
                    setHold_ref_no={setHold_ref_no}
                    holdShow={holdShow}
                    setHoldShow={setHoldShow}
                    addCart={addToCarts}
                    updateCart={updateCart}
                    setSelectedCustomerOption={setSelectedCustomerOption}
                    setSelectedOption={setSelectedOption}
                />
            )}
            {recentSaleModal && (
                <RecentSaleModal 
                    recentSaleModal={recentSaleModal}
                    setRecentSaleModal={setRecentSaleModal}
                    sales={sales}
                    handleLoadMore={handleLoadMore}
                    setSalePage={setSalePage}
                />
            )}
            {modalShowCustomer && (
                <CustomerForm
                    show={modalShowCustomer}
                    hide={setModalShowCustomer}
                    setSelectedCustomerOption={setSelectedCustomerOption}
                />
            )}
            <PosCloseRegisterDetailsModel
                showCloseDetailsModal={showCloseDetailsModal}
                handleCloseRegisterDetails={handleCloseRegisterDetails}
                setShowCloseDetailsModal={setShowCloseDetailsModal}
            />
            <CashInOutModal
                show={showCashInOutModal}
                onHide={() => setShowCashInOutModal(false)}
                shift={currentShift}
                drawerSettings={drawerSettings}
                currency={drawerCurrency}
                denominations={drawerDenominations}
                canRecordCashInOut={cdPerms.canCashInOut}
                onCompleted={() => refreshCashDrawerContext()}
            />
            <ShiftClosingModal
                show={showShiftClosingModal}
                onHide={() => setShowShiftClosingModal(false)}
                shift={currentShift}
                drawerSettings={drawerSettings}
                currency={drawerCurrency}
                denominations={drawerDenominations}
                allConfigData={allConfigData}
                onClosed={() => {
                    setCurrentShift(null);
                    navigate("/");
                }}
            />
            <Modal
                show={showManualOpenModal}
                onHide={() => setShowManualOpenModal(false)}
                centered
            >
                <Modal.Header closeButton>
                    <Modal.Title>Manual Cash Drawer Open</Modal.Title>
                </Modal.Header>
                <form onSubmit={handleManualOpenDrawerSubmit}>
                    <Modal.Body>
                        {manualOpenError && (
                            <div className="alert alert-danger small mb-2">{manualOpenError}</div>
                        )}
                        <p className="small text-muted mb-2">
                            Logs a manual drawer-open audit event for Shift #{currentShift?.id}.
                        </p>
                        <label className="form-label fw-semibold" htmlFor="manual-open-reason">
                            Reason (Required)
                        </label>
                        <textarea
                            id="manual-open-reason"
                            className="form-control"
                            rows={2}
                            value={manualOpenReason}
                            onChange={(e) => setManualOpenReason(e.target.value)}
                            placeholder="e.g., Make change for customer"
                            disabled={manualOpenSubmitting}
                        />
                    </Modal.Body>
                    <Modal.Footer>
                        <button
                            type="button"
                            className="btn btn-secondary"
                            onClick={() => setShowManualOpenModal(false)}
                            disabled={manualOpenSubmitting}
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            className="btn btn-primary"
                            disabled={manualOpenSubmitting}
                        >
                            {manualOpenSubmitting ? "Recording..." : "Record Manual Open"}
                        </button>
                    </Modal.Footer>
                </form>
            </Modal>
            <Modal
                show={showStoreSwitchModal}
                onHide={() => {
                    setShowStoreSwitchModal(false);
                    setPendingStoreTarget(null);
                }}
                centered
            >
                <Modal.Header closeButton>
                    <Modal.Title>Switch Active Store?</Modal.Title>
                </Modal.Header>
                <Modal.Body>
                    <p className="mb-2">
                        Your current cart contains{" "}
                        <strong>{updateProducts?.length || 0}</strong> item(s)
                        belonging to the active store.
                    </p>
                    <p className="text-muted small mb-0">
                        Switching to{" "}
                        <strong>
                            {pendingStoreTarget?.attributes?.name || "the selected store"}
                        </strong>{" "}
                        will clear the current cart and reload products, customers,
                        and warehouses for that store. Existing completed and held
                        sales remain untouched.
                    </p>
                </Modal.Body>
                <Modal.Footer>
                    <button
                        type="button"
                        className="btn btn-secondary"
                        onClick={() => {
                            setShowStoreSwitchModal(false);
                            setPendingStoreTarget(null);
                        }}
                    >
                        Cancel
                    </button>
                    <button
                        type="button"
                        className="btn btn-primary"
                        onClick={() => executeStoreSwitch(pendingStoreTarget)}
                    >
                        Switch Store & Clear Cart
                    </button>
                </Modal.Footer>
            </Modal>
            {(() => {
                const canUsePosRegister = hasPermissionAccess(
                    [
                        Permissions.VIEW_POS_SCREEN,
                        Permissions.MANAGE_POS_SCREEN,
                        Permissions.CREATE_SALE,
                        Permissions.MANAGE_SALE,
                    ],
                    allConfigData?.permissions,
                    allConfigData
                );
                const drawerEnabled =
                    settings?.attributes?.pos_cash_drawer_enabled === "true" ||
                    settings?.attributes?.pos_cash_drawer_enabled === true;
                const enforceOpeningFloat =
                    drawerEnabled &&
                    settings?.attributes?.pos_cd_opening_cash_balance !== "false";

                if (!(canUsePosRegister && Boolean(showPosRegisterModel))) {
                    return null;
                }

                if (drawerEnabled) {
                    return (
                        <ShiftOpeningModal
                            show={showPosRegisterModel}
                            allowCloseButton={!enforceOpeningFloat}
                            drawerSettings={drawerSettings}
                            currency={drawerCurrency}
                            denominations={drawerDenominations}
                            canOpenShift={canUsePosRegister}
                            onHide={() => setShowPosRegisterModel(false)}
                            onOpened={(openedShift) => {
                                setCurrentShift(openedShift);
                                refreshCashDrawerContext();
                            }}
                        />
                    );
                }

                return (
                    <PosRegisterModel
                        showPosRegisterModel={showPosRegisterModel}
                        isCloseButton={!enforceOpeningFloat}
                        onClickshowPosRegisterModel={() => setShowPosRegisterModel(false)}
                    />
                );
            })()}
        </Container>
    );
};

const mapStateToProps = (state) => {
    const {
        posAllProducts,
        frontSetting,
        settings,
        cashPayment,
        allConfigData,
        posAllTodaySaleOverAllReport,
        holdListData,
        taxes,
        sales,
        paymentMethods
    } = state;
    return {
        holdListData,
        posAllProducts,
        frontSetting,
        settings,
        paymentDetails: cashPayment,
        customCart: prepareCartArray(posAllProducts),
        allConfigData,
        posAllTodaySaleOverAllReport,
        taxes,
        sales,
        paymentMethods
    };
};

export default connect(mapStateToProps, {
    fetchSetting,
    posSearchNameProduct,
    posCashPaymentAction,
    posSearchCodeProduct,
    posAllProduct,
    fetchBrandClickable,
    fetchHoldLists,
    fetchPaymentMethods
})(PosMainPage);
