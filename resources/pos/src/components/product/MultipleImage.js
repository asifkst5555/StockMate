import React, { useCallback, useEffect, useRef, useState } from 'react';
import { Image, Button, Modal } from 'react-bootstrap-v5';
import { connect, useDispatch } from 'react-redux';
import { deleteProductImage } from '../../store/action/productImageAction';
import { addToast } from '../../store/action/toastAction';
import { getFormattedMessage } from '../../shared/sharedMethod';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faEye, faImages, faStar, faTrash } from '@fortawesome/free-solid-svg-icons';
import ImageCropUpload from '../../shared/image-upload/ImageCropUpload';
import ThemedConfirmModal from '../../shared/components/ThemedConfirmModal';

const buildInitialItems = (product) => {
    const existingUrls =
        product && product[0]?.images?.imageUrls
            ? product[0].images.imageUrls
            : [];
    const existingIds =
        product && product[0]?.images?.id
            ? product[0].images.id
            : [];

    return existingUrls.map((url, idx) => ({
        uid: `existing-${existingIds[idx] ?? 'fallback'}-${idx}`,
        kind: 'existing',
        mediaId: existingIds[idx] ?? null,
        url,
    }));
};

const MultipleImage = (props) => {
    const {
        fetchFiles,
        product,
        deleteProductImage,
        transferImage,
        onGalleryChange,
        deferSavedDeletion = false,
    } = props;

    const [items, setItems] = useState(() => buildInitialItems(product));
    const [removedMediaIds, setRemovedMediaIds] = useState([]);
    const [confirmDeleteUid, setConfirmDeleteUid] = useState(null);
    const [previewModal, setPreviewModal] = useState(null);
    const [dirty, setDirty] = useState(false);

    const dispatch = useDispatch();
    const createdUrlsRef = useRef(new Set());
    const lastProductKeyRef = useRef(null);
    const uidCounterRef = useRef(0);

    const syncFromItems = useCallback(
        (nextItems, nextRemovedIds, isDirty) => {
            const newFiles = [];
            const imageOrder = [];
            const existingUrls = [];

            nextItems.forEach((item) => {
                if (item.kind === 'new') {
                    const fileIndex = newFiles.length;
                    newFiles.push(item.file);
                    imageOrder.push(`new:${fileIndex}`);
                } else {
                    existingUrls.push(item.url);
                    if (item.mediaId && Number(item.mediaId) > 0) {
                        imageOrder.push(`existing:${item.mediaId}`);
                    }
                }
            });

            if (typeof fetchFiles === 'function') {
                fetchFiles(newFiles);
            }
            if (typeof transferImage === 'function') {
                transferImage(existingUrls);
            }
            if (typeof onGalleryChange === 'function') {
                onGalleryChange({
                    files: newFiles,
                    existingUrls,
                    removedMediaIds: nextRemovedIds,
                    imageOrder,
                    dirty: isDirty,
                });
            }
        },
        [fetchFiles, transferImage, onGalleryChange]
    );

    // Sync initial saved images on mount or when editing a different product ID
    useEffect(() => {
        const productKey = product?.[0]?.id ?? JSON.stringify(product?.[0]?.images?.id ?? []);
        if (lastProductKeyRef.current !== productKey) {
            lastProductKeyRef.current = productKey;
            const initialItems = buildInitialItems(product);
            setItems(initialItems);
            setRemovedMediaIds([]);
            setDirty(false);
            syncFromItems(initialItems, [], false);
        }
    }, [product, syncFromItems]);

    useEffect(() => {
        const urls = createdUrlsRef.current;
        return () => {
            if (typeof URL.revokeObjectURL === 'function') {
                urls.forEach((url) => URL.revokeObjectURL(url));
            }
            urls.clear();
        };
    }, []);

    const onRemoveNew = (targetUid) => {
        const target = items.find((item) => item.uid === targetUid && item.kind === 'new');
        if (target?.url && target.url.startsWith('blob:') && typeof URL.revokeObjectURL === 'function') {
            URL.revokeObjectURL(target.url);
            createdUrlsRef.current.delete(target.url);
        }
        const nextItems = items.filter((item) => item.uid !== targetUid);
        const nextDirty =
            removedMediaIds.length > 0 || nextItems.some((item) => item.kind === 'new') || dirty;
        setItems(nextItems);
        setDirty(nextDirty);
        syncFromItems(nextItems, removedMediaIds, nextDirty);
        dispatch(addToast({ text: getFormattedMessage('product.image.success.delete.message') }));
    };

    const confirmRemoveOld = () => {
        if (!confirmDeleteUid) return;
        const target = items.find((item) => item.uid === confirmDeleteUid);
        if (!target) {
            setConfirmDeleteUid(null);
            return;
        }

        const nextItems = items.filter((item) => item.uid !== confirmDeleteUid);
        let nextRemovedIds = removedMediaIds;
        const numericId = Number(target.mediaId);

        if (numericId > 0) {
            if (deferSavedDeletion) {
                nextRemovedIds = Array.from(new Set([...removedMediaIds, numericId]));
                setRemovedMediaIds(nextRemovedIds);
            } else {
                deleteProductImage(numericId);
            }
        }

        setItems(nextItems);
        setDirty(true);
        syncFromItems(nextItems, nextRemovedIds, true);
        setConfirmDeleteUid(null);
    };

    const handleSetPrimary = (targetUid) => {
        const idx = items.findIndex((item) => item.uid === targetUid);
        if (idx <= 0) return;
        const target = items[idx];
        const nextItems = [target, ...items.slice(0, idx), ...items.slice(idx + 1)];
        setItems(nextItems);
        setDirty(true);
        syncFromItems(nextItems, removedMediaIds, true);
    };

    const handleProductCropComplete = ({ file, previewUrl }) => {
        if (previewUrl && previewUrl.startsWith('blob:')) {
            createdUrlsRef.current.add(previewUrl);
        }
        const nextPreview = previewUrl || URL.createObjectURL(file);
        if (nextPreview.startsWith('blob:')) {
            createdUrlsRef.current.add(nextPreview);
        }
        uidCounterRef.current += 1;
        const newItem = {
            uid: `new-${uidCounterRef.current}`,
            kind: 'new',
            file,
            url: nextPreview,
        };
        const nextItems = [...items, newItem];
        setItems(nextItems);
        setDirty(true);
        syncFromItems(nextItems, removedMediaIds, true);
        dispatch(addToast({ text: getFormattedMessage('product.image.success.upload.message') }));
    };

    const totalCount = items.length;
    const newItemsCount = items.filter((i) => i.kind === 'new').length;
    const savedItemsCount = totalCount - newItemsCount;

    return (
        <>
            <div className='mb-3'>
                <ImageCropUpload
                    label=''
                    outputProfile='square'
                    multiple={true}
                    helperText='Drag & drop product images here, or click to browse (1:1 square crop, JPEG/PNG/WebP/BMP)'
                    onCropComplete={handleProductCropComplete}
                />
            </div>

            <div className='d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2'>
                <span className='fs-7 text-muted d-inline-flex align-items-center gap-1'>
                    <FontAwesomeIcon icon={faImages} className='text-primary' />
                    {totalCount > 0
                        ? `${totalCount} image${totalCount === 1 ? '' : 's'} attached`
                        : 'No product images uploaded yet'}
                </span>
                {totalCount > 0 && (
                    <span className='fs-7 text-muted'>First image is primary</span>
                )}
            </div>

            <div className='imagePreviewContainer sm-gallery-grid pt-2 p-0 d-flex flex-wrap gap-2'>
                {items.map((item, i) => {
                    const isPrimary = i === 0;
                    const isNew = item.kind === 'new';
                    const ordinalLabel = isNew ? `New Upload #${i + 1}` : `Saved Image #${i + 1}`;
                    const ariaDelete = isNew
                        ? `Remove new image ${i + 1}`
                        : `Delete saved image ${savedItemsCount > 0 ? items.slice(0, i + 1).filter((x) => x.kind === 'existing').length : i + 1}`;
                    const ariaPreview = isNew
                        ? `Preview new image ${i + 1}`
                        : `Preview saved image ${items.slice(0, i + 1).filter((x) => x.kind === 'existing').length}`;

                    return (
                        <div className='previewItem custom-preview sm-gallery-item position-relative' key={item.uid}>
                            <Image
                                className='imagePreview'
                                src={item.url}
                                alt={isNew ? `New product upload ${i + 1}` : `Saved product image ${i + 1}`}
                                onClick={() => setPreviewModal({ src: item.url, label: ordinalLabel })}
                            />
                            {isPrimary && (
                                <span className='sm-gallery-badge sm-gallery-primary-badge'>Primary</span>
                            )}
                            {!isPrimary && isNew && (
                                <span className='sm-gallery-badge sm-gallery-new-badge'>New</span>
                            )}
                            <Button
                                type='button'
                                onClick={() => setPreviewModal({ src: item.url, label: ordinalLabel })}
                                className='sm-gallery-preview-btn p-0'
                                aria-label={ariaPreview}
                                title='Preview image'
                            >
                                <FontAwesomeIcon icon={faEye} />
                            </Button>
                            {!isPrimary && (
                                <Button
                                    type='button'
                                    onClick={() => handleSetPrimary(item.uid)}
                                    className='btn btn-sm btn-light p-0'
                                    style={{
                                        position: 'absolute',
                                        bottom: '6px',
                                        left: '6px',
                                        width: '26px',
                                        height: '26px',
                                        borderRadius: '50%',
                                        fontSize: '0.72rem',
                                        color: '#f97316',
                                        border: '1px solid #fed7aa',
                                        zIndex: 2,
                                    }}
                                    aria-label={`Set image ${i + 1} as primary`}
                                    title='Set as primary image'
                                >
                                    <FontAwesomeIcon icon={faStar} />
                                </Button>
                            )}
                            <Button
                                type='button'
                                onClick={() =>
                                    isNew ? onRemoveNew(item.uid) : setConfirmDeleteUid(item.uid)
                                }
                                className='remove-btn p-0'
                                aria-label={ariaDelete}
                                title={isNew ? 'Remove staged image' : 'Delete saved image'}
                            >
                                <FontAwesomeIcon icon={faTrash} />
                            </Button>
                        </div>
                    );
                })}
            </div>

            <ThemedConfirmModal
                show={confirmDeleteUid !== null}
                onHide={() => setConfirmDeleteUid(null)}
                onConfirm={confirmRemoveOld}
                variant='danger'
                title='Delete Saved Product Image'
                message={
                    deferSavedDeletion
                        ? 'Remove this saved image from the product? Changes will take effect when you save.'
                        : 'Are you sure you want to permanently remove this saved product image?'
                }
                confirmLabel='Delete Image'
            />

            <Modal
                show={Boolean(previewModal)}
                onHide={() => setPreviewModal(null)}
                centered
                dialogClassName='sm-sadmin-modal'
            >
                <Modal.Header closeButton>
                    <Modal.Title>{previewModal?.label || 'Image Preview'}</Modal.Title>
                </Modal.Header>
                <Modal.Body className='text-center'>
                    {previewModal?.src && (
                        <img
                            src={previewModal.src}
                            alt={previewModal.label || 'Product preview'}
                            style={{ maxWidth: '100%', maxHeight: '65vh', borderRadius: '10px', objectFit: 'contain' }}
                        />
                    )}
                </Modal.Body>
            </Modal>
        </>
    );
};

export default connect(null, { deleteProductImage })(MultipleImage);
