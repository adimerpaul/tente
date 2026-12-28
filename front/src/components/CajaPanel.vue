<template>
  <div v-if="caja!==undefined&&(caja||carrito.activo)" class="q-mb-sm">
    <q-card v-if="caja" flat bordered class="caja caja--abierta"><q-card-section class="row items-center q-pa-sm">
      <q-avatar color="positive" text-color="white" icon="lock_open" size="34px"/>
      <div class="q-ml-sm col"><div class="text-weight-bold text-positive">{{caja.carrito?`Tu caja de ${carrito.nombre} está abierta`:'Caja de todo el local abierta'}} · {{caja.numero}}</div><div class="text-caption text-grey-8">{{caja.usuario_apertura}} · desde {{fecha(caja.fecha_apertura)}} · inicial Bs {{money(caja.monto_apertura)}}</div></div>
      <q-btn v-if="can('Cerrar Caja')" dense unelevated no-caps color="secondary" icon="lock" label="Cerrar caja" :loading="loading" @click="cierre.open(caja)"/>
    </q-card-section></q-card>
    <q-card v-else flat bordered class="caja caja--cerrada"><q-card-section class="row items-center q-pa-sm">
      <q-avatar color="negative" text-color="white" icon="lock" size="34px"/>
      <div class="q-ml-sm col"><div class="text-weight-bold text-negative">No tienes tu caja abierta en {{carrito.nombre}}</div><div class="text-caption text-grey-8">Ábrela con su monto inicial para poder vender en {{carrito.nombre}}.<span v-if="ultima"> Último cierre: {{fecha(ultima.fecha_cierre)}} · {{ultima.usuario_cierre}} · entregó Bs {{money(ultima.monto_cierre)}}</span></div></div>
      <q-btn v-if="can('Abrir Caja')" dense unelevated no-caps color="positive" icon="lock_open" label="Abrir caja" @click="openOpen"/>
    </q-card-section></q-card>

    <q-dialog v-model="openDialog"><q-card style="width:420px;max-width:95vw"><q-form @submit="abrir">
      <q-card-section class="row items-center q-py-sm bg-positive text-white"><q-icon name="lock_open" size="22px" class="q-mr-sm"/><div><div class="text-subtitle1 text-weight-bold">Abrir caja · {{carrito.nombre}}</div><div class="text-caption">Es sólo tuya y sólo de {{carrito.nombre}}</div></div><q-space/><q-btn flat round dense icon="close" v-close-popup/></q-card-section>
      <q-card-section class="q-gutter-sm">
        <div v-if="ultima" class="ultima"><div class="text-caption text-grey-8">Tu caja anterior · {{ultima.numero}}</div><div class="row items-center"><div>{{fecha(ultima.fecha_cierre)}}<div class="text-caption">{{ultima.usuario_cierre}}</div></div><q-space/><div class="text-right"><div class="text-caption">Entregado</div><b>Bs {{money(ultima.monto_cierre)}}</b></div></div></div>
        <q-input v-model.number="form.monto" dense outlined autofocus type="number" min="0" step="any" inputmode="decimal" label="Monto inicial en efectivo Bs *" hint="Cuenta el efectivo con el que empiezas; puede ser 0" :rules="[montoOk]"><template #prepend><q-icon name="payments"/></template></q-input>
        <q-input v-model="form.observacion" dense outlined autogrow maxlength="500" label="Observación"/>
      </q-card-section>
      <q-card-actions align="right"><q-btn flat no-caps label="Cancelar" v-close-popup/><q-btn unelevated no-caps color="positive" icon="lock_open" label="Abrir caja" type="submit" :loading="saving"/></q-card-actions>
    </q-form></q-card></q-dialog>

    <CajaCerrar ref="cierre" @closed="cerrada" @failed="load"/>
  </div>
</template>

<script setup>
import { getCurrentInstance, onMounted, onUnmounted, reactive, ref, watch } from 'vue'
import CajaCerrar from './CajaCerrar.vue'
// La caja es del usuario en este carrito: abrir o cerrar aquí no toca la de otro carrito ni la de otro vendedor.
const props=defineProps({carrito:{type:Object,required:true}})
// v-model: undefined = todavía no se sabe (cargando o sin red), null = caja cerrada, objeto = caja abierta.
const caja=defineModel({type:Object,default:undefined}),emit=defineEmits(['loaded','compartida']) // loaded(turno): ids de las cajas abiertas que ve en este carrito; compartida: se cerró la de todo el local
const { proxy }=getCurrentInstance(),ultima=ref(null),loading=ref(false),saving=ref(false),openDialog=ref(false),cierre=ref(null),form=reactive({monto:null,observacion:''})
const money=v=>Number(v||0).toFixed(2),can=p=>proxy.$store.hasPermission(p),fecha=v=>v?new Date(v).toLocaleString('es-BO',{day:'2-digit',month:'2-digit',year:'numeric',hour:'2-digit',minute:'2-digit'}):''
const montoOk=v=>(v!==null&&v!==''&&Number(v)>=0)||'Ingresa el monto'
const fail=(e,msg)=>proxy.$alert.error(Object.values(e.response?.data?.errors||{})[0]?.[0]||e.response?.data?.message||msg)
// Si se cambia de carrito antes de que llegue la respuesta, se descarta.
function load(){const id=props.carrito.id;loading.value=true;return proxy.$axios.get('/caja',{params:{carrito:id}}).then(r=>{if(id!==props.carrito.id)return;caja.value=r.data.caja;ultima.value=r.data.ultima;emit('loaded',r.data.turno)}).catch(e=>{if(id!==props.carrito.id)return;fail(e,'No se pudo consultar la caja');emit('loaded',null)}).finally(()=>{if(id===props.carrito.id)loading.value=false})}
watch(()=>props.carrito.id,()=>{caja.value=undefined;ultima.value=null;openDialog.value=false;load()})
function openOpen(){Object.assign(form,{monto:null,observacion:''});openDialog.value=true}
async function abrir(){saving.value=true;try{const{data}=await proxy.$axios.post('/cajas',{carrito:props.carrito.id,monto_apertura:form.monto,observacion:form.observacion||null});openDialog.value=false;caja.value=data;proxy.$alert.success(`${data.carrito_nombre}: caja ${data.numero} abierta con Bs ${money(data.monto_apertura)}`);load()}catch(e){fail(e,'No se pudo abrir la caja');if(e.response?.status===422)load()}finally{saving.value=false}}
function cerrada(c){caja.value=null;load();if(!c.carrito)emit('compartida',props.carrito.id)}
// Otro equipo pudo abrir o cerrar la caja: al volver a la pestaña se actualiza.
const alVolver=()=>{if(!document.hidden&&!openDialog.value&&!cierre.value?.abierto)load()}
onMounted(()=>{load();document.addEventListener('visibilitychange',alVolver)})
onUnmounted(()=>document.removeEventListener('visibilitychange',alVolver))
defineExpose({load})
</script>

<style scoped>
.caja{border-radius:10px}.caja--abierta{border-color:#a5d6a7;background:#f4fbf4}.caja--cerrada{border-color:#ef9a9a;background:#fff5f5}
.ultima{background:#fdf0e7;border-radius:8px;padding:8px 10px}
</style>
