<script setup>
import { onMounted } from 'vue';
import AppHeader from './components/AppHeader.vue';
import { useAuth } from './composables/useAuth';
import HomePage from './pages/HomePage.vue';
import LoginPage from './pages/LoginPage.vue';

const { user, initialized, loading, fetchUser, logout } = useAuth();

onMounted(fetchUser);
</script>

<template>
    <div v-if="!initialized" class="auth-loading" role="status">読み込み中…</div>
    <LoginPage v-else-if="!user" />
    <div v-else class="app-shell">
        <AppHeader :user="user" :loading="loading" @logout="logout" />
        <main class="app-main"><HomePage /></main>
    </div>
</template>
