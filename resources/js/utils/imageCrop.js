/**
 * Crop popup for upload boxes that need a square picture: every box whose hint asks for a square image, or that has
 * data-crop-square="350-550" (smallest-largest side in px). A picked, dropped or pasted image that is not square or is larger than allowed opens the popup
 * and the cut-out replaces the file. Images that already fit, and ones too small to cut, are passed on unchanged
 * (utils/formValidation.js then accepts or refuses them as before).
 */
import Cropper from 'cropperjs';
import 'cropperjs/dist/cropper.css';
import './imageCrop.css';

const CROPPABLE = /^image\/(jpeg|png|gif|webp)$/;

function tr(key, fallback) {
    const v = window.__ ? window.__(key) : key;
    return v && v !== key ? v : fallback;
}

function load(url) {
    return new Promise(resolve => {
        const img = new Image();
        img.onload = () => resolve(img);
        img.onerror = () => resolve(null);
        img.src = url;
    });
}

// The popup for one image; resolves with the new File, or null when cancelled.
async function cropOne(file, url, min, max, target) {
    let cropper = null;
    const box = document.createElement('div');
    box.className = 'img-crop';
    const img = document.createElement('img');
    img.src = url;
    img.alt = file.name;
    box.appendChild(img);
    const hint = document.createElement('p');
    hint.className = 'img-crop__hint';
    hint.textContent = tr('crop_image_hint', 'Drag or resize the square to choose the part to keep.');
    const html = document.createElement('div');
    html.append(box, hint);

    const result = await window.Swal.fire({
        target,
        title: tr('crop_image', 'Crop image'),
        html,
        width: 640,
        showCancelButton: true,
        confirmButtonText: tr('save', 'Save'),
        cancelButtonText: tr('cancel', 'Cancel'),
        confirmButtonColor: 'var(--theme-primary-500)',
        allowOutsideClick: false,
        didOpen: () => {
            cropper = new Cropper(img, {
                aspectRatio: 1,
                viewMode: 1,
                autoCropArea: 1,
                zoomable: false,
                // never smaller than the smallest allowed picture (it would have to be blown up)
                cropend() {
                    const data = cropper.getData();
                    if (data.width < min) cropper.setData({ width: min, height: min });
                },
            });
        },
        preConfirm: () => {
            const side = Math.min(max, Math.max(min, Math.round(cropper.getData().width)));
            const type = file.type === 'image/gif' ? 'image/png' : file.type;
            const canvas = cropper.getCroppedCanvas({ width: side, height: side, imageSmoothingQuality: 'high' });
            if (!canvas) return false; // the crop tool is still loading: keep the popup open
            return new Promise(resolve => canvas.toBlob(blob => {
                const ext = type === 'image/jpeg' ? 'jpg' : type.split('/')[1];
                resolve(new File([blob], file.name.replace(/\.[^.]*$/, '') + '.' + ext, { type }));
            }, type, 0.92));
        },
        willClose: () => { if (cropper) cropper.destroy(); },
    });
    return result.isConfirmed ? result.value : null;
}

/** The files to upload, in order: cropped where needed; a cancelled one is left out. */
export async function cropFiles(files, rule, target = document.body) {
    const [min, max] = String(rule || '').split('-').map(Number);
    if (!min || !max || !window.Swal) return files;
    const out = [];
    for (const file of files) {
        if (!CROPPABLE.test(file.type)) { out.push(file); continue; }
        const url = URL.createObjectURL(file);
        const img = await load(url);
        const w = img ? img.naturalWidth : 0;
        const h = img ? img.naturalHeight : 0;
        const fits = w === h && w >= min && w <= max;
        if (!img || fits || Math.min(w, h) < min) {
            out.push(file);
        } else {
            const cropped = await cropOne(file, url, min, max, target);
            if (cropped) out.push(cropped);
        }
        URL.revokeObjectURL(url);
    }
    return out;
}
