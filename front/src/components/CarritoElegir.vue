<template>
  <div class="elegir">
    <router-link v-for="c in items" :key="c.id" :to="`${base}/${c.id}`" class="elegir__card" :style="{borderColor:c.color}">
      <CarritoLogo :carrito="c" ancho="100%" alto="110px"/>
      <span class="elegir__pie" :style="{background:c.color_secundario,color:textoSobre(c.color_secundario)}"><q-icon :name="icono" size="20px"/> {{texto}} {{c.nombre}}</span>
    </router-link>
  </div>
</template>

<script setup>
import { textoSobre } from '../addons/carrito'
import CarritoLogo from './CarritoLogo.vue'
defineProps({ items: { type: Array, required: true }, base: { type: String, default: '/ventas/nueva' }, texto: { type: String, default: 'Vender en' }, icono: { type: String, default: 'point_of_sale' } })
</script>

<style scoped>
.elegir{display:flex;flex-wrap:wrap;gap:12px;justify-content:center}.elegir__card{width:210px;background:#fff;border:3px solid;border-radius:14px;overflow:hidden;text-decoration:none;transition:.15s;display:flex;flex-direction:column}.elegir__card:hover,.elegir__card:focus-visible{transform:translateY(-3px);box-shadow:0 8px 20px rgba(0,0,0,.18)}.elegir__pie{padding:8px;text-align:center;font-weight:700;font-size:14px}
</style>
