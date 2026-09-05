<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { ApiError, apiClient } from '../services/api/client';

const loading = ref(false); const errorMessage = ref(''); const summary = ref(null); const rows = ref([]);
const filters = reactive({ needs_order: 'true', priority: '', search: '', sort: 'priority', direction: 'asc' });
const priorityLabels = { CRITICAL: '緊急', HIGH: '高', MEDIUM: '中', NONE: '不要' };
const kpis = computed(() => summary.value ? [['発注対象原材料数', `${summary.value.needs_order_count}件`], ['緊急', `${summary.value.critical_count}件`], ['高優先', `${summary.value.high_count}件`], ['推定発注総額', money(summary.value.estimated_total_order_amount)]] : []);
function money(value) { return value === null ? '—' : `¥${new Intl.NumberFormat('ja-JP', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(Number(value ?? 0))}`; }
function friendly(error) { return error instanceof ApiError && error.status < 500 ? error.message : '発注提案を取得できませんでした。'; }
async function load() { loading.value = true; errorMessage.value = ''; try { const params = new URLSearchParams(Object.fromEntries(Object.entries(filters).filter(([, value]) => value !== ''))); const [summaryResponse, rowsResponse] = await Promise.all([apiClient.get('/api/reorder-suggestions/summary'), apiClient.get(`/api/reorder-suggestions/ingredients?${params}`)]); summary.value = summaryResponse.data; rows.value = rowsResponse.data; } catch (error) { errorMessage.value = friendly(error); } finally { loading.value = false; } }
onMounted(load);
</script>

<template>
  <section class="master-page dashboard-page reorder-page">
    <div class="page-heading"><div><p class="section-heading__eyebrow">REORDER SUGGESTIONS</p><h1>発注提案</h1></div></div>
    <p v-if="loading" class="auth-loading" role="status">計算中…</p><p v-if="errorMessage" class="form-error">{{ errorMessage }}</p>
    <div v-if="summary" class="kpi-grid"><article v-for="kpi in kpis" :key="kpi[0]" class="kpi-card"><span>{{ kpi[0] }}</span><strong>{{ kpi[1] }}</strong></article></div>
    <p class="dashboard-note">目標在庫 = 安全在庫 + 30日平均使用量 × 7日。利用可能在庫 = 現在庫 + 発注残。推奨発注量 = 目標在庫 − 利用可能在庫です。ここではPurchaseを作成しません。</p>
    <section class="dashboard-section"><h2>原材料別提案</h2><form class="filter-panel" @submit.prevent="load"><label>表示<select v-model="filters.needs_order"><option value="true">発注が必要</option><option value="">すべて</option><option value="false">発注不要</option></select></label><label>優先度<select v-model="filters.priority"><option value="">すべて</option><option v-for="(label, priority) in priorityLabels" :key="priority" :value="priority">{{ label }}</option></select></label><label>検索<input v-model="filters.search" placeholder="材料コード・名称"></label><button class="secondary-button" :disabled="loading">表示</button></form><div class="table-wrap"><table><thead><tr><th>原材料</th><th>仕入先</th><th>現在庫</th><th>発注残</th><th>利用可能</th><th>安全在庫</th><th>30日使用量</th><th>目標在庫</th><th>推奨発注量</th><th>推定金額</th><th>優先度</th></tr></thead><tbody><tr v-for="row in rows" :key="row.ingredient_id"><td>{{ row.ingredient_name }}<small>{{ row.ingredient_code }}</small></td><td>{{ row.supplier?.name ?? '仕入先未設定' }}</td><td>{{ row.current_stock }} {{ row.unit }}</td><td>{{ row.open_purchase_quantity }}</td><td>{{ row.available_stock }}</td><td>{{ row.safety_stock }}</td><td>{{ row.usage_30_days }}</td><td>{{ row.target_stock }}</td><td><b>{{ row.recommended_order_quantity }}</b></td><td>{{ money(row.estimated_order_amount) }}</td><td><span class="priority-badge" :class="`priority-badge--${row.priority.toLowerCase()}`">{{ priorityLabels[row.priority] }}</span></td></tr><tr v-if="!rows.length && !loading"><td colspan="11">現在、発注が必要な原材料はありません。</td></tr></tbody></table></div></section>
  </section>
</template>
