import { defineStore, acceptHMRUpdate } from 'pinia'

// Pedidos abiertos: se atienden varios clientes a la vez desde la misma caja.
// Viven en el store (no en la página) para no perderse al cambiar de pantalla.
// Cada carrito (negocio) tiene los suyos: un pedido de Tenté nunca se mezcla con uno de Ricoza.
export const CART_COUNT = 5

const emptyCart = () => ({ items: [], descuento: 0, observacion: '', cliente: null, cliente_nombre: 'SIN NOMBRE', tipo_consumo: 'LLEVAR' })

const emptyPedidos = () => ({ carts: Array.from({ length: CART_COUNT }, emptyCart), active: 0 })
const conItems = pedidos => (pedidos?.carts || []).filter(c => c.items.length).length

// Negocios del usuario (GET /carritos), guardados para abrir la caja sin conexión.
const CARRITOS = 'carritosTente'
function carritosGuardados () {
  try {
    const lista = JSON.parse(localStorage.getItem(CARRITOS) || '[]')
    return Array.isArray(lista) ? lista : []
  } catch {
    return []
  }
}

export const useCounterStore = defineStore('counter', {
  state: () => ({
    isLogged: false,
    user: {},
    permissions: [],
    carritos: carritosGuardados(),
    carrito: null, // id del carrito en el que se está vendiendo
    pedidos: {}, // { [carrito]: { carts, active } }
    // Se marca cuando una llamada al API falla sin respuesta del servidor.
    offline: false,
  }),

  getters: {
    hasPermission: (state) => (perm) => {
      if (Array.isArray(perm)) return perm.some(p => state.permissions.includes(p))
      return state.permissions.includes(perm)
    },
    carts: (state) => state.pedidos[state.carrito]?.carts || [],
    activeCart: (state) => state.pedidos[state.carrito]?.active || 0,
    currentCart: (state) => { const p = state.pedidos[state.carrito]; return p?.carts[p.active] },
    cartTotal: (state) => (index) => {
      const cart = state.pedidos[state.carrito]?.carts[index]
      if (!cart) return 0
      const subtotal = cart.items.reduce((sum, i) => sum + Number(i.precio_venta || 0) * Number(i.cantidad || 0), 0)
      return Math.max(0, subtotal - Math.min(Math.max(Number(cart.descuento) || 0, 0), subtotal))
    },
    pendingCarts: (state) => Object.values(state.pedidos).reduce((sum, p) => sum + conItems(p), 0),
    pendingIn: (state) => (carrito) => conItems(state.pedidos[carrito]),
  },

  actions: {
    setCarritos (lista) {
      this.carritos = lista
      localStorage.setItem(CARRITOS, JSON.stringify(lista))
    },
    setCarrito (id) {
      if (!this.pedidos[id]) this.pedidos[id] = emptyPedidos()
      this.carrito = id
    },
    setActiveCart (index) {
      if (!Number.isInteger(index) || index < 0 || index >= CART_COUNT || !this.pedidos[this.carrito]) return
      this.pedidos[this.carrito].active = index
    },
    resetCart (index = this.activeCart, carrito = this.carrito) {
      if (!this.pedidos[carrito]?.carts[index]) return
      this.pedidos[carrito].carts[index] = emptyCart()
    },
    logout () {
      this.isLogged = false
      this.user = {}
      this.permissions = []
      this.pedidos = {}
      this.carrito = null
      this.carritos = []
      localStorage.removeItem(CARRITOS)
    },
  },
})

if (import.meta.hot) {
  import.meta.hot.accept(acceptHMRUpdate(useCounterStore, import.meta.hot))
}
