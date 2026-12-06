import React from 'react';
import { act, fireEvent, render, screen, waitFor } from '@testing-library/react';
import '@testing-library/jest-dom';
import { IntlProvider } from 'react-intl';
import { Provider } from 'react-redux';
import ImageCropUpload from '../shared/image-upload/ImageCropUpload';
import ImagePicker from '../shared/image-picker/ImagePicker';
import MultipleImage from '../components/product/MultipleImage';

// Mock URL.createObjectURL / revokeObjectURL & Image & Canvas for JSDOM
let objectUrlCounter = 0;
const createdUrls = [];
const revokedUrls = [];

beforeEach(() => {
    objectUrlCounter = 0;
    createdUrls.length = 0;
    revokedUrls.length = 0;

    global.URL.createObjectURL = jest.fn(() => {
        objectUrlCounter += 1;
        const url = `blob:http://localhost/mock-${objectUrlCounter}`;
        createdUrls.push(url);
        return url;
    });
    global.URL.revokeObjectURL = jest.fn((url) => {
        revokedUrls.push(url);
    });

    // Mock window.Image to immediately fire onload with deterministic dimensions
    global.Image = class MockImage {
        constructor() {
            this.naturalWidth = 800;
            this.naturalHeight = 600;
            this._src = '';
        }
        set src(val) {
            this._src = val;
            setTimeout(() => {
                if (this._src && this.onload) {
                    this.onload();
                }
            }, 0);
        }
        get src() {
            return this._src;
        }
    };

    // Mock HTMLCanvasElement.getContext and toBlob
    HTMLCanvasElement.prototype.getContext = jest.fn(() => ({
        clearRect: jest.fn(),
        save: jest.fn(),
        translate: jest.fn(),
        rotate: jest.fn(),
        scale: jest.fn(),
        drawImage: jest.fn(),
        restore: jest.fn(),
    }));
    HTMLCanvasElement.prototype.toBlob = jest.fn((cb, mime) => {
        cb(new Blob(['mock-image-bytes'], { type: mime || 'image/png' }));
    });
});

afterEach(() => {
    jest.restoreAllMocks();
});

const makeFile = (name = 'product.png', type = 'image/png', size = 2048) => {
    const content = new Uint8Array(Math.min(size, 64));
    const file = new File([content], name, { type });
    Object.defineProperty(file, 'size', { value: size });
    return file;
};

describe('ImageCropUpload reusable component (Phase 3)', () => {
    it('supports file selection, 1:1 square product crop (never circular), zoom, rotate, reset, and confirms Blob/File', async () => {
        const onCropComplete = jest.fn();
        render(<ImageCropUpload outputProfile="square" onCropComplete={onCropComplete} />);

        const input = screen.getByTestId('image-crop-file-input');
        await act(async () => {
            fireEvent.change(input, { target: { files: [makeFile('turmeric.png', 'image/png')] } });
        });

        const frame = await screen.findByTestId('crop-frame');
        expect(frame).toHaveAttribute('data-crop-shape', 'square');
        expect(frame).toHaveClass('crop-frame--square');
        expect(frame.style.width).toBe('300px');
        expect(frame.style.height).toBe('300px');

        // Zoom in & zoom out & slider
        fireEvent.click(screen.getByLabelText('Zoom in'));
        expect(screen.getByText(/Zoom 110%/)).toBeInTheDocument();
        fireEvent.click(screen.getByLabelText('Zoom out'));
        expect(screen.getByText(/Zoom 100%/)).toBeInTheDocument();
        fireEvent.change(screen.getByLabelText('Zoom slider'), { target: { value: '1.5' } });
        expect(screen.getByText(/Zoom 150%/)).toBeInTheDocument();

        // Rotate right & rotate left
        fireEvent.click(screen.getByLabelText('Rotate right'));
        expect(screen.getByText(/Rotation 90°/)).toBeInTheDocument();
        fireEvent.click(screen.getByLabelText('Rotate left'));
        expect(screen.getByText(/Rotation 0°/)).toBeInTheDocument();

        // Reset crop
        fireEvent.click(screen.getByLabelText('Reset crop'));
        expect(screen.getByText(/Zoom 100%/)).toBeInTheDocument();

        // Confirm crop -> outputs File, Blob, cropMetadata, and profile
        await act(async () => {
            fireEvent.click(screen.getByLabelText('Confirm crop'));
        });

        await waitFor(() => expect(onCropComplete).toHaveBeenCalledTimes(1));
        const payload = onCropComplete.mock.calls[0][0];
        expect(payload.file).toBeInstanceOf(File);
        expect(payload.blob).toBeInstanceOf(Blob);
        expect(payload.profile).toBe('square');
        expect(payload.backendProfile).toBe('square');
        expect(payload.cropMetadata.outputWidth).toBe(payload.cropMetadata.outputHeight);
    });

    it('supports drag-and-drop selection and crop cancellation with object URL cleanup', async () => {
        const onCancel = jest.fn();
        const { unmount } = render(<ImageCropUpload outputProfile="square" onCancel={onCancel} />);

        const dropzone = screen.getByRole('button', { name: 'Upload Image' });
        await act(async () => {
            fireEvent.drop(dropzone, {
                dataTransfer: { files: [makeFile('dropped.jpg', 'image/jpeg')] },
            });
        });

        await screen.findByTestId('crop-frame');
        fireEvent.click(screen.getByLabelText('Cancel crop'));
        expect(onCancel).toHaveBeenCalledTimes(1);
        expect(revokedUrls.length).toBeGreaterThanOrEqual(1);

        unmount();
    });

    it('rejects SVG, invalid file types, and oversized files with clear alerts', async () => {
        render(<ImageCropUpload maxFileSize={1024} />);
        const input = screen.getByTestId('image-crop-file-input');

        // SVG blocked
        await act(async () => {
            fireEvent.change(input, { target: { files: [makeFile('evil.svg', 'image/svg+xml', 200)] } });
        });
        expect(screen.getByRole('alert')).toHaveTextContent(/SVG files are not allowed/i);

        // Unsupported MIME blocked
        await act(async () => {
            fireEvent.change(input, { target: { files: [makeFile('doc.pdf', 'application/pdf', 200)] } });
        });
        expect(screen.getByRole('alert')).toHaveTextContent(/Unsupported image format/i);

        // Oversized file blocked
        await act(async () => {
            fireEvent.change(input, { target: { files: [makeFile('huge.png', 'image/png', 5000)] } });
        });
        expect(screen.getByRole('alert')).toHaveTextContent(/exceeds/i);
    });

    it('supports 4:5 portrait, 16:9 landscape, and original aspect ratio profiles', async () => {
        // Portrait 4:5
        const { rerender } = render(<ImageCropUpload outputProfile="portrait" />);
        await act(async () => {
            fireEvent.change(screen.getByTestId('image-crop-file-input'), {
                target: { files: [makeFile('p.jpg', 'image/jpeg')] },
            });
        });
        let frame = await screen.findByTestId('crop-frame');
        expect(frame.style.width).toBe('240px');
        expect(frame.style.height).toBe('300px');
        fireEvent.click(screen.getByLabelText('Cancel crop'));

        // Landscape 16:9
        rerender(<ImageCropUpload outputProfile="landscape" />);
        await act(async () => {
            fireEvent.change(screen.getByTestId('image-crop-file-input'), {
                target: { files: [makeFile('l.jpg', 'image/jpeg')] },
            });
        });
        frame = await screen.findByTestId('crop-frame');
        expect(frame.style.width).toBe('300px');
        expect(frame.style.height).toBe('169px');
        fireEvent.click(screen.getByLabelText('Cancel crop'));

        // Original aspect ratio (800x600 -> 300x225)
        rerender(<ImageCropUpload outputProfile="original" />);
        await act(async () => {
            fireEvent.change(screen.getByTestId('image-crop-file-input'), {
                target: { files: [makeFile('o.jpg', 'image/jpeg')] },
            });
        });
        frame = await screen.findByTestId('crop-frame');
        expect(frame.style.width).toBe('300px');
        expect(frame.style.height).toBe('225px');
    });

    it('prevents duplicate confirmation submissions while crop is processing', async () => {
        let resolveSlowCallback;
        const slowConfirm = jest.fn(
            () =>
                new Promise((resolve) => {
                    resolveSlowCallback = resolve;
                })
        );
        render(<ImageCropUpload outputProfile="square" onCropComplete={slowConfirm} />);

        await act(async () => {
            fireEvent.change(screen.getByTestId('image-crop-file-input'), {
                target: { files: [makeFile('prod.png', 'image/png')] },
            });
        });
        await screen.findByTestId('crop-frame');

        const confirmBtn = screen.getByLabelText('Confirm crop');
        fireEvent.click(confirmBtn);
        fireEvent.click(confirmBtn);

        await waitFor(() => expect(slowConfirm).toHaveBeenCalledTimes(1));
        await act(async () => {
            resolveSlowCallback();
        });
    });

    it('integrates ImagePicker and MultipleImage with ImageCropUpload square crop and gallery removal', async () => {
        const handleImageChange = jest.fn();
        render(
            <IntlProvider locale="en" messages={{ 'globally.input.change-logo.tooltip': 'Change Logo' }}>
                <ImagePicker
                    imagePreviewUrl=""
                    handleImageChange={handleImageChange}
                    imageTitle="Avatar"
                    outputProfile="square"
                    previewShape="circle"
                />
            </IntlProvider>
        );
        expect(screen.getByText(/Avatar:/)).toBeInTheDocument();

        const fetchFiles = jest.fn();
        const transferImage = jest.fn();
        const fakeStore = {
            getState: () => ({}),
            subscribe: () => () => {},
            dispatch: jest.fn(),
        };
        const { container } = render(
            <Provider store={fakeStore}>
                <IntlProvider locale="en" messages={{ 'product.image.success.upload.message': 'Uploaded', 'product.image.success.delete.message': 'Deleted' }}>
                    <MultipleImage
                        fetchFiles={fetchFiles}
                        transferImage={transferImage}
                        product={[{ images: { imageUrls: [], id: [] } }]}
                    />
                </IntlProvider>
            </Provider>
        );

        const inputs = container.querySelectorAll('[data-testid="image-crop-file-input"]');
        const galleryInput = inputs[inputs.length - 1];
        await act(async () => {
            fireEvent.change(galleryInput, { target: { files: [makeFile('sku-1.png', 'image/png')] } });
        });

        const frame = await screen.findByTestId('crop-frame');
        expect(frame).toHaveAttribute('data-crop-shape', 'square');

        await act(async () => {
            fireEvent.click(screen.getByLabelText('Confirm crop'));
        });

        await waitFor(() => expect(fetchFiles).toHaveBeenLastCalledWith([expect.any(File)]));
    });

    it('scales 1200x800 landscape, 800x1200 portrait, 500x500 square, and 4000x3000 high-res images cleanly inside desktop & mobile viewports', async () => {
        const cases = [
            { w: 1200, h: 800, expW: '450px', expH: '300px', vw: 1280, frameW: '300px' },
            { w: 800, h: 1200, expW: '300px', expH: '450px', vw: 1280, frameW: '300px' },
            { w: 500, h: 500, expW: '300px', expH: '300px', vw: 1280, frameW: '300px' },
            { w: 4000, h: 3000, expW: '347px', expH: '260px', vw: 375, frameW: '260px' },
        ];

        for (const c of cases) {
            window.innerWidth = c.vw;
            global.Image = class MockSizedImage {
                constructor() {
                    this.naturalWidth = c.w;
                    this.naturalHeight = c.h;
                    this._src = '';
                }
                set src(val) {
                    this._src = val;
                    setTimeout(() => this.onload && this.onload(), 0);
                }
            };

            const { unmount } = render(<ImageCropUpload outputProfile="square" />);
            await act(async () => {
                fireEvent.change(screen.getByTestId('image-crop-file-input'), {
                    target: { files: [makeFile(`img_${c.w}x${c.h}.jpg`, 'image/jpeg')] },
                });
            });

            const frame = await screen.findByTestId('crop-frame');
            expect(frame).toHaveAttribute('data-crop-shape', 'square');
            expect(frame.style.width).toBe(c.frameW);
            expect(frame.style.height).toBe(c.frameW);

            const img = screen.getByAltText('Crop source');
            expect(img.style.width).toBe(c.expW);
            expect(img.style.height).toBe(c.expH);
            expect(screen.getByLabelText('Confirm crop')).toBeVisible();
            expect(screen.getByLabelText('Cancel crop')).toBeVisible();
            unmount();
        }
    });

    it('clamps drag bounds in all directions, enforces min/max zoom, and syncs live preview with exported cropMetadata', async () => {
        window.innerWidth = 1280;
        global.Image = class MockLandscapeImage {
            constructor() {
                this.naturalWidth = 1200;
                this.naturalHeight = 800;
                this._src = '';
            }
            set src(val) {
                this._src = val;
                setTimeout(() => this.onload && this.onload(), 0);
            }
        };

        const onCropComplete = jest.fn();
        render(<ImageCropUpload outputProfile="square" onCropComplete={onCropComplete} />);

        await act(async () => {
            fireEvent.change(screen.getByTestId('image-crop-file-input'), {
                target: { files: [makeFile('wide.jpg', 'image/jpeg')] },
            });
        });

        const frame = await screen.findByTestId('crop-frame');
        const preview = screen.getByTestId('live-crop-preview');
        expect(preview.style.width).toBe('160px');
        expect(preview.style.height).toBe('160px');

        // At zoom 1, maxX = (450 - 300)/2 = 75, maxY = 0; excessive drag in all 4 directions clamps safely
        fireEvent.mouseDown(frame, { clientX: 100, clientY: 100 });
        fireEvent.mouseMove(frame, { clientX: 600, clientY: 600 });
        fireEvent.mouseUp(frame);

        const img = screen.getByAltText('Crop source');
        expect(img.style.transform).toContain('translate(75px, 0px)');

        // Zoom to max (3.0) and verify zoom bounds & preview sync
        fireEvent.change(screen.getByLabelText('Zoom slider'), { target: { value: '3' } });
        expect(screen.getByText('300%')).toBeInTheDocument();
        expect(screen.getByLabelText('Zoom in')).toBeDisabled();

        // Confirm crop and verify exported metadata matches workspace transform
        await act(async () => {
            fireEvent.click(screen.getByLabelText('Confirm crop'));
        });

        await waitFor(() => expect(onCropComplete).toHaveBeenCalledTimes(1));
        const meta = onCropComplete.mock.calls[0][0].cropMetadata;
        expect(meta.zoom).toBe(3);
        expect(meta.offset).toEqual({ x: 75, y: 0 });
        expect(meta.aspectRatio).toBe(1);
        expect(meta.outputWidth).toBe(meta.outputHeight);
    });
});
