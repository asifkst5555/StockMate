import React from "react";

const CHUNK_RELOAD_KEY = "stockmate_chunk_reload_attempted";

export function isChunkLoadError(error) {
    if (!error) {
        return false;
    }
    const name = typeof error.name === "string" ? error.name : "";
    const message = typeof error.message === "string" ? error.message : "";
    return (
        name === "ChunkLoadError" ||
        /Loading chunk [\w-]+ failed/i.test(message) ||
        /Failed to fetch dynamically imported module/i.test(message) ||
        /Importing a module script failed/i.test(message)
    );
}

class ChunkErrorBoundary extends React.Component {
    constructor(props) {
        super(props);
        this.state = {
            hasError: false,
            isChunkError: false,
        };
        this.handleRetry = this.handleRetry.bind(this);
    }

    static getDerivedStateFromError(error) {
        return {
            hasError: true,
            isChunkError: isChunkLoadError(error),
        };
    }

    componentDidCatch(error, errorInfo) {
        if (isChunkLoadError(error) && typeof window !== "undefined") {
            try {
                const currentPath = window.location.pathname + window.location.search;
                const lastAttempted = window.sessionStorage.getItem(CHUNK_RELOAD_KEY);
                if (lastAttempted !== currentPath) {
                    window.sessionStorage.setItem(CHUNK_RELOAD_KEY, currentPath);
                    window.location.reload();
                    return;
                }
            } catch (_) {
                // Ignore sessionStorage restrictions and render manual retry UI
            }
        }
        // Surface runtime errors in console without exposing stack traces in UI
        // eslint-disable-next-line no-console
        console.error("Application boundary caught error:", error, errorInfo);
    }

    handleRetry() {
        if (typeof window !== "undefined") {
            try {
                window.sessionStorage.removeItem(CHUNK_RELOAD_KEY);
            } catch (_) {
                // Ignore sessionStorage errors
            }
            window.location.reload();
        }
    }

    render() {
        if (!this.state.hasError) {
            return this.props.children;
        }

        const title = this.state.isChunkError
            ? "New Application Update Available"
            : "Something Went Wrong";
        const description = this.state.isChunkError
            ? "A required page module could not be loaded. Please reload the page to load the latest version."
            : "An unexpected error occurred while rendering this view. Please reload the page and try again.";

        return (
            <div className="d-flex flex-column align-items-center justify-content-center min-vh-100 p-4 text-center bg-light">
                <div className="card shadow-sm border-0 p-4" style={{ maxWidth: "440px", width: "100%" }}>
                    <h4 className="mb-2 fw-bold">{title}</h4>
                    <p className="text-muted mb-4">{description}</p>
                    <button
                        type="button"
                        className="btn btn-primary"
                        onClick={this.handleRetry}
                    >
                        Reload Page
                    </button>
                </div>
            </div>
        );
    }
}

export default ChunkErrorBoundary;
