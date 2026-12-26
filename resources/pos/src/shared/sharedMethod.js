import React from "react";
import { FormattedMessage, useIntl } from "react-intl";
import { Navigate } from "react-router-dom";
import { discountType, frequencies, paymentMethods, Tokens } from "../constants";
import moment from "moment";
import { calculateSubTotal } from "./calculation/calculation";
import cloneDeep from "lodash/cloneDeep";

export const getAvatarName = (name) => {
    if (name) {
        return name
            .toLowerCase()
            .split(" ")
            .map((s) => s.charAt(0).toUpperCase())
            .join("").slice(0, 2);
    }
};

export const numValidate = (event) => {
    if (!/[0-9]/.test(event.key)) {
        event.preventDefault();
    }
};

export const numWithSpaceValidate = (event) => {
        if (!/[0-9]/.test(event.key) && event.key !== ' ') {
            event.preventDefault();
        }
};


export const numFloatValidate = (event) => {
    const key = event.key;
    const value = event.target.value;
    if (/[0-9]/.test(key)) {
        return;
    }
    if (key === '.' && !value.includes('.')) {
        return;
    }
    event.preventDefault();
};


export const getFormattedMessage = (id) => {
    if (!id) return "";
    return <FormattedMessage id={id} defaultMessgae={id} />;
};

export const getFormattedOptions = (options) => {
    const intl = useIntl();
    const copyOptions = cloneDeep(options);
    copyOptions.map(
        (option) =>
            (option.name = intl.formatMessage({
                id: option.name,
                defaultMessage: option.name,
            }))
    );
    return copyOptions;
};

export const placeholderText = (label) => {
    if (!label) return "";
    const intl = useIntl();
    const placeholderLabel = intl.formatMessage({ id: label });
    return placeholderLabel;
};

export const decimalValidate = (event) => {
    const key = event.key;
    if (!key || key.length > 1 || event.ctrlKey || event.metaKey || event.altKey) {
        return;
    }
    if (/^[0-9]$/.test(key)) {
        return;
    }
    if (key === '.') {
        const currentValue = event.target?.value ?? '';
        if (String(currentValue).includes('.')) {
            event.preventDefault();
        }
        return;
    }
    event.preventDefault();
};

export const addRTLSupport = (rtlLang) => {
    const html = document.getElementsByTagName("html")[0];
    const att = document.createAttribute("dir");
    att.value = "rtl";
    if (rtlLang === "ar") {
        html.setAttributeNode(att);
    } else {
        html.removeAttribute("dir");
    }
};

export const onFocusInput = (el) => {
    if (el.target.value === "0.00") {
        el.target.value = "";
    }
};

export const ProtectedRoute = (props) => {
    const { children, allConfigData, route } = props;
    const token = localStorage.getItem(Tokens.ADMIN);
    if (!token || token === null) {
        return <Navigate to="/login" replace={true} />;
    } else {
        return children;
    }
};

export const formatAmount = (num) => {
    const n = Number(num);
    if (!Number.isFinite(n)) {
        return "0.00";
    }
    const sign = n < 0 ? "-" : "";
    const abs = Math.abs(n);
    if (abs >= 1000000000) {
        return sign + (abs / 1000000000).toFixed(1).replace(/\.0$/, "") + "B";
    }
    if (abs >= 1000000) {
        return sign + (abs / 1000000).toFixed(1).replace(/\.0$/, "") + "M";
    }
    if (abs >= 1000) {
        return sign + (abs / 1000).toFixed(1).replace(/\.0$/, "") + "K";
    }
    if (typeof num === "string") {
        const cleaned = num.trim().replace(/^-/, "");
        return cleaned ? sign + cleaned : "0.00";
    }
    return sign + (Number.isInteger(abs) ? String(abs) : abs.toFixed(2));
};

export const currencySymbolHandling = (
    isRightside,
    currency,
    value,
    is_forment
) => {
    const numeric = Number(value);
    const safeNumeric = Number.isFinite(numeric) ? numeric : 0;
    const isNegative = safeNumeric < 0;
    const absNumeric = Math.abs(safeNumeric);
    const prefix = isNegative ? "-" : "";
    const symbol = currency || "";
    const formattedInput = typeof value === "string" ? value.trim().replace(/^-/, "") : absNumeric;

    if (isRightside?.is_currency_right === "true") {
        if (is_forment) {
            return prefix + formatAmount(formattedInput) + (symbol ? " " + symbol : "");
        }
        return prefix + absNumeric.toFixed(2) + (symbol ? " " + symbol : "");
    }
    if (is_forment) {
        return prefix + (symbol ? symbol + " " : "") + formatAmount(formattedInput);
    }
    return prefix + (symbol ? symbol + " " : "") + absNumeric.toFixed(2);
};

export const getFormattedDate = (date, config) => {
    const format = config && config.date_format;
    if (format === "d-m-y") {
        return moment(date).format("DD-MM-YYYY");
    } else if (format === "m-d-y") {
        return moment(date).format("MM-DD-YYYY");
    } else if (format === "y-m-d") {
        return moment(date).format("YYYY-MM-DD");
    } else if (format === "m/d/y") {
        return moment(date).format("MM/DD/YYYY");
    } else if (format === "d/m/y") {
        return moment(date).format("DD/MM/YYYY");
    } else if (format === "y/m/d") {
        return moment(date).format("YYYY/MM/DD");
    } else if (format === "m.d.y") {
        return moment(date).format("MM.DD.YYYY");
    } else if (format === "d.m.y") {
        return moment(date).format("DD.MM.YYYY");
    } else if (format === "y.m.d") {
        return moment(date).format("YYYY.MM.DD");
    } else {
        return moment(date).format("YYYY-MM-DD");
    };
};

export const getFrequency = (frequency) => {
    if (!frequency) {
        return null;
    }
    const result = frequencies.find((f) => f.id == frequency);
    return result ? result.name : null;
};

export const formatDate = (dateString) => {
    if (!dateString) return '';
    return moment(dateString).format('Do MMM, YYYY');
};

export const getPaymentMethodName = (paymentType) => {
    const result = paymentMethods.find((f) => f.id == paymentType);
    return result ? result.name : null;
};

export const generateBarCode = () => {
    const randomPart = Math.random().toString(36).slice(2).toUpperCase().replace(/[^A-Z0-9]/g, "");
    const finalLength = Math.floor(Math.random() * 5) + 8;
    const finalCode = randomPart.slice(0, finalLength);
    return finalCode;
};

export const calculateMainAmounts = (updateProducts, inputValues = {}) => {
    const safeProducts = Array.isArray(updateProducts) ? updateProducts : [];
    const safeInput = inputValues || {};
    const subTotal = calculateSubTotal(safeProducts);

    // SalesForm tracks discount_type + discount_value; flat-discount forms store discount directly.
    const hasTypedDiscount =
        safeInput.discount_type !== undefined &&
        safeInput.discount_type !== null &&
        safeInput.discount_value !== undefined;

    const discountRaw = hasTypedDiscount
        ? parseFloat(safeInput.discount_value) || 0
        : parseFloat(safeInput.discount) || 0;

    const discountAmount =
        hasTypedDiscount && Number(safeInput.discount_type) === discountType.PERCENTAGE
            ? (subTotal * discountRaw) / 100
            : discountRaw;

    const totalAmountAfterDiscount = subTotal - discountAmount;

    const taxRate = parseFloat(safeInput.tax_rate) || 0;
    const taxCal = ((Math.max(0, totalAmountAfterDiscount) * taxRate) / 100).toFixed(2);

    return {
        subTotal,
        discountRaw,
        discountAmount,
        totalAmountAfterDiscount,
        taxRate,
        taxCal,
    };
};

export const getPermission = (allPermissions, permission) => {
    if (!Array.isArray(allPermissions)) {
        return false;
    }
    const matched = allPermissions.find((item) => item === permission);
    return Boolean(matched);
};

export const paymentMethodName = (paymentMethods, updateProducts) => {
    if (!Array.isArray(paymentMethods) || paymentMethods.length === 0 || !updateProducts) {
        return undefined;
    }
    const matched = paymentMethods.find(
        (paymentType) => paymentType && paymentType.id === updateProducts.payment_type
    );
    return matched?.attributes?.name;
};
