import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { Alert, Button, Form, Modal, Spinner } from 'react-bootstrap-v5';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import {
    faCloudUploadAlt,
    faCropAlt,
    faRedo,
    faSearchMinus,
    faSearchPlus,
    faTimes,
    faUndo,
} from '@fortawesome/free-solid-svg-icons';
import {
    DEFAULT_ACCEPTED_TYPES,
    DEFAULT_MAX_FILE_SIZE,
    resolveCropProfile,
} from './cropProfiles';
import { generateCroppedImage, validateImageFile } from './cropUtils';
import './ImageCropUpload.css';

const MIN_ZOOM = 1;
const MAX_ZOOM = 3;
const ZOOM_STEP = 0.1;

const ImageCropUpload = ({
    aspectRatio = null,
    outputProfile = 'square',
    maxFileSize = DEFAULT_MAX_FILE_SIZE,
    acceptedTypes = DEFAULT_ACCEPTED_TYPES,
    initialImage = '',
    onCropComplete,
    onCancel,
    disabled = false,
    multiple = false,
    previewShape = 'square',
    label = 'Upload Image',
    helperText = 'Drag & drop an image here, or click to browse (JPEG, PNG, WebP, BMP)',
    className = '',
}) => {
    const fileInputRef = useRef(null);
    const imgElementRef = useRef(null);
    const frameRef = useRef(null);
    const dragStartRef = useRef(null);
    const objectUrlsRef = useRef(new Set());

    const [isDraggingOver, setIsDraggingOver] = useState(false);
    const [isPreparing, setIsPreparing] = useState(false);
    const [isConfirming, setIsConfirming] = useState(false);
    const [errorMessage, setErrorMessage] = useState('');
    const [confirmedPreviewUrl, setConfirmedPreviewUrl] = useState(initialImage || '');
    const lastInitialImageRef = useRef(initialImage || '');
    const hasLocalCropRef = useRef(false);

    // Active crop session state
    const [showCropModal, setShowCropModal] = useState(false);
    const [pendingQueue, setPendingQueue] = useState([]);
    const [activeSource, setActiveSource] = useState(null); // { url, file, mimeType, naturalWidth, naturalHeight }
    const [zoom, setZoom] = useState(1);
    const [rotation, setRotation] = useState(0);
    const [offset, setOffset] = useState({ x: 0, y: 0 });
    const [viewportWidth, setViewportWidth] = useState(
        typeof window !== 'undefined' ? window.innerWidth : 1024
    );

    useEffect(() => {
        if (typeof window === 'undefined') return undefined;
        const onResize = () => setViewportWidth(window.innerWidth);
        window.addEventListener('resize', onResize);
        return () => window.removeEventListener('resize', onResize);
    }, []);

    const profileConfig = useMemo(
        () => resolveCropProfile(outputProfile, aspectRatio),
        [outputProfile, aspectRatio]
    );

    const registerObjectUrl = useCallback((url) => {
        if (url && url.startsWith('blob:')) {
            objectUrlsRef.current.add(url);
        }
        return url;
    }, []);

    const revokeTrackedUrl = useCallback((url) => {
        if (url && url.startsWith('blob:') && objectUrlsRef.current.has(url)) {
            if (typeof URL.revokeObjectURL === 'function') {
                URL.revokeObjectURL(url);
            }
            objectUrlsRef.current.delete(url);
        }
    }, []);

    // Sync initialImage prop changes cleanly (unless user has an active local crop override for the same record)
    useEffect(() => {
        const nextInitial = initialImage || '';
        if (lastInitialImageRef.current !== nextInitial) {
            lastInitialImageRef.current = nextInitial;
            hasLocalCropRef.current = false;
            setConfirmedPreviewUrl((prev) => {
                revokeTrackedUrl(prev);
                return nextInitial;
            });
        } else if (!hasLocalCropRef.current && !confirmedPreviewUrl && nextInitial) {
            setConfirmedPreviewUrl(nextInitial);
        }
    }, [initialImage, confirmedPreviewUrl, revokeTrackedUrl]);

    // Revoke all remaining object URLs on unmount
    useEffect(() => {
        const urls = objectUrlsRef.current;
        return () => {
            if (typeof URL.revokeObjectURL === 'function') {
                urls.forEach((url) => URL.revokeObjectURL(url));
            }
            urls.clear();
        };
    }, []);

    const effectiveAspectRatio = useMemo(() => {
        if (profileConfig.aspectRatio) {
            return profileConfig.aspectRatio;
        }
        if (activeSource?.naturalWidth && activeSource?.naturalHeight) {
            return activeSource.naturalWidth / activeSource.naturalHeight;
        }
        return 1;
    }, [profileConfig.aspectRatio, activeSource]);

    const frameDimensions = useMemo(() => {
        const base = viewportWidth < 576 ? Math.max(200, Math.min(260, viewportWidth - 88)) : 300;
        if (effectiveAspectRatio >= 1) {
            return {
                width: base,
                height: Math.max(120, Math.round(base / effectiveAspectRatio)),
            };
        }
        return {
            width: Math.max(120, Math.round(base * effectiveAspectRatio)),
            height: base,
        };
    }, [effectiveAspectRatio, viewportWidth]);

    const displayImageMetrics = useMemo(() => {
        if (!activeSource?.naturalWidth || !activeSource?.naturalHeight) {
            return { width: frameDimensions.width, height: frameDimensions.height };
        }
        const nw = activeSource.naturalWidth;
        const nh = activeSource.naturalHeight;
        const rad = (rotation * Math.PI) / 180;
        const rotW = Math.abs(nw * Math.cos(rad)) + Math.abs(nh * Math.sin(rad));
        const rotH = Math.abs(nw * Math.sin(rad)) + Math.abs(nh * Math.cos(rad));
        const baseScale = Math.max(
            frameDimensions.width / Math.max(1, rotW),
            frameDimensions.height / Math.max(1, rotH)
        );
        return {
            width: Math.round(nw * baseScale),
            height: Math.round(nh * baseScale),
            rotW: rotW * baseScale,
            rotH: rotH * baseScale,
        };
    }, [activeSource, frameDimensions, rotation]);

    const clampOffset = useCallback(
        (nextX, nextY, nextZoom = zoom) => {
            const scaledW = (displayImageMetrics.rotW || frameDimensions.width) * nextZoom;
            const scaledH = (displayImageMetrics.rotH || frameDimensions.height) * nextZoom;
            const maxX = Math.max(0, (scaledW - frameDimensions.width) / 2);
            const maxY = Math.max(0, (scaledH - frameDimensions.height) / 2);
            return {
                x: Math.max(-maxX, Math.min(maxX, nextX)),
                y: Math.max(-maxY, Math.min(maxY, nextY)),
            };
        },
        [displayImageMetrics, frameDimensions, zoom]
    );

    const resetTransform = useCallback(() => {
        setZoom(1);
        setRotation(0);
        setOffset({ x: 0, y: 0 });
    }, []);

    const loadFileIntoCropper = useCallback(
        (file) => {
            const validation = validateImageFile(file, { acceptedTypes, maxFileSize });
            if (!validation.valid) {
                setErrorMessage(validation.error);
                return;
            }

            setErrorMessage('');
            setIsPreparing(true);

            const objectUrl = registerObjectUrl(URL.createObjectURL(file));
            const probe = new window.Image();

            probe.onload = () => {
                setActiveSource((prev) => {
                    if (prev?.url) {
                        revokeTrackedUrl(prev.url);
                    }
                    return {
                        url: objectUrl,
                        file,
                        mimeType: validation.mimeType,
                        naturalWidth: probe.naturalWidth || 500,
                        naturalHeight: probe.naturalHeight || 500,
                    };
                });
                resetTransform();
                setIsPreparing(false);
                setShowCropModal(true);
            };

            probe.onerror = () => {
                revokeTrackedUrl(objectUrl);
                setIsPreparing(false);
                setErrorMessage('The selected image appears corrupted or cannot be decoded in the browser.');
            };

            probe.src = objectUrl;
        },
        [acceptedTypes, maxFileSize, registerObjectUrl, resetTransform, revokeTrackedUrl]
    );

    const handleFilesSelected = useCallback(
        (fileList) => {
            if (disabled || !fileList || fileList.length === 0) {
                return;
            }
            const files = Array.from(fileList);
            if (!multiple) {
                setPendingQueue([]);
                loadFileIntoCropper(files[0]);
                return;
            }
            const [first, ...rest] = files;
            setPendingQueue(rest);
            loadFileIntoCropper(first);
        },
        [disabled, multiple, loadFileIntoCropper]
    );

    const handleInputChange = (e) => {
        handleFilesSelected(e.target.files);
        e.target.value = '';
    };

    const handleDrop = (e) => {
        e.preventDefault();
        e.stopPropagation();
        setIsDraggingOver(false);
        if (!disabled) {
            handleFilesSelected(e.dataTransfer?.files);
        }
    };

    const handleDragOver = (e) => {
        e.preventDefault();
        e.stopPropagation();
        if (!disabled && !isDraggingOver) {
            setIsDraggingOver(true);
        }
    };

    const handleDragLeave = (e) => {
        e.preventDefault();
        e.stopPropagation();
        setIsDraggingOver(false);
    };

    const restoreParentModalState = useCallback(() => {
        if (typeof document === 'undefined') return;
        setTimeout(() => {
            if (document.querySelector('.modal.show')) {
                document.body.classList.add('modal-open');
            }
        }, 50);
    }, []);

    const handleCancelCrop = useCallback(() => {
        if (isConfirming) return;
        setShowCropModal(false);
        setPendingQueue([]);
        setActiveSource((prev) => {
            if (prev?.url) {
                revokeTrackedUrl(prev.url);
            }
            return null;
        });
        resetTransform();
        restoreParentModalState();
        if (typeof onCancel === 'function') {
            onCancel();
        }
    }, [isConfirming, onCancel, resetTransform, restoreParentModalState, revokeTrackedUrl]);

    const handleConfirmCrop = async () => {
        if (isConfirming || !activeSource || !imgElementRef.current) {
            return;
        }

        setIsConfirming(true);
        setErrorMessage('');

        try {
            const { blob, file, cropMetadata } = await generateCroppedImage({
                imageElement: imgElementRef.current,
                naturalWidth: activeSource.naturalWidth,
                naturalHeight: activeSource.naturalHeight,
                aspectRatio: effectiveAspectRatio,
                zoom,
                rotation,
                offset,
                frameSize: frameDimensions,
                originalFileName: activeSource.file.name,
                sourceMimeType: activeSource.mimeType,
            });

            const nextPreviewUrl = registerObjectUrl(URL.createObjectURL(blob));
            hasLocalCropRef.current = true;
            setConfirmedPreviewUrl((prevUrl) => {
                revokeTrackedUrl(prevUrl);
                return nextPreviewUrl;
            });

            if (typeof onCropComplete === 'function') {
                await onCropComplete({
                    file,
                    blob,
                    previewUrl: nextPreviewUrl,
                    profile: profileConfig.id,
                    backendProfile: profileConfig.backendProfile,
                    cropMetadata,
                });
            }

            revokeTrackedUrl(activeSource.url);
            setActiveSource(null);
            setShowCropModal(false);
            resetTransform();
            restoreParentModalState();

            if (pendingQueue.length > 0) {
                const [nextFile, ...remaining] = pendingQueue;
                setPendingQueue(remaining);
                loadFileIntoCropper(nextFile);
            }
        } catch (err) {
            setErrorMessage(err?.message || 'Failed to crop image. Please try again.');
        } finally {
            setIsConfirming(false);
        }
    };

    const handlePointerDown = (e) => {
        if (disabled || isConfirming) return;
        const clientX = e.clientX ?? e.touches?.[0]?.clientX ?? 0;
        const clientY = e.clientY ?? e.touches?.[0]?.clientY ?? 0;
        dragStartRef.current = {
            startX: clientX - offset.x,
            startY: clientY - offset.y,
        };
    };

    const handlePointerMove = (e) => {
        if (!dragStartRef.current) return;
        const clientX = e.clientX ?? e.touches?.[0]?.clientX ?? 0;
        const clientY = e.clientY ?? e.touches?.[0]?.clientY ?? 0;
        const next = clampOffset(
            clientX - dragStartRef.current.startX,
            clientY - dragStartRef.current.startY
        );
        setOffset(next);
    };

    const handlePointerUp = () => {
        dragStartRef.current = null;
    };

    const handleZoomChange = useCallback(
        (nextZoom) => {
            const clampedZoom = Math.max(MIN_ZOOM, Math.min(MAX_ZOOM, +nextZoom.toFixed(2)));
            setZoom(clampedZoom);
            setOffset((prev) => clampOffset(prev.x, prev.y, clampedZoom));
        },
        [clampOffset]
    );

    const handleRotate = useCallback(
        (deltaDeg) => {
            setRotation((prev) => (prev + deltaDeg + 360) % 360);
            setOffset({ x: 0, y: 0 });
        },
        []
    );

    const previewDimensions = useMemo(() => {
        const previewBase = viewportWidth < 768 ? 120 : 160;
        if (effectiveAspectRatio >= 1) {
            return {
                width: previewBase,
                height: Math.max(64, Math.round(previewBase / effectiveAspectRatio)),
            };
        }
        return {
            width: Math.max(64, Math.round(previewBase * effectiveAspectRatio)),
            height: previewBase,
        };
    }, [effectiveAspectRatio, viewportWidth]);

    const previewScale = previewDimensions.width / Math.max(1, frameDimensions.width);

    const acceptAttr = useMemo(() => acceptedTypes.join(','), [acceptedTypes]);

    const isProductSquare = profileConfig.frameShape === 'square';
    const previewClass = previewShape === 'circle' ? 'rounded-circle' : 'rounded-1';

    return (
        <div className={`stockmate-image-crop-upload ${className}`}>
            {label && <label className="form-label fw-semibold mb-2">{label}</label>}

            <div
                role="button"
                tabIndex={disabled ? -1 : 0}
                aria-label={label || 'Select or drop image'}
                aria-disabled={disabled}
                className={`image-dropzone border rounded p-3 text-center ${
                    isDraggingOver ? 'image-dropzone--active' : ''
                } ${disabled ? 'image-dropzone--disabled' : ''}`}
                onClick={() => !disabled && fileInputRef.current?.click()}
                onKeyDown={(e) => {
                    if (!disabled && (e.key === 'Enter' || e.key === ' ')) {
                        e.preventDefault();
                        fileInputRef.current?.click();
                    }
                }}
                onDragOver={handleDragOver}
                onDragEnter={handleDragOver}
                onDragLeave={handleDragLeave}
                onDrop={handleDrop}
            >
                <input
                    ref={fileInputRef}
                    type="file"
                    accept={acceptAttr}
                    multiple={multiple}
                    disabled={disabled}
                    onChange={handleInputChange}
                    className="d-none"
                    data-testid="image-crop-file-input"
                />

                {isPreparing ? (
                    <div className="py-3" role="status" aria-live="polite">
                        <Spinner animation="border" size="sm" className="me-2" />
                        <span>Preparing image editor...</span>
                    </div>
                ) : (
                    <div className="d-flex flex-column align-items-center gap-2">
                        {confirmedPreviewUrl ? (
                            <img
                                src={confirmedPreviewUrl}
                                alt="Selected preview"
                                className={`image-dropzone__thumb ${previewClass}`}
                            />
                        ) : (
                            <FontAwesomeIcon
                                icon={faCloudUploadAlt}
                                className="fs-2 text-primary"
                                aria-hidden="true"
                            />
                        )}
                        <div className="small text-muted">{helperText}</div>
                        <span className="badge bg-light text-dark border">
                            {profileConfig.label}
                        </span>
                    </div>
                )}
            </div>

            {errorMessage && (
                <Alert variant="danger" className="mt-2 py-2 px-3 small mb-0" role="alert">
                    {errorMessage}
                </Alert>
            )}

            <Modal
                show={showCropModal}
                onHide={handleCancelCrop}
                onExited={restoreParentModalState}
                centered
                size="lg"
                backdrop="static"
                backdropClassName="stockmate-crop-backdrop"
                aria-labelledby="stockmate-crop-modal-title"
                className="stockmate-crop-modal"
            >
                <Modal.Header closeButton={!isConfirming}>
                    <Modal.Title id="stockmate-crop-modal-title" className="fs-5 d-flex align-items-center gap-2">
                        <FontAwesomeIcon icon={faCropAlt} aria-hidden="true" />
                        <span>Crop Image — {profileConfig.label}</span>
                    </Modal.Title>
                </Modal.Header>

                <Modal.Body>
                    {activeSource && (
                        <div className="crop-editor-layout">
                            <div className="crop-workspace-column">
                                <div className="crop-workspace-stage">
                                    <div className="crop-stage-underlay" aria-hidden="true">
                                        <img
                                            src={activeSource.url}
                                            alt=""
                                            draggable={false}
                                            className="crop-stage-underlay__image"
                                            style={{
                                                width: `${displayImageMetrics.width}px`,
                                                height: `${displayImageMetrics.height}px`,
                                                transform: `translate(-50%, -50%) translate(${offset.x}px, ${offset.y}px) rotate(${rotation}deg) scale(${zoom})`,
                                            }}
                                        />
                                    </div>
                                    <div
                                        ref={frameRef}
                                        data-testid="crop-frame"
                                        data-crop-shape={isProductSquare ? 'square' : 'rect'}
                                        className={`crop-frame ${
                                            isProductSquare ? 'crop-frame--square' : 'crop-frame--rect'
                                        }`}
                                        style={{
                                            width: `${frameDimensions.width}px`,
                                            height: `${frameDimensions.height}px`,
                                        }}
                                        onPointerDown={handlePointerDown}
                                        onPointerMove={handlePointerMove}
                                        onPointerUp={handlePointerUp}
                                        onPointerLeave={handlePointerUp}
                                        onMouseDown={handlePointerDown}
                                        onMouseMove={handlePointerMove}
                                        onMouseUp={handlePointerUp}
                                        onTouchStart={handlePointerDown}
                                        onTouchMove={handlePointerMove}
                                        onTouchEnd={handlePointerUp}
                                    >
                                        <img
                                            ref={imgElementRef}
                                            src={activeSource.url}
                                            alt="Crop source"
                                            draggable={false}
                                            className="crop-frame__image"
                                            style={{
                                                width: `${displayImageMetrics.width}px`,
                                                height: `${displayImageMetrics.height}px`,
                                                transform: `translate(-50%, -50%) translate(${offset.x}px, ${offset.y}px) rotate(${rotation}deg) scale(${zoom})`,
                                            }}
                                        />
                                        <div className="crop-frame__grid" aria-hidden="true" />
                                        <span className="crop-frame__corner crop-frame__corner--tl" aria-hidden="true" />
                                        <span className="crop-frame__corner crop-frame__corner--tr" aria-hidden="true" />
                                        <span className="crop-frame__corner crop-frame__corner--bl" aria-hidden="true" />
                                        <span className="crop-frame__corner crop-frame__corner--br" aria-hidden="true" />
                                    </div>
                                </div>
                                <div className="small text-muted mt-2 text-center">
                                    Drag image inside square to reposition · Zoom {Math.round(zoom * 100)}% · Rotation {rotation}°
                                </div>
                            </div>

                            <div className="crop-controls-panel">
                                <div className="crop-live-preview-box">
                                    <div className="small fw-semibold text-uppercase text-muted mb-2">
                                        Final Crop Preview
                                    </div>
                                    <div
                                        aria-label="Live crop preview"
                                        data-testid="live-crop-preview"
                                        className={`crop-live-preview ${
                                            isProductSquare ? 'crop-frame--square' : 'crop-frame--rect'
                                        }`}
                                        style={{
                                            width: `${previewDimensions.width}px`,
                                            height: `${previewDimensions.height}px`,
                                        }}
                                    >
                                        <img
                                            src={activeSource.url}
                                            alt="Cropped live preview"
                                            style={{
                                                width: `${Math.round(displayImageMetrics.width * previewScale)}px`,
                                                height: `${Math.round(displayImageMetrics.height * previewScale)}px`,
                                                transform: `translate(-50%, -50%) translate(${offset.x * previewScale}px, ${offset.y * previewScale}px) rotate(${rotation}deg) scale(${zoom})`,
                                            }}
                                        />
                                    </div>
                                </div>

                                <div>
                                    <div className="d-flex justify-content-between align-items-center mb-1">
                                        <Form.Label htmlFor="crop-zoom-slider" className="small fw-semibold mb-0">
                                            Zoom
                                        </Form.Label>
                                        <span className="badge bg-white text-dark border">
                                            {Math.round(zoom * 100)}%
                                        </span>
                                    </div>
                                    <div className="d-flex align-items-center gap-2">
                                        <Button
                                            type="button"
                                            variant="outline-secondary"
                                            size="sm"
                                            aria-label="Zoom out"
                                            disabled={zoom <= MIN_ZOOM || isConfirming}
                                            onClick={() => handleZoomChange(zoom - ZOOM_STEP)}
                                        >
                                            <FontAwesomeIcon icon={faSearchMinus} />
                                        </Button>
                                        <Form.Range
                                            id="crop-zoom-slider"
                                            aria-label="Zoom slider"
                                            min={MIN_ZOOM}
                                            max={MAX_ZOOM}
                                            step={0.05}
                                            value={zoom}
                                            disabled={isConfirming}
                                            onChange={(e) => handleZoomChange(parseFloat(e.target.value))}
                                        />
                                        <Button
                                            type="button"
                                            variant="outline-secondary"
                                            size="sm"
                                            aria-label="Zoom in"
                                            disabled={zoom >= MAX_ZOOM || isConfirming}
                                            onClick={() => handleZoomChange(zoom + ZOOM_STEP)}
                                        >
                                            <FontAwesomeIcon icon={faSearchPlus} />
                                        </Button>
                                    </div>
                                </div>

                                <div>
                                    <div className="small fw-semibold mb-2">Rotate & Reset</div>
                                    <div className="d-flex flex-wrap gap-2">
                                        <Button
                                            type="button"
                                            variant="outline-secondary"
                                            size="sm"
                                            aria-label="Rotate left"
                                            disabled={isConfirming}
                                            onClick={() => handleRotate(-90)}
                                        >
                                            <FontAwesomeIcon icon={faUndo} className="me-1" />
                                            Rotate Left
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="outline-secondary"
                                            size="sm"
                                            aria-label="Rotate right"
                                            disabled={isConfirming}
                                            onClick={() => handleRotate(90)}
                                        >
                                            <FontAwesomeIcon icon={faRedo} className="me-1" />
                                            Rotate Right
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="outline-dark"
                                            size="sm"
                                            aria-label="Reset crop"
                                            disabled={isConfirming}
                                            onClick={resetTransform}
                                        >
                                            Reset
                                        </Button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    )}
                </Modal.Body>

                <Modal.Footer className="d-flex justify-content-between">
                    <Button
                        type="button"
                        variant="light"
                        onClick={handleCancelCrop}
                        disabled={isConfirming}
                        aria-label="Cancel crop"
                    >
                        <FontAwesomeIcon icon={faTimes} className="me-1" />
                        Cancel
                    </Button>
                    <Button
                        type="button"
                        variant="primary"
                        onClick={handleConfirmCrop}
                        disabled={isConfirming || !activeSource}
                        aria-label="Confirm crop"
                    >
                        {isConfirming ? (
                            <>
                                <Spinner animation="border" size="sm" className="me-2" />
                                Applying...
                            </>
                        ) : (
                            'Confirm Crop'
                        )}
                    </Button>
                </Modal.Footer>
            </Modal>
        </div>
    );
};

export default ImageCropUpload;
