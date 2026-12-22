<template>
  <q-layout view="lHh Lpr lFf">
    <!-- HEADER -->
    <q-header class="app-header">
      <q-toolbar>
        <q-btn
          flat
          color="primary"
          :icon="leftDrawerOpen ? 'keyboard_double_arrow_left' : 'keyboard_double_arrow_right'"
          aria-label="Menu"
          @click="toggleLeftDrawer"
          unelevated
          dense
        />
        <div class="row items-center q-gutter-sm">
          <div class="text-subtitle1 text-weight-bold text-secondary" style="line-height: 0.9">
            {{ companyName }}
          </div>
          <q-chip v-if="offline" dense square color="negative" text-color="white" icon="wifi_off" label="Sin conexión" />
        </div>

        <q-space />

        <q-btn flat round dense :color="voz.enabled ? 'primary' : 'grey-6'" :icon="voz.enabled ? 'record_voice_over' : 'voice_over_off'" class="q-mr-xs" @click="abrirVoz">
          <q-badge v-if="!socketOk" floating rounded color="negative" style="padding:3px" />
          <q-tooltip>Avisos de cocina por voz {{ socketOk ? '' : '(sin conexión al socket)' }}</q-tooltip>
        </q-btn>

        <q-btn-dropdown flat unelevated no-caps dropdown-icon="expand_more">
          <template v-slot:label>
            <div class="header-user row items-center no-wrap">
              <q-avatar rounded size="30px" style="border:2px solid #f6d3bd">
                <img :src="$store.user.avatar ? $imgBase + '/images/' + $store.user.avatar : $imgBase + '/images/default.png'"
                     style="object-fit:cover;width:100%;height:100%"
                     @error="$event.target.src = $imgBase + '/images/default.png'" />
              </q-avatar>
              <div class="text-left" style="line-height: 1">
                <div class="ellipsis" style="max-width: 130px;">{{ $store.user.username }}</div>
                <div class="text-caption text-grey-7" style="font-size:10px">{{ $store.user.rol }}</div>
              </div>
            </div>
          </template>

          <q-separator />

          <q-item clickable v-ripple @click="logout" v-close-popup>
            <q-item-section avatar>
              <q-icon name="logout" />
            </q-item-section>
            <q-item-section>
              <q-item-label>Salir</q-item-label>
            </q-item-section>
          </q-item>
        </q-btn-dropdown>
      </q-toolbar>
    </q-header>

    <!-- DRAWER -->
    <q-drawer
      v-model="leftDrawerOpen"
      bordered
      show-if-above
      :width="184"
      :breakpoint="700"
      class="app-drawer text-white"
    >
      <q-scroll-area class="fit">
        <div class="drawer-shell">
          <div class="drawer-brand">
            <img src="/logo-tente-blanco.png" :alt="companyName" />
          </div>

          <!-- Un recuadro por carrito: el logo abre la venta y debajo van sus accesos a vender, cocina y sus ventas -->
          <div v-if="canSell || canCook || canSeeSales" class="drawer-carritos">
            <div v-for="c in carritosActivos" :key="c.id" class="drawer-carrito" :class="{ 'drawer-carrito--active': carritoRuta === c.id }" :style="{ '--c': c.color, '--c2': c.color_secundario, '--sobre-c2': textoSobre(c.color_secundario) }">
              <router-link :to="canSell ? `/ventas/nueva/${c.id}` : canCook ? `/cocina/${c.id}` : `/ventas/${c.id}`" class="drawer-carrito__logo" :aria-label="`${canSell ? 'Vender en' : canCook ? 'Cocina de' : 'Ventas de'} ${c.nombre}`">
                <CarritoLogo :carrito="c" ancho="100%" alto="40px" />
                <q-badge v-if="canSell && $store.pendingIn(c.id)" floating rounded color="negative" :label="$store.pendingIn(c.id)" />
                <span class="drawer-carrito__nombre">{{ c.nombre }}</span>
                <q-tooltip>{{ canSell ? 'Vender en' : canCook ? 'Cocina de' : 'Ventas de' }} {{ c.nombre }}</q-tooltip>
              </router-link>
              <div class="drawer-carrito__accesos">
                <router-link v-if="canSell" :to="`/ventas/nueva/${c.id}`" active-class="activo" :aria-label="`Vender en ${c.nombre}`"><q-icon name="point_of_sale" size="18px" /><q-tooltip>Vender en {{ c.nombre }}</q-tooltip></router-link>
                <router-link v-if="canCook" :to="`/cocina/${c.id}`" active-class="activo" :aria-label="`Cocina de ${c.nombre}`"><q-icon name="soup_kitchen" size="18px" /><q-tooltip>Cocina de {{ c.nombre }}</q-tooltip></router-link>
                <router-link v-if="canSeeSales" :to="`/ventas/${c.id}`" active-class="activo" :aria-label="`Ventas de ${c.nombre}`"><q-icon name="receipt_long" size="18px" /><q-tooltip>Ventas de {{ c.nombre }}</q-tooltip></router-link>
              </div>
            </div>
          </div>

          <q-list dense class="drawer-menu">
            <q-item
              v-for="link in visibleLinks"
              :key="link.title"
              dense
              clickable
              :to="link.link"
              exact
              class="drawer-menu-link"
              active-class="drawer-menu-link--active"
            >
              <q-item-section avatar class="drawer-menu-link__avatar">
                <q-icon :name="link.icon" size="18px" />
              </q-item-section>
              <q-item-section>
                <q-item-label class="drawer-menu-link__label" lines="1">{{ link.title }}</q-item-label>
              </q-item-section>
            </q-item>
          </q-list>

          <div class="drawer-footer">
            <div>Tenté v{{ $version }}</div>
            <div>© {{ new Date().getFullYear() }} Tenté · Sabor y Sazón</div>
          </div>

          <q-item clickable class="drawer-logout" @click="logout">
            <q-item-section avatar class="drawer-menu-link__avatar">
              <q-icon name="logout" size="18px" />
            </q-item-section>
            <q-item-section>
              <q-item-label>Salir</q-item-label>
            </q-item-section>
          </q-item>
        </div>
      </q-scroll-area>
    </q-drawer>

    <!-- PAGE -->
    <q-page-container class="page-bg">
      <router-view />
    </q-page-container>

    <!-- Voz de los avisos de cocina: se guarda en localStorage (vozTente), por dispositivo -->
    <q-dialog v-model="vozDialog">
      <q-card style="width: 420px; max-width: 95vw">
        <q-card-section class="row items-center q-pb-none">
          <div class="text-subtitle1 text-weight-bold">Avisos por voz</div>
          <q-space />
          <q-chip dense square :color="socketOk ? 'positive' : 'negative'" text-color="white" :icon="socketOk ? 'wifi' : 'wifi_off'" :label="socketOk ? 'Tiempo real' : 'Sin socket'" />
        </q-card-section>
        <q-card-section class="q-gutter-sm">
          <div v-if="!voiceSupported()" class="text-negative">Este navegador no permite leer en voz alta.</div>
          <q-toggle v-model="voz.enabled" label="Leer los avisos en voz alta" />
          <q-select v-model="voz.voiceURI" :options="voiceOptions" emit-value map-options dense outlined label="Voz" :disable="!voz.enabled"
                    hint="Las voces «Google» son las de Chrome / Android" />
          <q-toggle v-model="todasLasVoces" dense size="sm" label="Mostrar voces de otros idiomas" />
          <div class="text-caption text-grey-8">Velocidad {{ voz.rate }}</div>
          <q-slider v-model="voz.rate" :min="0.5" :max="1.6" :step="0.1" color="primary" :disable="!voz.enabled" />
          <div class="text-caption text-grey-7">
            {{ $store.hasPermission('Ver Cocina') ? 'Se anuncian los pedidos nuevos, anulados, en preparación y listos.' : 'Se anuncian los pedidos en preparación y listos para entregar.' }}
            La voz sólo suena con la pantalla de Cocina abierta; en las demás páginas el aviso es sólo visual.
          </div>
        </q-card-section>
        <q-card-actions align="right">
          <q-btn flat no-caps icon="volume_up" label="Probar" color="primary" @click="probarVoz" />
          <q-btn unelevated no-caps label="Guardar" color="primary" @click="guardarVoz" v-close-popup />
        </q-card-actions>
      </q-card>
    </q-dialog>
  </q-layout>
</template>

<script setup>
import { computed, getCurrentInstance, onMounted, onUnmounted, ref } from 'vue'
import { clearSession } from '../addons/sesion'
import { companyData } from '../addons/empresa'
import { buscarCarrito, cargarCarritos, carritosVenta, misCarritos, textoSobre } from '../addons/carrito'
import CarritoLogo from '../components/CarritoLogo.vue'
import { connectSocket, loadVoices, onCocina, saveVoiceSettings, speak, voiceSettings, voiceSupported } from '../addons/cocinaSocket'

const { proxy } = getCurrentInstance()

// ── Avisos de cocina en tiempo real (socket compartido, evento tente-cocina) ──
const voz = ref(voiceSettings()), vozDialog = ref(false), voces = ref([]), todasLasVoces = ref(false), socketOk = ref(false)
const voiceOptions = computed(() => [{ label: 'Automática (Google español)', value: '' }, ...voces.value.filter(v => todasLasVoces.value || v.lang?.toLowerCase().startsWith('es')).map(v => ({ label: `${v.name} (${v.lang})`, value: v.voiceURI }))])
// Cocina oye todo lo que le toca preparar; la caja, cuándo está en preparación y listo para entregar.
const avisosPara = () => proxy.$store.hasPermission('Ver Cocina') ? ['NUEVO', 'ANULADO', 'CONSUMO', 'PREPARANDO', 'LISTO'] : proxy.$store.hasPermission('Crear Ventas') ? ['PREPARANDO', 'LISTO'] : []
function abrirVoz () { voz.value = voiceSettings(); loadVoices().then(v => { voces.value = v }); vozDialog.value = true }
function probarVoz () { speak('Nuevo pedido número 12, Juan, para llevar: 2 salchipapa grande', { ...voz.value, force: true }) }
function guardarVoz () { saveVoiceSettings(voz.value); proxy.$alert.success('Voz guardada') }
let offCocina = null, socket = null
const socketEstado = () => { socketOk.value = !!socket?.connected }
function avisoCocina (data) {
  if (!proxy.$store.isLogged || !avisosPara().includes(data?.tipo)) return
  // Sólo interesan los avisos de los carritos del usuario.
  if (misCarritos().length && !buscarCarrito(data.carrito)) return
  proxy.$alert.kitchen(data.mensaje, data.usuario_nombre || '', data.tipo)
  // La voz sólo suena en la pantalla de cocina; en la caja y demás páginas el aviso es sólo visual.
  // Mirando la cocina de un carrito no se leen los pedidos de otro.
  if (proxy.$route.path.startsWith('/cocina') && (!carritoRuta.value || carritoRuta.value === Number(data.carrito))) speak(data.mensaje)
}

// ── Carritos del usuario: iconos para vender y cocina en el menú ──
const carritosActivos = computed(carritosVenta)
const canSell = computed(() => proxy.$store.hasPermission('Crear Ventas')), canCook = computed(() => proxy.$store.hasPermission('Ver Cocina')), canSeeSales = computed(() => proxy.$store.hasPermission('Ver Ventas'))
const carritoRuta = computed(() => Number(proxy.$route.params.carrito) || null)

const leftDrawerOpen = ref(false)
const companyName = ref(companyData().nombre_empresa || 'Tenté')

// Aviso de red: el navegador sin red o una llamada al API sin respuesta (navigator.onLine solo no es confiable).
const sinRed = ref(!navigator.onLine)
const offline = computed(() => proxy.$store.offline || sinRed.value)
const marcarEstadoRed = () => { sinRed.value = !navigator.onLine }

const links = [
  { title: 'Inicio', icon: 'dashboard', link: '/', can: null },
  { title: 'Ventas', icon: 'receipt_long', link: '/ventas', can: 'Ver Ventas' },
  { title: 'Cierres de caja', icon: 'lock_clock', link: '/cajas', can: 'Ver Cierres de Caja' },
  { title: 'Cocina (todos)', icon: 'soup_kitchen', link: '/cocina', can: 'Ver Cocina' },
  { title: 'Clientes', icon: 'groups', link: '/clientes', can: 'Ver Clientes' },
  { title: 'Productos', icon: 'lunch_dining', link: '/productos', can: 'Ver Productos' },
  { title: 'Carritos', icon: 'storefront', link: '/carritos', can: 'Gestionar Carritos' },
  { title: 'Reportes', icon: 'insights', link: '/reportes', can: 'Ver Reportes' },
  { title: 'Usuarios', icon: 'people', link: '/usuarios', can: 'Ver Usuarios' },
  { title: 'Roles y permisos', icon: 'admin_panel_settings', link: '/roles', can: 'Gestionar Roles' },
  { title: 'Configuración', icon: 'settings', link: '/configuracion', can: 'Gestionar Configuración' },
]

// `can` puede ser un permiso o una lista: con cualquiera de ellos el ítem se muestra.
const visibleLinks = computed(() => links.filter(link => (link.can === null || proxy.$store.hasPermission(link.can)) && (link.link !== '/cocina' || carritosActivos.value.length !== 1)))

function toggleLeftDrawer () {
  leftDrawerOpen.value = !leftDrawerOpen.value
}

onMounted(() => {
  window.addEventListener('online', marcarEstadoRed)
  window.addEventListener('offline', marcarEstadoRed)
  socket = connectSocket()
  socket?.on('connect', socketEstado); socket?.on('disconnect', socketEstado); socketEstado()
  offCocina = onCocina(avisoCocina)
  cargarCarritos(proxy.$axios).catch(() => { /* sin conexión: se usan los guardados */ })
  proxy.$axios.get('/configuracion').then(({ data }) => {
    data.logo_url = data.logo ? `${proxy.$imgBase}/images/${data.logo}` : null
    companyName.value = data.nombre_empresa || 'Tenté'
    localStorage.setItem('empresaTente', JSON.stringify(data))
  }).catch(() => { /* sin conexión: se usa lo guardado */ })
})

onUnmounted(() => {
  window.removeEventListener('online', marcarEstadoRed)
  window.removeEventListener('offline', marcarEstadoRed)
  offCocina?.(); socket?.off('connect', socketEstado); socket?.off('disconnect', socketEstado)
})

function logout () {
  const pendientes = proxy.$store.pendingCarts
  proxy.$alert.dialog('¿Desea salir del sistema?', pendientes ? `Hay ${pendientes} pedido(s) sin cobrar; se perderán al salir.` : '').onOk(() => {
    proxy.$axios.post('/logout').finally(() => {
      proxy.$store.logout()
      clearSession()
      delete proxy.$axios.defaults.headers.common['Authorization']
      proxy.$router.push('/login')
    })
  })
}
</script>

<style>
.app-drawer,
.app-drawer .q-drawer__content,
.app-drawer .q-scrollarea,
.app-drawer .q-scrollarea__container,
.app-drawer .q-scrollarea__content {
  background: linear-gradient(180deg, #9f2321 0%, #7d1a18 60%, #5c1311 100%) !important;
  color: #ffffff;
}

.drawer-shell {
  min-height: 100%;
  padding: 8px 6px;
}

.drawer-brand {
  display: flex;
  justify-content: center;
  padding: 0 4px 6px;
  margin-bottom: 6px;
  border-bottom: 2px solid #f6a204;
}

.drawer-brand img {
  width: 96px;
  max-width: 100%;
  object-fit: contain;
}

.drawer-carritos {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 6px;
  margin-bottom: 6px;
}

.drawer-carrito {
  min-width: 0;
  border-radius: 8px;
  background: #ffffff;
  border: 2px solid transparent;
}

.drawer-carrito--active {
  border-color: #ffffff;
  box-shadow: 0 0 0 2px #f6a204;
}

.drawer-carrito__logo {
  position: relative;
  display: block;
  padding: 3px 3px 0;
  text-decoration: none;
}

.drawer-carrito__nombre {
  display: block;
  overflow: hidden;
  color: var(--c2);
  font-size: 10px;
  font-weight: 800;
  line-height: 13px;
  text-align: center;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.drawer-carrito__accesos {
  display: flex;
  gap: 1px;
  overflow: hidden;
  border-radius: 0 0 6px 6px;
}

.drawer-carrito__accesos a {
  flex: 1;
  padding: 4px 0;
  background: var(--c2);
  color: var(--sobre-c2);
  text-align: center;
  text-decoration: none;
}

.drawer-carrito__accesos a:hover,
.drawer-carrito__accesos a:focus-visible,
.drawer-carrito__accesos a.activo {
  background: var(--c);
  color: #1d1d1d;
}

.drawer-menu {
  display: flex;
  flex-direction: column;
  gap: 1px;
}

.drawer-menu-link {
  min-height: 28px;
  padding: 0 8px;
  border-radius: 8px;
  color: rgba(255, 255, 255, 0.9);
}

.drawer-menu-link .q-item__section {
  padding: 0;
}

.drawer-menu-link__avatar {
  min-width: 26px;
  padding-right: 6px !important;
}

.drawer-menu-link__label {
  font-size: 12.5px;
  font-weight: 600;
}

.drawer-menu-link--active {
  background: #e9682f;
  color: #ffffff !important;
  box-shadow: inset 4px 0 0 #f6a204;
}

.drawer-footer {
  padding: 10px 8px 4px;
  margin-top: 8px;
  color: rgba(255, 255, 255, 0.6);
  font-size: 10px;
  line-height: 1.4;
}

.drawer-logout {
  min-height: 32px;
  margin: 4px 2px 0;
  border-radius: 8px;
  font-size: 13px;
  color: #ffffff;
  background: rgba(255, 255, 255, 0.1);
  border: 1px solid rgba(255, 255, 255, 0.15);
}

.app-header {
  background: #ffffff;
  border-bottom: 3px solid #e9682f;
  color: #2b1a17;
}

.app-header .q-toolbar {
  min-height: 54px;
}

.header-user {
  display: flex;
  align-items: center;
  gap: 8px;
  background: #fdf0e7;
  border-radius: 99px;
  padding: 4px 12px 4px 5px;
}

.page-bg {
  background: #fff8f2;
}
</style>
