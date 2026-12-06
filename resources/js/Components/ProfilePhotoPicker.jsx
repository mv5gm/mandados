import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import { useRef, useState } from 'react';

const MAX_BYTES = 500 * 1024;
const MAX_DIMENSION = 1280;

function loadImage(file) {
    return new Promise((resolve, reject) => {
        const url = URL.createObjectURL(file);
        const image = new Image();

        image.onload = () => {
            URL.revokeObjectURL(url);
            resolve(image);
        };

        image.onerror = () => {
            URL.revokeObjectURL(url);
            reject(new Error('No se pudo leer la imagen.'));
        };

        image.src = url;
    });
}

function fitDimensions(width, height, max) {
    if (width <= max && height <= max) {
        return { width, height };
    }

    const scale = Math.min(max / width, max / height);

    return {
        width: Math.max(1, Math.round(width * scale)),
        height: Math.max(1, Math.round(height * scale)),
    };
}

function renderImage(image, width, height, quality) {
    return new Promise((resolve, reject) => {
        const canvas = document.createElement('canvas');
        canvas.width = width;
        canvas.height = height;

        const context = canvas.getContext('2d');
        context.fillStyle = '#ffffff';
        context.fillRect(0, 0, width, height);
        context.imageSmoothingQuality = 'high';
        context.drawImage(image, 0, 0, width, height);

        canvas.toBlob(
            (blob) => {
                if (blob) {
                    resolve(blob);
                } else {
                    reject(new Error('No se pudo procesar la imagen.'));
                }
            },
            'image/jpeg',
            quality,
        );
    });
}

async function compressImage(file) {
    if (!file.type.startsWith('image/') || file.type === 'image/gif') {
        return file;
    }

    if (file.size <= MAX_BYTES) {
        return file;
    }

    const image = await loadImage(file);
    let { width, height } = fitDimensions(
        image.width,
        image.height,
        MAX_DIMENSION,
    );
    let quality = 0.9;
    let blob = await renderImage(image, width, height, quality);

    while (blob.size > MAX_BYTES && quality > 0.4) {
        quality = Math.max(0.4, quality - 0.1);
        blob = await renderImage(image, width, height, quality);
    }

    while (blob.size > MAX_BYTES && Math.max(width, height) > 320) {
        width = Math.max(1, Math.round(width * 0.8));
        height = Math.max(1, Math.round(height * 0.8));
        quality = 0.7;
        blob = await renderImage(image, width, height, quality);
    }

    const baseName = file.name.replace(/\.[^.]+$/, '') || 'foto-perfil';

    return new File([blob], `${baseName}.jpg`, {
        type: 'image/jpeg',
        lastModified: Date.now(),
    });
}

export default function ProfilePhotoPicker({
    id = 'foto_perfil',
    label = 'Foto de perfil',
    preview,
    onChange,
    onRemove,
    error,
}) {
    const inputRef = useRef(null);
    const [processing, setProcessing] = useState(false);
    const [localError, setLocalError] = useState(null);

    const seleccionar = async (event) => {
        const file = event.target.files?.[0] ?? null;

        setLocalError(null);

        if (!file) {
            onChange(null);

            return;
        }

        setProcessing(true);

        try {
            onChange(await compressImage(file));
        } catch {
            setLocalError(
                'No se pudo optimizar la imagen. Intenta con otra imagen.',
            );

            if (inputRef.current) {
                inputRef.current.value = '';
            }

            onChange(null);
        } finally {
            setProcessing(false);
        }
    };

    const quitar = () => {
        if (inputRef.current) {
            inputRef.current.value = '';
        }

        onRemove();
    };

    return (
        <div>
            <InputLabel htmlFor={id} value={label} />

            <div className="d-flex flex-wrap align-items-center gap-3 mt-1">
                {preview ? (
                    <img
                        src={preview}
                        alt="Vista previa de la foto de perfil"
                        className="avatar-circle avatar-circle-lg avatar-photo"
                    />
                ) : (
                    <span className="avatar-circle avatar-circle-lg bg-primary-subtle text-primary-emphasis">
                        <i className="bi bi-person"></i>
                    </span>
                )}

                <div className="flex-grow-1">
                    <input
                        ref={inputRef}
                        id={id}
                        type="file"
                        className="form-control"
                        accept="image/jpeg,image/png,image/webp"
                        onChange={seleccionar}
                        disabled={processing}
                    />
                    <div className="form-text">
                        {processing
                            ? 'Optimizando imagen…'
                            : 'JPG, PNG o WEBP. La imagen se optimiza automáticamente a un máximo de 500 KB.'}
                    </div>
                </div>

                {preview && !processing && (
                    <button
                        type="button"
                        className="btn btn-sm btn-outline-danger"
                        onClick={quitar}
                    >
                        <i className="bi bi-trash"></i>
                        <span className="d-none d-sm-inline ms-1">Quitar</span>
                    </button>
                )}
            </div>

            <InputError message={localError || error} />
        </div>
    );
}
