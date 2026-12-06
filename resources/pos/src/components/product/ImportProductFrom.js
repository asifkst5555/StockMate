import React, { useState, useEffect, useRef, useCallback } from 'react';
import { useDispatch, useSelector } from 'react-redux';
import { Modal, Form, ProgressBar, Spinner, Table } from 'react-bootstrap-v5';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import {
    faUpload,
    faHistory,
    faList,
    faExclamationTriangle,
    faCheck,
    faTimes,
    faBan,
    faDownload,
    faSync,
    faInfoCircle,
    faArrowLeft
} from '@fortawesome/free-solid-svg-icons';
import {
    fetchProductImportStatus,
    cancelProductImport,
    fetchProductImportErrors,
    fetchProductImportHistory,
    downloadProductImportErrorCsv,
    fetchAllMainProducts
} from '../../store/action/productAction';
import { getFormattedMessage, placeholderText } from '../../shared/sharedMethod';
import { addToast } from '../../store/action/toastAction';
import { toastType } from '../../constants';
import './ProductImportModal.css';

const ImportProductFrom = (props) => {
    const { handleClose, show, title, addImportData, initialTab = 'upload' } = props;
    const dispatch = useDispatch();

    const stores = useSelector((state) => state.stores);
    const activeStore = stores?.find((s) => s?.attributes?.active) || stores?.[0];
    const activeStoreId = activeStore?.id;

    const queueState = useSelector((state) => state.productImportQueue) || {};
    const { activeImport, importStatus, importHistory, importErrors } = queueState;

    const [activeTab, setActiveTab] = useState(initialTab);
    const [selectedFile, setSelectedFile] = useState(null);
    const [fileError, setFileError] = useState('');
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [isCancelling, setIsCancelling] = useState(false);
    const [isLoadingHistory, setIsLoadingHistory] = useState(false);
    const [isLoadingErrors, setIsLoadingErrors] = useState(false);
    const [selectedImportId, setSelectedImportId] = useState(null);

    const pollingRef = useRef(null);

    // Set initial import id to active import if present
    useEffect(() => {
        if (activeImport?.id) {
            setSelectedImportId(activeImport.id);
            if (initialTab === 'monitor' || !selectedImportId) {
                setActiveTab('monitor');
            }
        }
    }, [activeImport?.id]);

    // Cleanup polling on unmount
    useEffect(() => {
        return () => {
            if (pollingRef.current) {
                clearInterval(pollingRef.current);
                pollingRef.current = null;
            }
        };
    }, []);

    // Stop polling helper
    const stopPolling = useCallback(() => {
        if (pollingRef.current) {
            clearInterval(pollingRef.current);
            pollingRef.current = null;
        }
    }, []);

    // Start polling helper for an import ID
    const startPolling = useCallback(
        (importId) => {
            stopPolling();
            if (!importId) return;

            // Immediate initial fetch
            dispatch(fetchProductImportStatus(importId));

            pollingRef.current = setInterval(async () => {
                const latest = await dispatch(fetchProductImportStatus(importId));
                if (latest && (latest.status === 'completed' || latest.status === 'failed' || latest.status === 'cancelled')) {
                    stopPolling();
                    if (latest.status === 'completed') {
                        dispatch(fetchAllMainProducts());
                        dispatch(addToast({ text: getFormattedMessage('product.import.success.message') || 'Product import completed successfully!' }));
                    }
                    if (latest.failed_rows > 0) {
                        dispatch(fetchProductImportErrors(importId));
                    }
                }
            }, 2000);
        },
        [dispatch, stopPolling]
    );

    // Manage polling when tab or selected import changes
    useEffect(() => {
        const currentStatus = (selectedImportId === importStatus?.id ? importStatus : activeImport);
        if (
            activeTab === 'monitor' &&
            selectedImportId &&
            currentStatus &&
            (currentStatus.status === 'pending' || currentStatus.status === 'processing')
        ) {
            startPolling(selectedImportId);
        } else if (
            currentStatus &&
            (currentStatus.status === 'completed' || currentStatus.status === 'failed' || currentStatus.status === 'cancelled')
        ) {
            stopPolling();
        }
    }, [activeTab, selectedImportId, importStatus?.status, activeImport?.status, startPolling, stopPolling]);

    // Load history when tab is clicked
    const loadHistory = useCallback(async () => {
        setIsLoadingHistory(true);
        await dispatch(fetchProductImportHistory(activeStoreId));
        setIsLoadingHistory(false);
    }, [dispatch, activeStoreId]);

    useEffect(() => {
        if (activeTab === 'history') {
            loadHistory();
        }
    }, [activeTab, loadHistory]);

    // Load errors when errors tab is clicked
    useEffect(() => {
        if (activeTab === 'errors' && selectedImportId) {
            setIsLoadingErrors(true);
            dispatch(fetchProductImportErrors(selectedImportId)).finally(() => {
                setIsLoadingErrors(false);
            });
        }
    }, [activeTab, selectedImportId, dispatch]);

    const handleFileChange = (e) => {
        e.preventDefault();
        if (e.target.files.length > 0) {
            const file = e.target.files[0];
            const isCsv = file.type === 'text/csv' || file.name.endsWith('.csv');
            if (!isCsv) {
                setFileError(getFormattedMessage('globally.csv-file.validate.label'));
                setSelectedFile(null);
                return;
            }
            setSelectedFile(file);
            setFileError('');
            dispatch(addToast({ text: getFormattedMessage('file.success.upload.message') }));
        }
    };

    const handleUploadSubmit = async (e) => {
        e.preventDefault();
        if (!selectedFile) {
            setFileError(getFormattedMessage('globally.file.validate.label'));
            return;
        }

        const formData = new FormData();
        formData.append('file', selectedFile);
        if (activeStoreId) {
            formData.append('store_id', activeStoreId);
        }

        setIsSubmitting(true);
        try {
            const result = await addImportData(formData, (data) => {
                if (data?.queued && data?.import_id) {
                    setSelectedImportId(data.import_id);
                    setActiveTab('monitor');
                    startPolling(data.import_id);
                } else {
                    handleCloseModal();
                }
            });

            if (result?.queued && result?.import_id) {
                setSelectedImportId(result.import_id);
                setActiveTab('monitor');
                startPolling(result.import_id);
            }
        } catch (err) {
            // Error toast handled by action
        } finally {
            setIsSubmitting(false);
        }
    };

    const handleCancelImport = async () => {
        if (!selectedImportId) return;
        setIsCancelling(true);
        try {
            await dispatch(cancelProductImport(selectedImportId));
            stopPolling();
            dispatch(fetchProductImportStatus(selectedImportId));
        } finally {
            setIsCancelling(false);
        }
    };

    const handleDownloadErrors = (importId) => {
        const targetId = importId || selectedImportId;
        if (targetId) {
            dispatch(downloadProductImportErrorCsv(targetId));
        }
    };

    const handleCloseModal = () => {
        stopPolling();
        setSelectedFile(null);
        setFileError('');
        handleClose(false);
    };

    const currentData =
        (selectedImportId === importStatus?.id ? importStatus : null) ||
        (selectedImportId === activeImport?.id ? activeImport : null) ||
        importStatus ||
        activeImport;

    const isRunning =
        currentData && (currentData.status === 'pending' || currentData.status === 'processing');

    const renderStatusBadge = (status) => {
        switch (status) {
            case 'pending':
                return <span className="badge bg-warning text-dark"><FontAwesomeIcon icon={faSync} className="me-1 fa-spin" /> Pending in Queue</span>;
            case 'processing':
                return <span className="badge bg-primary"><FontAwesomeIcon icon={faSync} className="me-1 fa-spin" /> Processing</span>;
            case 'completed':
                return <span className="badge bg-success"><FontAwesomeIcon icon={faCheck} className="me-1" /> Completed</span>;
            case 'failed':
                return <span className="badge bg-danger"><FontAwesomeIcon icon={faTimes} className="me-1" /> Failed</span>;
            case 'cancelled':
                return <span className="badge bg-secondary"><FontAwesomeIcon icon={faBan} className="me-1" /> Cancelled</span>;
            default:
                return <span className="badge bg-light text-muted">{status || 'Unknown'}</span>;
        }
    };

    return (
        <Modal
            show={show}
            onHide={handleCloseModal}
            keyboard={!isRunning}
            backdrop={isRunning ? 'static' : true}
            className="product-import-modal"
            dialogClassName="modal-lg"
        >
            <Modal.Header closeButton={!isRunning}>
                <div className="d-flex align-items-center justify-content-between w-100 pe-3">
                    <Modal.Title className="h5 mb-0">{title}</Modal.Title>
                    {activeStore && (
                        <span className="badge bg-light-primary text-primary fs-7">
                            Store: {activeStore?.attributes?.name || `Store #${activeStoreId}`}
                        </span>
                    )}
                </div>
            </Modal.Header>

            <Modal.Body>
                {/* Navigation Tabs */}
                <div className="product-import-nav-tabs">
                    <button
                        type="button"
                        className={`product-import-tab-btn ${activeTab === 'upload' ? 'active' : ''}`}
                        onClick={() => setActiveTab('upload')}
                    >
                        <FontAwesomeIcon icon={faUpload} className="me-2" />
                        Upload CSV
                    </button>

                    <button
                        type="button"
                        className={`product-import-tab-btn ${activeTab === 'monitor' ? 'active' : ''}`}
                        onClick={() => setActiveTab('monitor')}
                    >
                        <FontAwesomeIcon icon={faList} className="me-2" />
                        Queue Monitor
                        {isRunning && <span className="product-import-badge-pulse" />}
                    </button>

                    <button
                        type="button"
                        className={`product-import-tab-btn ${activeTab === 'errors' ? 'active' : ''}`}
                        onClick={() => setActiveTab('errors')}
                        disabled={!currentData || (!currentData.failed_rows && importErrors.length === 0)}
                    >
                        <FontAwesomeIcon icon={faExclamationTriangle} className="me-2" />
                        Failed Rows
                        {currentData?.failed_rows > 0 && (
                            <span className="badge bg-danger ms-2">{currentData.failed_rows}</span>
                        )}
                    </button>

                    <button
                        type="button"
                        className={`product-import-tab-btn ${activeTab === 'history' ? 'active' : ''}`}
                        onClick={() => setActiveTab('history')}
                    >
                        <FontAwesomeIcon icon={faHistory} className="me-2" />
                        Import History
                    </button>
                </div>

                {/* TAB 1: UPLOAD */}
                {activeTab === 'upload' && (
                    <Form onSubmit={handleUploadSubmit}>
                        <div className="row g-3">
                            <div className="col-12">
                                <div
                                    className="import-upload-zone"
                                    onClick={() => document.getElementById('productImportFileInput').click()}
                                >
                                    <FontAwesomeIcon icon={faUpload} size="2x" className="text-primary mb-2" />
                                    <div className="fw-semibold">
                                        {selectedFile ? selectedFile.name : 'Click or drag a CSV file here to import products'}
                                    </div>
                                    <div className="text-muted fs-small mt-1">
                                        {selectedFile
                                            ? `${(selectedFile.size / 1024).toFixed(1)} KB — Ready to upload`
                                            : 'Only UTF-8 formatted .csv files are supported (max 10MB)'}
                                    </div>
                                    <input
                                        id="productImportFileInput"
                                        type="file"
                                        accept=".csv,text/csv"
                                        style={{ display: 'none' }}
                                        onChange={handleFileChange}
                                    />
                                </div>
                                {fileError && (
                                    <span className="text-danger d-block fw-400 fs-small mt-2">
                                        {fileError}
                                    </span>
                                )}
                            </div>

                            <div className="col-sm-6">
                                <button
                                    type="submit"
                                    className="btn btn-primary w-100 fw-semibold"
                                    disabled={!selectedFile || isSubmitting}
                                >
                                    {isSubmitting ? (
                                        <>
                                            <Spinner size="sm" animation="border" className="me-2" />
                                            Uploading & Queuing...
                                        </>
                                    ) : (
                                        <>
                                            <FontAwesomeIcon icon={faUpload} className="me-2" />
                                            {placeholderText('globally.save-btn')}
                                        </>
                                    )}
                                </button>
                            </div>

                            <div className="col-sm-6">
                                <a
                                    href="/import_demo_files/import_products.csv"
                                    className="btn btn-outline-info w-100 fw-semibold"
                                    download
                                >
                                    <FontAwesomeIcon icon={faDownload} className="me-2" />
                                    {getFormattedMessage('globally.sample.download.label')}
                                </a>
                            </div>

                            <div className="col-12">
                                <div className="alert alert-light border d-flex align-items-center py-2 px-3 my-1">
                                    <FontAwesomeIcon icon={faInfoCircle} className="text-primary me-2" />
                                    <span className="fs-small text-muted">
                                        Asynchronous processing: large files are handled in the background with zero UI freeze.
                                    </span>
                                </div>
                            </div>

                            {/* Schema Documentation Table */}
                            <div className="col-12">
                                <div className="import-table-container">
                                    <Table bordered hover size="sm" className="mb-0 fs-small">
                                        <thead className="table-light">
                                            <tr>
                                                <th>Field Name</th>
                                                <th>Requirement</th>
                                                <th>Description / Format</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <tr>
                                                <td>{getFormattedMessage('globally.input.name.label')}</td>
                                                <td><span className="badge bg-light-primary">{getFormattedMessage('globally.require-input.validate.label')}</span></td>
                                                <td>Full product display name</td>
                                            </tr>
                                            <tr>
                                                <td>{getFormattedMessage('product.product-details.code-product.label')}</td>
                                                <td><span className="badge bg-light-primary">{getFormattedMessage('globally.require-input.validate.label')}</span></td>
                                                <td>Unique product SKU / barcode</td>
                                            </tr>
                                            <tr>
                                                <td>{getFormattedMessage('product.product-details.category.label')}</td>
                                                <td><span className="badge bg-light-primary">{getFormattedMessage('globally.require-input.validate.label')}</span></td>
                                                <td>Category name (auto-created if missing)</td>
                                            </tr>
                                            <tr>
                                                <td>{getFormattedMessage('brand.title')}</td>
                                                <td><span className="badge bg-light-success">{getFormattedMessage('globally.optional-input.validate.label')}</span></td>
                                                <td>Brand name (auto-created if missing)</td>
                                            </tr>
                                            <tr>
                                                <td>{getFormattedMessage('product.input.product-cost.label')}</td>
                                                <td><span className="badge bg-light-primary">{getFormattedMessage('globally.require-input.validate.label')}</span></td>
                                                <td>Unit purchase cost (e.g. 10.50)</td>
                                            </tr>
                                            <tr>
                                                <td>{getFormattedMessage('product.input.product-price.label')}</td>
                                                <td><span className="badge bg-light-primary">{getFormattedMessage('globally.require-input.validate.label')}</span></td>
                                                <td>Unit retail selling price (e.g. 15.00)</td>
                                            </tr>
                                            <tr>
                                                <td>{getFormattedMessage('product.input.product-unit.label')}</td>
                                                <td><span className="badge bg-light-primary">{getFormattedMessage('globally.require-input.validate.label')}</span></td>
                                                <td>Default measurement unit (Piece, Kg, etc.)</td>
                                            </tr>
                                            <tr>
                                                <td>{getFormattedMessage('product.input.sale-unit.label')}</td>
                                                <td><span className="badge bg-light-primary">{getFormattedMessage('globally.require-input.validate.label')}</span></td>
                                                <td>Unit used on POS checkout</td>
                                            </tr>
                                            <tr>
                                                <td>{getFormattedMessage('product.input.purchase-unit.label')}</td>
                                                <td><span className="badge bg-light-primary">{getFormattedMessage('globally.require-input.validate.label')}</span></td>
                                                <td>Unit used on Purchase orders</td>
                                            </tr>
                                            <tr>
                                                <td>{getFormattedMessage('product.input.tax-type.label')}</td>
                                                <td><span className="badge bg-light-primary">{getFormattedMessage('globally.require-input.validate.label')}</span></td>
                                                <td>Tax calculation method: 1 (Exclusive) or 2 (Inclusive)</td>
                                            </tr>
                                            <tr>
                                                <td>{getFormattedMessage('dashboard.stockAlert.title')}</td>
                                                <td><span className="badge bg-light-success">{getFormattedMessage('globally.optional-input.validate.label')}</span></td>
                                                <td>Low stock threshold alert value</td>
                                            </tr>
                                            <tr>
                                                <td>{getFormattedMessage('warehouse.title')}</td>
                                                <td><span className="badge bg-light-success">{getFormattedMessage('globally.optional-input.validate.label')}</span></td>
                                                <td>Warehouse name for initial inventory stock</td>
                                            </tr>
                                            <tr>
                                                <td>{getFormattedMessage('product.quantity.title')}</td>
                                                <td><span className="badge bg-light-success">{getFormattedMessage('globally.optional-input.validate.label')}</span></td>
                                                <td>Initial quantity for the warehouse stock</td>
                                            </tr>
                                        </tbody>
                                    </Table>
                                </div>
                            </div>
                        </div>
                    </Form>
                )}

                {/* TAB 2: MONITOR */}
                {activeTab === 'monitor' && (
                    <div>
                        {!currentData ? (
                            <div className="text-center py-5 text-muted">
                                <FontAwesomeIcon icon={faInfoCircle} size="3x" className="mb-3 text-secondary" />
                                <h5>No Active Import Selected</h5>
                                <p className="fs-small">Upload a CSV file or select an item from Import History to monitor progress.</p>
                                <button className="btn btn-primary btn-sm" onClick={() => setActiveTab('upload')}>
                                    Upload New Import
                                </button>
                            </div>
                        ) : (
                            <div>
                                {/* Status Header */}
                                <div className="d-flex align-items-center justify-content-between p-3 bg-light rounded mb-3">
                                    <div>
                                        <div className="fw-bold fs-6">
                                            {currentData.original_filename || `Import #${currentData.id || selectedImportId}`}
                                        </div>
                                        <div className="text-muted fs-small">
                                            ID: #{currentData.id || selectedImportId} &bull; Store: {activeStore?.attributes?.name || `Store #${currentData.store_id || activeStoreId}`}
                                        </div>
                                    </div>
                                    <div className="text-end">
                                        {renderStatusBadge(currentData.status)}
                                    </div>
                                </div>

                                {/* Progress Bar */}
                                <div className="import-progress-container">
                                    <div className="d-flex justify-content-between align-items-center mb-2">
                                        <span className="fw-semibold fs-small">Import Progress</span>
                                        <span className="fw-bold text-primary">{currentData.progress_percentage || 0}%</span>
                                    </div>
                                    <ProgressBar
                                        animated={currentData.status === 'processing'}
                                        striped={currentData.status === 'processing'}
                                        variant={
                                            currentData.status === 'completed'
                                                ? 'success'
                                                : currentData.status === 'failed'
                                                ? 'danger'
                                                : currentData.status === 'cancelled'
                                                ? 'secondary'
                                                : 'primary'
                                        }
                                        now={currentData.progress_percentage || 0}
                                        style={{ height: '14px', borderRadius: '7px' }}
                                    />
                                </div>

                                {/* Metric Tiles */}
                                <div className="import-stat-grid">
                                    <div className="import-stat-card">
                                        <div className="stat-value">{currentData.total_rows || 0}</div>
                                        <div className="stat-label">Total Rows</div>
                                    </div>
                                    <div className="import-stat-card">
                                        <div className="stat-value">{currentData.processed_rows || 0}</div>
                                        <div className="stat-label">Processed</div>
                                    </div>
                                    <div className="import-stat-card success">
                                        <div className="stat-value">{currentData.imported_rows || 0}</div>
                                        <div className="stat-label">Imported</div>
                                    </div>
                                    <div className={`import-stat-card ${currentData.failed_rows > 0 ? 'danger' : ''}`}>
                                        <div className="stat-value">{currentData.failed_rows || 0}</div>
                                        <div className="stat-label">Failed</div>
                                    </div>
                                </div>

                                {/* Error Alert if present */}
                                {currentData.error_message && (
                                    <div className="alert alert-danger py-2 px-3 mb-3 fs-small">
                                        <strong>Error:</strong> {currentData.error_message}
                                    </div>
                                )}

                                {/* Action Buttons */}
                                <div className="d-flex flex-wrap gap-2 justify-content-between align-items-center mt-3 pt-3 border-top">
                                    <div>
                                        {isRunning && (
                                            <button
                                                type="button"
                                                className="btn btn-outline-danger btn-sm"
                                                onClick={handleCancelImport}
                                                disabled={isCancelling}
                                            >
                                                {isCancelling ? (
                                                    <>
                                                        <Spinner size="sm" animation="border" className="me-1" />
                                                        Cancelling...
                                                    </>
                                                ) : (
                                                    <>
                                                        <FontAwesomeIcon icon={faBan} className="me-1" />
                                                        Cancel Import
                                                    </>
                                                )}
                                            </button>
                                        )}
                                        {currentData.failed_rows > 0 && (
                                            <>
                                                <button
                                                    type="button"
                                                    className="btn btn-danger btn-sm me-2"
                                                    onClick={() => setActiveTab('errors')}
                                                >
                                                    <FontAwesomeIcon icon={faExclamationTriangle} className="me-1" />
                                                    View Errors ({currentData.failed_rows})
                                                </button>
                                                <button
                                                    type="button"
                                                    className="btn btn-outline-danger btn-sm"
                                                    onClick={() => handleDownloadErrors(currentData.id)}
                                                >
                                                    <FontAwesomeIcon icon={faDownload} className="me-1" />
                                                    Download Failed Rows CSV
                                                </button>
                                            </>
                                        )}
                                    </div>

                                    <div>
                                        <button
                                            type="button"
                                            className="btn btn-light-primary btn-sm me-2"
                                            onClick={() => setActiveTab('upload')}
                                        >
                                            <FontAwesomeIcon icon={faUpload} className="me-1" />
                                            New Import
                                        </button>
                                        <button
                                            type="button"
                                            className="btn btn-secondary btn-sm"
                                            onClick={handleCloseModal}
                                            disabled={isRunning}
                                        >
                                            {getFormattedMessage('globally.cancel-btn')}
                                        </button>
                                    </div>
                                </div>
                            </div>
                        )}
                    </div>
                )}

                {/* TAB 3: ERRORS */}
                {activeTab === 'errors' && (
                    <div>
                        <div className="d-flex justify-content-between align-items-center mb-3">
                            <div>
                                <h6 className="mb-0 fw-bold text-danger">
                                    <FontAwesomeIcon icon={faExclamationTriangle} className="me-2" />
                                    Failed Rows for Import #{selectedImportId}
                                </h6>
                                <span className="text-muted fs-small">
                                    Review row validation failures or download the annotated CSV to correct and re-upload.
                                </span>
                            </div>
                            <button
                                type="button"
                                className="btn btn-danger btn-sm"
                                onClick={() => handleDownloadErrors(selectedImportId)}
                            >
                                <FontAwesomeIcon icon={faDownload} className="me-1" />
                                Download Failed Rows (CSV)
                            </button>
                        </div>

                        {isLoadingErrors ? (
                            <div className="text-center py-4">
                                <Spinner animation="border" variant="primary" />
                            </div>
                        ) : importErrors.length === 0 ? (
                            <div className="text-center py-4 text-muted">
                                <FontAwesomeIcon icon={faCheck} size="2x" className="text-success mb-2" />
                                <div>No individual row errors found for this import.</div>
                            </div>
                        ) : (
                            <div className="import-table-container">
                                <Table striped bordered hover size="sm" className="mb-0 fs-small">
                                    <thead className="table-light">
                                        <tr>
                                            <th style={{ width: '80px' }}>Row #</th>
                                            <th style={{ width: '160px' }}>Field</th>
                                            <th>Error Reason</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {importErrors.map((err, idx) => (
                                            <tr key={err.id || idx}>
                                                <td className="fw-bold text-center">{err.row_number}</td>
                                                <td>
                                                    <span className="badge bg-light-secondary text-dark">
                                                        {err.field || 'validation'}
                                                    </span>
                                                </td>
                                                <td className="text-danger">{err.error_message}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </Table>
                            </div>
                        )}

                        <div className="mt-3 text-end">
                            <button
                                type="button"
                                className="btn btn-outline-secondary btn-sm"
                                onClick={() => setActiveTab('monitor')}
                            >
                                <FontAwesomeIcon icon={faArrowLeft} className="me-1" />
                                Back to Monitor
                            </button>
                        </div>
                    </div>
                )}

                {/* TAB 4: HISTORY */}
                {activeTab === 'history' && (
                    <div>
                        <div className="d-flex justify-content-between align-items-center mb-3">
                            <h6 className="mb-0 fw-bold">Recent Store Imports</h6>
                            <button
                                type="button"
                                className="btn btn-sm btn-outline-primary"
                                onClick={loadHistory}
                                disabled={isLoadingHistory}
                            >
                                <FontAwesomeIcon icon={faSync} className={`me-1 ${isLoadingHistory ? 'fa-spin' : ''}`} />
                                Refresh
                            </button>
                        </div>

                        {isLoadingHistory ? (
                            <div className="text-center py-4">
                                <Spinner animation="border" variant="primary" />
                            </div>
                        ) : !importHistory || importHistory.length === 0 ? (
                            <div className="text-center py-5 text-muted">
                                <FontAwesomeIcon icon={faHistory} size="2x" className="mb-2 text-secondary" />
                                <div>No past product imports found for this store.</div>
                            </div>
                        ) : (
                            <div className="import-table-container">
                                <Table striped bordered hover size="sm" className="mb-0 fs-small">
                                    <thead className="table-light">
                                        <tr>
                                            <th>ID</th>
                                            <th>File Name</th>
                                            <th>Status</th>
                                            <th>Imported / Total</th>
                                            <th>Failed</th>
                                            <th>Date</th>
                                            <th className="text-center">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {importHistory.map((item) => (
                                            <tr key={item.id}>
                                                <td>#{item.id}</td>
                                                <td className="text-truncate" style={{ maxWidth: '140px' }} title={item.original_filename}>
                                                    {item.original_filename}
                                                </td>
                                                <td>{renderStatusBadge(item.status)}</td>
                                                <td>
                                                    <span className="text-success fw-bold">{item.imported_rows || 0}</span> / {item.total_rows || 0}
                                                </td>
                                                <td>
                                                    {item.failed_rows > 0 ? (
                                                        <span className="badge bg-danger">{item.failed_rows}</span>
                                                    ) : (
                                                        <span className="text-muted">0</span>
                                                    )}
                                                </td>
                                                <td>{item.created_at ? new Date(item.created_at).toLocaleDateString() : '-'}</td>
                                                <td className="text-center">
                                                    <button
                                                        type="button"
                                                        className="btn btn-sm btn-outline-primary py-0 px-2 me-1"
                                                        title="Monitor / View Details"
                                                        onClick={() => {
                                                            setSelectedImportId(item.id);
                                                            dispatch(fetchProductImportStatus(item.id));
                                                            setActiveTab('monitor');
                                                        }}
                                                    >
                                                        Details
                                                    </button>
                                                    {item.failed_rows > 0 && (
                                                        <button
                                                            type="button"
                                                            className="btn btn-sm btn-outline-danger py-0 px-2"
                                                            title="Download Failed Rows CSV"
                                                            onClick={() => handleDownloadErrors(item.id)}
                                                        >
                                                            <FontAwesomeIcon icon={faDownload} />
                                                        </button>
                                                    )}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </Table>
                            </div>
                        )}
                    </div>
                )}
            </Modal.Body>
        </Modal>
    );
};

export default ImportProductFrom;
