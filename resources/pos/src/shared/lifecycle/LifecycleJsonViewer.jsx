import React, { useMemo, useState } from "react";
import { Badge } from "react-bootstrap-v5";

const LifecycleJsonViewer = ({
    title,
    data,
    defaultExpanded = true,
    emptyText = "No snapshot data recorded.",
}) => {
    const [expanded, setExpanded] = useState(defaultExpanded);

    const hasData = useMemo(() => {
        if (data === null || data === undefined) return false;
        if (Array.isArray(data)) return data.length > 0;
        if (typeof data === "object") return Object.keys(data).length > 0;
        return true;
    }, [data]);

    const keyCount = useMemo(() => {
        if (!hasData || typeof data !== "object") return 0;
        return Array.isArray(data) ? data.length : Object.keys(data).length;
    }, [data, hasData]);

    const formattedJson = useMemo(() => {
        try {
            return JSON.stringify(data ?? {}, null, 2);
        } catch {
            return "{}";
        }
    }, [data]);

    return (
        <div className="sm-lg-json-card">
            <button
                type="button"
                className="sm-lg-json-card__header"
                onClick={() => setExpanded((prev) => !prev)}
                aria-expanded={expanded}
            >
                <span className="fw-bold small text-dark d-flex align-items-center gap-2">
                    <span>{title}</span>
                    {hasData && (
                        <Badge bg="light" text="dark" className="border">
                            {keyCount} {Array.isArray(data) ? "items" : "fields"}
                        </Badge>
                    )}
                </span>
                <span className="small fw-semibold text-primary">
                    {expanded ? "Collapse" : "Expand"}
                </span>
            </button>
            {expanded && (
                <div>
                    {hasData ? (
                        <pre className="sm-lg-json-card__pre">{formattedJson}</pre>
                    ) : (
                        <div className="p-3 small text-muted">{emptyText}</div>
                    )}
                </div>
            )}
        </div>
    );
};

export default LifecycleJsonViewer;
