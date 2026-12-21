import { onUnmounted, ref } from 'vue';
import { Camera, CameraResultType, CameraSource } from '@capacitor/camera';
import { showToast } from '@/services/notifications';
import { isNativePlatform } from '@/services/platform';

export function formatFileSize(bytes) {
  if (!bytes || Number.isNaN(Number(bytes))) {
    return '';
  }
  const kb = Number(bytes) / 1024;
  if (kb < 1024) {
    return `${Math.round(kb)} KB`;
  }
  return `${(kb / 1024).toFixed(1)} MB`;
}

export function useMediaUpload({ isReadOnly = null } = {}) {
  const attachmentInput = ref(null);
  const cameraFallbackInput = ref(null);
  const selectedFile = ref(null);
  const selectedFilePreviewUrl = ref(null);
  const selectedFileType = ref(null);

  function setAttachmentInput(el) {
    attachmentInput.value = el;
  }

  function setCameraFallbackInput(el) {
    cameraFallbackInput.value = el;
  }

  function clearSelectedFile() {
    if (selectedFilePreviewUrl.value) {
      URL.revokeObjectURL(selectedFilePreviewUrl.value);
    }
    selectedFile.value = null;
    selectedFilePreviewUrl.value = null;
    selectedFileType.value = null;
    if (attachmentInput.value) {
      attachmentInput.value.value = '';
    }
    if (cameraFallbackInput.value) {
      cameraFallbackInput.value.value = '';
    }
  }

  function assignSelectedFile(file) {
    if (!file) {
      return;
    }
    if (file.size > 15 * 1024 * 1024) {
      showToast('حجم الملف يجب ألا يتجاوز 15 ميجابايت.', 'error');
      clearSelectedFile();
      return;
    }

    clearSelectedFile();
    selectedFile.value = file;
    if (file.type.startsWith('image/')) {
      selectedFileType.value = 'image';
      selectedFilePreviewUrl.value = URL.createObjectURL(file);
    } else if (file.type.startsWith('audio/')) {
      selectedFileType.value = 'audio';
    } else if (file.type.startsWith('video/')) {
      selectedFileType.value = 'video';
    } else {
      selectedFileType.value = 'document';
    }
  }

  function handleFileSelect(event) {
    const file = event.target?.files?.[0];
    if (file) {
      assignSelectedFile(file);
    }
  }

  function triggerFilePicker() {
    if (isReadOnly?.value || !attachmentInput.value) {
      return;
    }
    attachmentInput.value.click();
  }

  async function triggerCameraCapture() {
    if (isReadOnly?.value) {
      return;
    }
    if (!isNativePlatform()) {
      cameraFallbackInput.value?.click();
      return;
    }
    try {
      const photo = await Camera.getPhoto({
        quality: 85,
        allowEditing: false,
        resultType: CameraResultType.Uri,
        source: CameraSource.Prompt,
      });
      if (!photo?.webPath) {
        return;
      }
      const response = await fetch(photo.webPath);
      const blob = await response.blob();
      if (blob.size > 15 * 1024 * 1024) {
        showToast('حجم الصورة يجب ألا يتجاوز 15 ميجابايت.', 'error');
        return;
      }
      const ext = photo.format || 'jpg';
      const file = new File([blob], `camera-${Date.now()}.${ext}`, {
        type: blob.type || `image/${ext === 'jpg' ? 'jpeg' : ext}`,
      });
      assignSelectedFile(file);
    } catch (err) {
      if (err?.message && !String(err.message).toLowerCase().includes('cancel')) {
        showToast('تعذر التقاط الصورة بالكاميرا.', 'error');
      }
    }
  }

  onUnmounted(() => {
    clearSelectedFile();
  });

  return {
    attachmentInput,
    cameraFallbackInput,
    selectedFile,
    selectedFilePreviewUrl,
    selectedFileType,
    setAttachmentInput,
    setCameraFallbackInput,
    assignSelectedFile,
    handleFileSelect,
    triggerFilePicker,
    triggerCameraCapture,
    clearSelectedFile,
  };
}
