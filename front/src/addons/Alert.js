import { Dialog, Notify } from 'quasar'
import Icon from '../components/Icon.vue'

export class Alert {
  static warning (message, subTitle = '') {
    Notify.create({
      progress: true,
      color: 'white',
      textColor: 'black',
      position: 'top',
      message,
      caption: subTitle,
      timeout: 3000,
      icon: 'warning',
      iconColor: 'warning',
      actions: [
        { icon: 'close', color: 'black', round: true, size: 'xs' }
      ],
      classes: 'text-bold'
    })
  }

  static info (message, subTitle = '') {
    Notify.create({
      progress: true,
      color: 'white',
      textColor: 'black',
      position: 'top',
      message,
      caption: subTitle,
      timeout: 3000,
      icon: 'info',
      iconColor: 'info',
      actions: [
        { icon: 'close', color: 'black', round: true, size: 'xs' }
      ],
      classes: 'text-bold'
    })
  }

  static success (message, subTitle = '') {
    Notify.create({
      progress: true,
      color: 'white',
      textColor: 'black',
      position: 'top',
      message,
      caption: subTitle,
      timeout: 3000,
      icon: 'check_circle',
      iconColor: 'positive',
      actions: [
        { icon: 'close', color: 'black', round: true, size: 'xs' }
      ],
      classes: 'text-bold'
    })
  }

  static error (message, subTitle = '') {
    Notify.create({
      progress: true,
      color: 'white',
      textColor: 'black',
      position: 'top',
      message,
      caption: subTitle,
      timeout: 3000,
      icon: 'error',
      iconColor: 'negative',
      actions: [
        { icon: 'close', color: 'black', round: true, size: 'xs' }
      ],
      classes: 'text-bold'
    })
  }

  /** Aviso de cocina en tiempo real (socket): más grande y dura más. */
  static kitchen (message, subTitle = '', type = 'info') {
    const styles = {
      NUEVO: { color: 'secondary', icon: 'notifications_active' },
      ANULADO: { color: 'negative', icon: 'cancel' },
      PREPARANDO: { color: 'primary', icon: 'outdoor_grill' },
      LISTO: { color: 'positive', icon: 'room_service' },
      CONSUMO: { color: 'accent', icon: 'swap_horiz' },
    }
    const s = styles[type] || { color: 'dark', icon: 'info' }
    Notify.create({
      progress: true,
      color: s.color,
      textColor: 'white',
      position: 'top-right',
      message,
      caption: subTitle,
      timeout: 8000,
      icon: s.icon,
      multiLine: true,
      actions: [
        { icon: 'close', color: 'white', round: true, size: 'xs' }
      ],
      classes: 'text-bold text-subtitle1'
    })
  }

  static dialog (title, message) {
    return Dialog.create({
      component: Icon,
      componentProps: {
        title,
        message,
        icon: 'warning',
        color: 'negative',
      }
    })
  }

  static confirm (message) {
    return Dialog.create({
      title: 'Confirmación',
      message,
      color: 'positive',
      ok: {
        label: 'Aceptar',
        color: 'positive'
      },
      cancel: {
        label: 'Cancelar',
        color: 'negative'
      },
    })
  }

  /** Diálogo con casillas: onOk recibe los `value` marcados. */
  static choose (title, message, items, model = items.map(i => i.value), okLabel = 'Aceptar', cancelLabel = 'Cancelar') {
    return Dialog.create({
      title,
      message,
      options: { type: 'checkbox', model, items },
      ok: { label: okLabel, color: 'primary', unelevated: true, noCaps: true },
      cancel: { label: cancelLabel, flat: true, noCaps: true },
    })
  }

  static dialogPrompt (message) {
    return Dialog.create({
      title: 'Confirmación',
      message,
      color: 'positive',
      ok: {
        label: 'Aceptar',
        color: 'positive'
      },
      cancel: {
        label: 'Cancelar',
        color: 'negative'
      },
      prompt: {
        model: '',
        type: 'text',
        label: 'Ingrese el texto',
      }
    })
  }
}
