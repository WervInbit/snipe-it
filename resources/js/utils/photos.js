/** What the server accepts at most, with some room to spare. */
const MAX_BYTES = 5 * 1024 * 1024;
const MAX_PIXELS = 24_000_000;
const LONGEST_SIDE = 3000;
const THUMBNAIL_SIDE = 80;

const makeSmaller = async (image, name) => {
    const scale = Math.min(1, LONGEST_SIDE / Math.max(image.width, image.height));
    const canvas = document.createElement('canvas');
    canvas.width = Math.round(image.width * scale);
    canvas.height = Math.round(image.height * scale);
    canvas.getContext('2d').drawImage(image, 0, 0, canvas.width, canvas.height);
    const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.85));

    return blob && new File([blob], `${name.replace(/\.[^.]*$/, '')}.jpg`, { type: 'image/jpeg' });
};

/** A canvas, because the content security policy does not allow blob: addresses for images. */
const drawThumbnail = (image) => {
    const canvas = document.createElement('canvas');
    canvas.width = THUMBNAIL_SIDE;
    canvas.height = THUMBNAIL_SIDE;
    const side = Math.min(image.width, image.height);
    canvas.getContext('2d').drawImage(
        image,
        (image.width - side) / 2,
        (image.height - side) / 2,
        side,
        side,
        0,
        0,
        canvas.width,
        canvas.height
    );

    return canvas;
};

/**
 * Make a chosen photo ready to be sent, now or later.
 *
 * A phone may throw away a picture from the camera while the page waits for a
 * connection, so the picture itself is kept instead of a reference to it.
 * Pictures that are too large for the server are made smaller. Fails when the
 * picture cannot be read at all.
 */
export async function preparePhoto(file) {
    const copy = new File([await file.arrayBuffer()], file.name, { type: file.type });
    let image;

    try {
        image = await createImageBitmap(copy);
    } catch {
        // This browser cannot show it. The server decides whether it is a photo.
        return { file: copy, thumbnail: null };
    }

    try {
        const fits = copy.size <= MAX_BYTES && image.width * image.height <= MAX_PIXELS;

        return {
            file: fits ? copy : (await makeSmaller(image, file.name)) || copy,
            thumbnail: drawThumbnail(image),
        };
    } finally {
        image.close();
    }
}

/** crypto.randomUUID() only exists on https. */
export const newKey = () => Array.from(
    crypto.getRandomValues(new Uint8Array(16)),
    (byte) => byte.toString(16).padStart(2, '0')
).join('');
