# StockMate POS — Phase 3: `ImageCropUpload` Component & UI Guide

**Component Path:** `resources/pos/src/shared/image-upload/ImageCropUpload.js`

---

## 1. Component API

| Prop | Type | Default | Description |
|---|---|---|---|
| `outputProfile` | `'square' \| 'portrait' \| 'landscape' \| 'original'` | `'square'` | Selects crop aspect profile & backend profile hint |
| `aspectRatio` | `number \| null` | `null` | Optional custom aspect ratio override (e.g. `1`, `16/9`) |
| `maxFileSize` | `number` | `10485760` (10 MB) | Client-side max file size in bytes |
| `acceptedTypes` | `string[]` | `['image/jpeg','image/png','image/webp','image/bmp']` | Allowed MIME types (SVG is always blocked) |
| `initialImage` | `string` | `''` | Existing image URL to display as thumbnail |
| `onCropComplete` | `({ file, blob, previewUrl, profile, backendProfile, cropMetadata }) => void` | — | Callback invoked when user confirms crop |
| `onCancel` | `() => void` | — | Callback invoked when user cancels crop modal |
| `disabled` | `boolean` | `false` | Disables selection & dropzone |
| `multiple` | `boolean` | `false` | Enables sequential cropping of multiple selected files |
| `previewShape` | `'square' \| 'circle'` | `'square'` | Dropzone thumbnail shape only (crop frame is always square/rect) |

---

## 2. Usage Example (Product `1:1` Square Crop)
```jsx
<ImageCropUpload
    outputProfile="square"
    label="Product Image"
    initialImage={existingImageUrl}
    onCropComplete={({ file, profile }) => {
        // Phase 4: append `file` to FormData('images[0]', file)
    }}
/>
```

---

## 3. Supported Crop Profiles & Responsive Controls
- **Square (`1:1`):** Products, variations, categories, brands, avatars (`300×300` 4-corner square workspace -> `500×500` WebP on backend).
- **Portrait (`4:5`):** `240×300` workspace -> `aspect_preserving` max `500px` WebP on backend.
- **Landscape (`16:9`):** `300×169` workspace -> `aspect_preserving` max `500px` WebP on backend.
- **Original:** Uses natural `width / height` ratio -> `aspect_preserving` max `500px` WebP on backend.
- **Controls & Accessibility:** Keyboard-activatable dropzone (`Enter`/`Space`), ARIA labels on all zoom/rotate/reset/cancel/confirm buttons, `role="alert"` errors, single-column responsive modal layout below `768px` (`max-width: calc(100vw - 4.5rem)`).
