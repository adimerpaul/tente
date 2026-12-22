<template>
  <div v-if="caja!==undefined" class="q-mb-sm">
    <q-card v-if="caja" flat bordered class="caja caja--abierta"><q-card-section class="row items-center q-pa-sm">
      <q-avatar color="positive" text-color="white" icon="lock_open" size="34px"/>
      <div class="q-ml-sm col"><div class="text-weight-bold text-positive">Caja abierta · {{caja.numero}}</div><div class="text-caption text-grey-8">{{caja.usuario_apertura}} · desde {{fecha(caja.fecha_apertura)}} · inicial Bs {{money(caja.monto_apertura)}}</div></div>
      <q-btn v-if="can('Cerrar Caja')" dense unelevated no-caps color="secondary" icon="lock" label="Cerrar caja" :loading="loading" @click="openClose"/>
    </q-card-section></q-card>
    <q-card v-else flat bordered class="caja caja--cerrada"><q-card-section class="row items-center q-pa-sm">
      <q-avatar color="negative" text-color="white" icon="lock" size="34px"/>
      <div class="q-ml-sm col"><div class="text-weight-bold text-negative">No tienes tu caja abierta</div><div class="text-caption text-grey-8">Abre la caja con su monto inicial para poder vender.<span v-if="ultima"> Último cierre: {{fecha(ultima.fecha_cierre)}} · {{ultima.usuario_cierre}} · entregó Bs {{money(ultima.monto_cierre)}}</span></div></div>
      <q-btn v-if="can('Abrir Caja')" dense unelevated no-caps color="positive" icon="lock_open" label="Abrir caja" @click="openOpen"/>
    </q-card-section></q-card>

    <q-dialog v-model="openDialog"><q-card style="width:420px;max-width:95vw"><q-form @submit="abrir">
      <q-card-section class="row items-center q-py-sm bg-positive text-white"><q-icon name="lock_open" size="22px" class="q-mr-sm"/><div class="text-subtitle1 text-weight-bold">Abrir caja</div><q-space/><q-btn flat round dense icon="close" v-close-popup/></q-card-section>
      <q-card-section class="q-gutter-sm">
        <div v-if="ultima" class="ultima"><div class="text-caption text-grey-8">Caja anterior · {{ultima.numero}}</div><div class="row items-center"><div>{{fecha(ultima.fecha_cierre)}}<div class="text-caption">{{ultima.usuario_cierre}}</div></div><q-space/><div class="text-right"><div class="text-caption">Entregado</div><b>Bs {{money(ultima.monto_cierre)}}</b></div></div></div>
        <q-input v-model.number="form.monto" dense outlined autofocus type="number" min="0" step="any" inputmode="decimal" label="Monto inicial en efectivo Bs *" hint="Cuenta el efectivo con el que empiezas; puede ser 0" :rules="[montoOk]"><template #prepend><q-icon name="payments"/></template></q-input>
        <q-input v-model="form.observacion" dense outlined autogrow maxlength="500" label="Observación"/>
      </q-card-section>
      <q-card-actions align="right"><q-btn flat no-caps label="Cancelar" v-close-popup/><q-btn unelevated no-caps color="positive" icon="lock_open" label="Abrir caja" type="submit" :loading="saving"/></q-card-actions>
    </q-form></q-card></q-dialog>

    <q-dialog v-model="closeDialog"><q-card v-if="caja" style="width:460px;max-width:95vw"><q-form @submit="cerrar">
      <q-card-section class="row items-center q-py-sm bg-secondary text-white"><q-icon name="lock" size="22px" class="q-mr-sm"/><div><div class="text-subtitle1 text-weight-bold">Cerrar caja {{caja.numero}}</div><div class="text-caption">Abierta {{fecha(caja.fecha_apertura)}}</div></div><q-space/><q-btn flat round dense icon="close" v-close-popup/></q-card-section>
      <q-card-section class="q-gutter-y-sm">
        <!-- Lo primero que se mira al cerrar: cuánto se vendió en efectivo y cuánto por QR (todos los carritos) -->
        <div class="row q-col-gutter-sm">
          <div class="col-6"><div class="cobro cobro--efectivo"><q-icon name="payments" size="22px"/><div><div class="text-caption">Ventas en efectivo</div><div class="cobro__monto">Bs {{money(caja.ventas_efectivo)}}</div></div></div></div>
          <div class="col-6"><div class="cobro cobro--qr"><q-icon name="qr_code_2" size="22px"/><div><div class="text-caption">Ventas por QR</div><div class="cobro__monto">Bs {{money(caja.ventas_qr)}}</div></div></div></div>
        </div>
        <div class="arqueo">
          <div class="row"><span>Monto inicial</span><q-space/>Bs {{money(caja.monto_apertura)}}</div>
          <div class="row"><span>+ Ventas en efectivo</span><q-space/>Bs {{money(caja.ventas_efectivo)}}</div>
          <div class="row"><span>+ Otros ingresos en efectivo</span><q-space/>Bs {{money(caja.ingresos_efectivo)}}</div>
          <div class="row"><span>− Gastos en efectivo</span><q-space/>Bs {{money(caja.egresos_efectivo)}}</div>
          <div class="row arqueo__total"><span>Efectivo que debe haber</span><q-space/>Bs {{money(caja.monto_esperado)}}</div>
          <div class="row text-caption text-grey-8"><span>{{caja.ventas_cantidad}} pedidos · vendido Bs {{money(caja.ventas_total)}}</span><q-space/>QR Bs {{money(caja.ventas_qr)}}</div>
        </div>
        <q-input v-model.number="form.monto" dense outlined autofocus type="number" min="0" step="any" inputmode="decimal" label="Efectivo contado y entregado Bs *" :rules="[montoOk]" hide-bottom-space><template #prepend><q-icon name="payments"/></template></q-input>
        <q-banner v-if="montoOk(form.monto)===true" dense rounded :class="diferencia===0?'bg-green-1 text-positive':diferencia<0?'bg-red-1 text-negative':'bg-orange-1 text-orange-10'"><template #avatar><q-icon :name="diferencia===0?'check_circle':'warning'"/></template><b>{{diferencia===0?'La caja cuadra':`${diferencia<0?'Falta':'Sobra'} Bs ${money(Math.abs(diferencia))}`}}</b></q-banner>
        <q-input v-model="form.observacion" dense outlined autogrow maxlength="500" label="Observación"/>
        <div v-if="$store.pendingCarts" class="text-caption text-negative">Hay {{$store.pendingCarts}} pedido(s) sin cobrar en esta pantalla; con la caja cerrada no se podrán cobrar.</div>
      </q-card-section>
      <q-card-actions align="right"><q-btn flat no-caps label="Cancelar" v-close-popup/><q-btn unelevated no-caps color="secondary" icon="lock" label="Cerrar caja" type="submit" :loading="saving"/></q-card-actions>
    </q-form></q-card></q-dialog>
  </div>
</template>

<script setup>
import { computed, getCurrentInstance, onMounted, onUnmounted, reactive, ref } from 'vue'
import { printCierre } from '../addons/ventaPrint'
// v-model: undefined = todavía no se sabe (cargando o sin red), null = caja cerrada, objeto = caja abierta.
const caja=defineModel({type:Object,default:undefined}),emit=defineEmits(['loaded'])
const { proxy }=getCurrentInstance(),ultima=ref(null),loading=ref(false),saving=ref(false),openDialog=ref(false),closeDialog=ref(false),form=reactive({monto:null,observacion:''})
const money=v=>Number(v||0).toFixed(2),can=p=>proxy.$store.hasPermission(p),fecha=v=>v?new Date(v).toLocaleString('es-BO',{day:'2-digit',month:'2-digit',year:'numeric',hour:'2-digit',minute:'2-digit'}):''
const montoOk=v=>(v!==null&&v!==''&&Number(v)>=0)||'Ingresa el monto',diferencia=computed(()=>Math.round((Number(form.monto||0)-Number(caja.value?.monto_esperado||0))*100)/100)
const fail=(e,msg)=>proxy.$alert.error(Object.values(e.response?.data?.errors||{})[0]?.[0]||e.response?.data?.message||msg)
function load(){loading.value=true;return proxy.$axios.get('/caja').then(r=>{caja.value=r.data.caja;ultima.value=r.data.ultima}).catch(e=>fail(e,'No se pudo consultar la caja')).finally(()=>{loading.value=false;emit('loaded')})}
function openOpen(){Object.assign(form,{monto:null,observacion:''});openDialog.value=true}
// Se vuelve a consultar para cuadrar con lo vendido hasta este momento, también desde otros equipos.
async function openClose(){await load();if(!caja.value)return proxy.$alert.warning('La caja ya fue cerrada');Object.assign(form,{monto:null,observacion:''});closeDialog.value=true}
async function abrir(){saving.value=true;try{const{data}=await proxy.$axios.post('/cajas',{monto_apertura:form.monto,observacion:form.observacion||null});openDialog.value=false;caja.value=data;proxy.$alert.success(`Caja ${data.numero} abierta con Bs ${money(data.monto_apertura)}`);emit('loaded')}catch(e){fail(e,'No se pudo abrir la caja');if(e.response?.status===422)load()}finally{saving.value=false}}
async function cerrar(){
  saving.value=true
  try{
    const {data}=await proxy.$axios.put(`/cajas/${caja.value.id}/cerrar`,{monto_cierre:form.monto,observacion:form.observacion||null}),d=Number(data.diferencia)
    closeDialog.value=false
    proxy.$alert.choose(`Caja ${data.numero} cerrada`,`Entregado Bs ${money(data.monto_cierre)} · ${d===0?'La caja cuadra':`${d<0?'Faltante':'Sobrante'} Bs ${money(Math.abs(d))}`}`,[{label:'Reporte de cierre',value:'cierre'}],['cierre'],'Imprimir','No imprimir').onOk(sel=>{if(sel.includes('cierre'))printCierre(data)})
    load()
  }catch(e){fail(e,'No se pudo cerrar la caja');if(e.response?.status===422)load()}finally{saving.value=false}
}
// Otro equipo pudo abrir o cerrar la caja: al volver a la pestaña se actualiza.
const alVolver=()=>{if(!document.hidden&&!openDialog.value&&!closeDialog.value)load()}
onMounted(()=>{load();document.addEventListener('visibilitychange',alVolver)})
onUnmounted(()=>document.removeEventListener('visibilitychange',alVolver))
defineExpose({load})
</script>

<style scoped>
.caja{border-radius:10px}.caja--abierta{border-color:#a5d6a7;background:#f4fbf4}.caja--cerrada{border-color:#ef9a9a;background:#fff5f5}
.ultima{background:#fdf0e7;border-radius:8px;padding:8px 10px}.arqueo{background:#fffaf5;border:1px solid #f1d9c8;border-radius:8px;padding:8px 10px;line-height:1.7}.arqueo__total{font-weight:800;color:#9f2321;border-top:2px dashed #f1d9c8;margin-top:4px;padding-top:4px}
.cobro{display:flex;align-items:center;gap:8px;border-radius:8px;padding:8px 10px;color:#fff}.cobro--efectivo{background:#2e7d32}.cobro--qr{background:#1565c0}.cobro__monto{font-size:18px;font-weight:800;line-height:1.2}
</style>
