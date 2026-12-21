// Carritos: los negocios que venden en el local (Tenté, Ricoza…), cada uno con su menú, color y logo.
// El backend sólo devuelve los del usuario; se guardan en el store y en localStorage para abrir sin conexión.
import { useCounterStore } from '../stores/example-store'

const IMG = (import.meta.env.VITE_API_BACK || '').replace(/\/api\/?$/, '')

/** Carritos del usuario, incluidos los desactivados (sirven para filtrar el historial). */
export const misCarritos = () => useCounterStore().carritos
/** Carritos donde se puede vender ahora. */
export const carritosVenta = () => misCarritos().filter(c => c.activo)
export const variosCarritos = () => misCarritos().length > 1
export const buscarCarrito = id => misCarritos().find(c => c.id === Number(id)) || null
/** `nombre` es el guardado en la venta: se usa si el carrito ya no está en la lista. */
export const carritoLabel = (id, nombre) => buscarCarrito(id)?.nombre || nombre || (id ? `Carrito ${id}` : 'Todo el local')
export const carritoOptions = (todos = 'Todos los carritos') => [...(todos ? [{ label: todos, value: null }] : []), ...misCarritos().map(c => ({ label: c.nombre, value: c.id }))]
export const logoCarrito = c => c?.logo ? `${IMG}/images/${c.logo}` : null

/** Texto blanco u oscuro, el que mejor se lea sobre ese color. */
export function textoSobre (color) {
  const [r, g, b] = [1, 3, 5].map(i => parseInt(String(color || '#000000').slice(i, i + 2), 16) / 255).map(v => v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4)
  return 0.2126 * r + 0.7152 * g + 0.0722 * b > 0.36 ? '#1d1d1d' : '#ffffff'
}

/** Pinta una pantalla con los colores del carrito (los `color="primary"` de Quasar incluidos). */
export const temaCarrito = c => c ? { '--q-primary': c.color, '--q-secondary': c.color_secundario, '--q-accent': c.color_secundario, '--c': c.color, '--c2': c.color_secundario, '--sobre-c': textoSobre(c.color), '--sobre-c2': textoSobre(c.color_secundario) } : {}

export const cargarCarritos = axios => axios.get('/carritos').then(({ data }) => useCounterStore().setCarritos(data))
