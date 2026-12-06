import React, { useEffect, useRef, useState } from 'react';
import { Image, Button, Modal } from 'react-bootstrap-v5';
import { connect, useDispatch } from 'react-redux';
import { deleteProductImage } from '../../store/action/productImageAction';
import { addToast } from '../../store/action/toastAction';
import { getFormattedMessage } from '../../shared/sharedMethod';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faEye, faImages, faTrash } from '@fortawesome/free-solid-svg-icons';
import ImageCropUpload from '../../shared/image-upload/ImageCropUpload';
import ThemedConfirmModal from '../../shared/components/ThemedConfirmModal';

const MultipleImage = (props) => {
    const { fetchFiles, product, deleteProductImage, transferImage } = props;
    const [images, setImages] = useState([]);
    const [newImages, setNewImages] = useState([]);
    const [oldImages, setOldImages] = useState([]);
    const [imageIdArray, setImageIdArray] = useState([]);
    const [confirmDeleteOldIndex, setConfirmDeleteOldIndex] = useState(null);
    const [previewModal, setPreviewModal] = useState(null);
    const dispatch = useDispatch();
    const createdUrlsRef = useRef(new Set());

    useEffect(() => {
        fetchFiles([...images]);
    }, [images]);

    useEffect(() => {
        const existingUrls =
            product && product[0]?.images?.imageUrls
                ? product[0].images.imageUrls.map((item) => item)
                : [];
        const existingIds =
            product && product[0]?.images?.id
                ? product[0].images.id.map((id) => id)
                : [];
        setOldImages(existingUrls);
        transferImage(existingUrls);
        setImageIdArray(existingIds);
    }, []);

    useEffect(() => {
        const urls = createdUrlsRef.current;
        return () => {
            if (typeof URL.revokeObjectURL === 'function') {
                urls.forEach((url) => URL.revokeObjectURL(url));
            }
            urls.clear();
        };
    }, []);

    const onRemove = (index) => {
        const removedUrl = newImages[index];
        if (removedUrl && removedUrl.startsWith('blob:') && typeof URL.revokeObjectURL === 'function') {
            URL.revokeObjectURL(removedUrl);
            createdUrlsRef.current.delete(removedUrl);
        }
        const imgFiles = images.filter((_, i) => i !== index);
        const imgNewFiles = newImages.filter((_, i) => i !== index);
        dispatch(addToast({ text: getFormattedMessage('product.image.success.delete.message') }));
        setImages(imgFiles);
        setNewImages(imgNewFiles);
        transferImage(imgFiles);
    };

    const confirmRemoveOld = () => {
        if (confirmDeleteOldIndex === null) return;
        const index = confirmDeleteOldIndex;
        const newFiles = oldImages.filter((_, i) => i !== index);
        const targetId = imageIdArray[index];
        const leftImageIdArray = imageIdArray.filter((_, i) => i !== index);
        if (targetId) {
            deleteProductImage(targetId);
        }
        setOldImages(newFiles);
        setImageIdArray(leftImageIdArray);
        transferImage(newFiles);
        setConfirmDeleteOldIndex(null);
    };

    const handleProductCropComplete = ({ file, previewUrl }) => {
        if (previewUrl && previewUrl.startsWith('blob:')) {
            createdUrlsRef.current.add(previewUrl);
        }
        const nextPreview = previewUrl || URL.createObjectURL(file);
        if (nextPreview.startsWith('blob:')) {
            createdUrlsRef.current.add(nextPreview);
        }
        setImages((prev) => [file, ...prev]);
        setNewImages((prev) => [nextPreview, ...prev]);
        dispatch(addToast({ text: getFormattedMessage('product.image.success.upload.message') }));
    };

    const totalCount = (newImages?.length || 0) + (oldImages?.length || 0);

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
                {newImages &&
                    newImages.map((newImage, i) => (
                        <div className='previewItem custom-preview sm-gallery-item position-relative' key={`new-${i}`}>
                            <Image
                                className='imagePreview'
                                src={newImage}
                                alt={`New product upload ${i + 1}`}
                                onClick={() =>
                                    setPreviewModal({ src: newImage, label: `New Upload #${i + 1}` })
                                }
                            />
                            {i === 0 && (
                                <span className='sm-gallery-badge sm-gallery-primary-badge'>Primary</span>
                            )}
                            {i > 0 && (
                                <span className='sm-gallery-badge sm-gallery-new-badge'>New</span>
                            )}
                            <Button
                                type='button'
                                onClick={() =>
                                    setPreviewModal({ src: newImage, label: `New Upload #${i + 1}` })
                                }
                                className='sm-gallery-preview-btn p-0'
                                aria-label={`Preview new image ${i + 1}`}
                                title='Preview image'
                            >
                                <FontAwesomeIcon icon={faEye} />
                            </Button>
                            <Button
                                type='button'
                                onClick={() => onRemove(i)}
                                className='remove-btn p-0'
                                aria-label={`Remove new image ${i + 1}`}
                                title='Remove staged image'
                            >
                                <FontAwesomeIcon icon={faTrash} />
                            </Button>
                        </div>
                    ))}
                {oldImages &&
                    oldImages.map((oldImage, i) => {
                        const isPrimary = (newImages?.length || 0) === 0 && i === 0;
                        return (
                            <div className='previewItem custom-preview sm-gallery-item position-relative' key={`old-${i}`}>
                                <Image
                                    className='imagePreview'
                                    src={oldImage}
                                    alt={`Saved product image ${i + 1}`}
                                    onClick={() =>
                                        setPreviewModal({ src: oldImage, label: `Saved Image #${i + 1}` })
                                    }
                                />
                                {isPrimary && (
                                    <span className='sm-gallery-badge sm-gallery-primary-badge'>Primary</span>
                                )}
                                <Button
                                    type='button'
                                    onClick={() =>
                                        setPreviewModal({ src: oldImage, label: `Saved Image #${i + 1}` })
                                    }
                                    className='sm-gallery-preview-btn p-0'
                                    aria-label={`Preview saved image ${i + 1}`}
                                    title='Preview image'
                                >
                                    <FontAwesomeIcon icon={faEye} />
                                </Button>
                                <Button
                                    type='button'
                                    onClick={() => setConfirmDeleteOldIndex(i)}
                                    className='remove-btn p-0'
                                    aria-label={`Delete saved image ${i + 1}`}
                                    title='Delete saved image'
                                >
                                    <FontAwesomeIcon icon={faTrash} />
                                </Button>
                            </div>
                        );
                    })}
            </div>

            <ThemedConfirmModal
                show={confirmDeleteOldIndex !== null}
                onHide={() => setConfirmDeleteOldIndex(null)}
                onConfirm={confirmRemoveOld}
                variant='danger'
                title='Delete Saved Product Image'
                message='Are you sure you want to permanently remove this saved product image?'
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
