<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { hasAnyRole } from '../config/masters';
import { ApiError, apiClient, newIdempotencyKey } from '../services/api/client';

const props = defineProps({ user: { type: Object, required: true } });
const emit = defineEmits(['open-receipt']);
const rows = ref([]); const suppliers = ref([]); const ingredients = ref([]); const selected = ref(null);
const meta = ref({ current_page: 1, last_page: 1, total: 0 }); const mode = ref('list'); const loading = ref(false);
const errors = ref({}); const errorMessage = ref(''); const message = ref('');
const filters = reactive({ purchase_no: '', supplier: '', status: '', source_type: '', purchase_date_from: '', purchase_date_to: '', expected_date_from: '', expected_date_to: '', sort: 'purchase_date', direction: 'desc' });
const form = reactive({ supplier_id: '', purchase_date: new Date().toLocaleDateString('sv-SE'), expected_date: '', remarks: '', items: [] });
let transitionKey = null; let transitionOperation = null;
const canCreate = computed(() => hasAnyRole(props.user, ['ADMIN', 'BUYER', 'INPUT']));
const canConfirm = computed(() => hasAnyRole(props.user, ['ADMIN', 'OWNER', 'BUYER']));
const canEdit = computed(() => selected.value?.status === 'DRAFT' && canCreate.value);
const statusLabels = { DRAFT: '買付下書き', ORDERED: '買付済', PARTIAL: '一部入庫', RECEIVED: '入庫完了', CANCELLED: '取消' };
function statusLabel(status) { return statusLabels[status] ?? status; }

function friendly(error) { if (error instanceof ApiError && error.status === 403) return 'この操作を行う権限がありません。'; if (error instanceof ApiError && error.status === 409) return error.message; return error instanceof ApiError && error.status < 500 ? error.message : '通信に失敗しました。時間をおいて再度お試しください。'; }
function addItem(item = {}) { form.items.push({ ingredient_id: item.ingredient_id ?? '', quantity: item.quantity ?? '', unit_price: item.unit_price ?? '' }); }
function resetForm(purchase = null) { Object.assign(form, { supplier_id: purchase?.supplier_id ?? '', purchase_date: purchase?.purchase_date ?? new Date().toLocaleDateString('sv-SE'), expected_date: purchase?.expected_date ?? '', remarks: purchase?.remarks ?? '', items: [] }); (purchase?.items ?? [{}]).forEach(addItem); errors.value = {}; errorMessage.value = ''; }

async function load(page = 1) {
    loading.value = true; errorMessage.value = ''; const params = new URLSearchParams({ ...filters, page: String(page) });
    [...params.entries()].forEach(([key, value]) => { if (!value) params.delete(key); });
    try { const response = await apiClient.get(`/api/purchases?${params}`); rows.value = response.data; meta.value = response.meta; }
    catch (error) { errorMessage.value = friendly(error); } finally { loading.value = false; }
}
async function loadMasters() { const [supplierResponse, ingredientResponse] = await Promise.all([apiClient.get('/api/suppliers?active=1&per_page=100'), apiClient.get('/api/ingredients?active=1&per_page=100')]); suppliers.value = supplierResponse.data; ingredients.value = ingredientResponse.data; }
async function openDetail(row) { loading.value = true; try { selected.value = (await apiClient.get(`/api/purchases/${row.id}`)).data; mode.value = 'detail'; } catch (error) { errorMessage.value = friendly(error); } finally { loading.value = false; } }
function openCreate() { selected.value = null; resetForm(); mode.value = 'form'; }
function openEdit() { resetForm(selected.value); mode.value = 'form'; }
function openTakeHomeReceipt() { emit('open-receipt', selected.value.id); }
async function save() {
    loading.value = true; errors.value = {}; errorMessage.value = '';
    try { const response = selected.value ? await apiClient.put(`/api/purchases/${selected.value.id}`, form) : await apiClient.post('/api/purchases', form); selected.value = response.data; message.value = '発注を保存しました。'; mode.value = 'detail'; await load(); }
    catch (error) { errors.value = error instanceof ApiError ? error.errors : {}; errorMessage.value = Object.keys(errors.value).length ? '入力内容を確認してください。' : friendly(error); } finally { loading.value = false; }
}
async function confirmPurchase() { if (!window.confirm(`${selected.value.supplier.name}へ${selected.value.items.length}件、${selected.value.total_amount}円で正式発注します。発注後は明細を編集できません。よろしいですか？`)) return; await transition('confirm'); }
async function cancelPurchase() { if (!window.confirm('この発注を取り消しますか？取消後は復活できません。')) return; const reason = window.prompt('取消理由（任意）', ''); if (reason === null) return; await transition('cancel', { reason }); }
async function outputFax() { loading.value = true; errorMessage.value = ''; try { const document = (await apiClient.post(`/api/purchases/${selected.value.id}/fax-document`, {})).data; message.value = `FAX発注書を出力しました（${document.output_count}回目）。`; window.open(document.print_url, '_blank', 'noopener'); } catch (error) { errorMessage.value = friendly(error); } finally { loading.value = false; } }
async function transition(action, body = {}) { loading.value = true; errorMessage.value = ''; if (transitionOperation !== action) { transitionOperation = action; transitionKey = newIdempotencyKey(); } try { selected.value = (await apiClient.post(`/api/purchases/${selected.value.id}/${action}`, body, { headers: { 'Idempotency-Key': transitionKey } })).data; transitionKey = null; transitionOperation = null; message.value = action === 'confirm' ? '発注を確定しました。' : '発注を取り消しました。'; await load(); } catch (error) { errorMessage.value = friendly(error); } finally { loading.value = false; } }
function unitFor(id) { return ingredients.value.find((item) => item.id === Number(id))?.base_unit ?? '—'; }
onMounted(async () => { await Promise.all([load(), loadMasters()]); });
</script>

<template>
    <section class="master-page purchase-page">
        <div class="page-heading"><div><p class="section-heading__eyebrow">MARKET BUY</p><h1>買付{{ mode === 'list' ? '一覧' : mode === 'form' ? (selected ? '編集' : '登録' ) : '詳細' }}</h1></div>
            <button v-if="mode === 'list' && canCreate" class="primary-button" @click="openCreate">新規登録</button><button v-else-if="mode !== 'list'" class="secondary-button" @click="mode = 'list'">一覧へ戻る</button></div>
        <p v-if="message" class="success-message" role="status">{{ message }}</p><p v-if="errorMessage" class="form-error" role="alert">{{ errorMessage }}</p>

        <template v-if="mode === 'list'">
            <form class="filter-panel purchase-filters" @submit.prevent="load(1)"><label>発注番号<input v-model.trim="filters.purchase_no"></label><label>仕入先<input v-model.trim="filters.supplier"></label><label>状態<select v-model="filters.status"><option value="">すべて</option><option v-for="status in ['DRAFT','ORDERED','PARTIAL','RECEIVED','CANCELLED']" :key="status">{{ status }}</option></select></label><label>仕入経路<select v-model="filters.source_type"><option value="">すべて</option><option value="FAX_ORDER">FAX発注</option><option value="DIRECT_PURCHASE">直接買付</option></select></label><label>発注日From<input v-model="filters.purchase_date_from" type="date"></label><label>発注日To<input v-model="filters.purchase_date_to" type="date"></label><label>入荷予定From<input v-model="filters.expected_date_from" type="date"></label><label>入荷予定To<input v-model="filters.expected_date_to" type="date"></label><button class="secondary-button">検索</button></form>
            <div class="table-wrap"><table><thead><tr><th>発注番号</th><th>仕入先</th><th>発注日</th><th>入荷予定日</th><th>状態</th><th>予定金額</th><th>操作</th></tr></thead><tbody><tr v-for="row in rows" :key="row.id"><td data-label="発注番号">{{ row.purchase_no }}</td><td data-label="仕入先">{{ row.supplier.name }}</td><td data-label="発注日">{{ row.purchase_date }}</td><td data-label="入荷予定日">{{ row.expected_date ?? '—' }}</td><td data-label="状態"><span class="state-badge">{{ statusLabel(row.status) }}</span></td><td data-label="予定金額">{{ row.total_amount }}</td><td data-label="操作"><button class="text-button" @click="openDetail(row)">詳細</button></td></tr></tbody></table></div>
            <nav class="pagination"><button :disabled="meta.current_page <= 1" @click="load(meta.current_page - 1)">前へ</button><span>{{ meta.current_page }} / {{ meta.last_page }}（{{ meta.total }}件）</span><button :disabled="meta.current_page >= meta.last_page" @click="load(meta.current_page + 1)">次へ</button></nav>
        </template>

        <form v-else-if="mode === 'form'" class="purchase-form" @submit.prevent="save">
            <div class="master-form purchase-header-fields"><label>仕入先 必須<select v-model="form.supplier_id" required><option value="">選択してください</option><option v-for="supplier in suppliers" :key="supplier.id" :value="supplier.id">{{ supplier.supplier_code }} {{ supplier.name }}</option></select><small v-if="errors.supplier_id" class="field-error">{{ errors.supplier_id[0] }}</small></label><label>発注日 必須<input v-model="form.purchase_date" type="date" required></label><label>入荷予定日<input v-model="form.expected_date" type="date"></label><label>備考<textarea v-model="form.remarks" maxlength="2000"></textarea></label></div>
            <div class="line-heading"><h2>発注明細</h2><button class="secondary-button" type="button" @click="addItem()">明細追加</button></div>
            <div v-for="(item, index) in form.items" :key="index" class="purchase-line"><label>原材料<select v-model="item.ingredient_id" required><option value="">選択</option><option v-for="ingredient in ingredients" :key="ingredient.id" :value="ingredient.id">{{ ingredient.ingredient_code }} {{ ingredient.name }}</option></select></label><label>数量<input v-model="item.quantity" inputmode="decimal" required></label><span class="unit-display">{{ unitFor(item.ingredient_id) }}</span><label>単価<input v-model="item.unit_price" inputmode="decimal" required></label><button class="text-button danger" type="button" :disabled="form.items.length === 1" @click="form.items.splice(index, 1)">削除</button><small v-if="errors[`items.${index}.ingredient_id`] || errors[`items.${index}.quantity`] || errors[`items.${index}.unit_price`]" class="field-error line-error">{{ (errors[`items.${index}.ingredient_id`] || errors[`items.${index}.quantity`] || errors[`items.${index}.unit_price`])[0] }}</small></div>
            <div class="form-actions"><button class="primary-button" :disabled="loading">保存</button><button class="secondary-button" type="button" @click="mode = selected ? 'detail' : 'list'">キャンセル</button></div>
        </form>

            <article v-else-if="selected" class="purchase-detail"><dl><div><dt>発注番号</dt><dd>{{ selected.purchase_no }}</dd></div><div><dt>仕入先</dt><dd>{{ selected.supplier.supplier_code }} {{ selected.supplier.name }}<span v-if="!selected.supplier.active">（現在無効）</span></dd></div><div><dt>仕入経路</dt><dd>{{ selected.source_type === 'DIRECT_PURCHASE' ? '直接買付' : 'FAX発注' }}</dd></div><div><dt>状態</dt><dd>{{ statusLabel(selected.status) }}</dd></div><div><dt>発注日</dt><dd>{{ selected.purchase_date }}</dd></div><div><dt>正式発注日時</dt><dd>{{ selected.ordered_at ?? '未発注' }}</dd></div><div><dt>入荷予定日</dt><dd>{{ selected.expected_date ?? '—' }}</dd></div><div><dt>予定金額</dt><dd>{{ selected.total_amount }}</dd></div><div><dt>買付理由</dt><dd>{{ selected.direct_purchase_reason ?? '—' }}</dd></div><div><dt>備考</dt><dd>{{ selected.remarks ?? '—' }}</dd></div></dl>
            <div class="table-wrap"><table><thead><tr><th>原材料</th><th>数量</th><th>単位</th><th>単価</th><th>金額</th><th>入荷済数量</th></tr></thead><tbody><tr v-for="item in selected.items" :key="item.id"><td>{{ item.ingredient.ingredient_code }} {{ item.ingredient.name }}<span v-if="!item.ingredient.active">（現在無効）</span></td><td>{{ item.quantity }}</td><td>{{ item.unit }}</td><td>{{ item.unit_price }}</td><td>{{ item.line_amount }}</td><td>{{ item.received_quantity }}</td></tr></tbody></table></div>
            <div class="form-actions"><button v-if="canEdit" class="secondary-button" @click="openEdit">編集</button><button v-if="['ORDERED','PARTIAL'].includes(selected.status) && canCreate" class="secondary-button" @click="openTakeHomeReceipt">持帰り入庫</button><button v-if="selected.source_type === 'FAX_ORDER' && ['ORDERED','PARTIAL','RECEIVED'].includes(selected.status) && canConfirm" class="secondary-button" :disabled="loading" @click="outputFax">FAX発注書</button><button v-if="selected.status === 'DRAFT' && canConfirm" class="primary-button" :disabled="loading" @click="confirmPurchase">{{ loading ? '買付確定中…' : '買付確定' }}</button><button v-if="['DRAFT','ORDERED'].includes(selected.status) && canConfirm" class="danger-button" :disabled="loading" @click="cancelPurchase">取消</button></div>
        </article>
    </section>
</template>
