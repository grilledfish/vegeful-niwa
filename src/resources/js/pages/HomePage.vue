<script setup>
import FoundationCard from '../components/FoundationCard.vue';

const foundations = [
    { title: 'Laravel API', description: 'Laravelと連携する共通APIクライアントの準備ができています。', icon: 'API' },
    { title: 'Vue 3', description: 'Composition APIとscript setupを使う画面基盤です。', icon: 'V3' },
    { title: 'レスポンシブUI', description: 'PC、タブレット、スマートフォンで使えるレイアウトです。', icon: 'UI' },
];
</script>

<template>
    <section class="hero">
        <p class="hero__eyebrow">VEGEFUL NIWA OPERATIONS</p>
        <h1>日々の流れを、<br><span>確かな数字へ。</span></h1>
        <p class="hero__lead">仕入・在庫・販売・粗利を一つにつなぐ管理システムのフロントエンド基盤が整いました。</p>
    </section>
    <section class="foundation" aria-labelledby="foundation-title">
        <div class="section-heading">
            <div><p class="section-heading__eyebrow">FOUNDATION</p><h2 id="foundation-title">Ticket 001 基盤構成</h2></div>
            <span class="status-badge"><span aria-hidden="true"></span> 準備完了</span>
        </div>
        <div class="foundation-grid">
            <FoundationCard v-for="item in foundations" :key="item.title" :title="item.title" :description="item.description">
                <template #icon>{{ item.icon }}</template>
            </FoundationCard>
        </div>
    </section>
</template>
