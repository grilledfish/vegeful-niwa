<script setup>
import { onMounted, reactive, ref } from 'vue';
import { apiClient, newIdempotencyKey } from '../services/api/client';

const filters = reactive({ keyword: '', tag: '', ingredient: '', author: '', sort: 'newest' });
const listings = ref([]);
const selected = ref(null);
const meta = ref(null);
const loading = ref(false);
const error = ref('');
const favorite = ref(false);
const myRating = ref(null);
const commentBody = ref('');

function query(page = 1) {
    const params = new URLSearchParams({ page: String(page), per_page: '12' });
    Object.entries(filters).forEach(([key, value]) => { if (value) params.set(key, value); });
    return params;
}

async function load(page = 1) {
    loading.value = true; error.value = '';
    try {
        const response = await apiClient.get(`/api/recipe-market?${query(page)}`);
        listings.value = response.data.data; meta.value = response.data; selected.value = null;
    } catch (e) { error.value = e.message; } finally { loading.value = false; }
}

async function show(listing) {
    loading.value = true; error.value = '';
    try { selected.value = (await apiClient.get(`/api/recipe-market/${listing.public_identifier}`)).data; }
    catch (e) { error.value = e.message; } finally { loading.value = false; }
}

async function updateFavorite() {
    const enabled = !favorite.value;
    try {
        await apiClient.put(`/api/recipe-market/${selected.value.id}/favorite`, { enabled }, { headers: { 'Idempotency-Key': newIdempotencyKey() } });
        favorite.value = enabled;
    } catch (e) { error.value = e.message; }
}

async function updateRating(rating) {
    try {
        await apiClient.put(`/api/recipe-market/${selected.value.id}/rating`, { rating }, { headers: { 'Idempotency-Key': newIdempotencyKey() } });
        myRating.value = rating;
        await show(selected.value);
    } catch (e) { error.value = e.message; }
}

async function postComment() {
    if (!commentBody.value.trim()) return;
    try {
        await apiClient.post(`/api/recipe-market/${selected.value.id}/comments`, { body: commentBody.value });
        commentBody.value = '';
        await show(selected.value);
    } catch (e) { error.value = e.message; }
}

onMounted(() => load());
</script>

<template>
    <section class="recipe-market-page">
        <header class="page-heading"><div><p class="eyebrow">S22</p><h1>公開レシピ</h1><p>審査済みのレシピを材料やタグから探せます。</p></div></header>
        <form class="market-filters" @submit.prevent="load(1)">
            <label>キーワード<input v-model.trim="filters.keyword" /></label><label>タグ<input v-model.trim="filters.tag" /></label>
            <label>材料<input v-model.trim="filters.ingredient" /></label><label>作者<input v-model.trim="filters.author" /></label>
            <label>並び順<select v-model="filters.sort"><option value="newest">新着順</option><option value="rating">評価順</option></select></label><button type="submit" :disabled="loading">検索</button>
        </form>
        <p v-if="error" class="error-message" role="alert">{{ error }}</p><p v-if="loading" role="status">読み込み中…</p>
        <article v-if="selected" class="market-detail">
            <button type="button" @click="selected = null">一覧へ戻る</button><h2>{{ selected.title }}</h2><p>{{ selected.description }}</p><p><b>作者:</b> {{ selected.owner?.display_name }}</p>
            <div class="market-actions"><button type="button" @click="updateFavorite">{{ favorite ? 'お気に入り解除' : 'お気に入り' }}</button><span>評価:</span><button v-for="rating in 5" :key="rating" type="button" :class="{ active: myRating === rating }" @click="updateRating(rating)">{{ rating }}</button></div>
            <p>平均評価: {{ selected.rating?.average ?? '未評価' }}（{{ selected.rating?.count ?? 0 }}件）</p>
            <img v-if="selected.images?.[0]" :src="selected.images[0].url" :alt="selected.title" /><h3>材料・分量</h3>
            <ul><li v-for="item in selected.recipe_version?.items" :key="item.ingredient_name">{{ item.ingredient_name }} {{ item.quantity }} {{ item.unit }}</li></ul>
            <h3>コメント</h3>
            <form class="market-comment-form" @submit.prevent="postComment"><textarea v-model="commentBody" maxlength="5000" required></textarea><button type="submit">投稿</button></form>
            <ul class="market-comments"><li v-for="comment in selected.comments" :key="comment.id"><b>{{ comment.author }}</b><p>{{ comment.body }}</p><small>{{ comment.created_at }}</small></li></ul>
        </article>
        <template v-else>
            <div class="market-grid"><button v-for="listing in listings" :key="listing.public_identifier" class="market-card" type="button" @click="show(listing)">
                <img v-if="listing.images?.[0]" :src="listing.images[0].thumbnail_url" :alt="listing.title" /><span v-else class="market-card__placeholder">画像なし</span>
                <strong>{{ listing.title }}</strong><small>{{ listing.owner?.display_name }}</small><span>{{ listing.tags?.join(' / ') }}</span>
            </button></div>
            <p v-if="!loading && !listings.length" class="empty-access">条件に合う公開レシピはありません。</p>
            <nav v-if="meta?.last_page > 1" class="pagination"><button :disabled="meta.current_page <= 1" @click="load(meta.current_page - 1)">前へ</button><span>{{ meta.current_page }} / {{ meta.last_page }}</span><button :disabled="meta.current_page >= meta.last_page" @click="load(meta.current_page + 1)">次へ</button></nav>
        </template>
    </section>
</template>
