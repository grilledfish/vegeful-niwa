<script setup>
import { computed, onMounted, ref } from 'vue';
import AppHeader from './components/AppHeader.vue';
import { useAuth } from './composables/useAuth';
import LoginPage from './pages/LoginPage.vue';
import MasterPage from './pages/MasterPage.vue';
import PurchasePage from './pages/PurchasePage.vue';
import ReceiptPage from './pages/ReceiptPage.vue';
import InventoryPage from './pages/InventoryPage.vue';
import InventoryOperationsPage from './pages/InventoryOperationsPage.vue';
import RecipePage from './pages/RecipePage.vue';
import SalePage from './pages/SalePage.vue';
import DashboardPage from './pages/DashboardPage.vue';
import DailyOperationsPage from './pages/DailyOperationsPage.vue';
import InventoryDashboardPage from './pages/InventoryDashboardPage.vue';
import ReorderSuggestionPage from './pages/ReorderSuggestionPage.vue';
import PurchaseAnalysisPage from './pages/PurchaseAnalysisPage.vue';
import ProcurementOperationsPage from './pages/ProcurementOperationsPage.vue';
import AuditLogPage from './pages/AuditLogPage.vue';
import MobileOperationsPage from './pages/MobileOperationsPage.vue';
import RecipeMarketPage from './pages/RecipeMarketPage.vue';
import ForecastOperationsPage from './pages/ForecastOperationsPage.vue';
import { hasAnyRole, masterDefinitions } from './config/masters';

const { user, initialized, loading, fetchUser, logout } = useAuth();
const selectedMaster = ref('dashboard');
const receiptPurchaseId = ref(null);
const availableMasters = computed(() => Object.entries(masterDefinitions).filter(([, definition]) => hasAnyRole(user.value, definition.roles)));
const purchaseAvailable = computed(() => hasAnyRole(user.value, ['ADMIN', 'OWNER', 'BUYER', 'INPUT', 'REVIEWER']));
const receiptAvailable = computed(() => hasAnyRole(user.value, ['ADMIN', 'OWNER', 'BUYER', 'INPUT', 'REVIEWER']));
const inventoryAvailable = computed(() => hasAnyRole(user.value, ['ADMIN', 'OWNER', 'BUYER', 'INPUT']));
const inventoryOperationsAvailable = computed(() => hasAnyRole(user.value, ['ADMIN', 'OWNER', 'BUYER', 'INPUT', 'REVIEWER']));
const salesAvailable = computed(() => hasAnyRole(user.value, ['ADMIN', 'OWNER', 'INPUT', 'REVIEWER']));
const dashboardAvailable = computed(() => hasAnyRole(user.value, ['ADMIN', 'OWNER', 'REVIEWER']));
const inventoryDashboardAvailable = computed(() => hasAnyRole(user.value, ['ADMIN', 'OWNER', 'BUYER', 'INPUT', 'REVIEWER']));
const reorderSuggestionAvailable = computed(() => hasAnyRole(user.value, ['ADMIN', 'OWNER', 'BUYER', 'REVIEWER']));
const purchaseAnalysisAvailable = computed(() => hasAnyRole(user.value, ['ADMIN', 'OWNER', 'BUYER', 'REVIEWER']));
const procurementAvailable = computed(() => hasAnyRole(user.value, ['ADMIN', 'OWNER', 'BUYER', 'INPUT', 'REVIEWER']));
const auditLogAvailable = computed(() => hasAnyRole(user.value, ['ADMIN', 'OWNER']));
const navigation = computed(() => [['recipe-market', '公開レシピ'], ...(reorderSuggestionAvailable.value ? [['forecast-operations', '需要予測']] : []), ...(dashboardAvailable.value ? [['dashboard', 'ダッシュボード'], ['mobile-operations', 'モバイル運用'], ['daily-operations', '日次運用']] : []), ...(procurementAvailable.value ? [['procurement-operations', '買付・発注運用']] : []), ...(inventoryDashboardAvailable.value ? [['inventory-dashboard', '在庫ダッシュボード']] : []), ...(reorderSuggestionAvailable.value ? [['reorder-suggestions', '買付提案']] : []), ...(purchaseAnalysisAvailable.value ? [['purchase-analysis', '仕入・検品ロス分析']] : []), ...(auditLogAvailable.value ? [['audit-logs', '監査ログ']] : []), ...availableMasters.value.map(([key, definition]) => [key, definition.title]), ['recipes', 'レシピ'], ...(salesAvailable.value ? [['sales', '販売']] : []), ...(purchaseAvailable.value ? [['purchases', '買付']] : []), ...(receiptAvailable.value ? [['receipts', '持帰り入庫']] : []), ...(inventoryAvailable.value ? [['inventory', '在庫']] : []), ...(inventoryOperationsAvailable.value ? [['inventory-operations', '棚卸・廃棄・調整']] : [])]);
const currentKey = computed(() => navigation.value.some(([key]) => key === selectedMaster.value) ? selectedMaster.value : navigation.value[0]?.[0]);
const currentMaster = computed(() => availableMasters.value.find(([key]) => key === currentKey.value));
function openReceiptForPurchase(purchaseId) { receiptPurchaseId.value = purchaseId; selectedMaster.value = 'receipts'; }
function openDailyWorkflow(key) { selectedMaster.value = { Purchase: 'purchases', Receipt: 'receipts', Sale: 'sales', Waste: 'inventory-operations', InventoryCount: 'inventory-operations' }[key] ?? 'dashboard'; }

onMounted(fetchUser);
</script>

<template>
    <div v-if="!initialized" class="auth-loading" role="status">読み込み中…</div>
    <LoginPage v-else-if="!user" />
    <div v-else class="app-shell">
        <AppHeader :user="user" :loading="loading" @logout="logout" />
        <main class="app-main">
            <nav v-if="navigation.length" class="master-nav" aria-label="業務管理">
                <button v-for="[key, title] in navigation" :key="key" :class="{ active: currentKey === key }" @click="selectedMaster = key">{{ title }}</button>
            </nav>
            <MasterPage v-if="currentMaster" :key="currentMaster[0]" :definition="currentMaster[1]" :user="user" />
            <RecipeMarketPage v-else-if="currentKey === 'recipe-market'" />
            <ForecastOperationsPage v-else-if="currentKey === 'forecast-operations'" />
            <DashboardPage v-else-if="currentKey === 'dashboard'" />
            <MobileOperationsPage v-else-if="currentKey === 'mobile-operations'" @open-workflow="openDailyWorkflow" />
            <DailyOperationsPage v-else-if="currentKey === 'daily-operations'" @open-workflow="openDailyWorkflow" />
            <InventoryDashboardPage v-else-if="currentKey === 'inventory-dashboard'" />
            <ReorderSuggestionPage v-else-if="currentKey === 'reorder-suggestions'" />
            <PurchaseAnalysisPage v-else-if="currentKey === 'purchase-analysis'" />
            <ProcurementOperationsPage v-else-if="currentKey === 'procurement-operations'" />
            <AuditLogPage v-else-if="currentKey === 'audit-logs'" />
            <PurchasePage v-else-if="currentKey === 'purchases'" :user="user" @open-receipt="openReceiptForPurchase" />
            <ReceiptPage v-else-if="currentKey === 'receipts'" :user="user" :purchase-id="receiptPurchaseId" />
            <InventoryPage v-else-if="currentKey === 'inventory'" />
            <InventoryOperationsPage v-else-if="currentKey === 'inventory-operations'" :user="user" />
            <RecipePage v-else-if="currentKey === 'recipes'" :user="user" />
            <SalePage v-else-if="currentKey === 'sales'" :user="user" />
            <p v-else class="empty-access">利用可能な管理機能はありません。</p>
        </main>
    </div>
</template>
