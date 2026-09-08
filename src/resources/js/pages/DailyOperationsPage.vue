<script setup>
import { computed, onMounted, ref } from 'vue';
import { ApiError, apiClient } from '../services/api/client';

const emit = defineEmits(['open-workflow']);
const loading = ref(false);
const errorMessage = ref('');
const businessDate = ref('');
const summary = ref(null);
const unprocessedItems = computed(() => summary.value ? [
  ['Purchase', '未確定買付', summary.value.unprocessed.purchase_count],
  ['Receipt', '未確定入荷', summary.value.unprocessed.receipt_count],
  ['Sale', '未確定販売', summary.value.unprocessed.sale_count],
  ['Waste', '未確定廃棄', summary.value.unprocessed.waste_count],
  ['InventoryCount', '未確定棚卸', summary.value.unprocessed.inventory_count],
] : []);

function jstToday() {
  return new Intl.DateTimeFormat('sv-SE', { timeZone: 'Asia/Tokyo', year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date());
}
function money(value) { return `¥${new Intl.NumberFormat('ja-JP', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(Number(value ?? 0))}`; }
function percent(value) { return value === null ? '—' : `${value}%`; }
function friendly(error) { return error instanceof ApiError && error.status < 500 ? error.message : '日次運用データの取得に失敗しました。'; }
async function load() {
  loading.value = true; errorMessage.value = '';
  try { summary.value = (await apiClient.get(`/api/dashboard/daily-operations?business_date=${businessDate.value}`)).data; }
  catch (error) { errorMessage.value = friendly(error); }
  finally { loading.value = false; }
}
onMounted(() => { businessDate.value = jstToday(); load(); });
</script>

<template>
  <section class="master-page dashboard-page">
    <div class="page-heading"><div><p class="section-heading__eyebrow">DAILY OPERATIONS</p><h1>日次運用</h1></div></div>
    <form class="dashboard-period" @submit.prevent="load"><label>業務日<input v-model="businessDate" type="date" required></label><button class="primary-button" :disabled="loading">{{ loading ? '確認中…' : '表示' }}</button></form>
    <p v-if="loading" class="auth-loading" role="status">日次状況を確認中…</p><p v-if="errorMessage" class="form-error">{{ errorMessage }}</p>
    <template v-if="summary && !loading">
      <section class="dashboard-section"><h2>{{ summary.business_date }} のKPI</h2><div class="kpi-grid"><article class="kpi-card"><span>売上</span><strong>{{ money(summary.sales.amount) }}</strong></article><article class="kpi-card"><span>売上原価</span><strong>{{ money(summary.sales.cost) }}</strong></article><article class="kpi-card"><span>粗利</span><strong>{{ money(summary.sales.gross_profit) }}</strong></article><article class="kpi-card"><span>粗利率</span><strong>{{ percent(summary.sales.gross_margin_percent) }}</strong></article><article class="kpi-card"><span>発注額</span><strong>{{ money(summary.purchases.ordered_amount) }}</strong></article><article class="kpi-card"><span>実入荷額</span><strong>{{ money(summary.purchases.received_amount) }}</strong></article><article class="kpi-card"><span>廃棄原価</span><strong>{{ money(summary.waste.cost) }}</strong></article></div></section>
      <section class="dashboard-section"><h2>在庫警告</h2><div class="kpi-grid"><article class="kpi-card"><span>負在庫</span><strong>{{ summary.inventory.negative_count }}件</strong></article><article class="kpi-card"><span>在庫ゼロ</span><strong>{{ summary.inventory.zero_count }}件</strong></article><article class="kpi-card"><span>安全在庫未満</span><strong>{{ summary.inventory.below_safety_stock_count }}件</strong></article></div></section>
      <section class="dashboard-section"><h2>未処理</h2><p :class="summary.unprocessed.total_count ? 'form-error' : 'empty-access'">{{ summary.unprocessed.total_count ? `未処理が${summary.unprocessed.total_count}件あります。` : '未処理はありません。' }}</p><div class="table-wrap"><table><thead><tr><th>業務</th><th>件数</th><th>確認</th></tr></thead><tbody><tr v-for="item in unprocessedItems" :key="item[0]"><td>{{ item[1] }}</td><td>{{ item[2] }}件</td><td><button class="text-button" @click="emit('open-workflow', item[0])">業務画面を開く</button></td></tr></tbody></table></div></section>
    </template>
  </section>
</template>
