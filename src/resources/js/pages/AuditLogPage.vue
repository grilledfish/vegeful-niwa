<script setup>
import { onMounted, ref } from 'vue';
import { apiClient } from '../services/api/client';

const rows = ref([]); const meta = ref({ current_page: 1, last_page: 1, total: 0 });
const selected = ref(null); const loading = ref(false); const errorMessage = ref('');
const filters = ref({ from: '', to: '', action: '', auditable_type: '', page: 1, per_page: 20 });
const actions = ['CREATE', 'UPDATE', 'CONFIRM', 'CANCEL', 'ACTIVATE', 'DEACTIVATE', 'ADJUST', 'DELETE', 'LOGIN', 'LOGOUT'];
const targets = ['PRODUCT', 'INGREDIENT', 'SUPPLIER', 'PURCHASE', 'RECEIPT', 'INVENTORY_COUNT', 'WASTE', 'INVENTORY_ADJUSTMENT', 'RECIPE', 'RECIPE_VERSION', 'RECIPE_VERSION_ITEM', 'SALE', 'SALE_ITEM'];

function display(value) { return value === null || value === undefined || value === '' ? '—' : String(value); }
async function load(page = 1) {
    loading.value = true; errorMessage.value = ''; filters.value.page = page;
    const params = new URLSearchParams(filters.value); [...params.entries()].forEach(([key, value]) => { if (!value) params.delete(key); });
    try { const response = await apiClient.get(`/api/audit-logs?${params}`); rows.value = response.data; meta.value = response.meta; selected.value = null; }
    catch { errorMessage.value = '監査ログを取得できませんでした。'; }
    finally { loading.value = false; }
}
async function openDetail(row) { try { selected.value = (await apiClient.get(`/api/audit-logs/${row.id}`)).data; } catch { errorMessage.value = '監査ログ詳細を取得できませんでした。'; } }
function entries(log) {
    const keys = new Set([...Object.keys(log.before_values ?? {}), ...Object.keys(log.after_values ?? {})]);
    return [...keys].map((key) => ({ key, before: log.before_values?.[key], after: log.after_values?.[key] }));
}
onMounted(() => load());
</script>

<template>
    <section class="master-page"><div class="page-heading"><div><p class="section-heading__eyebrow">AUDIT TRAIL</p><h1>監査ログ</h1></div></div>
        <p v-if="errorMessage" class="form-error">{{ errorMessage }}</p>
        <form class="filter-panel" @submit.prevent="load(1)"><label>From<input v-model="filters.from" type="date"></label><label>To<input v-model="filters.to" type="date"></label><label>操作<select v-model="filters.action"><option value="">すべて</option><option v-for="action in actions" :key="action">{{ action }}</option></select></label><label>対象<select v-model="filters.auditable_type"><option value="">すべて</option><option v-for="target in targets" :key="target">{{ target }}</option></select></label><button class="secondary-button" :disabled="loading">検索</button></form>
        <div class="table-wrap"><table><thead><tr><th>日時</th><th>利用者</th><th>操作</th><th>対象</th><th>対象ID</th><th>概要</th></tr></thead><tbody><tr v-for="row in rows" :key="row.id"><td>{{ row.occurred_at }}</td><td>{{ row.actor.display_name ?? row.actor.login_id ?? '未認証' }}</td><td>{{ row.action }}</td><td>{{ row.auditable_type }}</td><td>{{ row.auditable_id ?? '—' }}</td><td><button class="text-button" @click="openDetail(row)">詳細</button></td></tr><tr v-if="!rows.length && !loading"><td colspan="6">監査ログはありません。</td></tr></tbody></table></div>
        <nav class="pagination"><button :disabled="meta.current_page <= 1 || loading" @click="load(meta.current_page - 1)">前へ</button><span>{{ meta.current_page }} / {{ meta.last_page }}（{{ meta.total }}件）</span><button :disabled="meta.current_page >= meta.last_page || loading" @click="load(meta.current_page + 1)">次へ</button></nav>
        <article v-if="selected" class="purchase-detail"><h2>監査ログ #{{ selected.id }}</h2><dl><div><dt>日時</dt><dd>{{ selected.occurred_at }}</dd></div><div><dt>利用者</dt><dd>{{ selected.actor.display_name ?? selected.actor.login_id ?? '未認証' }}</dd></div><div><dt>操作 / 対象</dt><dd>{{ selected.action }} / {{ selected.auditable_type }} #{{ selected.auditable_id }}</dd></div><div><dt>IP / User-Agent</dt><dd>{{ selected.ip_address ?? '—' }} / {{ selected.user_agent ?? '—' }}</dd></div></dl><h3>変更内容</h3><div class="table-wrap"><table><thead><tr><th>項目</th><th>変更前</th><th>変更後</th></tr></thead><tbody><tr v-for="entry in entries(selected)" :key="entry.key"><td>{{ entry.key }}</td><td>{{ display(entry.before) }}</td><td>{{ display(entry.after) }}</td></tr><tr v-if="!entries(selected).length"><td colspan="3">変更値はありません。</td></tr></tbody></table></div><h3>metadata</h3><pre>{{ JSON.stringify(selected.metadata, null, 2) }}</pre></article>
    </section>
</template>
