<template>
  <span v-if="c||nombre" class="carrito-chip" :style="{background:c?.color_secundario||'#757575',color:textoSobre(c?.color_secundario||'#757575')}"><CarritoLogo v-if="c" :carrito="c" ancho="24px" alto="16px" class="carrito-chip__logo"/>{{c?.nombre||nombre}}</span>
</template>

<script setup>
import { computed } from 'vue'
import { buscarCarrito, textoSobre } from '../addons/carrito'
import CarritoLogo from './CarritoLogo.vue'
// Se pasa el id (y el nombre guardado en la venta por si ya no existe) o el carrito completo.
const props = defineProps({ id: { type: Number, default: null }, nombre: { type: String, default: '' }, carrito: { type: Object, default: null } })
const c = computed(() => props.carrito || buscarCarrito(props.id))
</script>

<style scoped>
.carrito-chip{display:inline-flex;align-items:center;gap:4px;border-radius:5px;padding:2px 6px 2px 2px;font-size:11px;font-weight:700;line-height:16px;white-space:nowrap;vertical-align:middle}.carrito-chip:not(:has(.carrito-chip__logo)){padding-left:6px}.carrito-chip__logo{border-radius:3px;padding:1px}
</style>
