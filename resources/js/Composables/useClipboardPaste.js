import { ref } from 'vue';

export function useClipboardPaste(onFilesAdded = null) {
    const isPasting = ref(false);

    const formatFileSize = (bytes) => {
        if (!bytes || bytes === 0) return '0 B';
        const k = 1024;
        const sizes = ['B', 'KB', 'MB', 'GB'];
        const i = Math.floor(Math.log(bytes) / Math.log(k));
        return parseFloat((bytes / Math.pow(k, i)).toFixed(1)) + ' ' + sizes[i];
    };

    const handlePaste = (event) => {
        const clipboardData = event.clipboardData || window.clipboardData;
        if (!clipboardData || !clipboardData.items) return [];

        const extractedFiles = [];
        const items = clipboardData.items;

        for (let i = 0; i < items.length; i++) {
            const item = items[i];

            if (item.kind === 'file') {
                const file = item.getAsFile();
                if (!file) continue;

                // If image from screenshot/clipboard without proper filename
                if (file.type.startsWith('image/') && (file.name === 'image.png' || file.name === 'blob' || !file.name)) {
                    const ext = file.type.split('/')[1] || 'png';
                    const newFileName = `pasted_image_${Date.now()}_${i + 1}.${ext}`;
                    const renamedFile = new File([file], newFileName, { type: file.type });
                    extractedFiles.push(renamedFile);
                } else {
                    extractedFiles.push(file);
                }
            }
        }

        if (extractedFiles.length > 0) {
            // If pasted only images, prevent pasting default text representation
            const hasOnlyImages = extractedFiles.every((f) => f.type.startsWith('image/'));
            if (hasOnlyImages && !clipboardData.getData('text/plain')) {
                event.preventDefault();
            }

            if (typeof onFilesAdded === 'function') {
                onFilesAdded(extractedFiles);
            }
        }

        return extractedFiles;
    };

    const handleDrop = (event) => {
        event.preventDefault();
        const dataTransfer = event.dataTransfer;
        if (!dataTransfer || !dataTransfer.files) return [];

        const droppedFiles = Array.from(dataTransfer.files);
        if (droppedFiles.length > 0 && typeof onFilesAdded === 'function') {
            onFilesAdded(droppedFiles);
        }
        return droppedFiles;
    };

    return {
        isPasting,
        handlePaste,
        handleDrop,
        formatFileSize,
    };
}
