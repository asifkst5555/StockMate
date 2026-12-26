import React, { useState } from 'react';
import { Modal } from 'react-bootstrap';
import {
    CASH_DRAWER_HANDLING_FIELDS,
    HARDWARE_CONNECTION_TYPES,
    formatMoneyAmount,
    getCashDrawerStatusLabel,
} from '../../frontend/shared/cashDrawerSettings';

const MODE_OPTIONS = [
    {
        value: 'manual',
        title: 'Manual',
        description: 'No physical hardware required. Records manual drawer opens, float, and counts.',
    },
    {
        value: 'physical',
        title: 'Physical',
        description: 'Integrates with ESC/POS hardware. Works with manual fallback before device pairing.',
    },
    {
        value: 'hybrid',
        title: 'Hybrid',
        description: 'Supports full manual drawer workflow alongside optional physical drawer kicks.',
    },
];

const HEALTH_STATUS_LABELS = {
    connected: { cls: 'bg-light-success text-success', text: 'Connected' },
    offline: { cls: 'bg-light-warning text-warning', text: 'Offline' },
    error: { cls: 'bg-light-danger text-danger', text: 'Error' },
    unsupported: { cls: 'bg-light-secondary text-secondary', text: 'Unsupported' },
    not_configured: { cls: 'bg-light-secondary text-secondary', text: 'Not Configured (Phase B)' },
};

const CashDrawerSettingsSection = ({
    cashDrawerSettings,
    onToggleMaster,
    onModeChange,
    onHandlingToggle,
    bridgeSecretInput,
    bridgeSecretConfigured,
    onBridgeSecretChange,
    deviceConfig,
    onDeviceFieldChange,
    terminals = [],
    currency = null,
    denominations = [],
    denomLoading = false,
    denomError = '',
    denomMessage = '',
    onToggleDenomination,
    onAddCustomDenomination,
    onRestoreDenominationDefaults,
    onTestDeviceCommand,
    testingDevice = false,
    deviceTestFeedback = '',
    isSaving = false,
}) => {
    const enabled = Boolean(cashDrawerSettings?.pos_cash_drawer_enabled);
    const mode = cashDrawerSettings?.pos_cash_drawer_mode || 'hybrid';
    const isManualMode = mode === 'manual';
    const denomTrackingEnabled = Boolean(cashDrawerSettings?.pos_cd_denomination_tracking);
    const closingCountEnabled = Boolean(cashDrawerSettings?.pos_cd_closing_cash_count);

    const [showHardware, setShowHardware] = useState(true);
    const [showDenominations, setShowDenominations] = useState(true);

    // Custom denomination modal
    const [showAddDenomModal, setShowAddDenomModal] = useState(false);
    const [customValue, setCustomValue] = useState('');
    const [customLabel, setCustomLabel] = useState('');
    const [customType, setCustomType] = useState('note');
    const [customError, setCustomError] = useState('');
    const [addingDenom, setAddingDenom] = useState(false);

    // Restore defaults confirmation
    const [showRestoreModal, setShowRestoreModal] = useState(false);
    const [restoringDefaults, setRestoringDefaults] = useState(false);

    const statusBadgeText = getCashDrawerStatusLabel(enabled, mode);
    const currencySymbol = currency?.symbol || '';
    const healthInfo =
        HEALTH_STATUS_LABELS[deviceConfig?.last_health_status || 'not_configured'] ||
        HEALTH_STATUS_LABELS.not_configured;

    const handleAddSubmit = async (e) => {
        e.preventDefault();
        if (addingDenom) return;
        const parsed = Number(customValue);
        if (!Number.isFinite(parsed) || parsed <= 0) {
            setCustomError('Denomination value must be greater than zero.');
            return;
        }
        setCustomError('');
        setAddingDenom(true);
        const ok = await onAddCustomDenomination({
            value: parsed,
            label: customLabel.trim() || undefined,
            type: customType,
            is_active: true,
        });
        setAddingDenom(false);
        if (ok) {
            setCustomValue('');
            setCustomLabel('');
            setCustomType('note');
            setShowAddDenomModal(false);
        }
    };

    const handleRestoreConfirm = async () => {
        if (restoringDefaults) return;
        setRestoringDefaults(true);
        await onRestoreDenominationDefaults();
        setRestoringDefaults(false);
        setShowRestoreModal(false);
    };

    return (
        <section
            className="pos-settings-section"
            aria-labelledby="pos-section-cash-drawer"
            data-testid="cash-drawer-settings-section"
        >
            <div className="pos-settings-section__header">
                <div>
                    <h3 id="pos-section-cash-drawer" className="pos-settings-section__title">
                        Cash Drawer Settings
                    </h3>
                    <p className="pos-settings-section__description">
                        Configure Cash Drawer tracking, operation mode, cash handling controls,
                        optional hardware pairing, and store denominations.
                    </p>
                </div>
                <span
                    className={`badge align-self-center ${
                        enabled
                            ? 'bg-light-primary text-primary'
                            : 'bg-light-secondary text-secondary'
                    }`}
                    data-testid="cash-drawer-status-badge"
                >
                    {statusBadgeText}
                </span>
            </div>

            <div className="pos-settings-section__body d-flex flex-column gap-4">
                {/* Master Toggle */}
                <div className="pos-cd-master-row">
                    <div>
                        <label
                            htmlFor="pos-cash-drawer-enabled-toggle"
                            className="fw-semibold d-block mb-1"
                        >
                            Enable Cash Drawer
                        </label>
                        <div className="text-muted small">
                            When OFF, normal POS cash checkout continues unaffected, Cash Drawer
                            checkout controls are hidden, and historical shift/ledger records remain
                            safely preserved.
                        </div>
                    </div>
                    <div className="form-check form-switch form-switch-sm m-0">
                        <input
                            id="pos-cash-drawer-enabled-toggle"
                            type="checkbox"
                            role="switch"
                            name="pos_cash_drawer_enabled"
                            checked={enabled}
                            onChange={(e) => onToggleMaster(e.target.checked)}
                            disabled={isSaving}
                            className="form-check-input cursor-pointer"
                            aria-label="Enable Cash Drawer"
                        />
                    </div>
                </div>

                {!enabled && (
                    <div
                        className="alert alert-light border text-muted mb-0 small"
                        role="status"
                        data-testid="cash-drawer-disabled-banner"
                    >
                        <strong>Cash Drawer is Disabled:</strong> Turn on{' '}
                        <em>Enable Cash Drawer</em> above to configure Operation Mode, Cash Handling
                        toggles, Hardware options, and Currency Denominations. Existing historical
                        shift records are never deleted when disabled.
                    </div>
                )}

                {enabled && (
                    <div className="d-flex flex-column gap-4" data-testid="cash-drawer-enabled-body">
                        {/* A. Operation Mode */}
                        <div>
                            <div className="pos-display-group-title">Operation Mode</div>
                            <div
                                className="pos-cd-mode-group"
                                role="radiogroup"
                                aria-label="Cash Drawer Operation Mode"
                            >
                                {MODE_OPTIONS.map((opt) => {
                                    const active = mode === opt.value;
                                    return (
                                        <button
                                            key={opt.value}
                                            type="button"
                                            role="radio"
                                            aria-checked={active}
                                            disabled={isSaving}
                                            onClick={() => onModeChange(opt.value)}
                                            className={`pos-grid-column-option pos-cd-mode-card ${
                                                active ? 'is-active' : ''
                                            }`}
                                            data-testid={`cd-mode-${opt.value}`}
                                        >
                                            <span className="pos-grid-column-option__count fs-5">
                                                {opt.title}
                                            </span>
                                            <span className="pos-grid-column-option__label mt-1">
                                                {opt.description}
                                            </span>
                                        </button>
                                    );
                                })}
                            </div>
                        </div>

                        {/* B. Cash Handling Options */}
                        <div>
                            <div className="pos-display-group-title">Cash Handling Options</div>
                            <div className="pos-display-grid">
                                {CASH_DRAWER_HANDLING_FIELDS.map((field) => {
                                    const checked = Boolean(cashDrawerSettings[field.key]);
                                    const depDisabled =
                                        (field.dependsOn === 'pos_cd_denomination_tracking' &&
                                            !denomTrackingEnabled) ||
                                        (field.dependsOn === 'pos_cd_closing_cash_count' &&
                                            !closingCountEnabled) ||
                                        (field.requiresHardwareMode && isManualMode);

                                    return (
                                        <div
                                            key={field.key}
                                            className={`pos-display-toggle-card ${
                                                depDisabled ? 'pos-cd-toggle-disabled' : ''
                                            }`}
                                        >
                                            <div className="pe-2">
                                                <label
                                                    className="pos-display-toggle-card__label d-block"
                                                    htmlFor={`pos-toggle-${field.key}`}
                                                >
                                                    {field.label}
                                                </label>
                                                <span className="text-muted small d-block mt-1">
                                                    {field.description}
                                                </span>
                                            </div>
                                            <div className="d-flex align-items-center flex-shrink-0">
                                                <span
                                                    className={`pos-display-toggle-card__state ${
                                                        checked && !depDisabled
                                                            ? 'pos-display-toggle-card__state--show'
                                                            : 'pos-display-toggle-card__state--hide'
                                                    }`}
                                                >
                                                    {checked ? 'On' : 'Off'}
                                                </span>
                                                <div className="form-check form-switch form-switch-sm m-0">
                                                    <input
                                                        id={`pos-toggle-${field.key}`}
                                                        type="checkbox"
                                                        role="switch"
                                                        name={field.key}
                                                        checked={checked}
                                                        disabled={isSaving || depDisabled}
                                                        onChange={(e) =>
                                                            onHandlingToggle(
                                                                field.key,
                                                                e.target.checked
                                                            )
                                                        }
                                                        className="form-check-input cursor-pointer"
                                                        aria-label={field.label}
                                                    />
                                                </div>
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                        </div>

                        {/* C. Hardware Configuration (Phase B UI only) */}
                        <div className="pos-cd-subcard">
                            <div className="pos-cd-subcard__header">
                                <div>
                                    <div className="fw-semibold">Hardware Configuration</div>
                                    <div className="text-muted small">
                                        Optional physical drawer / receipt printer settings. Manual
                                        mode works independently without connected hardware.
                                    </div>
                                </div>
                                <div className="d-flex align-items-center gap-2">
                                    <span className={`badge ${healthInfo.cls}`}>
                                        {healthInfo.text}
                                    </span>
                                    <button
                                        type="button"
                                        className="btn btn-sm btn-outline-secondary"
                                        onClick={() => setShowHardware((v) => !v)}
                                    >
                                        {showHardware ? 'Collapse' : 'Expand'}
                                    </button>
                                </div>
                            </div>

                            {showHardware && (
                                <div className="pos-cd-subcard__body">
                                    {isManualMode && (
                                        <div className="alert alert-light border small mb-3">
                                            Operation mode is set to <strong>Manual</strong>. Physical
                                            hardware kicks are disabled; switch to{' '}
                                            <strong>Physical</strong> or <strong>Hybrid</strong> to
                                            activate hardware drawer triggers in Phase C.
                                        </div>
                                    )}

                                    <div className="alert alert-info small mb-3">
                                        <strong>Phase B Configuration UI Only:</strong> Live USB,
                                        WebSerial, LAN TCP, and local bridge hardware communication
                                        are deferred to Phase C. Secrets are write-only and never
                                        exposed in API responses.
                                    </div>

                                    <div className="row g-3">
                                        <div className="col-md-4">
                                            <label
                                                className="form-label fw-semibold"
                                                htmlFor="cd-device-connection-type"
                                            >
                                                Connection Type
                                            </label>
                                            <select
                                                id="cd-device-connection-type"
                                                className="form-select"
                                                value={deviceConfig?.connection_type || 'receipt_printer'}
                                                disabled={isSaving || isManualMode}
                                                onChange={(e) => {
                                                    const nextConn = e.target.value;
                                                    const matched = HARDWARE_CONNECTION_TYPES.find(
                                                        (t) => t.value === nextConn
                                                    );
                                                    onDeviceFieldChange('connection_type', nextConn);
                                                    if (matched) {
                                                        onDeviceFieldChange(
                                                            'transport',
                                                            matched.transport
                                                        );
                                                    }
                                                }}
                                            >
                                                {HARDWARE_CONNECTION_TYPES.map((ct) => (
                                                    <option key={ct.value} value={ct.value}>
                                                        {ct.label}
                                                    </option>
                                                ))}
                                            </select>
                                        </div>

                                        <div className="col-md-4">
                                            <label
                                                className="form-label fw-semibold"
                                                htmlFor="cd-device-name"
                                            >
                                                Device Name
                                            </label>
                                            <input
                                                id="cd-device-name"
                                                type="text"
                                                className="form-control"
                                                maxLength={100}
                                                placeholder="e.g. Front Counter Thermal Printer"
                                                value={deviceConfig?.name || ''}
                                                disabled={isSaving || isManualMode}
                                                onChange={(e) =>
                                                    onDeviceFieldChange('name', e.target.value)
                                                }
                                            />
                                        </div>

                                        <div className="col-md-4">
                                            <label
                                                className="form-label fw-semibold"
                                                htmlFor="cd-device-terminal"
                                            >
                                                Register Terminal
                                            </label>
                                            <select
                                                id="cd-device-terminal"
                                                className="form-select"
                                                value={deviceConfig?.terminal_id || ''}
                                                disabled={isSaving || terminals.length === 0}
                                                onChange={(e) =>
                                                    onDeviceFieldChange(
                                                        'terminal_id',
                                                        e.target.value ? Number(e.target.value) : ''
                                                    )
                                                }
                                            >
                                                {terminals.length === 0 ? (
                                                    <option value="">
                                                        Default Main Register (Auto-created)
                                                    </option>
                                                ) : (
                                                    terminals.map((t) => (
                                                        <option key={t.id} value={t.id}>
                                                            {t.name} ({t.code})
                                                        </option>
                                                    ))
                                                )}
                                            </select>
                                        </div>

                                        {deviceConfig?.connection_type === 'lan' ? (
                                            <>
                                                <div className="col-md-4">
                                                    <label
                                                        className="form-label fw-semibold"
                                                        htmlFor="cd-device-host"
                                                    >
                                                        Printer / Drawer Host IP
                                                    </label>
                                                    <input
                                                        id="cd-device-host"
                                                        type="text"
                                                        className="form-control"
                                                        placeholder="e.g. 192.168.1.50"
                                                        value={deviceConfig?.host || ''}
                                                        disabled={isSaving || isManualMode}
                                                        onChange={(e) =>
                                                            onDeviceFieldChange(
                                                                'host',
                                                                e.target.value
                                                            )
                                                        }
                                                    />
                                                </div>
                                                <div className="col-md-2">
                                                    <label
                                                        className="form-label fw-semibold"
                                                        htmlFor="cd-device-port"
                                                    >
                                                        Port
                                                    </label>
                                                    <input
                                                        id="cd-device-port"
                                                        type="number"
                                                        min={1}
                                                        max={65535}
                                                        className="form-control"
                                                        value={deviceConfig?.port ?? 9100}
                                                        disabled={isSaving || isManualMode}
                                                        onChange={(e) =>
                                                            onDeviceFieldChange(
                                                                'port',
                                                                e.target.value
                                                            )
                                                        }
                                                    />
                                                </div>
                                            </>
                                        ) : (
                                            <div className="col-md-6">
                                                <label
                                                    className="form-label fw-semibold"
                                                    htmlFor="cd-device-identifier"
                                                >
                                                    Printer / USB Device Identifier
                                                </label>
                                                <input
                                                    id="cd-device-identifier"
                                                    type="text"
                                                    className="form-control"
                                                    placeholder="e.g. Epson TM-T88V / USB001"
                                                    value={deviceConfig?.printer_identifier || ''}
                                                    disabled={isSaving || isManualMode}
                                                    onChange={(e) =>
                                                        onDeviceFieldChange(
                                                            'printer_identifier',
                                                            e.target.value
                                                        )
                                                    }
                                                />
                                            </div>
                                        )}

                                        <div className="col-md-3">
                                            <label
                                                className="form-label fw-semibold"
                                                htmlFor="cd-device-paper-width"
                                            >
                                                Paper Width
                                            </label>
                                            <select
                                                id="cd-device-paper-width"
                                                className="form-select"
                                                value={deviceConfig?.paper_width || '80mm'}
                                                disabled={isSaving || isManualMode}
                                                onChange={(e) =>
                                                    onDeviceFieldChange(
                                                        'paper_width',
                                                        e.target.value
                                                    )
                                                }
                                            >
                                                <option value="80mm">80mm</option>
                                                <option value="58mm">58mm</option>
                                            </select>
                                        </div>

                                        <div className="col-md-3">
                                            <label
                                                className="form-label fw-semibold"
                                                htmlFor="cd-device-kick-pin"
                                            >
                                                Drawer Kick Pin
                                            </label>
                                            <select
                                                id="cd-device-kick-pin"
                                                className="form-select"
                                                value={String(deviceConfig?.drawer_kick_pin ?? 2)}
                                                disabled={isSaving || isManualMode}
                                                onChange={(e) =>
                                                    onDeviceFieldChange(
                                                        'drawer_kick_pin',
                                                        Number(e.target.value)
                                                    )
                                                }
                                            >
                                                <option value="2">Pin 2 (Standard)</option>
                                                <option value="5">Pin 5</option>
                                            </select>
                                        </div>

                                        <div className="col-md-6">
                                            <label
                                                className="form-label fw-semibold"
                                                htmlFor="cd-bridge-secret"
                                            >
                                                Local Bridge Pairing Secret{' '}
                                                {bridgeSecretConfigured && (
                                                    <span className="badge bg-light-success text-success ms-1">
                                                        Configured
                                                    </span>
                                                )}
                                            </label>
                                            <input
                                                id="cd-bridge-secret"
                                                type="password"
                                                autoComplete="new-password"
                                                className="form-control"
                                                placeholder={
                                                    bridgeSecretConfigured
                                                        ? '•••••••• (Enter new secret to replace)'
                                                        : 'Optional bridge pairing secret'
                                                }
                                                value={bridgeSecretInput}
                                                disabled={isSaving || isManualMode}
                                                onChange={(e) =>
                                                    onBridgeSecretChange(e.target.value)
                                                }
                                            />
                                        </div>

                                        <div className="col-md-6 d-flex flex-column justify-content-end">
                                            <div className="d-flex flex-wrap align-items-center gap-2">
                                                <button
                                                    type="button"
                                                    className="btn btn-outline-primary"
                                                    disabled={
                                                        isSaving ||
                                                        testingDevice ||
                                                        isManualMode
                                                    }
                                                    onClick={onTestDeviceCommand}
                                                >
                                                    {testingDevice
                                                        ? 'Testing...'
                                                        : 'Test Connection / Drawer Command (Phase B Preview)'}
                                                </button>
                                            </div>
                                            {deviceTestFeedback && (
                                                <div
                                                    className="small text-muted mt-2"
                                                    role="status"
                                                >
                                                    {deviceTestFeedback}
                                                </div>
                                            )}
                                        </div>
                                    </div>
                                </div>
                            )}
                        </div>

                        {/* D. Denomination Configuration */}
                        <div className="pos-cd-subcard">
                            <div className="pos-cd-subcard__header">
                                <div>
                                    <div className="fw-semibold">
                                        Denomination Configuration
                                        {currency && (
                                            <span className="badge bg-light-primary text-primary ms-2">
                                                {currency.code} ({currency.symbol})
                                            </span>
                                        )}
                                    </div>
                                    <div className="text-muted small">
                                        Active store denominations loaded from currency catalog
                                        (minor-unit precision).
                                    </div>
                                </div>
                                <div className="d-flex flex-wrap gap-2">
                                    <button
                                        type="button"
                                        className="btn btn-sm btn-outline-primary"
                                        disabled={!denomTrackingEnabled || isSaving}
                                        onClick={() => setShowAddDenomModal(true)}
                                    >
                                        + Add Custom Denomination
                                    </button>
                                    <button
                                        type="button"
                                        className="btn btn-sm btn-light-secondary"
                                        disabled={!denomTrackingEnabled || isSaving}
                                        onClick={() => setShowRestoreModal(true)}
                                    >
                                        Restore Currency Defaults
                                    </button>
                                    <button
                                        type="button"
                                        className="btn btn-sm btn-outline-secondary"
                                        onClick={() => setShowDenominations((v) => !v)}
                                    >
                                        {showDenominations ? 'Collapse' : 'Expand'}
                                    </button>
                                </div>
                            </div>

                            {showDenominations && (
                                <div className="pos-cd-subcard__body">
                                    {!denomTrackingEnabled && (
                                        <div className="alert alert-light border small mb-3">
                                            Enable <em>denomination tracking</em> above to use note
                                            and coin counting during checkout and shift counts.
                                        </div>
                                    )}
                                    {denomError && (
                                        <div className="alert alert-danger small mb-3">
                                            {denomError}
                                        </div>
                                    )}
                                    {denomMessage && (
                                        <div className="alert alert-success small mb-3">
                                            {denomMessage}
                                        </div>
                                    )}

                                    {denomLoading ? (
                                        <div className="text-muted small py-2">
                                            Loading store denominations...
                                        </div>
                                    ) : denominations.length === 0 ? (
                                        <div className="text-muted small py-2">
                                            No denominations found for this store currency. Use{' '}
                                            <em>+ Add Custom Denomination</em> or{' '}
                                            <em>Restore Currency Defaults</em>.
                                        </div>
                                    ) : (
                                        <div className="pos-display-grid">
                                            {denominations.map((denom) => {
                                                const active = Boolean(denom.is_active);
                                                return (
                                                    <div
                                                        key={denom.id}
                                                        className={`pos-display-toggle-card ${
                                                            !denomTrackingEnabled
                                                                ? 'pos-cd-toggle-disabled'
                                                                : ''
                                                        }`}
                                                        data-testid={`denom-config-card-${denom.id}`}
                                                    >
                                                        <div>
                                                            <div className="fw-semibold">
                                                                {formatMoneyAmount(
                                                                    denom.value,
                                                                    currencySymbol
                                                                )}
                                                            </div>
                                                            <div className="d-flex gap-1 mt-1">
                                                                <span className="badge bg-light-secondary text-secondary text-uppercase">
                                                                    {denom.type}
                                                                </span>
                                                                {denom.is_custom_override && (
                                                                    <span className="badge bg-light-primary text-primary">
                                                                        Store Override
                                                                    </span>
                                                                )}
                                                            </div>
                                                        </div>
                                                        <div className="d-flex align-items-center">
                                                            <span
                                                                className={`pos-display-toggle-card__state ${
                                                                    active
                                                                        ? 'pos-display-toggle-card__state--show'
                                                                        : 'pos-display-toggle-card__state--hide'
                                                                }`}
                                                            >
                                                                {active ? 'Enabled' : 'Disabled'}
                                                            </span>
                                                            <div className="form-check form-switch form-switch-sm m-0">
                                                                <input
                                                                    id={`denom-toggle-${denom.id}`}
                                                                    type="checkbox"
                                                                    role="switch"
                                                                    checked={active}
                                                                    disabled={
                                                                        isSaving ||
                                                                        !denomTrackingEnabled
                                                                    }
                                                                    onChange={(e) =>
                                                                        onToggleDenomination(
                                                                            denom,
                                                                            e.target.checked
                                                                        )
                                                                    }
                                                                    className="form-check-input cursor-pointer"
                                                                    aria-label={`Toggle ${denom.label} ${denom.type}`}
                                                                />
                                                            </div>
                                                        </div>
                                                    </div>
                                                );
                                            })}
                                        </div>
                                    )}
                                </div>
                            )}
                        </div>
                    </div>
                )}
            </div>

            {/* Add Custom Denomination Modal */}
            <Modal
                show={showAddDenomModal}
                onHide={() => setShowAddDenomModal(false)}
                centered
                className="pos-settings-modal"
            >
                <Modal.Header closeButton>
                    <Modal.Title>
                        Add Custom Denomination {currency?.code ? `(${currency.code})` : ''}
                    </Modal.Title>
                </Modal.Header>
                <form onSubmit={handleAddSubmit}>
                    <Modal.Body className="d-flex flex-column gap-3">
                        {customError && (
                            <div className="alert alert-danger small mb-0">{customError}</div>
                        )}
                        <div>
                            <label className="form-label fw-semibold" htmlFor="custom-denom-val">
                                Value {currencySymbol ? `(${currencySymbol})` : ''}
                            </label>
                            <input
                                id="custom-denom-val"
                                type="number"
                                min="0.01"
                                step="0.01"
                                required
                                className="form-control"
                                placeholder="e.g. 200 or 0.50"
                                value={customValue}
                                onChange={(e) => setCustomValue(e.target.value)}
                            />
                        </div>
                        <div>
                            <label className="form-label fw-semibold" htmlFor="custom-denom-label">
                                Display Label (Optional)
                            </label>
                            <input
                                id="custom-denom-label"
                                type="text"
                                maxLength={32}
                                className="form-control"
                                placeholder="Defaults to value"
                                value={customLabel}
                                onChange={(e) => setCustomLabel(e.target.value)}
                            />
                        </div>
                        <div>
                            <label className="form-label fw-semibold" htmlFor="custom-denom-type">
                                Type
                            </label>
                            <select
                                id="custom-denom-type"
                                className="form-select"
                                value={customType}
                                onChange={(e) => setCustomType(e.target.value)}
                            >
                                <option value="note">Note</option>
                                <option value="coin">Coin</option>
                            </select>
                        </div>
                    </Modal.Body>
                    <Modal.Footer>
                        <button
                            type="button"
                            className="btn btn-secondary"
                            onClick={() => setShowAddDenomModal(false)}
                        >
                            Cancel
                        </button>
                        <button type="submit" className="btn btn-primary" disabled={addingDenom}>
                            {addingDenom ? 'Saving...' : 'Save Denomination'}
                        </button>
                    </Modal.Footer>
                </form>
            </Modal>

            {/* Restore Currency Defaults Confirmation */}
            <Modal
                show={showRestoreModal}
                onHide={() => setShowRestoreModal(false)}
                centered
                className="pos-settings-modal"
            >
                <Modal.Header closeButton>
                    <Modal.Title>Restore Currency Defaults?</Modal.Title>
                </Modal.Header>
                <Modal.Body>
                    <p className="mb-0 small">
                        This will remove custom denomination overrides for{' '}
                        <strong>{currency?.code || 'the active currency'}</strong> and restore the
                        default notes and coins for this store. Historical cash counts remain
                        unchanged.
                    </p>
                </Modal.Body>
                <Modal.Footer>
                    <button
                        type="button"
                        className="btn btn-secondary"
                        onClick={() => setShowRestoreModal(false)}
                    >
                        Cancel
                    </button>
                    <button
                        type="button"
                        className="btn btn-primary"
                        disabled={restoringDefaults}
                        onClick={handleRestoreConfirm}
                    >
                        {restoringDefaults ? 'Restoring...' : 'Restore Defaults'}
                    </button>
                </Modal.Footer>
            </Modal>
        </section>
    );
};

export default CashDrawerSettingsSection;
