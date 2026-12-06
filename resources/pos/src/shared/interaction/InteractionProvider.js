import React, {
    createContext,
    useCallback,
    useContext,
    useEffect,
    useMemo,
    useRef,
    useState,
} from "react";
import { Modal, Button, Form, Spinner } from "react-bootstrap-v5";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import {
    faCheckCircle,
    faCircleInfo,
    faCircleQuestion,
    faTrashAlt,
    faTriangleExclamation,
} from "@fortawesome/free-solid-svg-icons";
import { useDispatch } from "react-redux";
import { addToast } from "../../store/action/toastAction";
import { toastType } from "../../constants";

const VARIANT_CONFIG = {
    danger: {
        icon: faTrashAlt,
        iconBg: "#fee2e2",
        iconColor: "#dc2626",
        btnVariant: "danger",
        defaultConfirmText: "Yes, Delete",
    },
    warning: {
        icon: faTriangleExclamation,
        iconBg: "#fef3c7",
        iconColor: "#d97706",
        btnVariant: "warning",
        defaultConfirmText: "Yes, Continue",
    },
    info: {
        icon: faCircleInfo,
        iconBg: "#e0f2fe",
        iconColor: "#f97316",
        btnVariant: "primary",
        defaultConfirmText: "OK",
    },
    success: {
        icon: faCheckCircle,
        iconBg: "#dcfce7",
        iconColor: "#16a34a",
        btnVariant: "success",
        defaultConfirmText: "Confirm",
    },
    default: {
        icon: faCircleQuestion,
        iconBg: "#f1f5f9",
        iconColor: "#475569",
        btnVariant: "primary",
        defaultConfirmText: "Confirm",
    },
};

const noopAsync = async () => false;

const InteractionContext = createContext({
    confirmAction: noopAsync,
    alertAction: async () => {},
    promptAction: async () => null,
    showNotification: () => {},
});

/**
 * Global in-app interaction provider for confirmation, alert, input prompt, and toast feedback.
 */
export const InteractionProvider = ({ children }) => {
    const dispatch = useDispatch();
    const [dialog, setDialog] = useState(null);
    const [isProcessing, setIsProcessing] = useState(false);
    const [errorMessage, setErrorMessage] = useState(null);
    const [inputValue, setInputValue] = useState("");
    const [inputError, setInputError] = useState(null);

    const isProcessingRef = useRef(false);
    const isMountedRef = useRef(true);
    const resolveRef = useRef(null);
    const cancelBtnRef = useRef(null);
    const inputRef = useRef(null);

    useEffect(() => {
        isMountedRef.current = true;
        return () => {
            isMountedRef.current = false;
            if (resolveRef.current) {
                resolveRef.current(null);
                resolveRef.current = null;
            }
        };
    }, []);

    useEffect(() => {
        if (!dialog) {
            return;
        }
        if (dialog.mode === "prompt" && inputRef.current) {
            inputRef.current.focus();
        } else if (
            (dialog.variant === "danger" || dialog.variant === "warning") &&
            cancelBtnRef.current
        ) {
            cancelBtnRef.current.focus();
        }
    }, [dialog]);

    const closeDialogWithResult = useCallback((result) => {
        const resolver = resolveRef.current;
        resolveRef.current = null;
        isProcessingRef.current = false;
        if (isMountedRef.current) {
            setDialog(null);
            setIsProcessing(false);
            setErrorMessage(null);
            setInputValue("");
            setInputError(null);
        }
        if (resolver) {
            resolver(result);
        }
    }, []);

    const openDialog = useCallback((nextDialog) => {
        return new Promise((resolve) => {
            // Ensure no overlapping modals if a previous dialog is still open
            if (resolveRef.current) {
                resolveRef.current(nextDialog.mode === "prompt" ? null : false);
            }
            resolveRef.current = resolve;
            isProcessingRef.current = false;
            setIsProcessing(false);
            setErrorMessage(null);
            setInputValue(nextDialog.defaultValue ?? "");
            setInputError(null);
            setDialog(nextDialog);
        });
    }, []);

    const confirmAction = useCallback(
        (options = {}) => {
            return openDialog({
                mode: "confirm",
                variant: options.variant || "default",
                title: options.title || "Confirm Action",
                message: options.message || "Are you sure you want to continue?",
                details: options.details || null,
                confirmText: options.confirmText || null,
                cancelText: options.cancelText || "Cancel",
                onConfirm: options.onConfirm || null,
            });
        },
        [openDialog]
    );

    const alertAction = useCallback(
        (options = {}) => {
            return openDialog({
                mode: "alert",
                variant: options.variant || "info",
                title: options.title || "Notice",
                message: options.message || "",
                details: options.details || null,
                confirmText: options.confirmText || "OK",
            });
        },
        [openDialog]
    );

    const promptAction = useCallback(
        (options = {}) => {
            return openDialog({
                mode: "prompt",
                variant: options.variant || "default",
                title: options.title || "Input Required",
                message: options.message || "",
                label: options.label || "",
                placeholder: options.placeholder || "",
                inputType: options.inputType || "text",
                required: Boolean(options.required),
                defaultValue: options.defaultValue ?? "",
                validate: options.validate || null,
                confirmText: options.confirmText || "Submit",
                cancelText: options.cancelText || "Cancel",
                onSubmit: options.onSubmit || null,
            });
        },
        [openDialog]
    );

    const showNotification = useCallback(
        ({ type = "success", message = "" }) => {
            const mappedType =
                type === "error"
                    ? toastType.ERROR
                    : type === "warning"
                    ? toastType.WARNING
                    : type === "info"
                    ? toastType.INFO
                    : toastType.SUCCESS;
            dispatch(addToast({ text: message, type: mappedType }));
        },
        [dispatch]
    );

    const handleCancel = useCallback(() => {
        if (isProcessingRef.current || !dialog) {
            return;
        }
        closeDialogWithResult(dialog.mode === "prompt" ? null : false);
    }, [dialog, closeDialogWithResult]);

    const handleConfirm = useCallback(async () => {
        if (isProcessingRef.current || !dialog) {
            return;
        }

        if (dialog.mode === "alert") {
            closeDialogWithResult(true);
            return;
        }

        if (dialog.mode === "prompt") {
            const trimmed = typeof inputValue === "string" ? inputValue.trim() : inputValue;
            if (dialog.required && !trimmed) {
                setInputError("This field is required.");
                return;
            }
            if (typeof dialog.validate === "function") {
                const validationErr = dialog.validate(inputValue);
                if (validationErr) {
                    setInputError(validationErr);
                    return;
                }
            }
            if (typeof dialog.onSubmit !== "function") {
                closeDialogWithResult(inputValue);
                return;
            }
            isProcessingRef.current = true;
            setIsProcessing(true);
            setInputError(null);
            let succeeded = false;
            try {
                await dialog.onSubmit(inputValue);
                succeeded = true;
                closeDialogWithResult(inputValue);
            } catch (err) {
                const msg =
                    err?.response?.data?.message ||
                    err?.message ||
                    "Operation failed. Please try again.";
                if (isMountedRef.current) {
                    setErrorMessage(msg);
                }
            } finally {
                if (!succeeded) {
                    isProcessingRef.current = false;
                    if (isMountedRef.current) {
                        setIsProcessing(false);
                    }
                }
            }
            return;
        }

        // Confirm mode
        if (typeof dialog.onConfirm !== "function") {
            closeDialogWithResult(true);
            return;
        }

        isProcessingRef.current = true;
        setIsProcessing(true);
        setErrorMessage(null);
        let succeeded = false;
        try {
            const result = await dialog.onConfirm();
            if (result === false) {
                return;
            }
            succeeded = true;
            closeDialogWithResult(true);
        } catch (err) {
            const msg =
                err?.response?.data?.message ||
                err?.message ||
                "Operation failed. Please try again.";
            if (isMountedRef.current) {
                setErrorMessage(msg);
            }
        } finally {
            if (!succeeded) {
                isProcessingRef.current = false;
                if (isMountedRef.current) {
                    setIsProcessing(false);
                }
            }
        }
    }, [dialog, inputValue, closeDialogWithResult]);

    const contextValue = useMemo(
        () => ({
            confirmAction,
            alertAction,
            promptAction,
            showNotification,
        }),
        [confirmAction, alertAction, promptAction, showNotification]
    );

    const visual = dialog
        ? VARIANT_CONFIG[dialog.variant] || VARIANT_CONFIG.default
        : VARIANT_CONFIG.default;

    return (
        <InteractionContext.Provider value={contextValue}>
            {children}
            {dialog && (
                <Modal
                    show={true}
                    onHide={handleCancel}
                    centered
                    backdrop={isProcessing ? "static" : true}
                    keyboard={!isProcessing}
                    aria-labelledby="stockmate-interaction-title"
                >
                    <Modal.Body className="p-4 text-center">
                        <div
                            className="d-inline-flex align-items-center justify-content-center rounded-circle mb-3"
                            style={{
                                width: 64,
                                height: 64,
                                backgroundColor: visual.iconBg,
                                color: visual.iconColor,
                            }}
                        >
                            <FontAwesomeIcon icon={visual.icon} className="fs-2" />
                        </div>

                        <h4
                            id="stockmate-interaction-title"
                            className="fw-bold text-gray-900 mb-2"
                        >
                            {dialog.title}
                        </h4>

                        {dialog.details && (
                            <div className="badge bg-light-danger text-danger fs-6 mb-3 px-3 py-2 fw-semibold">
                                {dialog.details}
                            </div>
                        )}

                        {dialog.message && (
                            <p
                                className="text-gray-700 fs-6 mb-3"
                                style={{ lineHeight: 1.55 }}
                            >
                                {dialog.message}
                            </p>
                        )}

                        {dialog.mode === "prompt" && (
                            <Form.Group className="text-start mb-3">
                                {dialog.label && (
                                    <Form.Label className="fw-semibold">
                                        {dialog.label}
                                        {dialog.required && (
                                            <span className="text-danger ms-1">*</span>
                                        )}
                                    </Form.Label>
                                )}
                                <Form.Control
                                    ref={inputRef}
                                    type={dialog.inputType || "text"}
                                    placeholder={dialog.placeholder || ""}
                                    value={inputValue}
                                    disabled={isProcessing}
                                    isInvalid={Boolean(inputError)}
                                    onChange={(e) => {
                                        setInputValue(e.target.value);
                                        if (inputError) setInputError(null);
                                    }}
                                    onKeyDown={(e) => {
                                        if (e.key === "Enter") {
                                            e.preventDefault();
                                            handleConfirm();
                                        }
                                    }}
                                />
                                {inputError && (
                                    <Form.Control.Feedback type="invalid" className="d-block">
                                        {inputError}
                                    </Form.Control.Feedback>
                                )}
                            </Form.Group>
                        )}

                        {errorMessage && (
                            <div
                                className="alert alert-danger py-2 px-3 text-start fs-7 mb-3"
                                role="alert"
                            >
                                {errorMessage}
                            </div>
                        )}

                        <div className="d-flex justify-content-center gap-2 mt-2">
                            {dialog.mode !== "alert" && (
                                <Button
                                    ref={cancelBtnRef}
                                    variant="secondary"
                                    className="text-white px-4"
                                    disabled={isProcessing}
                                    onClick={handleCancel}
                                >
                                    {dialog.cancelText || "Cancel"}
                                </Button>
                            )}
                            <Button
                                variant={visual.btnVariant}
                                className={`px-4 ${
                                    visual.btnVariant === "warning" ? "text-dark fw-semibold" : ""
                                }`}
                                disabled={isProcessing}
                                onClick={handleConfirm}
                            >
                                {isProcessing ? (
                                    <>
                                        <Spinner
                                            as="span"
                                            animation="border"
                                            size="sm"
                                            role="status"
                                            aria-hidden="true"
                                            className="me-2"
                                        />
                                        Processing...
                                    </>
                                ) : (
                                    dialog.confirmText || visual.defaultConfirmText
                                )}
                            </Button>
                        </div>
                    </Modal.Body>
                </Modal>
            )}
        </InteractionContext.Provider>
    );
};

export const useInteraction = () => useContext(InteractionContext);
