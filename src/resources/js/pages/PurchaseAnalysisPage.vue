<script setup>
import { computed, onMounted, ref } from 'vue';
import { apiClient } from '../services/api/client';

const today = new Date();
const iso = (date) => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
const period = ref({ from: iso(new Date(today.getFullYear(), today.getMonth(), 1)), to: iso(today) });
const report = ref(null);
const loading = ref(false);
const errorMessage = ref('');
const reasonLabels = { DAMAGE: '破損', SPOILAGE: '傷み', WEIGHT_DIFFERENCE: '重量差', QUANTITY_DIFFERENCE: '数量差', OTHER: 'その他' };
const kpis = computed(() => report.value ? [['入荷件数', `${report.value.summary.receipt_count}件`], ['受入金額', money(report.value.summary.purchase_amount)], ['検品ロス推定額', money(report.value.summary.inspection_loss_estimated_amount)], ['推定ロス金額率', `${report.value.summary.inspection_loss_amount_rate}%`]] : []);

function money(value) { return `¥${value}`; }
function setPreset(preset) {
    const end = new Date();
    if (preset === 'today') period.value = { from: iso(end), to: iso(end) };
    if (preset === '7days') period.value = { from: iso(new Date(end.getFullYear(), end.getMonth(), end.getDate() - 6)), to: iso(end) };
    if (preset === 'month') period.value = { from: iso(new Date(end.getFullYear(), end.getMonth(), 1)), to: iso(end) };
    if (preset === 'previous') period.value = { from: iso(new Date(end.getFullYear(), end.getMonth() - 1, 1)), to: iso(new Date(end.getFullYear(), end.getMonth(), 0)) };
    load();
}
async function load() {
    loading.value = true; errorMessage.value = '';
    try { report.value = (await apiClient.get(`/api/purchase-analysis?from=${period.value.from}&to=${period.value.to}`)).data; }
    catch { errorMessage.value = '仕入分析を取得できませんでした。'; }
    finally { loading.value = false; }
}
onMounted(load);
</script>

<template>
    <section class="master-page">
        <div class="page-heading"><div><p class="section-heading__eyebrow">PURCHASE ANALYSIS</p><h1>仕入・検品ロス分析</h1></div></div>
        <p v-if="errorMessage" class="form-error">{{ errorMessage }}</p>
        <form class="filter-panel" @submit.prevent="load"><label>From<input v-model="period.from" type="date" required></label><label>To<input v-model="period.to" type="date" required></label><button class="secondary-button" :disabled="loading">表示</button><button type="button" class="text-button" @click="setPreset('today')">今日</button><button type="button" class="text-button" @click="setPreset('7days')">過去7日</button><button type="button" class="text-button" @click="setPreset('month')">今月</button><button type="button" class="text-button" @click="setPreset('previous')">前月</button></form>
        <div v-if="report" class="kpi-grid"><article v-for="kpi in kpis" :key="kpi[0]" class="kpi-card"><span>{{ kpi[0] }}</span><strong>{{ kpi[1] }}</strong></article></div>
        <template v-if="report">
            <section class="dashboard-section"><h2>原材料別分析</h2><div class="table-wrap"><table><thead><tr><th>原材料</th><th>単位</th><th>買付数量</th><th>受入数量</th><th>検品ロス</th><th>ロス率</th><th>受入金額</th><th>ロス推定額</th><th>入荷回数</th></tr></thead><tbody><tr v-for="row in report.ingredients" :key="row.ingredient_id"><td>{{ row.ingredient_name }}<small>{{ row.ingredient_code }}</small></td><td>{{ row.unit }}</td><td>{{ row.purchase_quantity }}</td><td>{{ row.received_quantity }}</td><td>{{ row.inspection_loss_quantity }}</td><td>{{ row.inspection_loss_rate }}%</td><td>{{ money(row.purchase_amount) }}</td><td>{{ money(row.inspection_loss_estimated_amount) }}</td><td>{{ row.receipt_count }}</td></tr><tr v-if="!report.ingredients.length"><td colspan="9">対象データはありません。</td></tr></tbody></table></div></section>
            <section class="dashboard-section"><h2>仕入先別分析</h2><div class="table-wrap"><table><thead><tr><th>仕入先</th><th>入荷件数</th><th>受入金額</th><th>ロス推定額</th><th>推定ロス金額率</th></tr></thead><tbody><tr v-for="row in report.suppliers" :key="row.supplier_id"><td>{{ row.supplier_name }}<small>{{ row.supplier_code }}</small></td><td>{{ row.receipt_count }}</td><td>{{ money(row.purchase_amount) }}</td><td>{{ money(row.inspection_loss_estimated_amount) }}</td><td>{{ row.inspection_loss_amount_rate }}%</td></tr></tbody></table></div></section>
            <section class="dashboard-section"><h2>検品ロス理由別</h2><div class="table-wrap"><table><thead><tr><th>理由</th><th>件数</th><th>ロス推定額</th><th>構成比</th></tr></thead><tbody><tr v-for="row in report.loss_reasons" :key="row.reason"><td>{{ reasonLabels[row.reason] ?? row.reason }}</td><td>{{ row.count }}</td><td>{{ money(row.inspection_loss_estimated_amount) }}</td><td>{{ row.composition_rate }}%</td></tr><tr v-if="!report.loss_reasons.length"><td colspan="4">検品ロスはありません。</td></tr></tbody></table></div></section>
            <section class="dashboard-section"><h2>検品ロス上位原材料</h2><div class="ranking-list"><div v-for="(row, index) in report.top_ingredients" :key="row.ingredient_id"><strong>{{ index + 1 }}. {{ row.ingredient_name }}</strong><span>{{ money(row.inspection_loss_estimated_amount) }}</span></div><p v-if="!report.top_ingredients.length">対象データはありません。</p></div></section>
        </template>
    </section>
</template>
