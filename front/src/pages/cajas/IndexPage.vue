<template>
  <q-page class="q-pa-sm">
    <div class="row items-center q-mb-sm q-col-gutter-sm">
      <div class="col-12 col-md"><div class="text-subtitle1 text-weight-bold">Cierres de caja</div><div class="text-caption text-grey-7">Una caja por vendedor en cada carrito · cada turno cuenta en el mes en que se abrió · los totales suman sólo cajas cerradas · montos en Bs</div></div>
      <div class="col-12 col-md-auto row items-center q-gutter-xs">
        <q-select v-if="variosCarritos()" v-model="carrito" :options="carritoOptions()" emit-value map-options dense outlined label="Carrito" style="width:170px" @update:model-value="load"/>
        <q-btn dense flat round icon="chevron_left" color="primary" aria-label="Mes anterior" @click="mover(-1)"/>
        <q-input :model-value="mes" dense outlined type="month" style="width:170px" @update:model-value="v=>{if(v){mes=v;load()}}"/>
        <q-btn dense flat round icon="chevron_right" color="primary" aria-label="Mes siguiente" :disable="mes>=esteMes()" @click="mover(1)"/>
        <q-btn dense unelevated color="positive" icon="table_view" label="Excel" no-caps :loading="downloading==='excel'" @click="download('excel')"/>
        <q-btn dense unelevated color="secondary" icon="picture_as_pdf" label="PDF" no-caps :loading="downloading==='pdf'" @click="download('pdf')"/>
      </div>
    </div>

    <div class="kpi-grid q-mb-sm">
      <q-card v-for="k in kpis" :key="k.label" flat bordered class="kpi"><q-card-section class="q-pa-sm row items-center no-wrap"><q-avatar :style="{background:k.color}" text-color="white" :icon="k.icon" size="38px"/><div class="q-ml-sm ellipsis"><div class="text-caption text-grey-7 ellipsis">{{k.label}}</div><div class="text-h6 text-weight-bold kpi__value">{{k.value}}</div><div class="text-caption text-grey-7 ellipsis">{{k.sub}}</div></div></q-card-section></q-card>
    </div>

    <q-card v-if="data.cajas.length" flat bordered class="q-mb-sm"><q-card-section class="q-py-xs q-px-sm card-title">Vendido por turno (Bs)</q-card-section><q-separator/>
      <q-card-section class="q-pa-none"><apexchart type="bar" height="210" :options="chartOptions" :series="chartSeries"/></q-card-section>
    </q-card>

    <q-card flat bordered>
      <q-table dense flat :rows="data.cajas" :columns="columns" row-key="id" :loading="loading" :rows-per-page-options="[0]" hide-pagination no-data-label="No hubo cajas en este mes" class="cierres" @row-click="(e,row)=>ver(row)">
        <template #body-cell-numero="p"><q-td :props="p"><b class="text-secondary">{{p.value}}</b> <CarritoChip v-if="p.row.carrito" :id="p.row.carrito" :nombre="p.row.carrito_nombre||''"/><span v-else class="text-caption text-grey-7">Todo el local</span><div><q-badge :color="p.row.estado==='ABIERTA'?'positive':'blue-grey'" :label="p.row.estado"/></div></q-td></template>
        <template #body-cell-apertura="p"><q-td :props="p">{{fecha(p.row.fecha_apertura)}}<div class="text-caption text-grey-7">{{p.row.usuario_apertura}}</div></q-td></template>
        <template #body-cell-cierre="p"><q-td :props="p"><template v-if="p.row.fecha_cierre">{{fecha(p.row.fecha_cierre)}}<div class="text-caption text-grey-7">{{p.row.usuario_cierre}} · {{duracion(p.row)}}</div></template><span v-else class="text-grey-6">En curso</span></q-td></template>
        <template #body-cell-vendido="p"><q-td :props="p"><b>Bs {{money(p.row.ventas_total)}}</b><div class="text-caption text-grey-7">{{p.row.ventas_cantidad}} pedidos</div></q-td></template>
        <template #body-cell-diferencia="p"><q-td :props="p"><q-chip v-if="p.row.diferencia!==null" dense square :color="dif(p.row).color" text-color="white" :icon="dif(p.row).icon" :label="dif(p.row).label"/></q-td></template>
        <template #body-cell-actions="p"><q-td :props="p"><q-btn dense flat round size="sm" color="primary" icon="visibility" @click.stop="ver(p.row)"><q-tooltip>Ver reporte</q-tooltip></q-btn><q-btn v-if="p.row.estado==='ABIERTA'&&proxy.$store.hasPermission('Cerrar Caja')" dense flat round size="sm" color="negative" icon="lock" aria-label="Cerrar caja" @click.stop="cierre.open(p.row)"><q-tooltip>Cerrar la caja de {{p.row.usuario_apertura}}</q-tooltip></q-btn></q-td></template>
      </q-table>
    </q-card>

    <q-dialog v-model="dialog"><q-card v-if="sel" style="width:760px;max-width:96vw">
      <q-card-section class="row items-center q-py-sm bg-secondary text-white"><div><div class="text-subtitle1 text-weight-bold">{{sel.carrito_nombre||'Todo el local'}} · Caja {{sel.numero}} · {{sel.estado}}</div><div class="text-caption">Abrió {{sel.usuario_apertura}} · {{fecha(sel.fecha_apertura)}}</div><div v-if="sel.fecha_cierre" class="text-caption">Cerró {{sel.usuario_cierre}} · {{fecha(sel.fecha_cierre)}} ({{duracion(sel)}})</div></div><q-space/><q-btn flat round dense icon="print" aria-label="Imprimir" @click="printCierre(sel)"/><q-btn flat round dense icon="close" aria-label="Cerrar" v-close-popup/></q-card-section>
      <q-card-section class="row q-col-gutter-md q-pa-sm scroll" style="max-height:75vh">
        <div class="col-12 col-sm-6"><div class="card-title q-mb-xs">Arqueo de efectivo</div>
          <div class="arqueo"><div v-for="l in arqueo" :key="l[0]" class="row" :class="l[2]"><span>{{l[0]}}</span><q-space/>Bs {{money(l[1])}}</div></div>
          <div class="q-mt-sm arqueo"><div class="row"><span>Total vendido ({{sel.ventas_cantidad}} pedidos)</span><q-space/><b>Bs {{money(sel.ventas_total)}}</b></div><div class="row"><span>Cobrado por QR</span><q-space/>Bs {{money(sel.ventas_qr)}}</div></div>
          <div v-if="sel.observacion_apertura" class="text-caption q-mt-sm">Obs. apertura: {{sel.observacion_apertura}}</div><div v-if="sel.observacion_cierre" class="text-caption">Obs. cierre: {{sel.observacion_cierre}}</div>
        </div>
        <div class="col-12 col-sm-6"><div class="card-title q-mb-xs">Platos vendidos</div>
          <q-markup-table dense flat bordered><tbody><tr v-for="p in sel.por_producto" :key="p.nombre"><td><b class="text-primary">{{Number(p.cantidad)}}</b> {{p.nombre}}</td><td class="text-right">Bs {{money(p.total)}}</td></tr><tr v-if="!sel.por_producto.length"><td class="text-grey-6">Sin ventas</td></tr></tbody></q-markup-table>
          <template v-if="sel.movimientos.length"><div class="card-title q-mt-sm q-mb-xs">Ingresos y gastos</div><q-markup-table dense flat bordered><tbody><tr v-for="m in sel.movimientos" :key="m.id"><td>{{m.concepto}}<div class="text-caption text-grey-7">{{m.numero}} · {{m.tipo_pago}}</div></td><td class="text-right" :class="m.tipo==='INGRESO'?'text-positive':'text-negative'">{{m.tipo==='INGRESO'?'+':'−'}} Bs {{money(m.monto)}}</td></tr></tbody></q-markup-table></template>
        </div>
      </q-card-section>
    </q-card></q-dialog>
    <CajaCerrar ref="cierre" @closed="load" @failed="load"/>
  </q-page>
</template>

<script setup>
import { computed, getCurrentInstance, reactive, ref } from 'vue'
import VueApexCharts from 'vue3-apexcharts'
import { printCierre } from '../../addons/ventaPrint'
import { carritoOptions, variosCarritos } from '../../addons/carrito'
import CajaCerrar from '../../components/CajaCerrar.vue'
import CarritoChip from '../../components/CarritoChip.vue'
const apexchart=VueApexCharts
const { proxy }=getCurrentInstance()
const ym=d=>`${d.getFullYear()}-${String(d.getMonth()+1).padStart(2,'0')}`,esteMes=()=>ym(new Date())
const mes=ref(esteMes()),carrito=ref(null),cierre=ref(null),loading=ref(false),downloading=ref(null),dialog=ref(false),sel=ref(null),data=reactive({cajas:[],resumen:{}})
const money=v=>Number(v||0).toLocaleString('es-BO',{minimumFractionDigits:2,maximumFractionDigits:2}),fecha=v=>v?new Date(v).toLocaleString('es-BO',{day:'2-digit',month:'2-digit',year:'numeric',hour:'2-digit',minute:'2-digit'}):''
const duracion=c=>{const m=Math.max(Math.round((new Date(c.fecha_cierre)-new Date(c.fecha_apertura))/60000),0);return `${Math.floor(m/60)} h ${m%60} min`}
const dif=c=>{const d=Number(c.diferencia);return d===0?{color:'positive',icon:'check',label:'Cuadra'}:d<0?{color:'negative',icon:'south',label:`Falta ${money(-d)}`}:{color:'orange-9',icon:'north',label:`Sobra ${money(d)}`}}
const r=computed(()=>data.resumen||{})
const kpis=computed(()=>[
  {label:'Total vendido',value:`Bs ${money(r.value.ventas_total)}`,sub:`${r.value.ventas_cantidad||0} pedidos`,icon:'trending_up',color:'#9f2321'},
  {label:'Turnos cerrados',value:r.value.cierres||0,sub:`Promedio Bs ${money(r.value.promedio)}`,icon:'event_available',color:'#e9682f'},
  {label:'Neto del mes',value:`Bs ${money(r.value.neto)}`,sub:`Gastos ${money(r.value.egresos)}`,icon:'account_balance',color:'#6d4c41'},
  {label:'Efectivo entregado',value:`Bs ${money(r.value.monto_cierre)}`,sub:`Esperado ${money(r.value.monto_esperado)}`,icon:'savings',color:'#f6a204'},
  {label:'Cobrado por QR',value:`Bs ${money(r.value.ventas_qr)}`,sub:`Efectivo Bs ${money(r.value.ventas_efectivo)}`,icon:'qr_code_2',color:'#1565c0'},
  {label:'Faltantes',value:`Bs ${money(Math.abs(r.value.faltantes||0))}`,sub:`Sobrantes Bs ${money(r.value.sobrantes)}`,icon:'warning',color:'#c62828'},
])
const arqueo=computed(()=>{const c=sel.value,l=[['Monto inicial',c.monto_apertura],['+ Ventas en efectivo',c.ventas_efectivo],['+ Otros ingresos en efectivo',c.ingresos_efectivo],['− Gastos en efectivo',c.egresos_efectivo],['Efectivo esperado',c.monto_esperado,'arqueo__total']];if(c.monto_cierre!==null)l.push(['Efectivo entregado',c.monto_cierre,'text-weight-bold'],['Diferencia',c.diferencia,Number(c.diferencia)<0?'text-negative text-weight-bold':'text-weight-bold']);return l})
// La tabla va del turno más nuevo al más viejo; el gráfico, en orden de calendario.
const turnos=computed(()=>[...data.cajas].reverse())
const chartSeries=computed(()=>[{name:'Vendido',data:turnos.value.map(c=>Number(c.ventas_total))}])
const chartOptions=computed(()=>({chart:{toolbar:{show:false},fontFamily:'Roboto, sans-serif',animations:{speed:400},events:{dataPointSelection:(e,ctx,o)=>ver(turnos.value[o.dataPointIndex])}},colors:['#e9682f'],dataLabels:{enabled:false},legend:{show:false},grid:{borderColor:'#eef1f4',padding:{top:0,right:6,bottom:0,left:6}},
  plotOptions:{bar:{borderRadius:4,borderRadiusApplication:'end',columnWidth:turnos.value.length<6?`${turnos.value.length*8}%`:'60%'}},
  xaxis:{categories:turnos.value.map(c=>new Date(c.fecha_apertura).toLocaleDateString('es-BO',{day:'2-digit',month:'2-digit'})),tickPlacement:'on',labels:{style:{fontSize:'10px',colors:'#666'}},axisTicks:{show:false}},yaxis:{labels:{formatter:v=>Math.round(v).toLocaleString('es-BO'),style:{fontSize:'10px',colors:'#666'}}},
  tooltip:{theme:'light',x:{formatter:(v,o)=>{const c=turnos.value[o?.dataPointIndex];return c?`${c.numero} · ${c.carrito_nombre||'Todo el local'} · ${c.usuario_apertura} · ${fecha(c.fecha_apertura)}`:v}},y:{formatter:v=>`Bs ${money(v)}`}}}))
const bs=v=>v===null?'—':money(v)
const columns=[{name:'actions',label:'',align:'left'},{name:'numero',label:'Caja',field:'numero',align:'left'},{name:'apertura',label:'Apertura',align:'left'},{name:'cierre',label:'Cierre',align:'left'},{name:'inicial',label:'Inicial',field:'monto_apertura',format:bs,align:'right'},{name:'vendido',label:'Vendido',align:'right'},{name:'efectivo',label:'Efectivo',field:'ventas_efectivo',format:bs,align:'right'},{name:'qr',label:'QR',field:'ventas_qr',format:bs,align:'right'},{name:'gastos',label:'Gastos ef.',field:'egresos_efectivo',format:bs,align:'right'},{name:'esperado',label:'Esperado',field:'monto_esperado',format:bs,align:'right'},{name:'entregado',label:'Entregado',field:'monto_cierre',format:bs,align:'right',classes:'text-weight-bold'},{name:'diferencia',label:'Diferencia',align:'center'}]
function mover(n){const [a,m]=mes.value.split('-').map(Number);mes.value=ym(new Date(a,m-1+n,1));load()}
function load(){const pedido=mes.value,negocio=carrito.value;loading.value=true;proxy.$axios.get('/cajas',{params:{mes:pedido,carrito:negocio}}).then(res=>{if(pedido===mes.value&&negocio===carrito.value)Object.assign(data,res.data)}).catch(e=>proxy.$alert.error(e.response?.data?.message||'No se pudieron cargar los cierres')).finally(()=>loading.value=false)}
function ver(row){if(!row)return;proxy.$axios.get(`/cajas/${row.id}`).then(res=>{sel.value=res.data;dialog.value=true}).catch(e=>proxy.$alert.error(e.response?.data?.message||'No se pudo abrir el cierre'))}
async function download(type){downloading.value=type;try{const res=await proxy.$axios.get(`/cajas-exportar/${type}`,{params:{mes:mes.value,carrito:carrito.value},responseType:'blob'});const url=URL.createObjectURL(res.data),a=document.createElement('a');a.href=url;a.download=`cierres_caja_${mes.value}.${type==='excel'?'xlsx':'pdf'}`;a.click();URL.revokeObjectURL(url)}catch{proxy.$alert.error('No se pudo exportar el reporte')}finally{downloading.value=null}}
load()
</script>

<style scoped>
.kpi-grid{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:6px}.kpi{border-radius:10px}.kpi__value{font-size:17px;line-height:1.3}.card-title{font-weight:700;font-size:13px;color:#9f2321}.cierres :deep(tbody tr){cursor:pointer}
.arqueo{background:#fffaf5;border:1px solid #f1d9c8;border-radius:8px;padding:8px 10px;line-height:1.7}.arqueo__total{font-weight:800;color:#9f2321;border-top:2px dashed #f1d9c8;margin-top:4px;padding-top:4px}
@media(max-width:1300px){.kpi-grid{grid-template-columns:repeat(3,minmax(0,1fr))}}@media(max-width:700px){.kpi-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
</style>
