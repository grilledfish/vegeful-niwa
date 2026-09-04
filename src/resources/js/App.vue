<script setup>
import { computed, onMounted, ref } from 'vue';
import AppHeader from './components/AppHeader.vue';
import { useAuth } from './composables/useAuth';
import LoginPage from './pages/LoginPage.vue';
import MasterPage from './pages/MasterPage.vue';
import { hasAnyRole, masterDefinitions } from './config/masters';

const { user, initialized, loading, fetchUser, logout } = useAuth();
const selectedMaster = ref('products');
const availableMasters = computed(() => Object.entries(masterDefinitions).filter(([, definition]) => hasAnyRole(user.value, definition.roles)));
const currentMaster = computed(() => availableMasters.value.find(([key]) => key === selectedMaster.value) ?? availableMasters.value[0]);

onMounted(fetchUser);
</script>

<template>
    <div v-if="!initialized" class="auth-loading" role="status">読み込み中…</div>
    <LoginPage v-else-if="!user" />
    <div v-else class="app-shell">
        <AppHeader :user="user" :loading="loading" @logout="logout" />
        <main class="app-main">
            <nav v-if="availableMasters.length" class="master-nav" aria-label="マスタ管理">
                <button v-for="[key, definition] in availableMasters" :key="key" :class="{ active: currentMaster?.[0] === key }" @click="selectedMaster = key">{{ definition.title }}</button>
            </nav>
            <MasterPage v-if="currentMaster" :key="currentMaster[0]" :definition="currentMaster[1]" :user="user" />
            <p v-else class="empty-access">利用可能な管理マスタはありません。</p>
        </main>
    </div>
</template>
