<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { ApiError, apiClient } from '../services/api/client';

const loading = ref(false); const errorMessage = ref(''); const preset = ref('thisMonth');
const summary = ref(null); const daily = ref([]); const monthly = ref([]); const products = ref([]); const topProducts = ref({ by_sales: [], by_gross_profit: [] });
const period = reactive({ from: '', to: '' });
const kpis = computed(() => summary.value ? [
  ['売上', money(summary.value.current.sales_amount), summary.value.changes.sales_amount_percent],
  ['売上原価', money(summary.value.current.total_cost), summary.value.changes.total_cost_percent],
  ['粗利', money(summary.value.current.gross_profit), summary.value.changes.gross_profit_percent],
  ['粗利率', percent(summary.value.current.gross_margin_percent), null, summary.value.changes.gross_margin_points],
  ['販売数量', summary.value.current.quantity, summary.value.changes.quantity_percent],
  ['販売件数', `${summary.value.current.sale_count}件`, summary.value.changes.sale_count_percent],
] : []);
function jstToday() { return new Intl.DateTimeFormat('sv-SE', { timeZone: 'Asia/Tokyo', year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date()); }
function shift(date, days) { const [y, m, d] = date.split('-').map(Number); return new Date(Date.UTC(y, m - 1, d + days)).toISOString().slice(0, 10); }
function monthBounds(date, offset = 0) { const [y, m] = date.split('-').map(Number); const first = new Date(Date.UTC(y, m - 1 + offset, 1)); const last = new Date(Date.UTC(y, m + offset, 0)); return [first.toISOString().slice(0, 10), last.toISOString().slice(0, 10)]; }
function setPreset(value) { preset.value = value; const today = jstToday(); if (value === 'today') [period.from, period.to] = [today, today]; else if (value === 'yesterday') [period.from, period.to] = [shift(today, -1), shift(today, -1)]; else if (value === 'lastMonth') [period.from, period.to] = monthBounds(today, -1); else if (value === 'thisMonth') [period.from, period.to] = monthBounds(today); if (value !== 'custom') load(); }
function money(value) { return `¥${new Intl.NumberFormat('ja-JP', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(Number(value ?? 0))}`; }
function percent(value) { return value === null ? '—' : `${value}%`; }
function comparison(value) { if (value === null) return '比較不可'; return `前期間比 ${Number(value) >= 0 ? '+' : ''}${value}%`; }
function friendly(error) { return error instanceof ApiError && error.status < 500 ? error.message : '集計データの取得に失敗しました。'; }
async function load() { loading.value = true; errorMessage.value = ''; try { const query = `from=${period.from}&to=${period.to}`; const [summaryResponse, dailyResponse, monthlyResponse, productsResponse, topResponse] = await Promise.all([apiClient.get(`/api/dashboard/sales-summary?${query}`), apiClient.get(`/api/dashboard/sales-daily?${query}`), apiClient.get(`/api/dashboard/sales-monthly?${query}`), apiClient.get(`/api/dashboard/products?${query}`), apiClient.get(`/api/dashboard/top-products?${query}&limit=5`)]); summary.value = summaryResponse.data; daily.value = dailyResponse.data; monthly.value = monthlyResponse.data; products.value = productsResponse.data; topProducts.value = topResponse.data; } catch (error) { errorMessage.value = friendly(error); } finally { loading.value = false; } }
onMounted(() => setPreset('thisMonth'));
</script>

<template>
  <section class="master-page dashboard-page">
    <div class="page-heading"><div><p class="section-heading__eyebrow">DASHBOARD</p><h1>売上・粗利ダッシュボード</h1></div></div>
    <form class="dashboard-period" @submit.prevent="load"><label>期間<select :value="preset" @change="setPreset($event.target.value)"><option value="today">今日</option><option value="yesterday">昨日</option><option value="thisMonth">今月</option><option value="lastMonth">先月</option><option value="custom">任意期間</option></select></label><label>開始日<input v-model="period.from" type="date" required @change="preset = 'custom'"></label><label>終了日<input v-model="period.to" type="date" required @change="preset = 'custom'"></label><button class="primary-button" :disabled="loading">集計</button></form>
    <p v-if="loading" class="auth-loading" role="status">集計中…</p><p v-if="errorMessage" class="form-error">{{ errorMessage }}</p>
    <template v-if="summary && !loading">
      <div class="kpi-grid"><article v-for="kpi in kpis" :key="kpi[0]" class="kpi-card"><span>{{ kpi[0] }}</span><strong>{{ kpi[1] }}</strong><small v-if="kpi[3] !== undefined">前期間差 {{ kpi[3] === null ? '比較不可' : `${kpi[3]} pt` }}</small><small v-else>{{ comparison(kpi[2]) }}</small></article></div>
      <section class="dashboard-section"><h2>売上上位商品</h2><div v-if="topProducts.by_sales.length" class="top-products"><article v-for="(product, index) in topProducts.by_sales" :key="product.product_id"><b>{{ index + 1 }}</b><span>{{ product.product_name }}</span><strong>{{ money(product.sales_amount) }}</strong><small>粗利 {{ money(product.gross_profit) }}</small></article></div><p v-else class="empty-access">対象期間の販売データはありません。</p></section>
      <section class="dashboard-section"><h2>日別推移</h2><div class="table-wrap"><table><thead><tr><th>日付</th><th>売上</th><th>原価</th><th>粗利</th><th>粗利率</th><th>数量</th><th>件数</th></tr></thead><tbody><tr v-for="row in daily" :key="row.date"><td>{{ row.date }}</td><td>{{ money(row.sales_amount) }}</td><td>{{ money(row.total_cost) }}</td><td>{{ money(row.gross_profit) }}</td><td>{{ percent(row.gross_margin_percent) }}</td><td>{{ row.quantity }}</td><td>{{ row.sale_count }}</td></tr><tr v-if="!daily.length"><td colspan="7">対象期間の販売データはありません。</td></tr></tbody></table></div></section>
      <section class="dashboard-section"><h2>月別集計</h2><div class="table-wrap"><table><thead><tr><th>月</th><th>売上</th><th>原価</th><th>粗利</th><th>粗利率</th><th>数量</th><th>件数</th></tr></thead><tbody><tr v-for="row in monthly" :key="row.month"><td>{{ row.month }}</td><td>{{ money(row.sales_amount) }}</td><td>{{ money(row.total_cost) }}</td><td>{{ money(row.gross_profit) }}</td><td>{{ percent(row.gross_margin_percent) }}</td><td>{{ row.quantity }}</td><td>{{ row.sale_count }}</td></tr></tbody></table></div></section>
      <section class="dashboard-section"><h2>商品別集計</h2><div class="table-wrap"><table><thead><tr><th>商品</th><th>数量</th><th>売上</th><th>原価</th><th>粗利</th><th>粗利率</th><th>販売件数</th></tr></thead><tbody><tr v-for="row in products" :key="row.product_id"><td>{{ row.product_name }}</td><td>{{ row.quantity }}</td><td>{{ money(row.sales_amount) }}</td><td>{{ money(row.total_cost) }}</td><td>{{ money(row.gross_profit) }}</td><td>{{ percent(row.gross_margin_percent) }}</td><td>{{ row.sale_count }}</td></tr><tr v-if="!products.length"><td colspan="7">対象期間の販売データはありません。</td></tr></tbody></table></div></section>
    </template>
  </section>
</template>
