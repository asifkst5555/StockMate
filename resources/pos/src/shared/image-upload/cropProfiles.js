export const CROP_PROFILES = {
    square: {
        id: 'square',
        label: 'Square (1:1)',
        aspectRatio: 1,
        backendProfile: 'square',
        frameShape: 'square',
    },
    portrait: {
        id: 'portrait',
        label: 'Portrait (4:5)',
        aspectRatio: 4 / 5,
        backendProfile: 'aspect_preserving',
        frameShape: 'rect',
    },
    landscape: {
        id: 'landscape',
        label: 'Landscape (16:9)',
        aspectRatio: 16 / 9,
        backendProfile: 'aspect_preserving',
        frameShape: 'rect',
    },
    original: {
        id: 'original',
        label: 'Original Aspect Ratio',
        aspectRatio: null,
        backendProfile: 'aspect_preserving',
        frameShape: 'rect',
    },
};

export const DEFAULT_ACCEPTED_TYPES = [
    'image/jpeg',
    'image/png',
    'image/webp',
    'image/bmp',
];

export const DEFAULT_MAX_FILE_SIZE = 10 * 1024 * 1024; // 10 MB

export const resolveCropProfile = (outputProfile = 'square', customAspectRatio = null) => {
    const base = CROP_PROFILES[outputProfile] || CROP_PROFILES.square;
    if (typeof customAspectRatio === 'number' && customAspectRatio > 0) {
        return {
            ...base,
            aspectRatio: customAspectRatio,
            frameShape: Math.abs(customAspectRatio - 1) < 0.001 ? 'square' : 'rect',
        };
    }
    return base;
};
