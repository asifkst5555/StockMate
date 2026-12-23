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

export const computeTargetDimensions = (aspectRatio, naturalWidth, naturalHeight, maxEdge = 800) => {
    const ratio = aspectRatio || (naturalWidth && naturalHeight ? naturalWidth / naturalHeight : 1);
    if (Math.abs(ratio - 1) < 0.001) {
        const minNatural = Math.min(naturalWidth || 500, naturalHeight || 500);
        const side = Math.min(maxEdge, Math.max(1, minNatural));
        return { width: side, height: side };
    }
    if (ratio >= 1) {
        const w = Math.min(maxEdge, Math.max(1, naturalWidth || maxEdge));
        const h = Math.max(1, Math.round(w / ratio));
        return { width: w, height: h };
    }
    const h = Math.min(maxEdge, Math.max(1, naturalHeight || maxEdge));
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
        800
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

    const canvasToBlob = (mime, quality = 0.9) =>
        new Promise((resolve, reject) => {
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
                mime,
                quality
            );
        });

    const prefersLossless = sourceMimeType === 'image/png' || sourceMimeType === 'image/webp';
    let exportMime = prefersLossless ? 'image/png' : 'image/jpeg';
    let blob = await canvasToBlob(exportMime, 0.9);

    // Keep cropped output compact so upload always stays well below server PHP/Laravel limits
    const maxRecommendedCropBytes = 1500 * 1024;
    if (exportMime === 'image/png' && blob.size > maxRecommendedCropBytes) {
        const webpBlob = await canvasToBlob('image/webp', 0.88).catch(() => null);
        if (webpBlob && webpBlob.type === 'image/webp' && webpBlob.size < blob.size) {
            blob = webpBlob;
            exportMime = 'image/webp';
        } else {
            const jpegBlob = await canvasToBlob('image/jpeg', 0.9).catch(() => null);
            if (jpegBlob && jpegBlob.size < blob.size) {
                blob = jpegBlob;
                exportMime = 'image/jpeg';
            }
        }
    }

    const ext = exportMime === 'image/png' ? 'png' : exportMime === 'image/webp' ? 'webp' : 'jpg';
    const baseName = originalFileName.replace(/\.[^.]+$/, '') || 'cropped-image';
    const outputFileName = `${baseName}.${ext}`;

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
