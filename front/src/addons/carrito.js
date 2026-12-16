// Carritos (puestos de venta) 1..10. Un usuario con `carrito` sólo ve lo suyo;
// con `carrito` null tiene todos (el backend aplica la misma regla).
export const CARRITOS = 10

export const carritoLabel = n => n ? `Carrito ${n}` : 'Sin carrito'

/** Opciones para q-select (emit-value/map-options). `todos` = texto para la opción null. */
export const carritoOptions = (todos = 'Todos los carritos') => [{ label: todos, value: null }, ...Array.from({ length: CARRITOS }, (_, i) => ({ label: `Carrito ${i + 1}`, value: i + 1 }))]

/** Carrito asignado al usuario de la sesión (null = todos). */
export const miCarrito = store => Number(store.user?.carrito) || null

// Carrito elegido en la caja por quien tiene todos: se recuerda en este equipo.
const KEY = 'carritoTente'
export function carritoCaja () { try { return Number(localStorage.getItem(KEY)) || null } catch { return null } }
export function guardarCarritoCaja (n) { try { n ? localStorage.setItem(KEY, String(n)) : localStorage.removeItem(KEY) } catch { /* sin storage */ } }
