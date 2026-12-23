import React from 'react';
import { getFormattedMessage } from '../sharedMethod';
import ImageCropUpload from '../image-upload/ImageCropUpload';
import { DEFAULT_ACCEPTED_TYPES } from '../image-upload/cropProfiles';

const ImagePicker = (props) => {
    const {
        imagePreviewUrl,
        handleImageChange,
        imageTitle,
        user,
        required,
        accept,
        outputProfile = 'square',
        previewShape = 'square',
        disabled = false,
        className = '',
        helperText,
    } = props;

    const titleText = imageTitle ? imageTitle : getFormattedMessage('globally.input.change-logo.tooltip');

    const acceptedTypes = React.useMemo(() => {
        if (!accept) return DEFAULT_ACCEPTED_TYPES;
        const list = [];
        const lower = accept.toLowerCase();
        if (lower.includes('jpg') || lower.includes('jpeg')) list.push('image/jpeg');
        if (lower.includes('png')) list.push('image/png');
        if (lower.includes('webp')) list.push('image/webp');
        if (lower.includes('bmp')) list.push('image/bmp');
        return list.length > 0 ? list : DEFAULT_ACCEPTED_TYPES;
    }, [accept]);

    const handleCropComplete = ({ file, previewUrl }) => {
        if (typeof handleImageChange === 'function') {
            handleImageChange({
                preventDefault: () => {},
                target: {
                    files: [file],
                    value: file.name,
                    croppedPreviewUrl: previewUrl,
                },
            });
        }
    };

    return (
        <div className={`col-12 ${className}`.trim()}>
            <label className='form-label mb-2'>
                {titleText}:{required && <span className='required' />}
            </label>
            <ImageCropUpload
                label=''
                outputProfile={outputProfile}
                previewShape={previewShape}
                acceptedTypes={acceptedTypes}
                initialImage={imagePreviewUrl || user || ''}
                onCropComplete={handleCropComplete}
                disabled={disabled}
                {...(helperText ? { helperText } : {})}
            />
        </div>
    );
};

export default ImagePicker;
