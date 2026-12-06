import React, { useEffect, useState } from "react";
import { useDispatch, useSelector } from "react-redux";
import { Alert, Badge, Button, Card, Form, ProgressBar, Spinner, Table } from "react-bootstrap-v5";
import MasterLayout from "../MasterLayout";
import HeaderTitle from "../header/HeaderTitle";
import apiBaseURL from "../../config/apiConfig";
import { addToast } from "../../store/action/toastAction";
import { toastType } from "../../constants";
import { downloadAuthorizedBlob, extractApiError, resolveActiveStoreId } from "./importExportApi";
import ThemedSelect from "../../shared/select/ThemedSelect";

const ImportWizardPage = () => {
    const dispatch = useDispatch();
    const stores = useSelector((state) => state.stores);
    const storeId = resolveActiveStoreId(stores);

    const [modules, setModules] = useState({});
    const [selectedModule, setSelectedModule] = useState("products");
    const [mode, setMode] = useState("operational");
    const [duplicateStrategy, setDuplicateStrategy] = useState("skip");
    const [file, setFile] = useState(null);
    const [mapping, setMapping] = useState({});
    const [currentJob, setCurrentJob] = useState(null);
    const [previewData, setPreviewData] = useState(null);
    const [reconcileData, setReconcileData] = useState(null);
    const [history, setHistory] = useState([]);
    const [loading, setLoading] = useState(false);
    const [errorMsg, setErrorMsg] = useState("");

    const loadModulesAndHistory = async () => {
        if (!storeId) return;
        try {
            const [modRes, histRes] = await Promise.all([
                apiBaseURL.get("import-jobs/modules"),
                apiBaseURL.get(`import-jobs?store_id=${storeId}`),
            ]);
            const modMap = modRes?.data?.data || {};
            setModules(modMap);
            const keys = Object.keys(modMap);
            if (keys.length > 0 && !modMap[selectedModule]) {
                setSelectedModule(keys[0]);
            }
            setHistory(histRes?.data?.data || []);
        } catch (err) {
            setErrorMsg(extractApiError(err, "Failed to load import modules."));
        }
    };

    useEffect(() => {
        loadModulesAndHistory();
    }, [storeId]);

    const activeModuleDef = modules[selectedModule] || {};
    const supportedModes = activeModuleDef.supported_modes || ["operational"];
    const duplicateStrategies = activeModuleDef.duplicate_strategies || ["skip"];

    useEffect(() => {
        if (supportedModes.length > 0 && !supportedModes.includes(mode)) {
            setMode(supportedModes[0]);
        }
        if (duplicateStrategies.length > 0 && !duplicateStrategies.includes(duplicateStrategy)) {
            setDuplicateStrategy(duplicateStrategies[0]);
        }
    }, [selectedModule, modules]);

    const handleUploadAndPreview = async (e) => {
        e.preventDefault();
        if (!storeId || !file) {
            setErrorMsg("Please select an active store and a CSV/XLSX file.");
            return;
        }
        setLoading(true);
        setErrorMsg("");
        setPreviewData(null);
        setReconcileData(null);

        try {
            const formData = new FormData();
            formData.append("store_id", storeId);
            formData.append("module", selectedModule);
            formData.append("mode", mode);
            formData.append("duplicate_strategy", duplicateStrategy);
            formData.append("file", file);

            const createRes = await apiBaseURL.post("import-jobs", formData, {
                headers: { "Content-Type": "multipart/form-data" },
            });
            const job = createRes?.data?.data;
            setCurrentJob(job);

            const prevRes = await apiBaseURL.post(`import-jobs/${job.id}/preview`, { mapping });
            setPreviewData(prevRes?.data?.data);
            dispatch(addToast({ text: "Dry-run preview generated.", type: toastType.SUCCESS }));
            loadModulesAndHistory();
        } catch (err) {
            setErrorMsg(extractApiError(err, "Failed to upload or preview file."));
        } finally {
            setLoading(false);
        }
    };

    const handleApplyMappingAndRePreview = async () => {
        if (!currentJob) return;
        setLoading(true);
        setErrorMsg("");
        try {
            const prevRes = await apiBaseURL.post(`import-jobs/${currentJob.id}/preview`, { mapping });
            setPreviewData(prevRes?.data?.data);
            dispatch(addToast({ text: "Column mapping applied to preview.", type: toastType.SUCCESS }));
        } catch (err) {
            setErrorMsg(extractApiError(err, "Failed to re-run preview."));
        } finally {
            setLoading(false);
        }
    };

    const handleConfirmProcess = async () => {
        if (!currentJob) return;
        setLoading(true);
        setErrorMsg("");
        try {
            const res = await apiBaseURL.post(`import-jobs/${currentJob.id}/process`, { queue: false });
            setCurrentJob(res?.data?.data);
            dispatch(addToast({ text: "Import processing completed.", type: toastType.SUCCESS }));
            loadModulesAndHistory();
        } catch (err) {
            setErrorMsg(extractApiError(err, "Import execution failed."));
        } finally {
            setLoading(false);
        }
    };

    const handleReconcile = async (jobId) => {
        setLoading(true);
        setErrorMsg("");
        try {
            const res = await apiBaseURL.get(`import-jobs/${jobId}/reconcile`);
            setReconcileData(res?.data?.data);
        } catch (err) {
            setErrorMsg(extractApiError(err, "Failed to load reconciliation."));
        } finally {
            setLoading(false);
        }
    };

    const handleRollback = async (jobId) => {
        setLoading(true);
        setErrorMsg("");
        try {
            const res = await apiBaseURL.post(`import-jobs/${jobId}/rollback`);
            dispatch(addToast({ text: `Import #${jobId} rolled back safely.`, type: toastType.SUCCESS }));
            if (currentJob?.id === jobId) {
                setCurrentJob({ ...currentJob, status: res?.data?.data?.status || "rolled_back" });
            }
            loadModulesAndHistory();
        } catch (err) {
            setErrorMsg(extractApiError(err, "Rollback blocked or failed."));
        } finally {
            setLoading(false);
        }
    };

    const progressPct = currentJob && currentJob.total_rows > 0
        ? Math.round((currentJob.processed_rows / currentJob.total_rows) * 100)
        : 0;

    return (
        <MasterLayout>
            <HeaderTitle title="Data Import Wizard" to="/user/products" />
            <div className="container-fluid py-3">
                {errorMsg && <Alert variant="danger">{errorMsg}</Alert>}

                <Card className="mb-4 shadow-sm">
                    <Card.Header className="bg-white fw-bold">1. Upload & Configure Import</Card.Header>
                    <Card.Body>
                        <Form onSubmit={handleUploadAndPreview}>
                            <div className="row g-3">
                                <div className="col-md-3">
                                    <Form.Label>Module</Form.Label>
                                    <ThemedSelect
                                        value={selectedModule}
                                        onChange={(val) => setSelectedModule(val)}
                                        options={Object.entries(modules).map(([key, def]) => ({
                                            value: key,
                                            label: def.label,
                                        }))}
                                    />
                                </div>
                                <div className="col-md-3">
                                    <Form.Label>Import Mode</Form.Label>
                                    <ThemedSelect
                                        value={mode}
                                        onChange={(val) => setMode(val)}
                                        options={supportedModes.map((m) => ({
                                            value: m,
                                            label: m.replace(/_/g, " ").toUpperCase(),
                                        }))}
                                    />
                                </div>
                                <div className="col-md-3">
                                    <Form.Label>Duplicate Handling</Form.Label>
                                    <ThemedSelect
                                        value={duplicateStrategy}
                                        onChange={(val) => setDuplicateStrategy(val)}
                                        options={duplicateStrategies.map((s) => ({
                                            value: s,
                                            label: s.replace(/_/g, " "),
                                        }))}
                                    />
                                </div>
                                <div className="col-md-3">
                                    <Form.Label>CSV / XLSX File</Form.Label>
                                    <Form.Control type="file" accept=".csv,.txt,.xlsx,.xls" onChange={(e) => setFile(e.target.files?.[0] || null)} />
                                </div>
                            </div>
                            <div className="mt-3">
                                <Button type="submit" variant="primary" disabled={loading || !file}>
                                    {loading ? <Spinner animation="border" size="sm" className="me-2" /> : null}
                                    Upload & Preview
                                </Button>
                            </div>
                        </Form>
                    </Card.Body>
                </Card>

                {previewData && (
                    <Card className="mb-4 shadow-sm">
                        <Card.Header className="bg-white d-flex justify-content-between align-items-center">
                            <span className="fw-bold">
                                2. Header Mapping & Dry-Run Preview (Skipped Blank Rows: {previewData.skipped_blank_rows})
                            </span>
                            <div className="d-flex gap-2">
                                <Button size="sm" variant="outline-secondary" onClick={handleApplyMappingAndRePreview} disabled={loading}>
                                    Re-Preview with Mapping
                                </Button>
                                <Button size="sm" variant="success" onClick={handleConfirmProcess} disabled={loading}>
                                    Confirm & Run Import
                                </Button>
                            </div>
                        </Card.Header>
                        <Card.Body>
                            <div className="row g-2 mb-3">
                                {(previewData.headers || []).map((hdr) => (
                                    <div className="col-md-3" key={hdr}>
                                        <Form.Label className="fs-small text-muted mb-1">Source: {hdr}</Form.Label>
                                        <Form.Control
                                            size="sm"
                                            placeholder={`Map ${hdr} -> target`}
                                            value={mapping[hdr] || ""}
                                            onChange={(e) => setMapping({ ...mapping, [hdr]: e.target.value })}
                                        />
                                    </div>
                                ))}
                            </div>
                            <Table responsive bordered size="sm">
                                <thead>
                                    <tr>
                                        <th>Row</th>
                                        <th>Status</th>
                                        <th>Data</th>
                                        <th>Validation Error</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {(previewData.preview_rows || []).map((r) => (
                                        <tr key={r.row_number}>
                                            <td>{r.row_number}</td>
                                            <td>
                                                <Badge bg={r.valid ? "success" : "danger"}>
                                                    {r.valid ? "Valid" : "Invalid"}
                                                </Badge>
                                            </td>
                                            <td className="fs-small">{JSON.stringify(r.data)}</td>
                                            <td className="text-danger fs-small">{r.error || "—"}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </Table>
                        </Card.Body>
                    </Card>
                )}

                {currentJob && (
                    <Card className="mb-4 shadow-sm">
                        <Card.Header className="bg-white fw-bold">
                            3. Job Progress — #{currentJob.id} ({currentJob.module})
                        </Card.Header>
                        <Card.Body>
                            <ProgressBar now={progressPct} label={`${progressPct}%`} className="mb-2" />
                            <div className="d-flex flex-wrap gap-3 align-items-center">
                                <span>Status: <Badge bg="info">{currentJob.status}</Badge></span>
                                <span>Total: {currentJob.total_rows}</span>
                                <span className="text-success">Success: {currentJob.successful_rows}</span>
                                <span className="text-danger">Failed: {currentJob.failed_rows}</span>
                                {currentJob.failed_rows > 0 && (
                                    <Button
                                        size="sm"
                                        variant="outline-danger"
                                        onClick={() => downloadAuthorizedBlob(`import-jobs/${currentJob.id}/failed-csv`, `import_${currentJob.id}_failed.csv`)}
                                    >
                                        Download Failed Rows CSV
                                    </Button>
                                )}
                                <Button size="sm" variant="outline-primary" onClick={() => handleReconcile(currentJob.id)}>
                                    Reconcile
                                </Button>
                                {currentJob.status !== "rolled_back" && (
                                    <Button size="sm" variant="outline-warning" onClick={() => handleRollback(currentJob.id)}>
                                        Controlled Rollback
                                    </Button>
                                )}
                            </div>
                            {reconcileData && (
                                <Alert variant="light" className="mt-3 border">
                                    <strong>Reconciliation Summary (Job #{reconcileData.import_job_id}):</strong>{" "}
                                    {JSON.stringify(reconcileData.metrics)}
                                </Alert>
                            )}
                        </Card.Body>
                    </Card>
                )}

                <Card className="shadow-sm">
                    <Card.Header className="bg-white fw-bold">Store Import History</Card.Header>
                    <Card.Body>
                        {history.length === 0 ? (
                            <p className="text-muted mb-0">No import jobs recorded for this store yet.</p>
                        ) : (
                            <Table responsive hover size="sm">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Module</th>
                                        <th>Mode</th>
                                        <th>Status</th>
                                        <th>Rows (OK / Fail)</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {history.map((item) => (
                                        <tr key={item.id}>
                                            <td>#{item.id}</td>
                                            <td>{item.module}</td>
                                            <td>{item.mode}</td>
                                            <td><Badge bg="secondary">{item.status}</Badge></td>
                                            <td>{item.successful_rows} / {item.failed_rows}</td>
                                            <td className="d-flex gap-2">
                                                <Button size="sm" variant="outline-primary" onClick={() => handleReconcile(item.id)}>
                                                    Reconcile
                                                </Button>
                                                {item.failed_rows > 0 && (
                                                    <Button
                                                        size="sm"
                                                        variant="outline-danger"
                                                        onClick={() => downloadAuthorizedBlob(`import-jobs/${item.id}/failed-csv`, `import_${item.id}_failed.csv`)}
                                                    >
                                                        Failed CSV
                                                    </Button>
                                                )}
                                                {item.status !== "rolled_back" && (
                                                    <Button size="sm" variant="outline-warning" onClick={() => handleRollback(item.id)}>
                                                        Rollback
                                                    </Button>
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </Table>
                        )}
                    </Card.Body>
                </Card>
            </div>
        </MasterLayout>
    );
};

export default ImportWizardPage;
