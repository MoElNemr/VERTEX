import { alertController, toastController } from '@ionic/vue';

let activeToast = null;

export async function showToast(message, type = 'success', duration = 3500) {
  if (!message) return;

  const colorMap = {
    success: 'success',
    error: 'danger',
    warning: 'warning',
    info: 'primary',
  };

  if (activeToast) {
    try {
      await activeToast.dismiss();
    } catch {
      // ignore if already dismissed
    }
    activeToast = null;
  }

  const toast = await toastController.create({
    message: String(message),
    duration,
    position: 'top',
    color: colorMap[type] || 'primary',
    cssClass: 'vertex-toast',
    buttons: [
      {
        text: 'إغلاق',
        role: 'cancel',
      },
    ],
  });

  activeToast = toast;
  toast.onDidDismiss().then(() => {
    if (activeToast === toast) {
      activeToast = null;
    }
  });

  await toast.present();
}

export async function showConfirm({
  header = 'تأكيد الإجراء',
  message,
  confirmText = 'تأكيد',
  cancelText = 'إلغاء',
  destructive = false,
}) {
  return new Promise((resolve) => {
    let settled = false;
    const finish = (value) => {
      if (!settled) {
        settled = true;
        resolve(value);
      }
    };

    alertController
      .create({
        header,
        message,
        cssClass: 'vertex-alert',
        buttons: [
          {
            text: cancelText,
            role: 'cancel',
            handler: () => finish(false),
          },
          {
            text: confirmText,
            role: destructive ? 'destructive' : 'confirm',
            handler: () => finish(true),
          },
        ],
      })
      .then((alert) => {
        alert.onDidDismiss().then((ev) => {
          finish(ev.role === 'confirm' || ev.role === 'destructive');
        });
        return alert.present();
      })
      .catch(() => finish(false));
  });
}
