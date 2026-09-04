<script setup>
import { computed, onMounted, ref } from 'vue';
import AppHeader from './components/AppHeader.vue';
import { useAuth } from './composables/useAuth';
import LoginPage from './pages/LoginPage.vue';
import MasterPage from './pages/MasterPage.vue';
import PurchasePage from './pages/PurchasePage.vue';
import { hasAnyRole, masterDefinitions } from './config/masters';

const { user, initialized, loading, fetchUser, logout } = useAuth();
const selectedMaster = ref('products');
const availableMasters = computed(() => Object.entries(masterDefinitions).filter(([, definition]) => hasAnyRole(user.value, definition.roles)));
const purchaseAvailable = computed(() => hasAnyRole(user.value, ['ADMIN', 'OWNER', 'BUYER', 'INPUT', 'REVIEWER']));
const navigation = computed(() => [...availableMasters.value.map(([key, definition]) => [key, definition.title]), ...(purchaseAvailable.value ? [['purchases', '発注']] : [])]);
const currentKey = computed(() => navigation.value.some(([key]) => key === selectedMaster.value) ? selectedMaster.value : navigation.value[0]?.[0]);
const currentMaster = computed(() => availableMasters.value.find(([key]) => key === currentKey.value));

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
            <PurchasePage v-else-if="currentKey === 'purchases'" :user="user" />
            <p v-else class="empty-access">利用可能な管理機能はありません。</p>
        </main>
    </div>
</template>
