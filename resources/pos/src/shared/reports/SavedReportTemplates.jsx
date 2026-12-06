import React, { useEffect, useState } from "react";
import { Button } from "react-bootstrap-v5";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import { faBookmark, faRotateLeft, faTrash } from "@fortawesome/free-solid-svg-icons";
import apiConfig from "../../config/apiConfig";
import ThemedSelect from "../select/ThemedSelect";

/**
 * Tenant-isolated Saved Report Templates selector, saver, and reset control.
 */
const SavedReportTemplates = ({
    module,
    currentConfig,
    onApplyTemplate,
    onResetDefault,
    templatesEndpoint = "reports/templates",
}) => {
    const [templates, setTemplates] = useState([]);
    const [selectedTemplateId, setSelectedTemplateId] = useState("");
    const [newName, setNewName] = useState("");
    const [saving, setSaving] = useState(false);

    const loadTemplates = async () => {
        try {
            const res = await apiConfig.get(`${templatesEndpoint}?module=${encodeURIComponent(module)}`);
            const rows = Array.isArray(res?.data?.data) ? res.data.data : [];
            setTemplates(rows);
        } catch (_) {
            setTemplates([]);
        }
    };

    useEffect(() => {
        if (module) {
            loadTemplates();
        }
    }, [module]);

    const handleSelect = (val) => {
        setSelectedTemplateId(val || "");
        const found = templates.find((t) => String(t.id) === String(val));
        if (found?.config_json) {
            onApplyTemplate(found.config_json);
        }
    };

    const handleSave = async () => {
        const trimmed = newName.trim();
        if (!trimmed) return;
        setSaving(true);
        try {
            const res = await apiConfig.post(templatesEndpoint, {
                module,
                name: trimmed,
                config_json: currentConfig,
                visibility: "private",
            });
            const created = res?.data?.data;
            if (created) {
                setTemplates((prev) => [created, ...prev]);
                setSelectedTemplateId(String(created.id));
                setNewName("");
            }
        } finally {
            setSaving(false);
        }
    };

    const handleDelete = async () => {
        if (!selectedTemplateId) return;
        await apiConfig.delete(`${templatesEndpoint}/${selectedTemplateId}`);
        setTemplates((prev) => prev.filter((t) => String(t.id) !== String(selectedTemplateId)));
        setSelectedTemplateId("");
    };

    return (
        <div className="border-top pt-2 mt-2" data-testid="saved-report-templates">
            <div className="row g-2 align-items-end">
                <div className="col-md-4">
                    <label className="form-label small text-muted mb-1">Saved Templates</label>
                    <ThemedSelect
                        size="sm"
                        value={selectedTemplateId}
                        options={[
                            { value: "", label: "Default Configuration" },
                            ...templates.map((t) => ({ value: String(t.id), label: t.name })),
                        ]}
                        isSearchable={false}
                        onChange={handleSelect}
                    />
                </div>
                <div className="col-md-4">
                    <label className="form-label small text-muted mb-1" htmlFor="save-template-name">
                        Save Current As
                    </label>
                    <div className="input-group input-group-sm">
                        <input
                            id="save-template-name"
                            type="text"
                            className="form-control"
                            placeholder="Template name..."
                            value={newName}
                            onChange={(e) => setNewName(e.target.value)}
                        />
                        <Button
                            size="sm"
                            variant="primary"
                            disabled={saving || !newName.trim()}
                            onClick={handleSave}
                        >
                            <FontAwesomeIcon icon={faBookmark} className="me-1" />
                            Save Template
                        </Button>
                    </div>
                </div>
                <div className="col-md-4 d-flex gap-2 justify-content-md-end">
                    {selectedTemplateId && (
                        <Button size="sm" variant="outline-danger" onClick={handleDelete}>
                            <FontAwesomeIcon icon={faTrash} className="me-1" />
                            Delete
                        </Button>
                    )}
                    <Button size="sm" variant="outline-secondary" onClick={() => {
                        setSelectedTemplateId("");
                        onResetDefault();
                    }}>
                        <FontAwesomeIcon icon={faRotateLeft} className="me-1" />
                        Reset Default
                    </Button>
                </div>
            </div>
        </div>
    );
};

export default SavedReportTemplates;
