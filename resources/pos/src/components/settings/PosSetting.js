import React, { useEffect, useMemo, useRef, useState } from 'react';
import MasterLayout from '../MasterLayout';
import { getFormattedMessage, placeholderText } from '../../shared/sharedMethod';
import TabTitle from '../../shared/tab-title/TabTitle';
import { useDispatch, useSelector } from 'react-redux';
import { Link, useInRouterContext } from 'react-router-dom';
import { editPosSetting, fetchPosSetting } from '../../store/action/posSettingAction';
import { Modal, OverlayTrigger, Tooltip } from 'react-bootstrap';
import { faQuestionCircle, faSort, faTableColumns } from '@fortawesome/free-solid-svg-icons';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import {
    ALLOWED_GRID_COLUMNS,
    POS_DISPLAY_DEFAULTS,
    parseBoolSetting,
    parseGridColumns,
} from '../../frontend/shared/posDisplaySettings';
import {
    CASH_DRAWER_DEFAULTS,
    applyCashDrawerDependencyRules,
    parseCashDrawerSettings,
} from '../../frontend/shared/cashDrawerSettings';
import {
    createCustomDenomination,
    createPosTerminal,
    fetchCashDrawerDevices,
    fetchDenominations,
    fetchPosTerminals,
    recordCashDrawerDeviceHealth,
    resetDenominationDefaults,
    saveCashDrawerDevice,
    updateDenomination,
} from '../../store/action/cashDrawerAction';
import CashDrawerSettingsSection from './CashDrawerSettingsSection';
import './PosSetting.css';

export { ALLOWED_GRID_COLUMNS, POS_DISPLAY_DEFAULTS };

export const POS_PRODUCT_INFO_FIELDS = [
    { key: 'pos_show_product_image', label: 'Product Image' },
    { key: 'pos_show_product_name', label: 'Product Name' },
    { key: 'pos_show_product_price', label: 'Product Price' },
    { key: 'pos_show_stock_badge', label: 'Stock Badge' },
    { key: 'pos_show_sku', label: 'SKU / Barcode' },
    { key: 'pos_show_brand', label: 'Brand Name' },
];

export const POS_FILTER_FIELDS = [
    { key: 'pos_show_category_filter', label: 'Category Filter' },
    { key: 'pos_show_brand_filter', label: 'Brand Filter' },
];

const PosSetting = () => {
    const dispatch = useDispatch();
    const inRouter = useInRouterContext();
    const { posSettings } = useSelector((state) => state);

    const [posSettingValue, setPosSettingValue] = useState({
        enable_pos_click_audio: false,
        click_audio: '',
        show_pos_stock_product: false,
        ...POS_DISPLAY_DEFAULTS,
        ...CASH_DRAWER_DEFAULTS,
    });

    const [warehouses, setWarehouses] = useState([]);
    const [bridgeSecretInput, setBridgeSecretInput] = useState('');
    const [bridgeSecretConfigured, setBridgeSecretConfigured] = useState(false);

    // Phase B Cash Drawer Hardware & Denomination State
    const [terminals, setTerminals] = useState([]);
    const [deviceConfig, setDeviceConfig] = useState({
        id: null,
        terminal_id: '',
        name: 'Primary Cash Drawer',
        connection_type: 'receipt_printer',
        transport: 'local_bridge',
        host: '',
        port: 9100,
        printer_identifier: '',
        paper_width: '80mm',
        drawer_kick_pin: 2,
        last_health_status: 'not_configured',
    });
    const [deviceDirty, setDeviceDirty] = useState(false);
    const [testingDevice, setTestingDevice] = useState(false);
    const [deviceTestFeedback, setDeviceTestFeedback] = useState('');

    const [cdCurrency, setCdCurrency] = useState(null);
    const [denominations, setDenominations] = useState([]);
    const [denomLoading, setDenomLoading] = useState(false);
    const [denomError, setDenomError] = useState('');
    const [denomMessage, setDenomMessage] = useState('');
    const [errors, setErrors] = useState({
        click_audio: '',
        pos_grid_columns: '',
    });
    const [saveError, setSaveError] = useState('');
    const [saveSuccess, setSaveSuccess] = useState('');
    const [isDirty, setIsDirty] = useState(false);
    const [isSaving, setIsSaving] = useState(false);
    const [selectAudio, setSelectAudio] = useState(null);
    const [showResetModal, setShowResetModal] = useState(false);

    const isDirtyRef = useRef(false);
    isDirtyRef.current = isDirty;
    const preservedSubTogglesRef = useRef({});

    const loadCashDrawerCatalogAndDevices = () => {
        setDenomLoading(true);
        setDenomError('');
        fetchDenominations().then((res) => {
            setDenomLoading(false);
            if (res.ok && res.data) {
                setCdCurrency(res.data.currency || null);
                setDenominations(res.data.denominations || []);
            } else if (res.message) {
                setDenomError(res.message);
            }
        });

        fetchPosTerminals().then((termRes) => {
            const loadedTerminals = termRes.ok ? termRes.data : [];
            setTerminals(loadedTerminals);
            fetchCashDrawerDevices().then((devRes) => {
                const firstDev = devRes.ok && devRes.data.length > 0 ? devRes.data[0] : null;
                if (firstDev) {
                    setDeviceConfig((prev) => ({
                        ...prev,
                        id: firstDev.id,
                        terminal_id: firstDev.terminal_id || loadedTerminals[0]?.id || '',
                        name: firstDev.name || 'Primary Cash Drawer',
                        connection_type: firstDev.connection_type || 'receipt_printer',
                        transport: firstDev.transport || 'local_bridge',
                        host: firstDev.connection_details?.host || '',
                        port: firstDev.connection_details?.port ?? 9100,
                        printer_identifier: firstDev.connection_details?.printer_identifier || '',
                        paper_width: firstDev.paper_width || '80mm',
                        drawer_kick_pin: firstDev.drawer_kick_pin ?? 2,
                        last_health_status: firstDev.last_health_status || 'not_configured',
                    }));
                } else if (loadedTerminals.length > 0) {
                    setDeviceConfig((prev) => ({
                        ...prev,
                        terminal_id: prev.terminal_id || loadedTerminals[0].id,
                    }));
                }
            });
        });
    };

    useEffect(() => {
        dispatch(fetchPosSetting());
        loadCashDrawerCatalogAndDevices();
    }, [dispatch]);

    useEffect(() => {
        if (!posSettings?.attributes || isDirtyRef.current) {
            return;
        }
        const attrs = posSettings.attributes;
        const parsedDrawer = parseCashDrawerSettings(attrs);
        setBridgeSecretConfigured(Boolean(attrs.pos_cd_bridge_secret_configured));
        if (attrs.cash_drawer_currency) {
            setCdCurrency((prev) => prev || attrs.cash_drawer_currency);
        }
        if (Array.isArray(attrs.cash_drawer_denominations) && denominations.length === 0) {
            setDenominations(attrs.cash_drawer_denominations);
        }
        setPosSettingValue({
            enable_pos_click_audio: parseBoolSetting(attrs.enable_pos_click_audio, false),
            click_audio: attrs.click_audio || '',
            show_pos_stock_product: parseBoolSetting(attrs.show_pos_stock_product, false),
            pos_grid_columns: parseGridColumns(attrs.pos_grid_columns),
            pos_show_product_image: parseBoolSetting(
                attrs.pos_show_product_image,
                POS_DISPLAY_DEFAULTS.pos_show_product_image
            ),
            pos_show_product_name: parseBoolSetting(
                attrs.pos_show_product_name,
                POS_DISPLAY_DEFAULTS.pos_show_product_name
            ),
            pos_show_product_price: parseBoolSetting(
                attrs.pos_show_product_price,
                POS_DISPLAY_DEFAULTS.pos_show_product_price
            ),
            pos_show_stock_badge: parseBoolSetting(
                attrs.pos_show_stock_badge,
                POS_DISPLAY_DEFAULTS.pos_show_stock_badge
            ),
            pos_show_sku: parseBoolSetting(
                attrs.pos_show_sku,
                POS_DISPLAY_DEFAULTS.pos_show_sku
            ),
            pos_show_brand: parseBoolSetting(
                attrs.pos_show_brand,
                POS_DISPLAY_DEFAULTS.pos_show_brand
            ),
            pos_show_category_filter: parseBoolSetting(
                attrs.pos_show_category_filter,
                POS_DISPLAY_DEFAULTS.pos_show_category_filter
            ),
            pos_show_brand_filter: parseBoolSetting(
                attrs.pos_show_brand_filter,
                POS_DISPLAY_DEFAULTS.pos_show_brand_filter
            ),
            pos_use_default_warehouse: parseBoolSetting(
                attrs.pos_use_default_warehouse,
                POS_DISPLAY_DEFAULTS.pos_use_default_warehouse
            ),
            ...parsedDrawer,
        });

        if (Array.isArray(attrs.warehouses)) {
            setWarehouses(
                attrs.warehouses.map((wh) => ({
                    id: wh.id,
                    name: wh.name,
                    is_default: Boolean(wh.is_default),
                    pos_enabled: wh.pos_enabled === undefined ? true : Boolean(wh.pos_enabled),
                }))
            );
        }
    }, [posSettings]);

    const disabledDefaultWarehouses = useMemo(
        () => warehouses.filter((wh) => wh.is_default && !wh.pos_enabled),
        [warehouses]
    );

    const allWarehousesDisabled = useMemo(
        () => warehouses.length > 0 && warehouses.every((wh) => !wh.pos_enabled),
        [warehouses]
    );

    const markDirty = () => {
        setIsDirty(true);
        setSaveError('');
        setSaveSuccess('');
    };

    const handleInputChange = (e) => {
        markDirty();
        const { name, value, type, checked } = e.target;
        setPosSettingValue((prev) => ({
            ...prev,
            [name]: type === 'checkbox' ? checked : value,
        }));
        setErrors((prev) => ({ ...prev, [name]: '' }));
    };

    const handleGridColumnSelect = (cols) => {
        if (!ALLOWED_GRID_COLUMNS.includes(cols)) {
            return;
        }
        markDirty();
        setPosSettingValue((prev) => ({
            ...prev,
            pos_grid_columns: cols,
        }));
        setErrors((prev) => ({ ...prev, pos_grid_columns: '' }));
    };

    const handleWarehouseToggle = (warehouseId) => {
        markDirty();
        setWarehouses((prev) =>
            prev.map((wh) =>
                wh.id === warehouseId
                    ? { ...wh, pos_enabled: !wh.pos_enabled }
                    : wh
            )
        );
    };

    const onSelectAudio = (e) => {
        const file = e.target.files[0];
        if (!file) return;

        const audio = new Audio();
        audio.src = URL.createObjectURL(file);

        audio.onloadedmetadata = () => {
            if (audio.duration > 3) {
                setErrors((prev) => ({
                    ...prev,
                    click_audio: getFormattedMessage('pos.audio.length.tooltip.title'),
                }));
                e.target.value = '';
                return;
            }

            markDirty();
            setSelectAudio(file);
            setPosSettingValue((inputs) => ({
                ...inputs,
                [e.target.name]: file,
            }));
            setErrors((prev) => ({ ...prev, click_audio: '' }));
        };
    };

    const handleValidation = () => {
        const nextErrors = {};
        let isValid = true;

        if (posSettingValue.enable_pos_click_audio && !posSettingValue.click_audio) {
            nextErrors.click_audio = getFormattedMessage('pos.audio.required');
            isValid = false;
        }

        if (!ALLOWED_GRID_COLUMNS.includes(Number(posSettingValue.pos_grid_columns))) {
            nextErrors.pos_grid_columns = 'Products Grid Columns must be between 2 and 6.';
            isValid = false;
        }

        setErrors(nextErrors);
        return isValid;
    };

    const prepareFormData = (data) => {
        const formData = new FormData();
        if (selectAudio && data?.enable_pos_click_audio) {
            formData.append('click_audio', data.click_audio);
        }
        formData.append('enable_pos_click_audio', String(Boolean(data.enable_pos_click_audio)));
        formData.append('show_pos_stock_product', String(Boolean(data.show_pos_stock_product)));
        formData.append('pos_use_default_warehouse', String(Boolean(data.pos_use_default_warehouse)));
        formData.append('pos_grid_columns', String(data.pos_grid_columns));

        [...POS_PRODUCT_INFO_FIELDS, ...POS_FILTER_FIELDS].forEach(({ key }) => {
            formData.append(key, String(Boolean(data[key])));
        });

        const drawerState = applyCashDrawerDependencyRules(data);
        formData.append('pos_cash_drawer_enabled', String(Boolean(drawerState.pos_cash_drawer_enabled)));
        formData.append('pos_cash_drawer_mode', String(drawerState.pos_cash_drawer_mode || 'hybrid'));
        [
            'pos_cd_denomination_tracking',
            'pos_cd_require_checkout_denominations',
            'pos_cd_allow_over_tender_change',
            'pos_cd_opening_cash_balance',
            'pos_cd_cash_in_out',
            'pos_cd_closing_cash_count',
            'pos_cd_blind_closing',
            'pos_cd_variance_tracking',
            'pos_cd_auto_open_on_cash_sale',
        ].forEach((cdKey) => {
            formData.append(cdKey, String(Boolean(drawerState[cdKey])));
        });
        if (bridgeSecretInput.trim() !== '') {
            formData.append('pos_cd_bridge_secret', bridgeSecretInput.trim());
        }

        warehouses.forEach((wh, index) => {
            formData.append(`pos_warehouses[${index}][id]`, String(wh.id));
            formData.append(
                `pos_warehouses[${index}][pos_enabled]`,
                wh.pos_enabled ? '1' : '0'
            );
        });

        return formData;
    };

    const handleCashDrawerMasterToggle = (nextEnabled) => {
        markDirty();
        setPosSettingValue((prev) => ({
            ...prev,
            pos_cash_drawer_enabled: Boolean(nextEnabled),
        }));
    };

    const handleCashDrawerModeChange = (nextMode) => {
        markDirty();
        setPosSettingValue((prev) => {
            if (nextMode === 'manual') {
                preservedSubTogglesRef.current.pos_cd_auto_open_on_cash_sale = Boolean(
                    prev.pos_cd_auto_open_on_cash_sale
                );
                return {
                    ...prev,
                    pos_cash_drawer_mode: nextMode,
                    pos_cd_auto_open_on_cash_sale: false,
                };
            }
            const restoredAutoOpen =
                preservedSubTogglesRef.current.pos_cd_auto_open_on_cash_sale !== undefined
                    ? preservedSubTogglesRef.current.pos_cd_auto_open_on_cash_sale
                    : prev.pos_cd_auto_open_on_cash_sale;
            return {
                ...prev,
                pos_cash_drawer_mode: nextMode,
                pos_cd_auto_open_on_cash_sale: Boolean(restoredAutoOpen),
            };
        });
        setDeviceConfig((prev) => ({ ...prev, drawer_mode: nextMode }));
        setDeviceDirty(true);
    };

    const handleCashDrawerHandlingToggle = (key, checked) => {
        markDirty();
        const nextBool = Boolean(checked);
        setPosSettingValue((prev) => {
            const nextState = { ...prev, [key]: nextBool };

            if (key === 'pos_cd_denomination_tracking') {
                if (!nextBool) {
                    preservedSubTogglesRef.current.pos_cd_require_checkout_denominations = Boolean(
                        prev.pos_cd_require_checkout_denominations
                    );
                } else if (
                    preservedSubTogglesRef.current.pos_cd_require_checkout_denominations !==
                    undefined
                ) {
                    nextState.pos_cd_require_checkout_denominations = Boolean(
                        preservedSubTogglesRef.current.pos_cd_require_checkout_denominations
                    );
                }
            }

            if (key === 'pos_cd_closing_cash_count') {
                if (!nextBool) {
                    preservedSubTogglesRef.current.pos_cd_blind_closing = Boolean(
                        prev.pos_cd_blind_closing
                    );
                    preservedSubTogglesRef.current.pos_cd_variance_tracking = Boolean(
                        prev.pos_cd_variance_tracking
                    );
                } else {
                    if (preservedSubTogglesRef.current.pos_cd_blind_closing !== undefined) {
                        nextState.pos_cd_blind_closing = Boolean(
                            preservedSubTogglesRef.current.pos_cd_blind_closing
                        );
                    }
                    if (preservedSubTogglesRef.current.pos_cd_variance_tracking !== undefined) {
                        nextState.pos_cd_variance_tracking = Boolean(
                            preservedSubTogglesRef.current.pos_cd_variance_tracking
                        );
                    }
                }
            }

            return applyCashDrawerDependencyRules(nextState);
        });
    };

    const handleDeviceFieldChange = (field, value) => {
        markDirty();
        setDeviceDirty(true);
        setDeviceConfig((prev) => ({
            ...prev,
            [field]: value,
        }));
    };

    const ensureDeviceSaved = async () => {
        let terminalId = deviceConfig.terminal_id;
        if (!terminalId) {
            const termRes = await fetchPosTerminals();
            const existing = termRes.ok && termRes.data.length > 0 ? termRes.data[0] : null;
            if (existing) {
                terminalId = existing.id;
            } else {
                const createdTerm = await createPosTerminal({
                    name: 'Main Register',
                    code: 'REG-01',
                    is_active: true,
                    is_default: true,
                });
                if (!createdTerm.ok || !createdTerm.data?.id) {
                    return { ok: false, message: createdTerm.message || 'Unable to provision register terminal.' };
                }
                terminalId = createdTerm.data.id;
                setTerminals([createdTerm.data]);
            }
        }

        const isManualMode = (posSettingValue.pos_cash_drawer_mode || 'hybrid') === 'manual';
        const trimmedHost = typeof deviceConfig.host === 'string' ? deviceConfig.host.trim() : '';
        const payload = {
            terminal_id: Number(terminalId),
            name: (deviceConfig.name || 'Primary Cash Drawer').trim(),
            drawer_mode: posSettingValue.pos_cash_drawer_mode || 'hybrid',
            connection_type: deviceConfig.connection_type || 'receipt_printer',
            transport: deviceConfig.transport || 'local_bridge',
            host: deviceConfig.connection_type === 'lan' ? (trimmedHost || null) : null,
            clear_host: deviceConfig.connection_type === 'lan' && trimmedHost === '',
            port: deviceConfig.connection_type === 'lan' ? Number(deviceConfig.port || 9100) : null,
            printer_identifier:
                deviceConfig.connection_type !== 'lan' ? deviceConfig.printer_identifier || null : null,
            paper_width: deviceConfig.paper_width || '80mm',
            drawer_kick_pin: Number(deviceConfig.drawer_kick_pin || 2),
            auto_open_on_cash_sale: isManualMode
                ? false
                : Boolean(posSettingValue.pos_cd_auto_open_on_cash_sale),
        };
        const res = await saveCashDrawerDevice(payload);
        if (res.ok && res.data) {
            setDeviceConfig((prev) => ({
                ...prev,
                id: res.data.id,
                terminal_id: res.data.terminal_id,
                last_health_status: res.data.last_health_status || prev.last_health_status,
            }));
            setDeviceDirty(false);
        }
        return res;
    };

    const handleTestDeviceCommand = async () => {
        if (testingDevice) return;
        setTestingDevice(true);
        setDeviceTestFeedback('');

        let deviceId = deviceConfig.id;
        if (!deviceId || deviceDirty) {
            const saved = await ensureDeviceSaved();
            if (!saved.ok) {
                setTestingDevice(false);
                setDeviceTestFeedback(saved.message || 'Save hardware config first.');
                return;
            }
            deviceId = saved.data?.id;
        }

        const res = await recordCashDrawerDeviceHealth({
            device_id: deviceId,
            status: 'not_configured',
            error_message: 'Phase B preview log: hardware execution deferred to Phase C.',
            log_test_event: true,
        });
        setTestingDevice(false);

        if (res.ok) {
            setDeviceConfig((prev) => ({
                ...prev,
                last_health_status: res.data?.last_health_status || 'not_configured',
            }));
            setDeviceTestFeedback(
                'Simulated test event logged cleanly. Live ESC/POS hardware kick is deferred to Phase C.'
            );
        } else {
            setDeviceTestFeedback(res.message || 'Failed to log test event.');
        }
    };

    const handleToggleDenomination = async (denom, nextActive) => {
        setDenomError('');
        setDenomMessage('');
        const res = await updateDenomination(denom.id, { is_active: Boolean(nextActive) });
        if (res.ok) {
            setDenomMessage(`Updated ${denom.label} (${denom.type}).`);
            const refreshed = await fetchDenominations();
            if (refreshed.ok) {
                setCdCurrency(refreshed.data.currency || null);
                setDenominations(refreshed.data.denominations || []);
            }
        } else {
            setDenomError(res.message || 'Failed to update denomination.');
        }
    };

    const handleAddCustomDenomination = async (payload) => {
        setDenomError('');
        setDenomMessage('');
        const res = await createCustomDenomination({
            ...payload,
            currency_id: cdCurrency?.id,
        });
        if (res.ok) {
            setDenomMessage(res.message || 'Custom denomination saved.');
            const refreshed = await fetchDenominations();
            if (refreshed.ok) {
                setCdCurrency(refreshed.data.currency || null);
                setDenominations(refreshed.data.denominations || []);
            }
            return true;
        }
        setDenomError(res.message || 'Failed to save custom denomination.');
        return false;
    };

    const handleRestoreDenominationDefaults = async () => {
        setDenomError('');
        setDenomMessage('');
        const res = await resetDenominationDefaults({
            currency_id: cdCurrency?.id,
        });
        if (res.ok) {
            setDenomMessage(res.message || 'Currency denomination defaults restored.');
            const refreshed = await fetchDenominations();
            if (refreshed.ok) {
                setCdCurrency(refreshed.data.currency || null);
                setDenominations(refreshed.data.denominations || []);
            }
        } else {
            setDenomError(res.message || 'Failed to restore defaults.');
        }
    };

    const onEdit = async (event) => {
        event.preventDefault();
        if (isSaving) {
            return;
        }
        if (!handleValidation()) {
            return;
        }

        setIsSaving(true);
        setSaveError('');
        setSaveSuccess('');

        try {
            const result = await dispatch(editPosSetting(prepareFormData(posSettingValue)));
            if (result?.ok) {
                if (posSettingValue.pos_cash_drawer_enabled && deviceDirty) {
                    const devRes = await ensureDeviceSaved();
                    if (!devRes.ok) {
                        setSaveError(
                            devRes.message ||
                                'POS settings saved, but hardware device config could not be saved.'
                        );
                        return;
                    }
                }
                isDirtyRef.current = false;
                setIsDirty(false);
                setSelectAudio(null);
                setBridgeSecretInput('');
                setSaveSuccess(result?.data?.message || 'POS settings updated successfully.');
            } else {
                setSaveError(result?.message || 'Failed to update POS settings.');
            }
        } catch (err) {
            setSaveError(err?.message || 'Failed to update POS settings.');
        } finally {
            setIsSaving(false);
        }
    };

    const handleConfirmResetDefaults = () => {
        markDirty();
        setPosSettingValue((prev) => ({
            ...prev,
            ...POS_DISPLAY_DEFAULTS,
            ...CASH_DRAWER_DEFAULTS,
        }));
        setErrors((prev) => ({ ...prev, pos_grid_columns: '' }));
        setShowResetModal(false);
    };

    const renderTooltip = () => (
        <Tooltip id="button-tooltip">
            {getFormattedMessage('pos.audio.length.tooltip.title')}
        </Tooltip>
    );

    const renderDisplayToggle = ({ key, label }) => {
        const checked = Boolean(posSettingValue[key]);
        return (
            <div className="pos-display-toggle-card" key={key}>
                <label className="pos-display-toggle-card__label" htmlFor={`pos-toggle-${key}`}>
                    {label}
                </label>
                <div className="d-flex align-items-center">
                    <span
                        className={`pos-display-toggle-card__state ${
                            checked
                                ? 'pos-display-toggle-card__state--show'
                                : 'pos-display-toggle-card__state--hide'
                        }`}
                    >
                        {checked ? 'Show' : 'Hide'}
                    </span>
                    <div className="form-check form-switch form-switch-sm m-0">
                        <input
                            id={`pos-toggle-${key}`}
                            type="checkbox"
                            role="switch"
                            name={key}
                            checked={checked}
                            onChange={handleInputChange}
                            className="form-check-input cursor-pointer"
                            aria-label={label}
                        />
                    </div>
                </div>
            </div>
        );
    };

    return (
        <MasterLayout>
            <TabTitle title={placeholderText('pos.settings.title')} />
            <div className="sm-settings-page">
                <div className="sm-settings-header">
                    <div className="sm-settings-header__left">
                        <div className="sm-settings-header__icon">
                            <FontAwesomeIcon icon={faTableColumns} />
                        </div>
                        <div>
                            <h1 className="sm-settings-header__title">
                                {getFormattedMessage('pos.settings.title')}
                            </h1>
                            <p className="sm-settings-header__subtitle">
                                Manage POS warehouse availability, product grid layout, visible card fields, and audio feedback.
                            </p>
                        </div>
                    </div>
                    <div className="sm-settings-header__actions">
                        {inRouter ? (
                            <Link
                                to="/user/pos-display-order"
                                className="btn btn-outline-primary btn-sm"
                            >
                                <FontAwesomeIcon icon={faSort} className="me-1" />
                                Manage POS Display Order
                            </Link>
                        ) : (
                            <a
                                href="/user/pos-display-order"
                                className="btn btn-outline-primary btn-sm"
                            >
                                <FontAwesomeIcon icon={faSort} className="me-1" />
                                Manage POS Display Order
                            </a>
                        )}
                    </div>
                </div>

                <form onSubmit={onEdit} className="pos-settings-page" noValidate>
                {saveError && (
                    <div className="alert alert-danger mb-0" role="alert">
                        {saveError}
                    </div>
                )}
                {saveSuccess && (
                    <div className="alert alert-success mb-0" role="status">
                        {saveSuccess}
                    </div>
                )}

                {/* SECTION A — Warehouse Availability */}
                <section className="pos-settings-section" aria-labelledby="pos-section-warehouses">
                    <div className="pos-settings-section__header">
                        <div>
                            <h3 id="pos-section-warehouses" className="pos-settings-section__title">
                                POS Warehouse Availability
                            </h3>
                            <p className="pos-settings-section__description">
                                Choose which warehouses can be used for POS sales.
                            </p>
                        </div>
                    </div>
                    <div className="pos-settings-section__body">
                        {disabledDefaultWarehouses.length > 0 && (
                            <div className="alert alert-warning mb-3" role="alert">
                                <strong>Default warehouse disabled:</strong>{' '}
                                {disabledDefaultWarehouses.map((w) => w.name).join(', ')} is marked
                                as the default warehouse but is currently disabled for POS. POS
                                requires an enabled and authorized warehouse and will not silently
                                fall back to an unauthorized warehouse.
                            </div>
                        )}

                        {allWarehousesDisabled && (
                            <div className="alert alert-danger mb-3" role="alert">
                                <strong>All warehouses are disabled for POS.</strong> POS sales and
                                holds cannot proceed until at least one authorized warehouse is
                                enabled.
                            </div>
                        )}

                        <div className="mb-3 pb-3 border-bottom d-flex align-items-center justify-content-between">
                            <div>
                                <div className="fw-semibold">Auto-select Default Warehouse on POS Load</div>
                                <div className="text-muted small">
                                    When OFF, cashiers must explicitly choose a POS-enabled warehouse before loading products or creating a sale.
                                </div>
                            </div>
                            <div className="form-check form-switch form-switch-sm m-0">
                                <input
                                    id="pos-use-default-warehouse-toggle"
                                    type="checkbox"
                                    role="switch"
                                    name="pos_use_default_warehouse"
                                    checked={Boolean(posSettingValue.pos_use_default_warehouse)}
                                    onChange={handleInputChange}
                                    disabled={isSaving}
                                    className="form-check-input cursor-pointer"
                                    aria-label="Auto-select Default Warehouse on POS Load"
                                />
                            </div>
                        </div>

                        {warehouses.length === 0 ? (
                            <p className="text-muted mb-0">
                                No warehouses found for this store.
                            </p>
                        ) : (
                            <div className="pos-warehouse-list">
                                {warehouses.map((wh) => (
                                    <div
                                        key={wh.id}
                                        data-testid={`warehouse-item-${wh.id}`}
                                        className={`pos-warehouse-item ${
                                            wh.pos_enabled
                                                ? 'pos-warehouse-item--enabled'
                                                : 'pos-warehouse-item--disabled'
                                        }`}
                                    >
                                        <div className="pos-warehouse-item__meta">
                                            <div className="pos-warehouse-item__name">
                                                {wh.name}
                                            </div>
                                            <div className="pos-warehouse-item__badges">
                                                {wh.is_default && (
                                                    <span className="badge bg-light-primary text-primary">
                                                        Default
                                                    </span>
                                                )}
                                                <span
                                                    className={`badge ${
                                                        wh.pos_enabled
                                                            ? 'bg-light-success text-success'
                                                            : 'bg-light-secondary text-secondary'
                                                    }`}
                                                >
                                                    {wh.pos_enabled ? 'Enabled' : 'Disabled'}
                                                </span>
                                            </div>
                                        </div>
                                        <div className="form-check form-switch form-switch-sm m-0">
                                            <input
                                                id={`pos-warehouse-toggle-${wh.id}`}
                                                type="checkbox"
                                                role="switch"
                                                checked={Boolean(wh.pos_enabled)}
                                                onChange={() => handleWarehouseToggle(wh.id)}
                                                disabled={isSaving}
                                                className="form-check-input cursor-pointer"
                                                aria-label={`Enable ${wh.name} for POS`}
                                            />
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>
                </section>

                {/* SECTION B — Product Grid Settings */}
                <section className="pos-settings-section" aria-labelledby="pos-section-grid">
                    <div className="pos-settings-section__header">
                        <div>
                            <h3 id="pos-section-grid" className="pos-settings-section__title">
                                Product Grid Layout
                            </h3>
                            <p className="pos-settings-section__description">
                                Choose how many products appear in each row of the POS product grid.
                            </p>
                        </div>
                        <span className="badge bg-light-primary text-primary align-self-center">
                            Selected: {posSettingValue.pos_grid_columns} Columns
                        </span>
                    </div>
                    <div className="pos-settings-section__body">
                        <label className="form-label fw-semibold mb-3">
                            Products Grid Columns
                        </label>
                        <div
                            className="pos-grid-columns-group"
                            role="radiogroup"
                            aria-label="Products Grid Columns"
                        >
                            {ALLOWED_GRID_COLUMNS.map((cols) => {
                                const isActive = Number(posSettingValue.pos_grid_columns) === cols;
                                return (
                                    <button
                                        key={cols}
                                        type="button"
                                        role="radio"
                                        aria-checked={isActive}
                                        disabled={isSaving}
                                        onClick={() => handleGridColumnSelect(cols)}
                                        className={`pos-grid-column-option ${
                                            isActive ? 'is-active' : ''
                                        }`}
                                    >
                                        <span className="pos-grid-column-option__count">
                                            {cols}
                                        </span>
                                        <span className="pos-grid-column-option__label">
                                            {cols} Columns
                                        </span>
                                    </button>
                                );
                            })}
                        </div>
                        {errors.pos_grid_columns && (
                            <span className="text-danger d-block fw-400 fs-small mt-2">
                                {errors.pos_grid_columns}
                            </span>
                        )}
                    </div>
                </section>

                {/* SECTION C — POS Display Settings */}
                <section className="pos-settings-section" aria-labelledby="pos-section-display">
                    <div className="pos-settings-section__header">
                        <div>
                            <h3 id="pos-section-display" className="pos-settings-section__title">
                                POS Display Options
                            </h3>
                            <p className="pos-settings-section__description">
                                Choose which product information and filters are visible on the POS screen.
                            </p>
                        </div>
                    </div>
                    <div className="pos-settings-section__body">
                        <div className="mb-4">
                            <div className="pos-display-group-title">Product Information</div>
                            <div className="pos-display-grid">
                                {POS_PRODUCT_INFO_FIELDS.map(renderDisplayToggle)}
                            </div>
                        </div>

                        <div className="mb-4">
                            <div className="pos-display-group-title">Product Filters</div>
                            <div className="pos-display-grid">
                                {POS_FILTER_FIELDS.map(renderDisplayToggle)}
                            </div>
                        </div>

                        <hr className="my-4" />

                        <div className="row">
                            <div className="col-md-6 col-lg-6 mb-3">
                                <div className="d-flex align-items-center mt-2">
                                    <label className="form-check form-switch form-switch-sm">
                                        <span className="form-label me-2">
                                            {getFormattedMessage('enable.pos.sound.title')}
                                        </span>
                                        <input
                                            type="checkbox"
                                            checked={posSettingValue.enable_pos_click_audio}
                                            name="enable_pos_click_audio"
                                            onChange={handleInputChange}
                                            className="me-3 form-check-input cursor-pointer"
                                        />
                                    </label>
                                </div>

                                <div className="row mt-3 g-3">
                                    <div className="col-12 col-sm-6 col-lg-4 pos-audio-button">
                                        <label className="form-label d-flex align-items-center">
                                            {getFormattedMessage('pos.sound.title')}
                                            <OverlayTrigger placement="top" overlay={renderTooltip()}>
                                                <span>
                                                    <FontAwesomeIcon
                                                        className="ms-1"
                                                        icon={faQuestionCircle}
                                                    />
                                                </span>
                                            </OverlayTrigger>
                                        </label>
                                        <div className="input-group">
                                            <label
                                                style={{
                                                    cursor: posSettingValue?.enable_pos_click_audio
                                                        ? 'pointer'
                                                        : 'not-allowed',
                                                }}
                                                className={`btn ${
                                                    posSettingValue?.enable_pos_click_audio
                                                        ? 'btn-outline-primary'
                                                        : 'border-secondary text-secondary'
                                                } w-100 text-start`}
                                            >
                                                <i className="bi bi-upload me-2"></i>{' '}
                                                {getFormattedMessage('upload.audio.title')}
                                                <input
                                                    onChange={onSelectAudio}
                                                    className="d-none"
                                                    name="click_audio"
                                                    type="file"
                                                    accept=".mp3,audio/mp3"
                                                    disabled={!posSettingValue?.enable_pos_click_audio}
                                                />
                                            </label>
                                        </div>
                                    </div>

                                    {posSettingValue?.enable_pos_click_audio && (
                                        <div className="col-12 col-sm-6">
                                            <label className="form-label">
                                                {getFormattedMessage('preview.title')}
                                            </label>
                                            <audio
                                                controls
                                                src={
                                                    posSettingValue.click_audio
                                                        ? typeof posSettingValue.click_audio === 'string'
                                                            ? posSettingValue.click_audio
                                                            : URL.createObjectURL(posSettingValue.click_audio)
                                                        : undefined
                                                }
                                                className="audio-preview w-100"
                                            />
                                        </div>
                                    )}
                                </div>
                                {errors.click_audio && (
                                    <span className="text-danger d-block fw-400 fs-small mt-1">
                                        {errors.click_audio}
                                    </span>
                                )}
                            </div>

                            <div className="col-md-6 col-lg-6 mb-3">
                                <div className="d-flex align-items-center mt-2">
                                    <label className="form-check form-switch form-switch-sm">
                                        <span className="form-label me-2">
                                            {getFormattedMessage('show.out.of.stock.product.in.pos')}
                                        </span>
                                        <input
                                            type="checkbox"
                                            checked={posSettingValue.show_pos_stock_product}
                                            name="show_pos_stock_product"
                                            onChange={handleInputChange}
                                            className="me-3 form-check-input cursor-pointer"
                                        />
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

                {/* SECTION D — Cash Drawer Settings */}
                <CashDrawerSettingsSection
                    cashDrawerSettings={posSettingValue}
                    onToggleMaster={handleCashDrawerMasterToggle}
                    onModeChange={handleCashDrawerModeChange}
                    onHandlingToggle={handleCashDrawerHandlingToggle}
                    bridgeSecretInput={bridgeSecretInput}
                    bridgeSecretConfigured={bridgeSecretConfigured}
                    onBridgeSecretChange={(val) => {
                        markDirty();
                        setBridgeSecretInput(val);
                    }}
                    deviceConfig={deviceConfig}
                    onDeviceFieldChange={handleDeviceFieldChange}
                    terminals={terminals}
                    currency={cdCurrency}
                    denominations={denominations}
                    denomLoading={denomLoading}
                    denomError={denomError}
                    denomMessage={denomMessage}
                    onToggleDenomination={handleToggleDenomination}
                    onAddCustomDenomination={handleAddCustomDenomination}
                    onRestoreDenominationDefaults={handleRestoreDenominationDefaults}
                    onTestDeviceCommand={handleTestDeviceCommand}
                    testingDevice={testingDevice}
                    deviceTestFeedback={deviceTestFeedback}
                    isSaving={isSaving}
                />

                {/* Save / Reset Actions */}
                <div className="pos-settings-actions">
                    <button
                        type="button"
                        className="btn btn-light-secondary"
                        disabled={isSaving}
                        onClick={() => setShowResetModal(true)}
                    >
                        Reset to Defaults
                    </button>
                    <button
                        type="submit"
                        disabled={!isDirty || isSaving}
                        className="btn btn-primary"
                    >
                        {isSaving
                            ? 'Saving...'
                            : getFormattedMessage('globally.save-btn') || 'Save Settings'}
                    </button>
                </div>
            </form>

            {/* Reset Confirmation Dialog */}
            <Modal
                show={showResetModal}
                onHide={() => setShowResetModal(false)}
                centered
                className="pos-settings-modal"
            >
                <Modal.Header closeButton>
                    <Modal.Title>Reset POS Display Settings to Defaults?</Modal.Title>
                </Modal.Header>
                <Modal.Body>
                    <p className="mb-2">
                        This will reset the POS grid and display options to their default values:
                    </p>
                    <ul className="mb-2 small">
                        <li>Products Grid Columns: 6</li>
                        <li>Product Image, Name, Price, Stock Badge, Brand Name: ON</li>
                        <li>SKU / Barcode: OFF</li>
                        <li>Category Filter, Brand Filter: ON</li>
                    </ul>
                    <p className="text-muted small mb-0">
                        Warehouse availability and unrelated store settings will remain unchanged.
                        Click Save Settings afterward to apply the reset.
                    </p>
                </Modal.Body>
                <Modal.Footer>
                    <button
                        type="button"
                        className="btn btn-secondary"
                        onClick={() => setShowResetModal(false)}
                    >
                        Cancel
                    </button>
                    <button
                        type="button"
                        className="btn btn-primary"
                        onClick={handleConfirmResetDefaults}
                    >
                        Confirm Reset
                    </button>
                </Modal.Footer>
            </Modal>
            </div>
        </MasterLayout>
    );
};

export default PosSetting;
