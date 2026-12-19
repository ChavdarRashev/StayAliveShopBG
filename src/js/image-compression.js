/**
 * Shrinks a photo in the browser before it is uploaded (HTML5 Canvas, no library).
 *
 * This only SAVES TRAFFIC. The server does the whole check and re-encoding again
 * (AttachmentProcessor_CC), so nothing depends on this script: if it is missing, fails
 * or the browser cannot open the file (for example HEIC in Chrome), the original file
 * is sent and the server converts it.
 *
 * Redrawing on a canvas also drops all metadata (EXIF, including GPS).
 *
 * @param {File}   file               the chosen file
 * @param {number} maxWidthOrHeight   longest side in pixels (proportions are kept)
 * @param {number} quality            JPEG quality 0..1 to start with
 * @param {number} maxSizeMB          the result is made smaller than this when possible
 * @returns {Promise<File>}           the reduced JPEG, or the original file when nothing can be done
 */
async function compressImage(
    file,
    maxWidthOrHeight = 2500,
    quality = 0.85,
    maxSizeMB = 2
) {
    if (!file || typeof createImageBitmap !== 'function') {
        return file;
    }

    var maxBytes = maxSizeMB * 1024 * 1024;
    var bitmap = null;

    try {
        // "from-image" applies the camera rotation (EXIF orientation) before the metadata is lost
        bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
    } catch (firstError) {
        try {
            bitmap = await createImageBitmap(file);
        } catch (secondError) {
            return file; // not readable here (HEIC/HEIF in most browsers): the server converts it
        }
    }

    try {
        var scale = Math.min(1, maxWidthOrHeight / Math.max(bitmap.width, bitmap.height));
        var width = Math.max(1, Math.round(bitmap.width * scale));
        var height = Math.max(1, Math.round(bitmap.height * scale));
        var resized = scale < 1;

        var canvas = document.createElement('canvas');
        var context = canvas.getContext('2d');
        if (!context) {
            return file;
        }

        var draw = function (w, h) {
            canvas.width = w;
            canvas.height = h;
            context.fillStyle = '#ffffff'; // transparent PNG/WebP becomes white in a JPEG
            context.fillRect(0, 0, w, h);
            context.drawImage(bitmap, 0, 0, w, h);
        };
        var toBlob = function (q) {
            return new Promise(function (resolve) {
                canvas.toBlob(resolve, 'image/jpeg', q);
            });
        };

        draw(width, height);
        var q = quality;
        var blob = await toBlob(q);

        // First lower the quality, then the size, until the file is small enough
        while (blob && blob.size > maxBytes && q > 0.5) {
            q = Math.max(0.5, q - 0.1);
            blob = await toBlob(q);
        }
        while (blob && blob.size > maxBytes && Math.max(width, height) > 600) {
            width = Math.max(1, Math.round(width * 0.85));
            height = Math.max(1, Math.round(height * 0.85));
            resized = true;
            draw(width, height);
            blob = await toBlob(q);
        }

        if (!blob) {
            return file;
        }

        // A JPEG that is already small and needs no resizing stays as it is (the server removes
        // the metadata anyway); everything else is replaced by the reduced copy.
        if (file.type === 'image/jpeg' && !resized && file.size <= maxBytes && blob.size >= file.size) {
            return file;
        }

        var baseName = (file.name || 'photo').replace(/\.[^.\/\\]{1,10}$/, '');
        return new File([blob], baseName + '.jpg', { type: 'image/jpeg', lastModified: Date.now() });
    } catch (error) {
        return file;
    } finally {
        if (bitmap && typeof bitmap.close === 'function') {
            bitmap.close();
        }
    }
}
