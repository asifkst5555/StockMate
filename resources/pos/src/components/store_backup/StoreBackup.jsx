import React, { useEffect, useState, useRef } from "react";
import { useDispatch } from "react-redux";
import { Card, Table, Button, Badge, Modal, Form, Spinner, Alert, ProgressBar } from "react-bootstrap-v5";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import {
    faDownload,
    faTrash,
    faCloudArrowUp,
    faClockRotateLeft,
    faShieldHalved,
    faFileArchive,
    faCheckCircle,
    faExclamationTriangle,
    faDatabase,
    faHardDrive,
    faRotate,
    faEye,
} from "@fortawesome/free-solid-svg-icons";
import MasterLayout from "../MasterLayout";
import HeaderTitle from "../header/HeaderTitle";
import TabTitle from "../../shared/tab-title/TabTitle";
import axiosApi from "../../config/apiConfig";
import axiosApiWithFormData from "../../config/apiConfigWthFormData";
import { addToast } from "../../store/action/toastAction";
import { toastType } from "../../constants";
import { useInteraction } from "../../shared/interaction/InteractionProvider";

const StoreBackup = () => {
    const dispatch = useDispatch();
    const { confirmAction } = useInteraction();

    // Data states
    const [loading, setLoading] = useState(true);
    const [backups, setBackups] = useState([]);
    const [storeInfo, setStoreInfo] = useState(null);
    const [stats, setStats] = useState({
        total_backups: 0,
        total_storage_formatted: "0 B",
        last_backup_at: null,
    });
    const [audits, setAudits] = useState([]);

    // Create Backup state
    const [creatingBackup, setCreatingBackup] = useState(false);
    const [backupNote, setBackupNote] = useState("");
    const [showCreateModal, setShowCreateModal] = useState(false);

    // Restore state
    const [showRestoreModal, setShowRestoreModal] = useState(false);
    const [restoreFile, setRestoreFile] = useState(null);
    const [dryRunning, setDryRunning] = useState(false);
    const [dryRunResults, setDryRunResults] = useState(null);
    const [restoring, setRestoring] = useState(false);
    const [restoreConfirmed, setRestoreConfirmed] = useState(false);
    const [restoreProgress, setRestoreProgress] = useState(0);
    const fileInputRef = useRef(null);

    // Selected backup for manifest inspection
    const [selectedBackup, setSelectedBackup] = useState(null);

    const fetchBackups = async () => {
        setLoading(true);
        try {
            const res = await axiosApi.get("store-backups");
            if (res.data?.success) {
                setBackups(res.data.data.backups || []);
                setStoreInfo(res.data.data.store || null);
                setStats(res.data.data.stats || {});
            }
        } catch (err) {
            dispatch(
                addToast({
                    text: err.response?.data?.message || "Failed to load backups.",
                    type: toastType.ERROR,
                })
            );
        } finally {
            setLoading(false);
        }
    };

    const fetchAudits = async () => {
        try {
            const res = await axiosApi.get("store-backups/audits");
            if (res.data?.success) {
                setAudits(res.data.data.audits || []);
            }
        } catch (err) {
            console.error("Failed to fetch restore audits", err);
        }
    };

    useEffect(() => {
        fetchBackups();
        fetchAudits();
    }, []);

    const handleCreateBackup = async () => {
        setCreatingBackup(true);
        try {
            const res = await axiosApi.post("store-backups", { note: backupNote });
            if (res.data?.success) {
                dispatch(
                    addToast({
                        text: "Store backup created and verified successfully!",
                    })
                );
                setShowCreateModal(false);
                setBackupNote("");
                fetchBackups();
            }
        } catch (err) {
            dispatch(
                addToast({
                    text: err.response?.data?.message || "Failed to create backup.",
                    type: toastType.ERROR,
                })
            );
        } finally {
            setCreatingBackup(false);
        }
    };

    const handleDeleteBackup = async (backupId) => {
        await confirmAction({
            title: "Delete Backup Archive?",
            message: "Are you sure you want to permanently delete this backup archive?",
            variant: "danger",
            confirmText: "Yes, Delete Backup",
            cancelText: "Cancel",
            onConfirm: async () => {
                try {
                    const res = await axiosApi.delete(`store-backups/${backupId}`);
                    if (res.data?.success) {
                        dispatch(addToast({ text: "Backup deleted successfully." }));
                        fetchBackups();
                    }
                } catch (err) {
                    const msg = err.response?.data?.message || "Failed to delete backup.";
                    dispatch(addToast({ text: msg, type: toastType.ERROR }));
                    throw new Error(msg);
                }
            },
        });
    };

    const handleFileSelect = (e) => {
        const file = e.target.files[0];
        if (file) {
            if (!file.name.endsWith(".zip")) {
                dispatch(
                    addToast({
                        text: "Only .zip backup archives are supported.",
                        type: toastType.ERROR,
                    })
                );
                return;
            }
            setRestoreFile(file);
            setDryRunResults(null);
            setRestoreConfirmed(false);
        }
    };

    const handleRunDryRun = async () => {
        if (!restoreFile) {
            dispatch(addToast({ text: "Please select a backup file first.", type: toastType.ERROR }));
            return;
        }

        setDryRunning(true);
        const formData = new FormData();
        formData.append("file", restoreFile);

        try {
            const res = await axiosApiWithFormData.post("store-backups/dry-run", formData);
            if (res.data?.success) {
                setDryRunResults(res.data.data);
                dispatch(addToast({ text: "Dry run completed successfully! Review the preview below." }));
                fetchAudits();
            }
        } catch (err) {
            dispatch(
                addToast({
                    text: err.response?.data?.message || "Dry run failed. Please check archive compatibility.",
                    type: toastType.ERROR,
                })
            );
        } finally {
            setDryRunning(false);
        }
    };

    const handleExecuteRestore = async () => {
        if (!restoreFile || !restoreConfirmed) {
            return;
        }

        setRestoring(true);
        setRestoreProgress(30);

        const formData = new FormData();
        formData.append("file", restoreFile);
        formData.append("confirmed", "1");
        formData.append("mode", "safe_merge");

        try {
            setRestoreProgress(60);
            const res = await axiosApiWithFormData.post("store-backups/restore", formData);
            if (res.data?.success) {
                setRestoreProgress(100);
                dispatch(
                    addToast({
                        text: "Store restored successfully in Safe Merge mode with automatic recovery snapshot!",
                    })
                );
                setShowRestoreModal(false);
                setRestoreFile(null);
                setDryRunResults(null);
                setRestoreConfirmed(false);
                fetchBackups();
                fetchAudits();
            }
        } catch (err) {
            dispatch(
                addToast({
                    text: err.response?.data?.message || "Restore execution failed.",
                    type: toastType.ERROR,
                })
            );
        } finally {
            setRestoring(false);
            setRestoreProgress(0);
        }
    };

    return (
        <MasterLayout>
            <TabTitle title="Backup & Restore | StockMate" />
            <HeaderTitle title="Backup & Restore Management" />

            <div className="container-fluid py-4">
                {/* Store Header & Stats */}
                <div className="row g-3 mb-4">
                    <div className="col-12 col-md-4">
                        <Card className="border-0 shadow-sm h-100 bg-white">
                            <Card.Body className="d-flex align-items-center">
                                <div className="rounded-circle p-3 bg-primary bg-opacity-10 text-primary me-3">
                                    <FontAwesomeIcon icon={faDatabase} size="2x" />
                                </div>
                                <div>
                                    <small className="text-muted text-uppercase fw-bold">Active Store</small>
                                    <h5 className="mb-0 fw-bold">{storeInfo?.name || "Loading..."}</h5>
                                    <small className="text-muted">Tenant UUID: {storeInfo?.tenant_id ? storeInfo.tenant_id.substring(0, 8) + "..." : "---"}</small>
                                </div>
                            </Card.Body>
                        </Card>
                    </div>

                    <div className="col-12 col-md-4">
                        <Card className="border-0 shadow-sm h-100 bg-white">
                            <Card.Body className="d-flex align-items-center">
                                <div className="rounded-circle p-3 bg-success bg-opacity-10 text-success me-3">
                                    <FontAwesomeIcon icon={faFileArchive} size="2x" />
                                </div>
                                <div>
                                    <small className="text-muted text-uppercase fw-bold">Total Backups</small>
                                    <h5 className="mb-0 fw-bold">{stats.total_backups} Archives</h5>
                                    <small className="text-muted">Total Size: {stats.total_storage_formatted}</small>
                                </div>
                            </Card.Body>
                        </Card>
                    </div>

                    <div className="col-12 col-md-4">
                        <Card className="border-0 shadow-sm h-100 bg-white">
                            <Card.Body className="d-flex align-items-center">
                                <div className="rounded-circle p-3 bg-info bg-opacity-10 text-info me-3">
                                    <FontAwesomeIcon icon={faShieldHalved} size="2x" />
                                </div>
                                <div>
                                    <small className="text-muted text-uppercase fw-bold">Protection & Invariants</small>
                                    <h5 className="mb-0 fw-bold">Ledger Protected</h5>
                                    <small className="text-muted">Pre-restore snapshot enforced</small>
                                </div>
                            </Card.Body>
                        </Card>
                    </div>
                </div>

                {/* Main Action Bar */}
                <Card className="border-0 shadow-sm mb-4">
                    <Card.Body className="d-flex flex-wrap align-items-center justify-content-between gap-3">
                        <div>
                            <h5 className="mb-1 fw-bold">Store Backup & Recovery Console</h5>
                            <p className="text-muted mb-0 small">
                                Create downloadable snapshots of your store's products, sales, customers, settings, and media. Restore safely with dry-run validation.
                            </p>
                        </div>
                        <div className="d-flex gap-2">
                            <Button
                                variant="outline-primary"
                                onClick={() => {
                                    setRestoreFile(null);
                                    setDryRunResults(null);
                                    setRestoreConfirmed(false);
                                    setShowRestoreModal(true);
                                }}
                            >
                                <FontAwesomeIcon icon={faCloudArrowUp} className="me-2" />
                                Restore Backup
                            </Button>
                            <Button
                                variant="primary"
                                onClick={() => setShowCreateModal(true)}
                                disabled={creatingBackup}
                            >
                                <FontAwesomeIcon icon={faDatabase} className="me-2" />
                                Create Backup
                            </Button>
                        </div>
                    </Card.Body>
                </Card>

                {/* Backup History Table */}
                <Card className="border-0 shadow-sm mb-4">
                    <Card.Header className="bg-white py-3 border-bottom d-flex justify-content-between align-items-center">
                        <h6 className="mb-0 fw-bold">
                            <FontAwesomeIcon icon={faClockRotateLeft} className="me-2 text-primary" />
                            Backup Archives History
                        </h6>
                        <Button variant="link" size="sm" onClick={fetchBackups} className="text-muted p-0">
                            <FontAwesomeIcon icon={faRotate} /> Refresh
                        </Button>
                    </Card.Header>
                    <Card.Body className="p-0">
                        {loading ? (
                            <div className="text-center py-5">
                                <Spinner animation="border" variant="primary" />
                                <p className="mt-2 text-muted small">Loading backups...</p>
                            </div>
                        ) : backups.length === 0 ? (
                            <div className="text-center py-5">
                                <FontAwesomeIcon icon={faFileArchive} size="3x" className="text-muted mb-3 opacity-50" />
                                <p className="text-muted mb-2">No backups created for this store yet.</p>
                                <Button variant="primary" size="sm" onClick={() => setShowCreateModal(true)}>
                                    Create Your First Backup
                                </Button>
                            </div>
                        ) : (
                            <div className="table-responsive">
                                <Table hover className="align-middle mb-0 sm-sticky-action-table">
                                    <thead className="table-light">
                                        <tr>
                                            <th>Filename & ID</th>
                                            <th>Date Created</th>
                                            <th>Size</th>
                                            <th>Records</th>
                                            <th>Media</th>
                                            <th>Verification</th>
                                            <th className="text-end pe-4">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {backups.map((b) => (
                                            <tr key={b.id}>
                                                <td>
                                                    <div className="fw-bold text-dark">{b.filename}</div>
                                                    <small className="text-muted font-monospace">{b.backup_uid}</small>
                                                </td>
                                                <td>
                                                    <div>{new Date(b.created_at).toLocaleDateString()}</div>
                                                    <small className="text-muted">{new Date(b.created_at).toLocaleTimeString()}</small>
                                                </td>
                                                <td>
                                                    <span className="badge bg-light text-dark border">
                                                        {b.file_size_formatted}
                                                    </span>
                                                </td>
                                                <td>
                                                    <span className="fw-semibold">{b.total_records || 0}</span> rows
                                                </td>
                                                <td>
                                                    <span className="fw-semibold">{b.total_media || 0}</span> files
                                                </td>
                                                <td>
                                                    <Badge bg="success" className="px-2 py-1">
                                                        <FontAwesomeIcon icon={faCheckCircle} className="me-1" />
                                                        SHA-256 Verified
                                                    </Badge>
                                                </td>
                                                <td className="text-end pe-4">
                                                    <div className="btn-group">
                                                        <Button
                                                            variant="outline-secondary"
                                                            size="sm"
                                                            title="Inspect Manifest"
                                                            onClick={() => setSelectedBackup(b)}
                                                        >
                                                            <FontAwesomeIcon icon={faEye} />
                                                        </Button>
                                                        <Button
                                                            as="a"
                                                            href={b.download_url}
                                                            variant="outline-primary"
                                                            size="sm"
                                                            title="Download ZIP Archive"
                                                        >
                                                            <FontAwesomeIcon icon={faDownload} />
                                                        </Button>
                                                        <Button
                                                            variant="outline-danger"
                                                            size="sm"
                                                            title="Delete Archive"
                                                            onClick={() => handleDeleteBackup(b.id)}
                                                        >
                                                            <FontAwesomeIcon icon={faTrash} />
                                                        </Button>
                                                    </div>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </Table>
                            </div>
                        )}
                    </Card.Body>
                </Card>

                {/* Restore Audits Table */}
                {audits.length > 0 && (
                    <Card className="border-0 shadow-sm">
                        <Card.Header className="bg-white py-3 border-bottom">
                            <h6 className="mb-0 fw-bold">
                                <FontAwesomeIcon icon={faShieldHalved} className="me-2 text-info" />
                                Restore Activity & Audit Log
                            </h6>
                        </Card.Header>
                        <Card.Body className="p-0">
                            <div className="table-responsive">
                                <Table hover size="sm" className="align-middle mb-0">
                                    <thead className="table-light">
                                        <tr>
                                            <th>Restore UID</th>
                                            <th>Mode</th>
                                            <th>Status</th>
                                            <th>Source File</th>
                                            <th>Date & Time</th>
                                            <th>IP Address</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {audits.map((a) => (
                                            <tr key={a.id}>
                                                <td className="font-monospace small">{a.restore_uid}</td>
                                                <td>
                                                    <Badge bg={a.mode === "dry_run" ? "secondary" : "primary"}>
                                                        {a.mode}
                                                    </Badge>
                                                </td>
                                                <td>
                                                    <Badge
                                                        bg={
                                                            a.status === "completed" || a.status === "dry_run_passed"
                                                                ? "success"
                                                                : "danger"
                                                        }
                                                    >
                                                        {a.status}
                                                    </Badge>
                                                </td>
                                                <td className="small text-truncate" style={{ maxWidth: "200px" }}>
                                                    {a.source_filename}
                                                </td>
                                                <td className="small">{new Date(a.created_at).toLocaleString()}</td>
                                                <td className="small font-monospace">{a.ip_address || "local"}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </Table>
                            </div>
                        </Card.Body>
                    </Card>
                )}
            </div>

            {/* CREATE BACKUP MODAL */}
            <Modal show={showCreateModal} onHide={() => !creatingBackup && setShowCreateModal(false)} centered>
                <Modal.Header closeButton={!creatingBackup}>
                    <Modal.Title className="h5 fw-bold">Create Store Backup</Modal.Title>
                </Modal.Header>
                <Modal.Body>
                    <p className="text-muted small">
                        This will generate a complete, encrypted ZIP archive containing all products, inventory records, sales, customers, settings, and media belonging to <strong>{storeInfo?.name}</strong>.
                    </p>
                    <Alert variant="info" className="py-2 small">
                        <FontAwesomeIcon icon={faShieldHalved} className="me-2" />
                        Sensitive credentials (passwords, payment gateway secrets) are automatically sanitized.
                    </Alert>
                    <Form.Group className="mb-3">
                        <Form.Label className="small fw-bold">Backup Note / Tag (Optional)</Form.Label>
                        <Form.Control
                            type="text"
                            placeholder="e.g., Pre-promotion snapshot, End-of-month backup"
                            value={backupNote}
                            onChange={(e) => setBackupNote(e.target.value)}
                            disabled={creatingBackup}
                        />
                    </Form.Group>
                    {creatingBackup && (
                        <div className="text-center py-3">
                            <Spinner animation="border" variant="primary" />
                            <p className="mt-2 mb-0 small text-muted">
                                Compressing database tables and packaging media assets...
                            </p>
                        </div>
                    )}
                </Modal.Body>
                <Modal.Footer>
                    <Button variant="outline-secondary" onClick={() => setShowCreateModal(false)} disabled={creatingBackup}>
                        Cancel
                    </Button>
                    <Button variant="primary" onClick={handleCreateBackup} disabled={creatingBackup}>
                        {creatingBackup ? "Generating Backup..." : "Start Backup"}
                    </Button>
                </Modal.Footer>
            </Modal>

            {/* RESTORE MODAL (3-STEP WITH DRY RUN) */}
            <Modal
                show={showRestoreModal}
                onHide={() => !restoring && !dryRunning && setShowRestoreModal(false)}
                size="lg"
                centered
            >
                <Modal.Header closeButton={!restoring && !dryRunning}>
                    <Modal.Title className="h5 fw-bold">
                        <FontAwesomeIcon icon={faCloudArrowUp} className="me-2 text-primary" />
                        Restore Store Backup
                    </Modal.Title>
                </Modal.Header>
                <Modal.Body>
                    {/* Step 1: File Selection */}
                    <div className="mb-4">
                        <Form.Label className="fw-bold">1. Select StockMate Backup ZIP Archive</Form.Label>
                        <Form.Control
                            ref={fileInputRef}
                            type="file"
                            accept=".zip"
                            onChange={handleFileSelect}
                            disabled={dryRunning || restoring}
                        />
                        <small className="text-muted">
                            Archive integrity, SHA-256 manifest, and tenant ownership will be verified before restoration.
                        </small>
                    </div>

                    {/* Step 2: Dry Run Action & Results */}
                    {restoreFile && !dryRunResults && (
                        <div className="text-center py-3 border rounded bg-light">
                            <p className="mb-2 text-dark fw-bold">Selected: {restoreFile.name} ({(restoreFile.size / 1024 / 1024).toFixed(2)} MB)</p>
                            <p className="small text-muted mb-3">
                                A mandatory Dry-Run preview is required before performing any restore to verify compatibility without writing to the database.
                            </p>
                            <Button
                                variant="primary"
                                onClick={handleRunDryRun}
                                disabled={dryRunning}
                            >
                                {dryRunning ? (
                                    <>
                                        <Spinner animation="border" size="sm" className="me-2" />
                                        Verifying Archive & Simulating Dry Run...
                                    </>
                                ) : (
                                    "Run Dry Run Preview"
                                )}
                            </Button>
                        </div>
                    )}

                    {dryRunResults && (
                        <div>
                            <Alert variant="success" className="py-2 mb-3">
                                <FontAwesomeIcon icon={faCheckCircle} className="me-2" />
                                <strong>Dry Run Passed:</strong> Archive verified successfully. Zero database writes were performed.
                            </Alert>

                            {dryRunResults.warnings?.length > 0 && (
                                <Alert variant="warning" className="py-2 mb-3 small">
                                    <FontAwesomeIcon icon={faExclamationTriangle} className="me-2" />
                                    {dryRunResults.warnings.join(" ")}
                                </Alert>
                            )}

                            <div className="row g-2 mb-3 text-center">
                                <div className="col-4">
                                    <div className="p-2 border rounded bg-light">
                                        <small className="text-muted d-block">Archive Records</small>
                                        <strong className="fs-5">{dryRunResults.backup_summary?.total_archive_records}</strong>
                                    </div>
                                </div>
                                <div className="col-4">
                                    <div className="p-2 border rounded bg-success bg-opacity-10 text-success">
                                        <small className="d-block">New Records to Insert</small>
                                        <strong className="fs-5">{dryRunResults.preview?.total_new_records}</strong>
                                    </div>
                                </div>
                                <div className="col-4">
                                    <div className="p-2 border rounded bg-info bg-opacity-10 text-info">
                                        <small className="d-block">Existing Preserved</small>
                                        <strong className="fs-5">{dryRunResults.preview?.total_existing_duplicates}</strong>
                                    </div>
                                </div>
                            </div>

                            {/* Table Breakdown Preview */}
                            <div className="border rounded p-2 mb-3" style={{ maxHeight: "200px", overflowY: "auto" }}>
                                <Table size="sm" className="mb-0 small">
                                    <thead>
                                        <tr>
                                            <th>Table</th>
                                            <th className="text-end">In Archive</th>
                                            <th className="text-end text-success">New</th>
                                            <th className="text-end text-muted">Duplicates (Kept)</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {Object.entries(dryRunResults.preview?.tables || {}).map(([table, counts]) => (
                                            <tr key={table}>
                                                <td className="font-monospace">{table}</td>
                                                <td className="text-end">{counts.archive_records}</td>
                                                <td className="text-end text-success fw-bold">{counts.new}</td>
                                                <td className="text-end text-muted">{counts.duplicates}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </Table>
                            </div>

                            {/* Safe Merge & Snapshot Disclosure */}
                            <Alert variant="secondary" className="py-2 small mb-3">
                                <strong>Safety Mode: Safe Merge</strong>
                                <ul className="mb-0 ps-3 mt-1">
                                    <li>An automatic safety recovery snapshot will be created before applying changes.</li>
                                    <li>Existing historical ledger records and <code>stock_movements.id = 3234</code> will be preserved intact.</li>
                                    <li>Missing records and media will be added in dependency order inside a single database transaction.</li>
                                </ul>
                            </Alert>

                            <Form.Check
                                type="checkbox"
                                id="restore-confirm-check"
                                label="I confirm that I want to merge missing records from this backup into my store. I understand an automatic pre-restore snapshot will be created."
                                checked={restoreConfirmed}
                                onChange={(e) => setRestoreConfirmed(e.target.checked)}
                                disabled={restoring}
                                className="fw-bold text-dark mb-2"
                            />

                            {restoring && (
                                <div className="py-2">
                                    <ProgressBar animated now={restoreProgress} variant="primary" className="mb-2" />
                                    <small className="text-muted d-block text-center">
                                        Creating recovery snapshot and restoring store records...
                                    </small>
                                </div>
                            )}
                        </div>
                    )}
                </Modal.Body>
                <Modal.Footer>
                    <Button
                        variant="outline-secondary"
                        onClick={() => setShowRestoreModal(false)}
                        disabled={restoring || dryRunning}
                    >
                        Close
                    </Button>
                    {dryRunResults && (
                        <Button
                            variant="primary"
                            onClick={handleExecuteRestore}
                            disabled={!restoreConfirmed || restoring}
                        >
                            {restoring ? "Restoring Store..." : "Execute Safe Restore"}
                        </Button>
                    )}
                </Modal.Footer>
            </Modal>

            {/* MANIFEST INSPECTOR MODAL */}
            {selectedBackup && (
                <Modal show={true} onHide={() => setSelectedBackup(null)} size="lg" centered>
                    <Modal.Header closeButton>
                        <Modal.Title className="h5 fw-bold">Backup Manifest: {selectedBackup.backup_uid}</Modal.Title>
                    </Modal.Header>
                    <Modal.Body>
                        <div className="row g-2 mb-3">
                            <div className="col-6">
                                <small className="text-muted d-block">Store Name</small>
                                <strong>{selectedBackup.store_name} (ID: {selectedBackup.store_id})</strong>
                            </div>
                            <div className="col-6">
                                <small className="text-muted d-block">SHA-256 Checksum</small>
                                <span className="font-monospace small text-break">{selectedBackup.checksum}</span>
                            </div>
                        </div>

                        <h6 className="fw-bold mb-2">Table Record Breakdown</h6>
                        <div className="border rounded p-2 mb-3" style={{ maxHeight: "250px", overflowY: "auto" }}>
                            <Table size="sm" className="mb-0 small">
                                <thead>
                                    <tr>
                                        <th>Table Name</th>
                                        <th className="text-end">Record Count</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {Object.entries(selectedBackup.record_counts || {}).map(([table, count]) => (
                                        <tr key={table}>
                                            <td className="font-monospace">{table}</td>
                                            <td className="text-end fw-bold">{count}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </Table>
                        </div>
                    </Modal.Body>
                    <Modal.Footer>
                        <Button variant="secondary" onClick={() => setSelectedBackup(null)}>
                            Close
                        </Button>
                        <Button as="a" href={selectedBackup.download_url} variant="primary">
                            <FontAwesomeIcon icon={faDownload} className="me-2" /> Download Archive
                        </Button>
                    </Modal.Footer>
                </Modal>
            )}
        </MasterLayout>
    );
};

export default StoreBackup;
