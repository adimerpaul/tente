<template>
  <q-dialog v-model="abierto"><q-card v-if="caja" style="width:460px;max-width:95vw"><q-form @submit="cerrar">
    <q-card-section class="row items-center q-py-sm bg-secondary text-white"><q-icon name="lock" size="22px" class="q-mr-sm"/><div><div class="text-subtitle1 text-weight-bold">Cerrar caja de {{negocio}} · {{caja.numero}}</div><div class="text-caption">{{caja.usuario_apertura}} · abierta {{fecha(caja.fecha_apertura)}}</div></div><q-space/><q-btn flat round dense icon="close" v-close-popup/></q-card-section>
    <q-card-section class="q-gutter-y-sm">
      <!-- Lo primero que se mira al cerrar: cuánto se vendió en efectivo y cuánto por QR -->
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
      <div v-if="pendientes" class="text-caption text-negative">Hay {{pendientes}} pedido(s) de {{negocio}} sin cobrar en esta pantalla; con la caja cerrada no se podrán cobrar.</div>
    </q-card-section>
    <q-card-actions align="right"><q-btn flat no-caps label="Cancelar" v-close-popup/><q-btn unelevated no-caps color="secondary" icon="lock" label="Cerrar caja" type="submit" :loading="saving"/></q-card-actions>
  </q-form></q-card></q-dialog>
</template>

<script setup>
import { computed, getCurrentInstance, reactive, ref } from 'vue'
import { printCierre } from '../addons/ventaPrint'
// Diálogo para cerrar una caja: la propia (CajaPanel) o, quien supervisa, la de otro (Cierres de caja).
const emit=defineEmits(['closed','failed']),{ proxy }=getCurrentInstance(),abierto=ref(false),saving=ref(false),caja=ref(null),form=reactive({monto:null,observacion:''})
const money=v=>Number(v||0).toFixed(2),fecha=v=>v?new Date(v).toLocaleString('es-BO',{day:'2-digit',month:'2-digit',year:'numeric',hour:'2-digit',minute:'2-digit'}):''
const montoOk=v=>(v!==null&&v!==''&&Number(v)>=0)||'Ingresa el monto',diferencia=computed(()=>Math.round((Number(form.monto||0)-Number(caja.value?.monto_esperado||0))*100)/100)
const negocio=computed(()=>caja.value?.carrito_nombre||'todo el local')
// Los pedidos sin cobrar de esta pantalla sólo importan si se cierra la caja con la que se cobrarían.
const pendientes=computed(()=>!caja.value?0:!caja.value.carrito?proxy.$store.pendingCarts:caja.value.user_apertura_id===proxy.$store.user.id?proxy.$store.pendingIn(caja.value.carrito):0)
const fail=(e,msg)=>proxy.$alert.error(Object.values(e.response?.data?.errors||{})[0]?.[0]||e.response?.data?.message||msg)
// Se vuelve a consultar para cuadrar con lo vendido hasta este momento, también desde otros equipos.
async function open(c){
  try{
    const propia=!c.carrito||c.user_apertura_id===proxy.$store.user.id
    const data=propia?(await proxy.$axios.get('/caja',{params:{carrito:c.carrito||undefined}})).data.caja:(await proxy.$axios.get(`/cajas/${c.id}`)).data
    if(data?.id!==c.id||data.estado!=='ABIERTA'){proxy.$alert.warning('La caja ya fue cerrada');return emit('failed')}
    caja.value=data;Object.assign(form,{monto:null,observacion:''});abierto.value=true
  }catch(e){fail(e,'No se pudo consultar la caja')}
}
async function cerrar(){
  saving.value=true
  try{
    const {data}=await proxy.$axios.put(`/cajas/${caja.value.id}/cerrar`,{monto_cierre:form.monto,observacion:form.observacion||null}),d=Number(data.diferencia)
    abierto.value=false
    proxy.$alert.choose(`Caja ${data.numero} de ${negocio.value} cerrada`,`Entregado Bs ${money(data.monto_cierre)} · ${d===0?'La caja cuadra':`${d<0?'Faltante':'Sobrante'} Bs ${money(Math.abs(d))}`}`,[{label:'Reporte de cierre',value:'cierre'}],['cierre'],'Imprimir','No imprimir').onOk(sel=>{if(sel.includes('cierre'))printCierre(data)})
    emit('closed',data)
  }catch(e){fail(e,'No se pudo cerrar la caja');if(e.response?.status===422)emit('failed')}finally{saving.value=false}
}
defineExpose({open,abierto})
</script>

<style scoped>
.arqueo{background:#fffaf5;border:1px solid #f1d9c8;border-radius:8px;padding:8px 10px;line-height:1.7}.arqueo__total{font-weight:800;color:#9f2321;border-top:2px dashed #f1d9c8;margin-top:4px;padding-top:4px}
.cobro{display:flex;align-items:center;gap:8px;border-radius:8px;padding:8px 10px;color:#fff}.cobro--efectivo{background:#2e7d32}.cobro--qr{background:#1565c0}.cobro__monto{font-size:18px;font-weight:800;line-height:1.2}
</style>
