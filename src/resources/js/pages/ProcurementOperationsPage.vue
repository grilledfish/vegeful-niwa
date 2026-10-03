<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { ApiError, apiClient, newIdempotencyKey } from '../services/api/client';

const loading = ref(false); const saving = ref(false); const error = ref(''); const message = ref('');
const dashboard = ref(null); const suppliers = ref([]); const ingredients = ref([]); const settings = ref([]); const recommendations = ref([]); const faxDocuments = ref([]);
const settingForm = reactive({ supplier_id: '', ingredient_id: '', order_unit_type: 'EACH', units_per_case: '', minimum_order_quantity: '1.000', order_quantity_increment: '1.000', default_coverage_days: '1.500' });
const recommendationForm = reactive({ business_date: tomorrow(), observed_at: localDateTime(), weather_code: 'CLEAR', weather_note: '', order_setting_id: '', observed_stock_quantity: '0.000', daily_forecast_quantity: '0.000' });
const directForm = reactive({ supplier_id: '', purchased_at: localDateTime(), business_date: today(), reason: '', ingredient_id: '', quantity: '', unit_price: '' });
const sourceRows = computed(() => Object.fromEntries((dashboard.value?.sources ?? []).map((row) => [row.source_type, row])));
function today() { return new Date().toLocaleDateString('sv-SE', { timeZone: 'Asia/Tokyo' }); }
function tomorrow() { const date = new Date(); date.setDate(date.getDate() + 1); return date.toLocaleDateString('sv-SE', { timeZone: 'Asia/Tokyo' }); }
function localDateTime() { const date = new Date(Date.now() - new Date().getTimezoneOffset() * 60000); return date.toISOString().slice(0, 16); }
function friendly(e) { return e instanceof ApiError && e.status < 500 ? e.message : '処理に失敗しました。'; }
async function load() {
  loading.value = true; error.value = '';
  try {
    const [d, s, i, os, r, f] = await Promise.all([apiClient.get('/api/procurement-dashboard'), apiClient.get('/api/suppliers?per_page=100'), apiClient.get('/api/ingredients?per_page=100'), apiClient.get('/api/order-settings'), apiClient.get('/api/order-recommendations?per_page=100'), apiClient.get('/api/purchase-fax-documents?per_page=100')]);
    dashboard.value = d.data; suppliers.value = s.data; ingredients.value = i.data; settings.value = os.data; recommendations.value = r.data; faxDocuments.value = f.data;
  } catch (e) { error.value = friendly(e); } finally { loading.value = false; }
}
async function submitSetting() {
  saving.value = true; error.value = ''; message.value = '';
  try { const body = { ...settingForm, supplier_id: Number(settingForm.supplier_id), ingredient_id: Number(settingForm.ingredient_id) }; if (body.order_unit_type === 'EACH') body.units_per_case = null; await apiClient.post('/api/order-settings', body); message.value = '発注条件を登録しました。'; await load(); } catch (e) { error.value = friendly(e); } finally { saving.value = false; }
}
async function submitRecommendation() {
  saving.value = true; error.value = ''; message.value = '';
  try { await apiClient.post('/api/order-recommendations', { business_date: recommendationForm.business_date, observed_at: recommendationForm.observed_at, weather_code: recommendationForm.weather_code, weather_note: recommendationForm.weather_note || null, items: [{ order_setting_id: Number(recommendationForm.order_setting_id), observed_stock_quantity: recommendationForm.observed_stock_quantity, daily_forecast_quantity: recommendationForm.daily_forecast_quantity }] }); message.value = '発注推奨を作成しました。'; await load(); } catch (e) { error.value = friendly(e); } finally { saving.value = false; }
}
async function approve(row) { if (!window.confirm('この推奨量で仕入先別の発注下書きを作成しますか？')) return; saving.value = true; try { await apiClient.post(`/api/order-recommendations/${row.id}/approve`, {}, { headers: { 'Idempotency-Key': newIdempotencyKey() } }); message.value = '発注推奨を承認しました。'; await load(); } catch (e) { error.value = friendly(e); } finally { saving.value = false; } }
async function submitDirect() {
  saving.value = true; error.value = ''; message.value = '';
  try { await apiClient.post('/api/direct-purchases', { supplier_id: Number(directForm.supplier_id), purchased_at: directForm.purchased_at, business_date: directForm.business_date, reason: directForm.reason, items: [{ ingredient_id: Number(directForm.ingredient_id), quantity: directForm.quantity, unit_price: directForm.unit_price }] }, { headers: { 'Idempotency-Key': newIdempotencyKey() } }); message.value = '直接買付を入荷・在庫・原価へ反映しました。'; await load(); } catch (e) { error.value = friendly(e); } finally { saving.value = false; }
}
async function markSent(document) { saving.value = true; try { await apiClient.post(`/api/purchase-fax-documents/${document.id}/mark-sent`, {}, { headers: { 'Idempotency-Key': newIdempotencyKey() } }); message.value = 'FAX送信済みにしました。'; await load(); } catch (e) { error.value = friendly(e); } finally { saving.value = false; } }
onMounted(load);
</script>

<template>
  <section class="master-page dashboard-page">
    <div class="page-heading"><div><p class="section-heading__eyebrow">PROCUREMENT OPERATIONS</p><h1>買付・発注運用</h1></div><button class="secondary-button" :disabled="loading" @click="load">再読込</button></div>
    <p class="dashboard-note">POSを前提とせず、夕方の実在庫、曜日、天気、1.5日分を基準に発注判断します。通常FAX発注と当日朝の直接買付を分けて記録します。</p>
    <p v-if="error" class="form-error">{{ error }}</p><p v-if="message" class="form-success">{{ message }}</p>
    <div v-if="dashboard" class="kpi-grid"><article class="kpi-card"><span>FAX発注額</span><strong>¥{{ sourceRows.FAX_ORDER?.amount ?? '0.00' }}</strong></article><article class="kpi-card"><span>直接買付額</span><strong>¥{{ sourceRows.DIRECT_PURCHASE?.amount ?? '0.00' }}</strong></article><article class="kpi-card"><span>直接買付比率</span><strong>{{ sourceRows.DIRECT_PURCHASE?.amount_rate ?? '0.00' }}%</strong></article><article class="kpi-card"><span>運用アラート</span><strong>{{ dashboard.alerts.length }}件</strong></article></div>
    <section class="dashboard-section"><h2>運用アラート</h2><ul v-if="dashboard?.alerts.length"><li v-for="item in dashboard.alerts" :key="item.type">{{ item.type }}：{{ item.count }}件</li></ul><p v-else>現在アラートはありません。</p></section>

    <section class="dashboard-section"><h2>発注条件</h2><form class="filter-panel" @submit.prevent="submitSetting"><label>仕入先<select v-model="settingForm.supplier_id" required><option value="">選択</option><option v-for="s in suppliers" :key="s.id" :value="s.id">{{ s.name }}</option></select></label><label>原材料<select v-model="settingForm.ingredient_id" required><option value="">選択</option><option v-for="i in ingredients" :key="i.id" :value="i.id">{{ i.name }}</option></select></label><label>単位<select v-model="settingForm.order_unit_type"><option>EACH</option><option>CASE</option></select></label><label v-if="settingForm.order_unit_type === 'CASE'">ケース入数<input v-model="settingForm.units_per_case" required inputmode="decimal"></label><label>最小発注量<input v-model="settingForm.minimum_order_quantity" required inputmode="decimal"></label><label>発注刻み<input v-model="settingForm.order_quantity_increment" required inputmode="decimal"></label><label>対象日数<input v-model="settingForm.default_coverage_days" required inputmode="decimal"></label><button class="primary-button" :disabled="saving">登録</button></form></section>

    <section class="dashboard-section"><h2>夕方在庫から発注推奨を作成</h2><form class="filter-panel" @submit.prevent="submitRecommendation"><label>対象日<input v-model="recommendationForm.business_date" type="date" required></label><label>確認日時<input v-model="recommendationForm.observed_at" type="datetime-local" required></label><label>天気<select v-model="recommendationForm.weather_code"><option value="CLEAR">晴れ</option><option value="CLOUDY">曇り</option><option value="RAIN">雨</option><option value="SNOW">雪</option><option value="OTHER">その他</option></select></label><label>発注条件<select v-model="recommendationForm.order_setting_id" required><option value="">選択</option><option v-for="s in settings" :key="s.id" :value="s.id">{{ s.supplier_name }} / {{ s.ingredient_name }} / {{ s.order_unit_type }}</option></select></label><label>夕方実在庫<input v-model="recommendationForm.observed_stock_quantity" required inputmode="decimal"></label><label>1日需要予測<input v-model="recommendationForm.daily_forecast_quantity" required inputmode="decimal"></label><label>天気メモ<input v-model="recommendationForm.weather_note"></label><button class="primary-button" :disabled="saving">推奨作成</button></form><div class="table-wrap"><table><thead><tr><th>対象日</th><th>天気</th><th>状態</th><th>明細</th><th>操作</th></tr></thead><tbody><tr v-for="row in recommendations" :key="row.id"><td>{{ row.business_date }}（{{ row.weekday }}）</td><td>{{ row.weather_code }}</td><td>{{ row.status }}</td><td><span v-for="item in row.items" :key="item.id">{{ item.ingredient_name }}：推奨 {{ item.recommended_order_units }} {{ item.order_unit_type }}（{{ item.recommended_order_quantity }}）</span></td><td><button v-if="row.status === 'PROPOSED'" class="primary-button" :disabled="saving" @click="approve(row)">承認</button></td></tr></tbody></table></div></section>

    <section class="dashboard-section"><h2>当日朝の直接買付</h2><form class="filter-panel" @submit.prevent="submitDirect"><label>仕入先<select v-model="directForm.supplier_id" required><option value="">選択</option><option v-for="s in suppliers" :key="s.id" :value="s.id">{{ s.name }}</option></select></label><label>原材料<select v-model="directForm.ingredient_id" required><option value="">選択</option><option v-for="i in ingredients" :key="i.id" :value="i.id">{{ i.name }}</option></select></label><label>買付日時<input v-model="directForm.purchased_at" type="datetime-local" required></label><label>業務日<input v-model="directForm.business_date" type="date" required></label><label>数量<input v-model="directForm.quantity" required inputmode="decimal"></label><label>単価<input v-model="directForm.unit_price" required inputmode="decimal"></label><label>理由<input v-model="directForm.reason" required placeholder="お買い得品、不足補充など"></label><button class="primary-button" :disabled="saving">入荷・在庫へ反映</button></form></section>

    <section class="dashboard-section"><h2>FAX発注書</h2><div class="table-wrap"><table><thead><tr><th>発注番号</th><th>FAX</th><th>状態</th><th>出力回数</th><th>操作</th></tr></thead><tbody><tr v-for="doc in faxDocuments" :key="doc.id"><td>{{ doc.document.purchase_no }}</td><td>{{ doc.fax_number }}</td><td>{{ doc.status }}</td><td>{{ doc.output_count }}</td><td><a :href="doc.print_url" target="_blank">印刷</a> <button v-if="doc.status === 'GENERATED'" class="secondary-button" :disabled="saving" @click="markSent(doc)">送信済み</button></td></tr></tbody></table></div></section>
  </section>
</template>
