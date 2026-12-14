const TYPES = ['image/jpeg', 'image/png', 'image/webp'];
const LARGE_JPEG = 8 * 1024 * 1024;
const DEFAULT_QUALITY = 85;
const OPTIMIZED_MAX_HEIGHT = 4096;

export default ({ maxBytes, targetWidth = null }) => ({
    photos: [],
    nextPhotoId: 0,
    preparing: false,
    error: '',
    activeIndex: null,
    saving: false,
    editorError: '',
    rotation: 0,
    ratio: '',
    longestSide: '',
    quality: DEFAULT_QUALITY,
    bitmap: null,

    init() {
        this.form = this.$el.closest('form');
        this.guardSubmit = (event) => {
            if (this.preparing || this.activeIndex !== null || this.photos.some(({ file }) => file.size > maxBytes)) {
                event.preventDefault();
                event.stopImmediatePropagation();
                this.error = this.preparing ? 'Wait for the photos to finish preparing.' : 'Finish editing or resize the photos that are too large.';
            }
        };
        this.form?.addEventListener('submit', this.guardSubmit, true);
    },

    destroy() {
        this.form?.removeEventListener('submit', this.guardSubmit, true);
        this.photos.forEach(({ url }) => URL.revokeObjectURL(url));
        this.bitmap?.close?.();
    },

    async choose(input) {
        this.photos.forEach(({ url }) => URL.revokeObjectURL(url));
        this.photos = [];
        this.error = '';
        this.preparing = true;
        const files = Array.from(input.files);
        const unsupported = files.filter((file) => file.type && !TYPES.includes(file.type));

        if (unsupported.length) {
            this.error = 'Choose JPG, PNG or WebP photos.';
        }

        try {
            for (const original of files.filter((file) => !unsupported.includes(file))) {
                const file = await preparePhoto(original, targetWidth, maxBytes);
                this.photos.push({ id: ++this.nextPhotoId, original, file, url: URL.createObjectURL(file), settings: null });
            }
            this.syncFiles();
        } catch {
            this.error = 'This browser could not prepare the selected photos. Choose them again and retry.';
            this.photos.forEach(({ url }) => URL.revokeObjectURL(url));
            this.photos = [];
            input.value = '';
        } finally {
            this.preparing = false;
        }
    },

    syncFiles() {
        const transfer = new DataTransfer();
        this.photos.forEach(({ file }) => transfer.items.add(file));
        this.$refs.fileInput.files = transfer.files;
    },

    removePhoto(index) {
        const [photo] = this.photos.splice(index, 1);
        URL.revokeObjectURL(photo.url);
        this.syncFiles();
        this.error = '';
    },

    async editPhoto(index) {
        const photo = this.photos[index];
        this.activeIndex = index;
        this.editorError = '';
        this.saving = true;
        this.$refs.editor.showModal();
        this.resetEdits(photo.settings);

        try {
            this.bitmap = await decodePhoto(photo.original);
            this.drawPreview();
        } catch {
            this.editorError = 'This photo could not be opened. Export it as JPG, PNG or WebP and select it again.';
        } finally {
            this.saving = false;
        }
    },

    closeEditor() {
        if (this.saving) {
            return;
        }

        this.$refs.editor.close();
        this.activeIndex = null;
        this.bitmap?.close?.();
        this.bitmap = null;
        this.$refs.previewCanvas.width = 1;
        this.$refs.previewCanvas.height = 1;
    },

    resetEdits(settings = null) {
        this.rotation = settings?.rotation ?? 0;
        this.ratio = settings?.ratio ?? '';
        this.longestSide = settings?.longestSide ?? (targetWidth ? 'optimized' : '');
        this.quality = settings?.quality ?? DEFAULT_QUALITY;
        this.drawPreview();
    },

    rotate(step) {
        this.rotation = (this.rotation + step + 360) % 360;
        this.drawPreview();
    },

    get settings() {
        return {
            rotation: this.rotation,
            ratio: this.ratio,
            longestSide: this.longestSide,
            fitWidth: this.longestSide === 'optimized' ? targetWidth : null,
            quality: this.quality,
        };
    },

    get dimensions() {
        if (!this.bitmap) {
            return '';
        }

        const { width, height } = geometry(this.bitmap, this.settings);
        return `${width} × ${height} px`;
    },

    drawPreview() {
        if (this.bitmap) {
            drawPhoto(this.$refs.previewCanvas, this.bitmap, this.settings, 720);
        }
    },

    async applyEdits() {
        if (!this.bitmap || this.saving) {
            return;
        }

        const photo = this.photos[this.activeIndex];
        const settings = this.settings;
        const canvas = document.createElement('canvas');
        this.saving = true;
        this.editorError = '';

        try {
            drawPhoto(canvas, this.bitmap, settings);
            const file = await encodePhoto(canvas, photo.original, settings.quality);

            if (file.size > maxBytes) {
                this.editorError = `The edited photo is ${this.sizeLabel(file.size)}. Lower the quality or longest edge to fit the ${this.sizeLabel(maxBytes)} limit.`;
                return;
            }

            URL.revokeObjectURL(photo.url);
            photo.file = file;
            photo.url = URL.createObjectURL(file);
            photo.settings = settings;
            this.syncFiles();
            this.error = '';
        } catch {
            this.editorError = 'The browser could not save this edit. Try a smaller longest edge.';
            return;
        } finally {
            this.saving = false;
            canvas.width = canvas.height = 1;
        }

        this.closeEditor();
    },

    sizeLabel(bytes) {
        return bytes < 1024 * 1024 ? `${Math.ceil(bytes / 1024)} KB` : `${Number((bytes / (1024 * 1024)).toFixed(2))} MB`;
    },

    tooLarge(file) {
        return file.size > maxBytes;
    },
});

async function decodePhoto(file) {
    if (typeof createImageBitmap === 'function') {
        try {
            return await createImageBitmap(file, { imageOrientation: 'from-image' });
        } catch {
            // Some devices can decode a photo in an image element even when bitmap creation fails.
        }
    }

    const url = URL.createObjectURL(file);
    const image = new Image();
    try {
        image.src = url;
        await image.decode();
        return image;
    } finally {
        URL.revokeObjectURL(url);
    }
}

function geometry(bitmap, { ratio, rotation, longestSide, fitWidth }, previewLimit = Infinity) {
    const sourceWidth = bitmap.naturalWidth ?? bitmap.width;
    const sourceHeight = bitmap.naturalHeight ?? bitmap.height;
    const sideways = rotation % 180 !== 0;
    const frameWidth = sideways ? sourceHeight : sourceWidth;
    const frameHeight = sideways ? sourceWidth : sourceHeight;
    const cropWidth = ratio ? Math.min(frameWidth, frameHeight * Number(ratio)) : frameWidth;
    const cropHeight = ratio ? Math.min(frameHeight, frameWidth / Number(ratio)) : frameHeight;
    const limit = Math.min(Number(longestSide) > 0 ? Number(longestSide) : Infinity, previewLimit);
    const fitScale = fitWidth ? Math.min(fitWidth / cropWidth, OPTIMIZED_MAX_HEIGHT / cropHeight) : 1;
    const scale = Math.min(1, fitScale, limit / Math.max(cropWidth, cropHeight));

    return {
        sourceWidth,
        sourceHeight,
        scale,
        width: Math.max(1, Math.round(cropWidth * scale)),
        height: Math.max(1, Math.round(cropHeight * scale)),
    };
}

function drawPhoto(canvas, bitmap, settings, previewLimit) {
    const { sourceWidth, sourceHeight, scale, width, height } = geometry(bitmap, settings, previewLimit);
    canvas.width = width;
    canvas.height = height;
    const context = canvas.getContext('2d');
    if (!context) {
        throw new Error('Photo editor canvas is unavailable');
    }

    context.translate(width / 2, height / 2);
    context.rotate(settings.rotation * Math.PI / 180);
    context.drawImage(bitmap, -sourceWidth * scale / 2, -sourceHeight * scale / 2, sourceWidth * scale, sourceHeight * scale);
}

async function encodePhoto(canvas, original, quality) {
    const type = original.type === 'image/jpeg' ? 'image/jpeg' : 'image/webp';
    const blob = await new Promise((resolve) => canvas.toBlob(resolve, type, Number(quality) / 100));
    if (!blob?.size) {
        throw new Error('Photo could not be encoded');
    }

    const extension = { 'image/jpeg': 'jpg', 'image/webp': 'webp', 'image/png': 'png' }[blob.type];
    return new File([blob], original.name.replace(/\.[^.]+$/, '') + '.' + extension, { type: blob.type });
}

async function preparePhoto(file, targetWidth, maxBytes) {
    if (!targetWidth && file.size <= maxBytes && !(file.type === 'image/jpeg' && file.size > LARGE_JPEG)) {
        return file;
    }

    let bitmap;
    const canvas = document.createElement('canvas');
    try {
        bitmap = await decodePhoto(file);
        const settings = { rotation: 0, fitWidth: targetWidth };
        const { scale } = geometry(bitmap, settings);
        if (scale === 1 && file.size <= maxBytes && file.size <= LARGE_JPEG) {
            return file;
        }

        drawPhoto(canvas, bitmap, settings);
        const prepared = await encodePhoto(canvas, file, targetWidth ? DEFAULT_QUALITY : 90);
        return scale < 1 || prepared.size < file.size ? prepared : file;
    } catch {
        return file;
    } finally {
        bitmap?.close?.();
        canvas.width = canvas.height = 1;
    }
}
