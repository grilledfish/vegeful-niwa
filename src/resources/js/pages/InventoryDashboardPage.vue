<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { ApiError, apiClient } from '../services/api/client';

const loading = ref(false);
const errorMessage = ref('');
const summary = ref(null);
const rows = ref([]);
const filters = reactive({ status: '', search: '', sort: 'status', direction: 'asc' });
const kpis = computed(() => summary.value ? [
  ['原材料数', `${summary.value.ingredient_count}件`],
  ['在庫金額', money(summary.value.total_inventory_value)],
  ['負在庫', `${summary.value.negative_count}件`],
  ['在庫ゼロ', `${summary.value.out_of_stock_count}件`],
  ['安全在庫未満', `${summary.value.low_stock_count}件`],
] : []);
const statusLabels = { NEGATIVE: '負在庫', OUT_OF_STOCK: '在庫ゼロ', LOW_STOCK: '安全在庫未満', OK: '正常' };
function money(value) { return `¥${new Intl.NumberFormat('ja-JP', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(Number(value ?? 0))}`; }
function friendly(error) { return error instanceof ApiError && error.status < 500 ? error.message : '在庫ダッシュボードを取得できませんでした。'; }
async function load() {
  loading.value = true; errorMessage.value = '';
  try {
    const params = new URLSearchParams(Object.fromEntries(Object.entries(filters).filter(([, value]) => value !== '')));
    const [summaryResponse, rowsResponse] = await Promise.all([
      apiClient.get('/api/inventory-dashboard/summary'),
      apiClient.get(`/api/inventory-dashboard/ingredients?${params}`),
    ]);
    summary.value = summaryResponse.data; rows.value = rowsResponse.data;
  } catch (error) { errorMessage.value = friendly(error); } finally { loading.value = false; }
}
onMounted(load);
</script>

<template>
  <section class="master-page dashboard-page inventory-dashboard-page">
    <div class="page-heading"><div><p class="section-heading__eyebrow">INVENTORY DASHBOARD</p><h1>在庫ダッシュボード</h1></div></div>
    <p v-if="loading" class="auth-loading" role="status">集計中…</p><p v-if="errorMessage" class="form-error">{{ errorMessage }}</p>
    <div v-if="summary" class="kpi-grid"><article v-for="kpi in kpis" :key="kpi[0]" class="kpi-card"><span>{{ kpi[0] }}</span><strong>{{ kpi[1] }}</strong></article></div>
    <section class="dashboard-section">
      <h2>原材料別在庫状況</h2>
      <form class="filter-panel" @submit.prevent="load"><label>検索<input v-model="filters.search" placeholder="材料コード・名称"></label><label>状態<select v-model="filters.status"><option value="">すべて</option><option v-for="(label, status) in statusLabels" :key="status" :value="status">{{ label }}</option></select></label><label>並び順<select v-model="filters.sort"><option value="status">状態</option><option value="name">名称</option><option value="current_stock">現在庫</option><option value="inventory_value">在庫金額</option><option value="usage_7_days">7日使用量</option><option value="usage_30_days">30日使用量</option></select></label><button class="secondary-button" :disabled="loading">表示</button></form>
      <div class="table-wrap"><table><thead><tr><th>原材料</th><th>単位</th><th>現在庫</th><th>安全在庫</th><th>状態</th><th>移動平均原価</th><th>在庫金額</th><th>7日使用量</th><th>30日使用量</th></tr></thead><tbody><tr v-for="row in rows" :key="row.ingredient_id"><td>{{ row.ingredient_name }}<small>{{ row.ingredient_code }}</small></td><td>{{ row.unit }}</td><td>{{ row.current_stock }}</td><td>{{ row.safety_stock }}</td><td><span class="stock-state" :class="`stock-state--${row.stock_status.toLowerCase()}`">{{ statusLabels[row.stock_status] }}</span></td><td>{{ money(row.moving_avg_cost) }}</td><td>{{ money(row.inventory_value) }}</td><td>{{ row.usage_7_days }}</td><td>{{ row.usage_30_days }}</td></tr><tr v-if="!rows.length && !loading"><td colspan="9">対象となる原材料はありません。</td></tr></tbody></table></div>
    </section>
  </section>
</template>
