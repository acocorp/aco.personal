const SIZE = 256;

const square = async (file) => {
    const image = await createImageBitmap(file);
    const side = Math.min(image.width, image.height);
    const canvas = document.createElement('canvas');
    const context = canvas.getContext('2d');

    canvas.width = SIZE;
    canvas.height = SIZE;
    context.imageSmoothingQuality = 'high';
    context.drawImage(image, (image.width - side) / 2, (image.height - side) / 2, side, side, 0, 0, SIZE, SIZE);
    image.close();

    const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/webp', 0.9));

    return new File([blob], `avatar.${blob.type.split('/')[1]}`, { type: blob.type });
};

export default (model, unreadable) => ({
    busy: false,
    error: '',

    async pick(event) {
        const [file] = event.target.files;
        event.target.value = '';

        if (!file) {
            return;
        }

        this.error = '';

        let photo;

        try {
            photo = await square(file);
        } catch {
            this.error = unreadable;

            return;
        }

        this.busy = true;
        this.$wire.upload(model, photo, () => (this.busy = false), () => (this.busy = false));
    },
});
