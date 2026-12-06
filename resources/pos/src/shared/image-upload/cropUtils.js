import { DEFAULT_ACCEPTED_TYPES, DEFAULT_MAX_FILE_SIZE } from './cropProfiles';

const BLOCKED_SVG_MIME = 'image/svg+xml';

export const validateImageFile = (
    file,
    { acceptedTypes = DEFAULT_ACCEPTED_TYPES, maxFileSize = DEFAULT_MAX_FILE_SIZE } = {}
) => {
    if (!file) {
        return { valid: false, error: 'No image file was selected.' };
    }

    const fileName = (file.name || '').toLowerCase();
    const mimeType = (file.type || '').toLowerCase();

    if (mimeType === BLOCKED_SVG_MIME || fileName.endsWith('.svg')) {
        return {
            valid: false,
            error: 'SVG files are not allowed. Please select a JPEG, PNG, WebP, or BMP image.',
        };
    }

    const extMap = {
        '.jpg': 'image/jpeg',
        '.jpeg': 'image/jpeg',
        '.png': 'image/png',
        '.webp': 'image/webp',
        '.bmp': 'image/bmp',
    };
    const matchedExt = Object.keys(extMap).find((ext) => fileName.endsWith(ext));
    const effectiveMime = mimeType || (matchedExt ? extMap[matchedExt] : '');

    if (!effectiveMime || !acceptedTypes.map((t) => t.toLowerCase()).includes(effectiveMime)) {
        return {
            valid: false,
            error: 'Unsupported image format. Allowed formats: JPEG, PNG, WebP, BMP.',
        };
    }

    if (typeof file.size === 'number' && file.size <= 0) {
        return { valid: false, error: 'The selected file is empty.' };
    }

    if (typeof file.size === 'number' && file.size > maxFileSize) {
        const maxMb = (maxFileSize / (1024 * 1024)).toFixed(1).replace(/\.0$/, '');
        return {
            valid: false,
            error: `Image file size exceeds the ${maxMb} MB limit.`,
        };
    }

    return { valid: true, error: null, mimeType: effectiveMime };
};

export const computeTargetDimensions = (aspectRatio, naturalWidth, naturalHeight, maxEdge = 1000) => {
    const ratio = aspectRatio || (naturalWidth && naturalHeight ? naturalWidth / naturalHeight : 1);
    if (Math.abs(ratio - 1) < 0.001) {
        const side = Math.min(maxEdge, Math.max(500, Math.min(naturalWidth || 500, naturalHeight || 500)));
        return { width: side, height: side };
    }
    if (ratio >= 1) {
        const w = maxEdge;
        const h = Math.max(1, Math.round(w / ratio));
        return { width: w, height: h };
    }
    const h = maxEdge;
    const w = Math.max(1, Math.round(h * ratio));
    return { width: w, height: h };
};

export const generateCroppedImage = async ({
    imageElement,
    naturalWidth,
    naturalHeight,
    aspectRatio,
    zoom = 1,
    rotation = 0,
    offset = { x: 0, y: 0 },
    frameSize = { width: 320, height: 320 },
    originalFileName = 'cropped-image.png',
    sourceMimeType = 'image/png',
}) => {
    const effectiveRatio = aspectRatio || (naturalWidth / naturalHeight) || 1;
    const { width: outW, height: outH } = computeTargetDimensions(
        effectiveRatio,
        naturalWidth,
        naturalHeight,
        1000
    );

    const canvas = document.createElement('canvas');
    canvas.width = outW;
    canvas.height = outH;

    const ctx = canvas.getContext('2d');
    if (!ctx) {
        throw new Error('Unable to initialize canvas 2D context for cropping.');
    }

    ctx.clearRect(0, 0, outW, outH);

    // Determine base cover scale in the preview frame
    const fw = Math.max(1, frameSize.width);
    const fh = Math.max(1, frameSize.height);
    const rad = (rotation * Math.PI) / 180;
    const rotW = Math.abs(naturalWidth * Math.cos(rad)) + Math.abs(naturalHeight * Math.sin(rad));
    const rotH = Math.abs(naturalWidth * Math.sin(rad)) + Math.abs(naturalHeight * Math.cos(rad));

    const baseScale = Math.max(fw / rotW, fh / rotH);
    const totalScale = baseScale * zoom;
    const outScaleX = outW / fw;
    const outScaleY = outH / fh;

    ctx.save();
    ctx.translate(outW / 2 + offset.x * outScaleX, outH / 2 + offset.y * outScaleY);
    ctx.rotate(rad);
    ctx.scale(totalScale * outScaleX, totalScale * outScaleY);
    ctx.drawImage(imageElement, -naturalWidth / 2, -naturalHeight / 2, naturalWidth, naturalHeight);
    ctx.restore();

    const prefersLossless = sourceMimeType === 'image/png' || sourceMimeType === 'image/webp';
    const exportMime = prefersLossless ? 'image/png' : 'image/jpeg';
    const ext = exportMime === 'image/png' ? 'png' : 'jpg';
    const baseName = originalFileName.replace(/\.[^.]+$/, '') || 'cropped-image';
    const outputFileName = `${baseName}.${ext}`;

    const blob = await new Promise((resolve, reject) => {
        if (typeof canvas.toBlob !== 'function') {
            reject(new Error('Canvas toBlob is not supported in this browser.'));
            return;
        }
        canvas.toBlob(
            (result) => {
                if (result) {
                    resolve(result);
                } else {
                    reject(new Error('Failed to generate cropped image blob.'));
                }
            },
            exportMime,
            0.92
        );
    });

    const file = new File([blob], outputFileName, { type: blob.type || exportMime });

    return {
        blob,
        file,
        cropMetadata: {
            aspectRatio: effectiveRatio,
            zoom,
            rotation,
            offset,
            outputWidth: outW,
            outputHeight: outH,
        },
    };
};
