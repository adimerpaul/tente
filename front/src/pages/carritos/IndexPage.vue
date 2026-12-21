<template>
  <q-page class="q-pa-sm">
    <div class="row items-center q-mb-sm">
      <div><div class="text-subtitle1 text-weight-bold">Carritos</div><div class="text-caption text-grey-7">Los negocios que venden en el local: cada uno con su menú, color y logo</div></div>
      <q-space/><q-btn dense unelevated color="primary" icon="add_business" label="Nuevo carrito" no-caps @click="openForm()"/>
    </div>
    <q-inner-loading :showing="loading"/>
    <div class="carritos-grid">
      <q-card v-for="c in rows" :key="c.id" flat bordered class="carrito" :class="{'carrito--off':!c.activo}" :style="{borderTopColor:c.color}">
        <q-card-section class="q-pa-sm"><CarritoLogo :carrito="c" ancho="100%" alto="100px"/></q-card-section>
        <q-card-section class="q-pa-sm row items-center no-wrap" :style="{background:c.color_secundario,color:textoSobre(c.color_secundario)}">
          <div class="col ellipsis"><div class="text-weight-bold ellipsis">{{c.nombre}}</div><div class="text-caption ellipsis">{{c.eslogan||`${c.productos_count} platos`}}</div></div>
          <span class="muestra" :style="{background:c.color}"/>
        </q-card-section>
        <q-card-actions class="q-pa-xs">
          <q-badge :color="c.activo?'positive':'grey'" :label="c.activo?'ACTIVO':'DESACTIVADO'" class="q-ml-xs"/><span v-if="c.eslogan" class="text-caption text-grey-7 q-ml-sm">{{c.productos_count}} platos</span><q-space/>
          <q-btn dense flat round size="sm" icon="lunch_dining" color="grey-8" :to="{path:'/productos',query:{carrito:c.id}}"><q-tooltip>Ver su menú</q-tooltip></q-btn>
          <q-btn dense flat round size="sm" icon="edit" color="primary" @click="openForm(c)"><q-tooltip>Editar</q-tooltip></q-btn>
          <q-btn v-if="c.id!==1" dense flat round size="sm" icon="delete" color="negative" @click="remove(c)"><q-tooltip>Eliminar</q-tooltip></q-btn>
        </q-card-actions>
      </q-card>
    </div>

    <q-dialog v-model="dialog">
      <q-card style="width:560px;max-width:95vw">
        <q-form @submit="save">
          <q-card-section class="row items-center q-py-sm" :style="{background:form.color_secundario,color:textoSobre(form.color_secundario)}"><q-icon name="storefront" size="22px" class="q-mr-sm"/><div class="text-subtitle1 text-weight-bold">{{form.id?'Editar carrito':'Nuevo carrito'}}</div><q-space/><q-btn flat round dense icon="close" v-close-popup/></q-card-section>
          <q-card-section class="row q-col-gutter-md">
            <div class="col-12 col-sm-5">
              <div class="logo-box" role="button" tabindex="0" :style="{borderColor:form.color}" @click="logoInput?.pickFiles()" @keydown.enter.prevent="logoInput?.pickFiles()"><img v-if="preview||logoCarrito(form)" :src="preview||logoCarrito(form)" alt="Logo"/><q-icon v-else name="add_photo_alternate" size="42px" color="grey-5"/><div class="logo-overlay"><q-icon name="upload"/> {{form.logo?'Cambiar logo':'Subir logo'}}</div></div>
              <q-file ref="logoInput" v-model="logoFile" accept="image/*" class="hidden" :max-file-size="8388608" @update:model-value="previewLogo" @rejected="()=>proxy.$alert.error('Selecciona una imagen de hasta 8 MB')"/>
              <div class="text-caption text-grey-7 q-mt-xs">Sale en la venta, el menú y los tickets</div>
              <div v-if="!form.id" class="text-caption q-mt-sm"><q-icon name="content_copy"/> Empieza con una copia del menú de {{rows.find(c=>c.id===1)?.nombre||'Tenté'}}; luego cambias sus platos y precios sin afectar al original.</div>
            </div>
            <div class="col-12 col-sm-7 q-gutter-y-sm">
              <q-input v-model="form.nombre" dense outlined label="Nombre *" :rules="[v=>!!(v&&v.trim())||'Requerido']" hide-bottom-space/>
              <q-input v-model="form.eslogan" dense outlined label="Eslogan"/>
              <q-input v-for="campo in colores" :key="campo.key" v-model="form[campo.key]" dense outlined :label="campo.label" :hint="campo.hint" maxlength="7" :rules="[v=>/^#[0-9a-f]{6}$/i.test(v||'')||'Color como #E9682F']" hide-bottom-space>
                <template #prepend><span class="muestra" :style="{background:form[campo.key]}"/></template>
                <template #append><q-btn dense flat round icon="palette"><q-popup-proxy cover><q-color v-model="form[campo.key]" format-model="hex" no-footer/></q-popup-proxy></q-btn></template>
              </q-input>
              <q-input v-model.number="form.orden" dense outlined type="number" min="0" label="Orden en el menú"/>
              <q-toggle v-model="form.activo" label="Activo (se puede vender)" color="positive"/>
            </div>
          </q-card-section>
          <q-card-actions align="right"><q-btn flat no-caps label="Cancelar" v-close-popup/><q-btn unelevated no-caps color="primary" icon="save" label="Guardar" type="submit" :loading="saving"/></q-card-actions>
        </q-form>
      </q-card>
    </q-dialog>
  </q-page>
</template>

<script setup>
import { getCurrentInstance, onMounted, reactive, ref } from 'vue'
import { cargarCarritos, logoCarrito, textoSobre } from '../../addons/carrito'
import CarritoLogo from '../../components/CarritoLogo.vue'
const { proxy }=getCurrentInstance()
const rows=ref([]),loading=ref(false),saving=ref(false),dialog=ref(false),logoFile=ref(null),logoInput=ref(null),preview=ref('')
const empty=()=>({id:null,nombre:'',eslogan:'',color:'#1976D2',color_secundario:'#0D3C61',logo:null,orden:null,activo:true}),form=reactive(empty())
const colores=[{key:'color',label:'Color *',hint:'Color principal del negocio'},{key:'color_secundario',label:'Color secundario *',hint:'Mejor uno oscuro: lleva texto encima'}]
const fail=(e,msg)=>proxy.$alert.error(Object.values(e.response?.data?.errors||{})[0]?.[0]||e.response?.data?.message||msg)
function load(){loading.value=true;proxy.$axios.get('/carritos',{params:{todos:1}}).then(r=>rows.value=r.data).catch(e=>fail(e,'No se pudieron cargar los carritos')).finally(()=>loading.value=false)}
function previewLogo(file){if(preview.value)URL.revokeObjectURL(preview.value);preview.value=file?URL.createObjectURL(file):''}
function openForm(row=null){previewLogo(null);logoFile.value=null;Object.assign(form,empty(),row||{});dialog.value=true}
// Al guardar se refresca también la lista del store: el menú lateral y la caja cambian al momento.
const refresh=()=>{load();cargarCarritos(proxy.$axios).catch(()=>{})}
async function save(){saving.value=true;try{const{data}=form.id?await proxy.$axios.put(`/carritos/${form.id}`,form):await proxy.$axios.post('/carritos',form);form.id=data.id;if(logoFile.value){const fd=new FormData();fd.append('logo',logoFile.value);await proxy.$axios.post(`/carritos/${data.id}/logo`,fd)}proxy.$alert.success('Carrito guardado');dialog.value=false}catch(e){fail(e,'No se pudo guardar')}finally{saving.value=false;refresh()}}
function remove(c){proxy.$alert.dialog(`¿Eliminar ${c.nombre}?`,'También se eliminan sus platos. Si ya tiene ventas o usuarios no se puede: desactívalo.').onOk(()=>proxy.$axios.delete(`/carritos/${c.id}`).then(()=>{proxy.$alert.success('Carrito eliminado');refresh()}).catch(e=>fail(e,'No se pudo eliminar')))}
onMounted(load)
</script>

<style scoped>
.carritos-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:10px}.carrito{border-radius:12px;overflow:hidden;border-top:5px solid}.carrito--off{opacity:.6}.muestra{display:inline-block;width:22px;height:22px;border-radius:50%;border:2px solid #fff;box-shadow:0 0 0 1px #ccc;flex:none}
.logo-box{position:relative;height:150px;border:2px dashed;border-radius:12px;background:#fff;display:flex;align-items:center;justify-content:center;overflow:hidden;cursor:pointer}.logo-box img{width:100%;height:100%;object-fit:contain}.logo-overlay{position:absolute;inset:auto 0 0;background:rgba(0,0,0,.65);color:#fff;text-align:center;padding:4px;font-size:11px}
</style>
