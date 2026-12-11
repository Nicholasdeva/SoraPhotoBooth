export function setCameraPreviewMirror(video, enabled) {
    video.classList.toggle('camera-preview-mirrored', Boolean(enabled));
}

export function drawPhotoboothCover(context, image, slot, mirrored = false) {
    const scale = Math.max(slot.width / image.width, slot.height / image.height);
    const width = image.width * scale;
    const height = image.height * scale;
    const x = slot.x + (slot.width - width) / 2;
    const y = slot.y + (slot.height - height) / 2;

    context.save();
    context.beginPath();
    context.rect(slot.x, slot.y, slot.width, slot.height);
    context.clip();
    if (mirrored) {
        context.translate(slot.x + slot.width, 0);
        context.scale(-1, 1);
    }
    context.drawImage(image, x, y, width, height);
    context.restore();
}
