<script setup>
import { reactive, ref } from 'vue';
import { useAuth } from '../composables/useAuth';

const { login, loading } = useAuth();
const form = reactive({ login_id: '', password: '' });
const errorMessage = ref('');

async function submit() {
    errorMessage.value = '';
    try {
        await login(form);
    } catch (error) {
        errorMessage.value = error.message;
    }
}
</script>

<template>
    <main class="login-page">
        <section class="login-card" aria-labelledby="login-title">
            <div class="brand login-card__brand">
                <span class="brand__mark" aria-hidden="true">V</span>
                <span><strong class="brand__name">ベジフル丹羽</strong><span class="brand__description">仕入・在庫・販売・粗利管理</span></span>
            </div>
            <p class="hero__eyebrow">WELCOME BACK</p>
            <h1 id="login-title">ログイン</h1>
            <p class="login-card__lead">アカウント情報を入力してください。</p>
            <form class="login-form" @submit.prevent="submit">
                <label>ログインID<input v-model.trim="form.login_id" name="login_id" autocomplete="username" maxlength="100" required></label>
                <label>パスワード<input v-model="form.password" name="password" type="password" autocomplete="current-password" required></label>
                <p v-if="errorMessage" class="form-error" role="alert">{{ errorMessage }}</p>
                <button type="submit" :disabled="loading">{{ loading ? 'ログイン中…' : 'ログイン' }}</button>
            </form>
        </section>
    </main>
</template>
