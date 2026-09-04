<script setup>
defineProps({ user: { type: Object, required: true }, loading: Boolean });
defineEmits(['logout']);
</script>

<template>
    <header class="app-header">
        <div class="app-header__inner">
            <a class="brand" href="/" aria-label="ベジフル丹羽 ホーム">
                <span class="brand__mark" aria-hidden="true">V</span>
                <span>
                    <strong class="brand__name">ベジフル丹羽</strong>
                    <span class="brand__description">仕入・在庫・販売・粗利管理</span>
                </span>
            </a>
            <div class="header-account">
                <span class="account-name">{{ user.display_name }}</span>
                <button class="logout-button" type="button" :disabled="loading" @click="$emit('logout')">ログアウト</button>
            </div>
        </div>
    </header>
</template>
