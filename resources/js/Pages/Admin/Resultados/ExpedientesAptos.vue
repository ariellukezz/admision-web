<template>
  <Head title="Expedientes aptos" />
  <AuthenticatedLayout>
    <div class="p-4 md:p-6">
      <a-card>
        <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
          <div>
            <h1 class="mb-1 text-xl font-semibold">Postulantes aptos</h1>
            <p class="mb-0 text-gray-500">Inscripciones activas con resultado apto en tu proceso asignado.</p>
          </div>
          <div class="flex flex-wrap gap-2">
            <a-button @click="descargar('excel')">
              <template #icon><FileExcelOutlined /></template>
              Descargar Excel
            </a-button>
            <a-button type="primary" @click="descargar('pdf')">
              <template #icon><FilePdfOutlined /></template>
              Descargar PDF
            </a-button>
          </div>
        </div>

        <div class="mb-4 flex gap-2">
          <a-input
            v-model:value="busqueda"
            class="max-w-lg"
            allow-clear
            placeholder="Buscar por código, DNI, programa, apellidos o nombres"
            @pressEnter="buscarRegistros"
          >
            <template #prefix><SearchOutlined /></template>
          </a-input>
          <a-button @click="buscarRegistros">Buscar</a-button>
        </div>

        <a-table
          :columns="columnas"
          :data-source="filas"
          :loading="cargando"
          :pagination="{
            current: pagina,
            pageSize: porPagina,
            total: total,
            showSizeChanger: false,
            onChange: cambiarPagina
          }"
          row-key="codigo"
          :scroll="{ x: 800 }"
        >
          <template #bodyCell="{ column, record }">
            <template v-if="column.dataIndex === 'expediente'">
              <a :href="`/admin/pdf-inscripción/${encodeURIComponent(record.nro_doc)}`" target="_blank" rel="noopener">
                Ver expediente
              </a>
            </template>
          </template>
        </a-table>
      </a-card>
    </div>
  </AuthenticatedLayout>
</template>

<script setup>
import { Head } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { ref } from 'vue';
import { FileExcelOutlined, FilePdfOutlined, SearchOutlined } from '@ant-design/icons-vue';
import { notification } from 'ant-design-vue';
import axios from 'axios';

const columnas = [
  { title: 'Código', dataIndex: 'codigo', key: 'codigo' },
  { title: 'Programa', dataIndex: 'programa', key: 'programa' },
  { title: 'Primer apellido', dataIndex: 'primer_apellido', key: 'primer_apellido' },
  { title: 'Segundo apellido', dataIndex: 'segundo_apellido', key: 'segundo_apellido' },
  { title: 'Nombres', dataIndex: 'nombres', key: 'nombres' },
  { title: 'N° documento', dataIndex: 'nro_doc', key: 'nro_doc' },
  { title: 'Expediente', dataIndex: 'expediente', key: 'expediente' },
];

const filas = ref([]);
const busqueda = ref('');
const cargando = ref(false);
const pagina = ref(1);
const porPagina = 20;
const total = ref(0);

const cargar = async () => {
  cargando.value = true;
  try {
    const respuesta = await axios.get('/admin/resultados/expedientes-aptos/lista', {
      params: { search: busqueda.value, page: pagina.value, per_page: porPagina },
    });
    filas.value = respuesta.data.datos.data;
    total.value = respuesta.data.datos.total;
  } catch {
    notification.error({ message: 'No se pudieron cargar los expedientes aptos.' });
  } finally {
    cargando.value = false;
  }
};

const buscarRegistros = () => {
  pagina.value = 1;
  cargar();
};

const cambiarPagina = (nuevaPagina) => {
  pagina.value = nuevaPagina;
  cargar();
};

const descargar = (formato) => {
  const endpoint = formato === 'excel' ? 'exportar-excel' : 'exportar-pdf';
  const parametros = new URLSearchParams({ search: busqueda.value });
  window.location.href = `/admin/resultados/expedientes-aptos/${endpoint}?${parametros.toString()}`;
};

cargar();
</script>
