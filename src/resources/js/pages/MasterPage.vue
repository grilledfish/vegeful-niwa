<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { hasAnyRole } from '../config/masters';
import { ApiError, apiClient } from '../services/api/client';

const props = defineProps({ definition: { type: Object, required: true }, user: { type: Object, required: true } });
const rows = ref([]);
const meta = ref({ current_page: 1, last_page: 1, total: 0 });
const mode = ref('list');
const editingId = ref(null);
const loading = ref(false);
const message = ref('');
const generalError = ref('');
const errors = ref({});
const productRecipes = ref([]);
const filters = reactive({ code: '', name: '', active: '1', sort: props.definition.code, direction: 'asc', page: 1 });
const form = reactive({ ...props.definition.defaults });
const canCreate = computed(() => hasAnyRole(props.user, props.definition.createRoles));
const canUpdate = computed(() => hasAnyRole(props.user, props.definition.updateRoles));
const canAdjustMovingAverageCost = computed(() => props.definition.endpoint === '/api/ingredients' && hasAnyRole(props.user, ['ADMIN']));

function resetForm(row = null) {
    Object.keys(form).forEach((key) => { form[key] = row?.[key] ?? props.definition.defaults[key]; });
    errors.value = {}; generalError.value = '';
}

async function load(page = 1) {
    loading.value = true; generalError.value = '';
    const params = new URLSearchParams({ ...filters, page: String(page) });
    if (!filters.code) params.delete('code');
    if (!filters.name) params.delete('name');
    try {
        const response = await apiClient.get(`${props.definition.endpoint}?${params}`);
        rows.value = response.data; meta.value = response.meta; filters.page = page;
    } catch (error) { generalError.value = friendlyError(error); }
    finally { loading.value = false; }
}

async function loadProductRecipes() {
    if (props.definition.endpoint !== '/api/products') { productRecipes.value = []; return; }
    try { productRecipes.value = (await apiClient.get('/api/product-recipes')).data; }
    catch (error) { generalError.value = friendlyError(error); }
}

function displayValue(row, field) {
    if (field[2] === 'recipe') return row.standard_recipe ? `${row.standard_recipe.name} v${row.standard_recipe.active_version_no ?? '—'}` : '未設定';
    return row[field[0]] ?? '—';
}

function friendlyError(error) {
    if (error instanceof ApiError && error.status === 403) return 'この操作を行う権限がありません。';
    return error instanceof ApiError && error.status < 500 ? error.message : '通信に失敗しました。時間をおいて再度お試しください。';
}

function openCreate() { editingId.value = null; resetForm(); mode.value = 'form'; }
function openEdit(row) { editingId.value = row.id; resetForm(row); mode.value = 'form'; }

async function save() {
    loading.value = true; errors.value = {}; generalError.value = ''; message.value = '';
    try {
        if (editingId.value) await apiClient.put(`${props.definition.endpoint}/${editingId.value}`, form);
        else await apiClient.post(props.definition.endpoint, form);
        message.value = `${props.definition.title}を保存しました。`; mode.value = 'list'; await load(filters.page);
    } catch (error) {
        errors.value = error instanceof ApiError ? error.errors : {};
        generalError.value = Object.keys(errors.value).length ? '入力内容を確認してください。' : friendlyError(error);
    } finally { loading.value = false; }
}

async function toggleActive(row) {
    if (row.active && !window.confirm(`${row.name}を無効にしますか？`)) return;
    loading.value = true; generalError.value = '';
    try { await apiClient.patch(`${props.definition.endpoint}/${row.id}`, { active: !row.active }); await load(filters.page); }
    catch (error) { generalError.value = friendlyError(error); loading.value = false; }
}

async function adjustMovingAverageCost(row) {
    const newCost = window.prompt('新しい移動平均原価（小数4桁まで）', row.moving_avg_cost);
    if (newCost === null) return;
    const reason = window.prompt('訂正理由（必須）', '');
    if (reason === null || !reason.trim()) return;
    loading.value = true; generalError.value = '';
    try {
        await apiClient.post(`${props.definition.endpoint}/${row.id}/adjust-moving-average-cost`, { new_cost: newCost, reason: reason.trim() });
        message.value = '移動平均原価を訂正しました。'; await load(filters.page);
    } catch (error) { generalError.value = friendlyError(error); } finally { loading.value = false; }
}

watch(() => props.definition, () => { Object.assign(filters, { code: '', name: '', active: '1', sort: props.definition.code, direction: 'asc', page: 1 }); mode.value = 'list'; loadProductRecipes(); load(); });
onMounted(async () => { await loadProductRecipes(); await load(); });
</script>

<template>
    <section class="master-page">
        <div class="page-heading">
            <div><p class="section-heading__eyebrow">MASTER DATA</p><h1>{{ definition.title }}{{ mode === 'list' ? '一覧' : editingId ? '編集' : '登録' }}</h1></div>
            <button v-if="mode === 'list' && canCreate" class="primary-button" type="button" @click="openCreate">新規登録</button>
            <button v-else-if="mode === 'form'" class="secondary-button" type="button" @click="mode = 'list'">一覧へ戻る</button>
        </div>
        <p v-if="message" class="success-message" role="status">{{ message }}</p>
        <p v-if="generalError" class="form-error" role="alert">{{ generalError }}</p>

        <template v-if="mode === 'list'">
            <form class="filter-panel" @submit.prevent="load(1)">
                <label>コード検索<input v-model.trim="filters.code" maxlength="30"></label>
                <label>名称検索<input v-model.trim="filters.name"></label>
                <label>表示<select v-model="filters.active"><option value="1">有効のみ</option><option value="all">無効を含む</option><option value="0">無効のみ</option></select></label>
                <label>並び順<select v-model="filters.sort"><option :value="definition.code">コード</option><option value="name">名称</option><option value="active">状態</option></select></label>
                <label>方向<select v-model="filters.direction"><option value="asc">昇順</option><option value="desc">降順</option></select></label>
                <button class="secondary-button" type="submit">検索</button>
            </form>
            <div class="table-wrap">
                <table><thead><tr><th v-for="field in definition.fields" :key="field[0]">{{ field[1] }}</th><th>操作</th></tr></thead>
                    <tbody><tr v-for="row in rows" :key="row.id">
                        <td v-for="field in definition.fields" :key="field[0]" :data-label="field[1]">
                            <span v-if="field[2] === 'boolean'" :class="['state-badge', row[field[0]] ? 'is-active' : 'is-inactive']">{{ row[field[0]] ? '有効' : '無効' }}</span>
                            <span v-else>{{ displayValue(row, field) }}</span>
                        </td>
                        <td data-label="操作"><div class="row-actions"><button v-if="canUpdate" type="button" @click="openEdit(row)">編集</button><button v-if="canUpdate" type="button" @click="toggleActive(row)">{{ row.active ? '無効化' : '有効化' }}</button><button v-if="canAdjustMovingAverageCost" type="button" @click="adjustMovingAverageCost(row)">原価訂正</button></div></td>
                    </tr><tr v-if="!loading && rows.length === 0"><td :colspan="definition.fields.length + 1">該当するデータはありません。</td></tr></tbody>
                </table>
            </div>
            <nav class="pagination" aria-label="ページ送り"><button :disabled="meta.current_page <= 1 || loading" @click="load(meta.current_page - 1)">前へ</button><span>{{ meta.current_page }} / {{ meta.last_page }}（{{ meta.total }}件）</span><button :disabled="meta.current_page >= meta.last_page || loading" @click="load(meta.current_page + 1)">次へ</button></nav>
        </template>

        <form v-else class="master-form" @submit.prevent="save">
            <label v-for="field in definition.fields" :key="field[0]">
                <span>{{ field[1] }}<small v-if="field[3]"> 必須</small></span>
                <select v-if="field[2] === 'boolean'" v-model="form[field[0]]"><option :value="true">有効</option><option :value="false">無効</option></select>
                <select v-else-if="field[2] === 'recipe'" v-model="form[field[0]]"><option :value="null">未設定</option><option v-for="recipe in productRecipes" :key="recipe.id" :value="recipe.id">{{ recipe.name }} v{{ recipe.active_version_no }}</option></select>
                <input v-else v-model="form[field[0]]" :type="field[2] === 'email' ? 'email' : 'text'" :inputmode="field[2] === 'decimal' ? 'decimal' : undefined" :required="field[3]">
                <small v-if="errors[field[0]]" class="field-error">{{ errors[field[0]][0] }}</small>
            </label>
            <div class="form-actions"><button class="primary-button" type="submit" :disabled="loading">{{ loading ? '保存中…' : '保存' }}</button><button class="secondary-button" type="button" @click="mode = 'list'">キャンセル</button></div>
        </form>
    </section>
</template>
