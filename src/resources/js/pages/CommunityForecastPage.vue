<script setup>
import { computed, onMounted, ref } from 'vue';
import { apiClient, newIdempotencyKey } from '../services/api/client';
const props = defineProps({ user: { type: Object, required: true } });
const tab = ref('community'); const keyword = ref(''); const listings = ref([]); const rankings = ref([]); const recommendations = ref([]); const selectedRatings = ref({}); const savingRating = ref(''); const message = ref(''); const demands = ref([]); const runs = ref([]); const accuracy = ref(null); const error = ref('');
const canForecast = computed(() => props.user.roles?.some((role) => ['ADMIN', 'OWNER', 'BUYER', 'INPUT', 'REVIEWER'].includes(role.code ?? role)));
async function search() {
    error.value = '';
    try {
        const [response, rankingResponse, recommendationResponse] = await Promise.all([
            apiClient.get(`/api/public/recipe-market?keyword=${encodeURIComponent(keyword.value)}`),
            apiClient.get('/api/recipe-market/rankings?period=all_time'),
            apiClient.get('/api/my/recipe-recommendations'),
        ]);
        listings.value = response.data ?? []; rankings.value = rankingResponse.data ?? []; recommendations.value = recommendationResponse.data ?? [];
    } catch {
        listings.value = [];
        error.value = '公開レシピを取得できませんでした。';
    }
}
async function saveRating(item) {
    const rating = Number(selectedRatings.value[item.public_identifier]);
    if (!rating) return;
    savingRating.value = item.public_identifier; error.value = ''; message.value = '';
    try {
        await apiClient.put(`/api/recipe-market/by-public/${item.public_identifier}/rating`, { rating }, { headers: { 'Idempotency-Key': newIdempotencyKey() } });
        message.value = '評価を保存しました。ポイント残高とランキングを更新しました。'; await search();
    } catch (e) { error.value = e.message ?? '評価を保存できませんでした。'; } finally { savingRating.value = ''; }
}
async function cancelRating(item) {
    if (!window.confirm('評価を取り消します。使用ポイントの返還と作者ポイントの取消はありません。よろしいですか？')) return;
    savingRating.value = item.public_identifier; error.value = ''; message.value = '';
    try {
        await apiClient.delete(`/api/recipe-market/by-public/${item.public_identifier}/rating`, { headers: { 'Idempotency-Key': newIdempotencyKey() } });
        message.value = '評価を取り消しました。'; await search();
    } catch (e) { error.value = e.message ?? '評価を取り消せませんでした。'; } finally { savingRating.value = ''; }
}
async function loadForecasts() {
    if (!canForecast.value) return;
    try {
        const [demandResponse, runResponse, accuracyResponse] = await Promise.all([
            apiClient.get('/api/daily-product-demands'),
            apiClient.get('/api/demand-forecast-runs'),
            apiClient.get('/api/demand-forecast-accuracy'),
        ]);
        demands.value = demandResponse.data ?? [];
        runs.value = runResponse.data?.data ?? [];
        accuracy.value = accuracyResponse;
    } catch {
        demands.value = [];
        runs.value = [];
        accuracy.value = null;
        error.value = '需要予測データを取得できませんでした。';
    }
}
onMounted(() => { search(); loadForecasts(); });
</script>
<template>
<section class="master-page"><div class="page-heading"><div><p class="section-heading__eyebrow">PHASE 03</p><h1>公開コミュニティ・需要予測</h1></div></div>
<nav class="master-nav"><button :class="{ active: tab === 'community' }" @click="tab = 'community'">公開レシピ</button><button v-if="canForecast" :class="{ active: tab === 'forecast' }" @click="tab = 'forecast'">需要予測</button></nav><p v-if="error" class="form-error">{{ error }}</p>
<p v-if="message" class="success-message">{{ message }}</p>
<template v-if="tab === 'community'"><form class="filter-panel" @submit.prevent="search"><label>キーワード<input v-model="keyword" maxlength="100"></label><button class="secondary-button">検索</button></form>
<section class="dashboard-section"><h2>ランキング TOP20</h2><ol class="ranking-list"><li v-for="item in rankings" :key="item.public_identifier"><strong>{{ item.rank }}位 {{ item.title }}</strong><span>平均★{{ item.average }}（{{ item.count }}人）</span></li></ol><p v-if="!rankings.length">評価データはまだありません。</p></section>
<section class="dashboard-section"><h2>あなたへのおすすめ</h2><div class="kpi-grid"><article v-for="item in recommendations" :key="item.public_identifier" class="kpi-card"><strong>{{ item.title }}</strong><small>平均★{{ item.rating?.average ?? '－' }}（{{ item.rating?.count ?? 0 }}人）</small><span>{{ item.reason_code === 'PERSONALIZED' ? 'あなたの評価を参考にしたおすすめ' : item.reason_code === 'HIGH_RATED' ? '高評価のレシピ' : '新着レシピ' }}</span></article></div><p v-if="!recommendations.length">おすすめできるレシピはまだありません。</p></section>
<div class="kpi-grid"><article v-for="item in listings" :key="item.public_identifier" class="kpi-card"><span>{{ item.author?.display_name ?? '作者名未設定' }}</span><strong>{{ item.title }}</strong><small>平均★{{ item.rating?.average ?? '－' }}（{{ item.rating?.count ?? 0 }}人）</small><p>{{ item.description }}</p><fieldset><legend>このレシピを評価</legend><label v-for="star in 5" :key="star"><input v-model="selectedRatings[item.public_identifier]" type="radio" :name="`rating-${item.public_identifier}`" :value="star" :aria-label="`${star}つ星`">{{ star }}★</label></fieldset><small>初回評価に1pt使用。星3以上で作者に1pt付与。変更時の追加消費はありません。</small><div><button class="primary-button" :disabled="savingRating === item.public_identifier || !selectedRatings[item.public_identifier]" @click="saveRating(item)">評価を保存</button><button class="secondary-button" :disabled="savingRating === item.public_identifier" @click="cancelRating(item)">評価を取り消す</button></div></article><p v-if="!listings.length">公開中のレシピはありません。</p></div></template>
<template v-else><div v-if="accuracy" class="kpi-grid"><article class="kpi-card"><span>評価サンプル</span><strong>{{ accuracy.sample_count }}件</strong></article><article class="kpi-card"><span>平均絶対誤差</span><strong>{{ accuracy.mean_absolute_error ?? '－' }}</strong><small v-if="accuracy.small_sample_warning">サンプル不足</small></article></div><section class="dashboard-section"><h2>予測実行履歴</h2><div class="table-wrap"><table><thead><tr><th>対象日</th><th>状態</th><th>品目数</th></tr></thead><tbody><tr v-for="run in runs" :key="run.id"><td>{{ run.target_date }}</td><td>{{ run.status }}</td><td>{{ run.items.length }}</td></tr></tbody></table></div></section><section class="dashboard-section"><h2>日別販売需要</h2><div class="table-wrap"><table><thead><tr><th>日付</th><th>商品</th><th>数量</th><th>区分</th></tr></thead><tbody><tr v-for="row in demands" :key="`${row.business_date}-${row.product_id}`"><td>{{ row.business_date }}</td><td>{{ row.product_name }}</td><td>{{ row.quantity }}</td><td>{{ row.status }}</td></tr></tbody></table></div></section></template></section>
</template>
