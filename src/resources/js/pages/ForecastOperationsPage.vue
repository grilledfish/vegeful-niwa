<script setup>
import { onMounted, ref } from 'vue';
import { apiClient } from '../services/api/client';

const jobs = ref([]);
const evaluations = ref([]);
const loading = ref(false);
const errorMessage = ref('');

async function load() {
    loading.value = true;
    errorMessage.value = '';
    try {
        const [jobResponse, evaluationResponse] = await Promise.all([
            apiClient.get('/api/phase03-daily-jobs'),
            apiClient.get('/api/demand-forecast-evaluations?group_by=rule_version'),
        ]);
        jobs.value = jobResponse.data;
        evaluations.value = evaluationResponse.data;
    } catch {
        errorMessage.value = '予測運用データを取得できませんでした。';
    } finally {
        loading.value = false;
    }
}

onMounted(load);
</script>

<template>
    <section class="master-page forecast-operations-page">
        <div class="page-heading">
            <div><p class="section-heading__eyebrow">DEMAND FORECAST</p><h1>需要予測・発注根拠</h1></div>
            <button class="secondary-button" type="button" :disabled="loading" @click="load">更新</button>
        </div>
        <p class="dashboard-note">公開レシピは「公開レシピ」から確認できます。この画面では予測精度、日次実行、発注推奨への変換根拠を確認します。予測は自動発注されません。
        </p>
        <p v-if="errorMessage" class="form-error">{{ errorMessage }}</p>
        <section class="dashboard-section">
            <h2>ルール版別精度</h2>
            <div class="kpi-grid">
                <article v-for="row in evaluations" :key="row.key" class="kpi-card">
                    <span>{{ row.key }}</span><strong>MAE {{ row.mean_absolute_error }}</strong>
                    <small>母数 {{ row.sample_count }}<template v-if="row.small_sample_warning">（少数母数）</template></small>
                </article>
                <p v-if="!evaluations.length">評価済みデータはありません。</p>
            </div>
        </section>
        <section class="dashboard-section">
            <h2>日次ジョブ</h2>
            <div class="table-wrap"><table><thead><tr><th>対象日</th><th>店舗</th><th>状態</th><th>開始</th><th>終了</th><th>成功 / 失敗</th><th>結果</th></tr></thead><tbody>
                <tr v-for="job in jobs" :key="job.id"><td data-label="対象日">{{ job.target_date }}</td><td data-label="店舗">{{ job.store_id }}</td><td data-label="状態">{{ job.status }}</td><td data-label="開始">{{ job.started_at }}</td><td data-label="終了">{{ job.finished_at ?? '—' }}</td><td data-label="成功 / 失敗">{{ job.success_count }} / {{ job.failure_count }}</td><td data-label="結果">Forecast #{{ job.result_json?.forecast_run_id ?? '—' }}</td></tr>
                <tr v-if="!jobs.length"><td colspan="7">実行履歴はありません。</td></tr>
            </tbody></table></div>
        </section>
    </section>
</template>
