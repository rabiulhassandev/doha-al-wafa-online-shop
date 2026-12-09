/**
 * Uploads product photos one at a time and keeps their pixel dimensions.
 */
const COMPRESS_ABOVE_BYTES = 8 * 1024 * 1024;

export default (uploadUrl, maxPhotoBytes) => ({
    busy: false,
    done: 0,
    total: 0,
    error: null,

    async upload(fileList) {
        const files = [...(fileList ?? [])];

        if (files.length === 0 || this.busy) {
            return;
        }

        this.busy = true;
        this.done = 0;
        this.total = files.length;
        this.error = null;

        for (const file of files) {
            if (file.size > maxPhotoBytes) {
                this.error = `“${file.name}” exceeds the 30 MB per-photo limit.`;
                break;
            }

            try {
                const photo = await preparePhoto(file);
                const body = new FormData();
                body.append('images[]', photo, photo.name);

                const response = await fetch(uploadUrl, {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    },
                    body,
                });

                if (!response.ok || response.redirected) {
                    this.error = await errorMessage(response, file.name);
                    break;
                }

                const result = await response.json().catch(() => null);
                if (result?.uploaded !== 1) {
                    this.error = `The server did not confirm “${file.name}”. Refresh the gallery before trying again.`;
                    break;
                }

                this.done++;
            } catch {
                this.error = `“${file.name}” could not be uploaded. Check your connection and try again.`;
                break;
            }
        }

        if (this.error === null) {
            window.location.reload();

            return;
        }

        this.busy = false;

        if (this.done > 0) {
            this.error += ` ${this.done} of ${this.total} photos were uploaded. Reload the page to see them.`;
        }
    },
});

async function preparePhoto(file) {
    if (file.type !== 'image/jpeg' || file.size <= COMPRESS_ABOVE_BYTES || typeof createImageBitmap !== 'function') {
        return file;
    }

    let bitmap;
    let canvas;
    try {
        bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
        canvas = document.createElement('canvas');
        canvas.width = bitmap.width;
        canvas.height = bitmap.height;
        const context = canvas.getContext('2d');
        if (!context) {
            return file;
        }

        context.drawImage(bitmap, 0, 0);
        const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.9));

        return blob?.type === 'image/jpeg' && blob.size > 0 && blob.size < file.size
            ? new File([blob], file.name, { type: blob.type })
            : file;
    } catch {
        return file;
    } finally {
        bitmap?.close();
        if (canvas) {
            canvas.width = canvas.height = 0;
        }
    }
}

async function errorMessage(response, fileName) {
    if (response.redirected || response.status === 401 || response.status === 419) {
        return 'Your admin session may have expired. Refresh the page and sign in again before uploading.';
    }

    if (response.status === 413) {
        return `The web server rejected “${fileName}” because the upload is too large. Try a smaller file.`;
    }

    const data = await response.json().catch(() => null);
    const firstError = Object.values(data?.errors ?? {})[0]?.[0];
    if (firstError || (data?.reference && data?.message)) {
        return firstError ?? data.message;
    }

    const ray = response.headers.get('cf-ray');
    const reference = ray ? ` Cloudflare reference: ${ray}.` : '';
    if ([408, 504, 524].includes(response.status)) {
        return `The upload of “${fileName}” timed out (HTTP ${response.status}). Refresh the gallery before trying again.${reference}`;
    }

    return `“${fileName}” could not be uploaded (HTTP ${response.status}).${reference}`;
}
