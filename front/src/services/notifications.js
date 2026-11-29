import { alertController, toastController } from '@ionic/vue';

export async function showToast(message, type = 'success', duration = 4000) {
  if (!message) return;

  const colorMap = {
    success: 'success',
    error: 'danger',
    warning: 'warning',
    info: 'primary',
  };

  const toast = await toastController.create({
    message: String(message),
    duration,
    position: 'bottom',
    color: colorMap[type] || 'primary',
    buttons: [
      {
        text: 'إغلاق',
        role: 'cancel',
      },
    ],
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
