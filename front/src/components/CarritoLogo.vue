<template>
  <span class="carrito-logo" :style="{width:ancho,height:alto}"><img v-if="url" :src="url" :alt="carrito?.nombre"/><q-icon v-else name="storefront" size="70%" :style="{color:carrito?.color}"/></span>
</template>

<script setup>
import { computed } from 'vue'
import { logoCarrito } from '../addons/carrito'
const props = defineProps({ carrito: { type: Object, default: null }, ancho: { type: String, default: '56px' }, alto: { type: String, default: '36px' } })
const url = computed(() => logoCarrito(props.carrito))
</script>

<style scoped>
.carrito-logo{display:inline-flex;align-items:center;justify-content:center;background:#fff;border-radius:6px;overflow:hidden;flex:none;padding:2px}.carrito-logo img{max-width:100%;max-height:100%;object-fit:contain}
</style>
