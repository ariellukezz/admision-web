<template>
<Head title="Estudiantes CEPREUNA" />
<AuthenticatedLayout>
  <div class="cepre-page">
    <div class="cepre-header">
      <div>
        <h1>Estudiantes CEPREUNA</h1>
        <p>Resumen de sincronización y habilitados</p>
      </div>
      <div class="header-actions">
        <a-button @click="cargarConteos" :loading="loading">Actualizar</a-button>
        <a-button type="primary" :loading="sincronizando" @click="abrirSincronizacion">Sincronizar colegios</a-button>
      </div>
    </div>

    <a-alert v-if="error" :message="error" type="error" show-icon class="cepre-alert" />

    <a-row :gutter="[16, 16]" class="cepre-cards">
      <a-col :xs="12" :lg="6" v-for="card in tarjetas" :key="card.label">
        <a-card :bordered="false" class="cepre-card">
          <div class="cepre-card-label">{{ card.label }}</div>
          <div class="cepre-card-value" :style="{ color: card.color }">{{ card.value }}</div>
        </a-card>
      </a-col>
    </a-row>

    <a-row :gutter="[16, 16]" class="cepre-tables">
      <a-col :xs="24" :lg="12">
        <a-card title="Estadísticas por sede" :bordered="false">
          <a-table :columns="columnsSedes" :data-source="sedes" :pagination="false" size="small" :scroll="{ x: 650 }" />
        </a-card>
      </a-col>
      <a-col :xs="24" :lg="12">
        <a-card title="Estadísticas por área" :bordered="false">
          <a-table :columns="columnsAreas" :data-source="areas" :pagination="false" size="small" :scroll="{ x: 650 }" />
        </a-card>
      </a-col>
    </a-row>

    <a-card title="Cambios de colegio detectados" :bordered="false" class="cepre-search">
      <template #extra>
        <a-button size="small" :loading="cargandoCambios" @click="cargarCambios">Actualizar lista</a-button>
      </template>
      <a-table
        :columns="columnsCambios"
        :data-source="cambios"
        :pagination="{ pageSize: 10 }"
        size="small"
        :scroll="{ x: 700 }"
      />
    </a-card>

    <a-card title="Consultar participante por DNI" :bordered="false" class="cepre-search">
      <div class="search-row">
        <a-input v-model:value="dni" placeholder="Ingrese DNI" :maxlength="8" @pressEnter="buscarParticipante" />
        <a-button type="primary" :loading="buscando" @click="buscarParticipante">Consultar</a-button>
      </div>

      <a-alert v-if="mensajeParticipante" :message="mensajeParticipante" :type="mensajeTipo" show-icon class="cepre-alert" />

      <div v-if="participante" class="participant-grid">
        <div><span>DNI</span><strong>{{ participante.nro_documento }}</strong></div>
        <div><span>Apellidos y nombres</span><strong>{{ participante.paterno }} {{ participante.materno }}, {{ participante.nombres }}</strong></div>
        <div><span>Período</span><strong>{{ participante.periodo }}</strong></div>
        <div><span>Habilitado</span><strong>{{ participante.habilitado === '1' ? 'Sí' : 'No' }}</strong></div>
        <div><span>Sede / sede del colegio</span><strong>{{ participante.departamento }} - {{ participante.provincia }}</strong></div>
        <div><span>Colegio</span><strong>{{ participante.name_cole }}</strong></div>
      </div>
    </a-card>

    <a-modal
      v-model:visible="modalParticipanteVisible"
      :title="tituloModalParticipante"
      :footer="null"
      :centered="true"
      :width="920"
      :style="{ maxWidth: 'calc(100vw - 24px)' }"
      wrap-class-name="cepre-participant-modal"
    >
      <div v-if="participante" class="participant-modal-content">
        <div class="participant-modal-info">
          <div><span>DNI</span><strong>{{ participante.nro_documento }}</strong></div>
          <div><span>Apellidos y nombres</span><strong>{{ participante.paterno }} {{ participante.materno }}, {{ participante.nombres }}</strong></div>
          <div><span>Período</span><strong>{{ participante.periodo }}</strong></div>
          <div><span>Estado</span><strong class="enabled-state">Habilitado</strong></div>
          <div><span>Colegio</span><strong>{{ participante.name_cole }}</strong></div>
          <div><span>Tipo de colegio</span><strong>{{ participante.tipo_cole }}</strong></div>
        </div>

        <div class="participant-documents">
          <section class="document-panel">
            <div class="document-panel-header">
              <strong>Foto del estudiante</strong>
              <a v-if="participante.foto_estudiante" :href="participante.foto_estudiante" target="_blank" rel="noopener noreferrer">Abrir</a>
            </div>
            <div class="document-image-container">
              <img v-if="participante.foto_estudiante" :src="participante.foto_estudiante" alt="Foto del estudiante" class="participant-photo" />
              <a-empty v-else description="Sin fotografía" />
            </div>
          </section>

          <section class="document-panel">
            <div class="document-panel-header">
              <strong>Constancia de no adeudo</strong>
              <a v-if="participante.constancia_no_adeudo" :href="participante.constancia_no_adeudo" target="_blank" rel="noopener noreferrer">Abrir</a>
            </div>
            <div class="document-preview-container">
              <iframe
                v-if="participante.constancia_no_adeudo"
                :src="participante.constancia_no_adeudo"
                title="Constancia de no adeudo"
                class="constancia-frame"
              ></iframe>
              <a-empty v-else description="Sin constancia" />
            </div>
          </section>
        </div>
      </div>
    </a-modal>

    <a-modal
      v-model:visible="modalSincronizacionVisible"
      title="Sincronizar colegios CEPREUNA"
      :footer="null"
      :centered="true"
      :width="600"
      :style="{ maxWidth: 'calc(100vw - 24px)' }"
      wrap-class-name="cepre-sincronizacion-modal"
    >
      <a-radio-group v-model:value="modoSincronizacion" class="sync-options">
        <a-radio value="todos">
          Todos los postulantes preinscritos del proceso
        </a-radio>
        <a-radio value="faltantes">
          Solo postulantes sin colegio CEPRE actualizado
        </a-radio>
      </a-radio-group>
      <p class="sync-description">Se utilizará el proceso asignado al usuario actual.</p>
      <div class="sincronizacion-actions">
        <a-button @click="cerrarSincronizacion">Cancelar</a-button>
        <a-button type="primary" :loading="sincronizando" @click="sincronizarColegios">
          Sincronizar
        </a-button>
      </div>
    </a-modal>
  </div>
</AuthenticatedLayout>
</template>

<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head } from '@inertiajs/vue3';
import axios from 'axios';
import { computed, onMounted, ref } from 'vue';
import { message } from 'ant-design-vue';

const loading = ref(false);
const buscando = ref(false);
const cargandoCambios = ref(false);
const sincronizando = ref(false);
const error = ref('');
const dni = ref('');
const participante = ref(null);
const modalParticipanteVisible = ref(false);
const modalSincronizacionVisible = ref(false);
const tituloModalParticipante = computed(() => participante.value
  ? `Participante: ${participante.value.nro_documento}`
  : 'Participante CEPREUNA');
const mensajeParticipante = ref('');
const mensajeTipo = ref('info');
const conteos = ref({ total: {}, sedes: [], areas: [] });
const cambios = ref([]);
const modoSincronizacion = ref('todos');

const sedes = computed(() => conteos.value.sedes || []);
const areas = computed(() => conteos.value.areas || []);

const tarjetas = computed(() => {
  const total = conteos.value.total || {};
  return [
    { label: 'Estudiantes', value: total.estudiantes || 0, color: '#1677ff' },
    { label: 'Habilitados CEPREUNA', value: total.habilitados_cepreuna || 0, color: '#722ed1' },
    { label: 'Habilitados admisión', value: total.habilitados_admision || 0, color: '#52c41a' },
    { label: 'Pendientes sincronización', value: total.pendientes_sincronizacion || 0, color: '#faad14' },
  ];
});

const columnsSedes = [
  { title: 'Sede', dataIndex: 'sede', fixed: 'left', width: 150 },
  { title: 'Estudiantes', dataIndex: 'estudiantes', align: 'center', width: 100 },
  { title: 'Habilitados CEPRE', dataIndex: 'habilitados_cepreuna', align: 'center', width: 130 },
  { title: 'Habilitados admisión', dataIndex: 'habilitados_admision', align: 'center', width: 130 },
  { title: 'Pendientes', dataIndex: 'pendientes_sincronizacion', align: 'center', width: 100 },
];

const columnsAreas = [
  { title: 'Área', dataIndex: 'area', fixed: 'left', width: 150 },
  { title: 'Estudiantes', dataIndex: 'estudiantes', align: 'center', width: 100 },
  { title: 'Habilitados CEPRE', dataIndex: 'habilitados_cepreuna', align: 'center', width: 130 },
  { title: 'Habilitados admisión', dataIndex: 'habilitados_admision', align: 'center', width: 130 },
  { title: 'Pendientes', dataIndex: 'pendientes_sincronizacion', align: 'center', width: 100 },
];

const columnsCambios = [
  { title: 'DNI', dataIndex: 'dni', fixed: 'left', width: 120 },
  { title: 'Código modular admisión', dataIndex: 'cod_modular_admision', align: 'center', width: 180 },
  { title: 'Código modular CEPRE', dataIndex: 'cod_modular_cepre', align: 'center', width: 180 },
];

const cargarConteos = async () => {
  loading.value = true;
  error.value = '';
  try {
    const response = await axios.get('/admin/cepreuna/counts');
    conteos.value = response.data;
  } catch (e) {
    error.value = e.response?.data?.mensaje || 'No se pudo cargar la información de CEPREUNA.';
  } finally {
    loading.value = false;
  }
};

const cargarCambios = async () => {
  cargandoCambios.value = true;
  try {
    const response = await axios.get('/admin/cepreuna/cambios-colegios');
    cambios.value = response.data;
  } catch (e) {
    message.error(e.response?.data?.mensaje || e.response?.data?.message || 'Error al cargar los cambios de colegio.');
  } finally {
    cargandoCambios.value = false;
  }
};

const buscarParticipante = async () => {
  participante.value = null;
  mensajeParticipante.value = '';
  const valor = dni.value.trim();
  if (!/^\d{8}$/.test(valor)) {
    mensajeParticipante.value = 'Ingrese un DNI válido de 8 dígitos.';
    mensajeTipo.value = 'warning';
    return;
  }

  buscando.value = true;
  try {
    const response = await axios.get(`/get-participante-cepre/${valor}`);
    if (response.data.estado) {
      participante.value = response.data.datos;
      modalParticipanteVisible.value = true;
      mensajeTipo.value = 'success';
      mensajeParticipante.value = 'Participante habilitado encontrado.';
    } else {
      mensajeTipo.value = 'warning';
      mensajeParticipante.value = 'El participante no está habilitado o no fue encontrado.';
    }
  } catch (e) {
    mensajeTipo.value = 'error';
    mensajeParticipante.value = e.response?.data?.mensaje || 'Error al consultar el participante.';
  } finally {
    buscando.value = false;
  }
};

const abrirSincronizacion = () => {
  modalSincronizacionVisible.value = true;
};

const cerrarSincronizacion = () => {
  modalSincronizacionVisible.value = false;
};

const sincronizarColegios = async () => {
  sincronizando.value = true;
  try {
    const response = await axios.post('/admin/cepreuna/sincronizar-colegios', { modo: modoSincronizacion.value });
    const resultado = response.data;
    cerrarSincronizacion();
    await Promise.all([cargarConteos(), cargarCambios()]);
    message.success(`Sincronización realizada: ${resultado.actualizados || 0} actualizado(s), ${resultado.sin_codigo || 0} sin código, ${resultado.limitados || 0} limitado(s), ${resultado.errores || 0} error(es).`);
  } catch (e) {
    message.error(e.response?.data?.mensaje || e.response?.data?.message || 'Error al sincronizar los colegios.');
  } finally {
    sincronizando.value = false;
  }
};

onMounted(() => {
  cargarConteos();
  cargarCambios();
});
</script>

<style scoped>
.cepre-page { height: calc(100vh - 98px); overflow-y: auto; padding: 16px; background: var(--content-bg, #f1f5f9); }
.cepre-header { display: flex; align-items: center; justify-content: space-between; margin-bottom: 14px; }
.cepre-header h1 { margin: 0; font-size: 1.35rem; font-weight: 700; }
.cepre-header p { margin: 2px 0 0; color: #64748b; }
.header-actions { display: flex; gap: 8px; }
.cepre-alert { margin-bottom: 12px; }
.cepre-card { border-radius: 10px; box-shadow: 0 2px 10px rgba(15,23,42,.06); }
.cepre-card-label { color: #64748b; font-size: .86rem; }
.cepre-card-value { font-size: 2rem; line-height: 1.2; font-weight: 700; margin-top: 4px; }
.cepre-tables { margin-top: 16px; }
.cepre-search { margin-top: 16px; }
.search-row { display: flex; gap: 8px; max-width: 420px; margin-bottom: 12px; }
.search-row .ant-input { max-width: 260px; }
.participant-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; }
.participant-grid div { border: 1px solid #e2e8f0; border-radius: 8px; padding: 10px; }
.participant-grid span { display: block; color: #64748b; font-size: .78rem; margin-bottom: 3px; }
.participant-grid strong { display: block; }
.participant-modal-content { max-height: calc(100vh - 180px); overflow-y: auto; }
.participant-modal-info { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px; margin-bottom: 14px; }
.participant-modal-info div { border: 1px solid #e2e8f0; border-radius: 8px; padding: 9px 10px; }
.participant-modal-info span { display: block; color: #64748b; font-size: .78rem; margin-bottom: 3px; }
.participant-modal-info strong { display: block; }
.enabled-state { color: #16a34a; }
.participant-documents { display: grid; grid-template-columns: minmax(220px, .7fr) minmax(320px, 1.3fr); gap: 12px; }
.document-panel { min-width: 0; border: 1px solid #e2e8f0; border-radius: 8px; overflow: hidden; }
.document-panel-header { height: 42px; display: flex; align-items: center; justify-content: space-between; gap: 8px; padding: 0 12px; border-bottom: 1px solid #e2e8f0; }
.document-panel-header a { white-space: nowrap; }
.document-image-container { min-height: 380px; display: flex; align-items: center; justify-content: center; padding: 12px; background: #f8fafc; }
.participant-photo { max-width: 100%; max-height: 430px; width: auto; height: auto; object-fit: contain; border-radius: 6px; }
.document-preview-container { height: 380px; background: #f8fafc; }
.constancia-frame { width: 100%; height: 100%; border: 0; }
.sincronizacion-content { padding: 24px; text-align: center; }
.sincronizacion-actions { margin-top: 16px; display: flex; justify-content: center; gap: 8px; }
.cancel-button { background: #f5222d; color: white; }
.sync-options { margin-top: 16px; }
.sync-description { margin-top: 8px; color: #64748b; font-size: .85rem; }
@media (max-width: 900px) {
  .participant-grid { grid-template-columns: 1fr; }
  .participant-modal-info { grid-template-columns: 1fr 1fr; }
  .participant-documents { grid-template-columns: 1fr; }
  .document-preview-container { height: 420px; }
}
@media (max-width: 520px) {
  .participant-modal-info { grid-template-columns: 1fr; }
  .document-image-container { min-height: 300px; }
  .participant-photo { max-height: 330px; }
  .document-preview-container { height: 360px; }
}
</style>
