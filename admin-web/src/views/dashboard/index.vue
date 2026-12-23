<script setup lang="ts">
import { ref, onMounted, computed } from 'vue'
import { Cloudy, User, Picture, ArrowRight, Collection, Setting, Refresh } from '@element-plus/icons-vue'
import { useRouter } from 'vue-router'
import { fetchOverview, fetchTrends } from '@/api/dashboard'
import type { OverviewStats, TrendItem } from '@/api/dashboard'

const loading = ref(false)
const trendLoading = ref(false)
const overviewFailed = ref(false)
const trendFailed = ref(false)
const router = useRouter()
const trends = ref<TrendItem[]>([])
const stats = ref<OverviewStats | null>(null)

const cards = [
  { key: 'users_total' as const, label: '用户总数', helper: '累计注册用户', icon: User, color: '#6f65c7' },
  { key: 'clouds_total' as const, label: '云朵总数', helper: '累计收集记录', icon: Cloudy, color: '#5aa585' },
  { key: 'clouds_today' as const, label: '今日上传', helper: '今天新增记录', icon: Picture, color: '#d39a55' },
  { key: 'public_clouds_total' as const, label: '公开云朵', helper: '已设为公开的记录', icon: Cloudy, color: '#7b91c9' },
]
const shortcuts = [
  { title: '查看待审核图片', description: '打开筛选后的云朵列表', icon: Picture, to: { name: 'Clouds', query: { audit: 'pending' } } },
  { title: '维护云类型', description: '编辑云型目录与排序', icon: Collection, to: { name: 'CloudTypes' } },
  { title: '广场与分享', description: '查看全站功能配置', icon: Setting, to: { name: 'System' } },
]

const maxTrend = computed(() => Math.max(...trends.value.map((item) => item.count), 1))
const trendTotal = computed(() => trends.value.reduce((sum, item) => sum + item.count, 0))

function formatTrendDate(value: string) {
  const date = new Date(value.replace(/-/g, '/'))
  return `${date.getMonth() + 1}/${date.getDate()}`
}

async function loadOverview() {
  loading.value = true
  overviewFailed.value = false
  try {
    stats.value = await fetchOverview()
  } catch {
    overviewFailed.value = true
  } finally {
    loading.value = false
  }
}

async function loadTrends() {
  trendLoading.value = true
  trendFailed.value = false
  try {
    trends.value = (await fetchTrends(7)).items
  } catch {
    trendFailed.value = true
  } finally {
    trendLoading.value = false
  }
}

onMounted(() => {
  void loadOverview()
  void loadTrends()
})
</script>

<template>
  <div class="admin-page dashboard">
    <section class="dashboard-intro">
      <div>
        <p class="eyebrow">CLOUD COLLECTION / ADMIN</p>
        <h1>欢迎回来，今天也有新的天空。</h1>
        <p class="intro-copy">在这里查看云朵收集、用户动态和广场内容，让每天的记录都清晰可见。</p>
      </div>
      <div class="intro-mark"><span>☁</span><small>每日一朵云</small></div>
    </section>
    <el-alert v-if="overviewFailed" title="数据概览加载失败" type="error" :closable="false" show-icon>
      <el-button link type="primary" :icon="Refresh" @click="loadOverview">重试</el-button>
    </el-alert>
    <div class="stats-grid" v-loading="loading" aria-label="数据概览">
        <el-card v-for="card in cards" :key="card.key" shadow="never" class="stat-card">
          <div class="stat-content">
            <div
              class="stat-icon"
              :style="{ backgroundColor: `${card.color}20`, color: card.color }"
            >
              <el-icon :size="28"><component :is="card.icon" /></el-icon>
            </div>
            <div>
              <div class="stat-value">{{ !overviewFailed && stats ? stats[card.key].toLocaleString('zh-CN') : '—' }}</div>
              <div class="stat-label">{{ card.label }}</div>
              <div class="stat-helper">{{ card.helper }}</div>
            </div>
          </div>
        </el-card>
    </div>

    <el-row :gutter="20" class="dashboard-bottom">
      <el-col :xs="24" :lg="15">
        <el-card class="trend-card" shadow="never" v-loading="trendLoading">
          <template #header>
            <div class="section-heading"><span>近 7 天收集趋势</span><el-tag v-if="!trendFailed" type="info" effect="plain">共 {{ trendTotal }} 朵</el-tag></div>
          </template>
          <el-empty v-if="trendFailed" description="趋势数据加载失败" :image-size="54"><el-button :icon="Refresh" @click="loadTrends">重试</el-button></el-empty>
          <div v-else class="trend-chart" aria-label="每日云朵收集数">
            <div v-for="item in trends" :key="item.date" class="trend-column" :title="`${item.date} · ${item.count} 朵`">
              <span class="trend-count">{{ item.count }}</span>
              <div class="trend-track"><div class="trend-bar" :style="{ height: `${Math.max((item.count / maxTrend) * 100, item.count ? 8 : 2)}%` }" /></div>
              <span class="trend-date">{{ formatTrendDate(item.date) }}</span>
            </div>
            <el-empty v-if="!trends.length && !trendLoading" description="暂无趋势数据" :image-size="60" />
          </div>
        </el-card>
      </el-col>
      <el-col :xs="24" :lg="9">
        <el-card class="shortcut-card" shadow="never">
          <template #header>常用操作</template>
          <div class="shortcut-list">
            <button v-for="item in shortcuts" :key="item.title" class="shortcut" type="button" @click="router.push(item.to)">
              <span class="shortcut-icon"><el-icon><component :is="item.icon" /></el-icon></span>
              <span class="shortcut-text"><strong>{{ item.title }}</strong><small>{{ item.description }}</small></span>
              <el-icon class="shortcut-arrow"><ArrowRight /></el-icon>
            </button>
          </div>
        </el-card>
      </el-col>
    </el-row>
  </div>
</template>

<style scoped>
.dashboard {
  display: flex;
  flex-direction: column;
  gap: 24px;
}

.dashboard-intro { display: flex; align-items: center; justify-content: space-between; min-height: 164px; padding: 27px 32px; border: 1px solid #e8e5f4; border-radius: 21px; background: linear-gradient(120deg, #f8f7ff, #f0eeff 62%, #fff8f1); overflow: hidden; }
.eyebrow { margin: 0 0 10px; color: #756bc3; font-size: 10px; font-weight: 800; letter-spacing: 2px; }
.dashboard-intro h1 { margin: 0; color: #3b3856; font-size: clamp(22px, 3vw, 29px); line-height: 1.25; }
.intro-copy { max-width: 580px; margin: 10px 0 0; color: #87859b; font-size: 13px; }
.intro-mark { width: 112px; height: 112px; display: grid; place-items: center; align-content: center; flex: none; margin-right: 35px; border: 1px solid rgba(255,255,255,.9); border-radius: 34px; background: rgba(255,255,255,.48); color: #756bc3; box-shadow: 0 14px 28px rgba(104,93,185,.1); transform: rotate(7deg); }
.intro-mark span { font-size: 46px; line-height: 1; }.intro-mark small { margin-top: 8px; color: #8d87bc; font-size: 10px; font-weight: 700; }

.stats-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 16px; }
.stat-card { min-width: 0; }

.stat-content {
  display: flex;
  align-items: center;
  gap: 16px;
}

.stat-icon {
  flex: none;
  width: 56px;
  height: 56px;
  border-radius: 16px;
  display: flex;
  align-items: center;
  justify-content: center;
}

.stat-value {
  font-size: 28px;
  font-weight: 700;
  color: #39374f;
  line-height: 1.2;
}

.stat-label {
  font-size: 14px;
  color: #6d6b82;
  margin-top: 4px;
}
.stat-helper { margin-top: 6px; color: #706e87; font-size: 11px; }
.dashboard-bottom { margin-top: 2px; }
.section-heading { display: flex; align-items: center; justify-content: space-between; gap: 12px; }
.trend-chart { min-height: 220px; display: flex; align-items: flex-end; justify-content: space-around; gap: 12px; padding: 19px 10px 3px; }
.trend-column { min-width: 30px; height: 194px; display: flex; flex: 1; flex-direction: column; align-items: center; justify-content: flex-end; gap: 8px; }
.trend-count { height: 16px; color: #675dbb; font-size: 11px; font-weight: 700; }
.trend-track { width: 100%; max-width: 38px; height: 137px; display: flex; align-items: flex-end; border-radius: 10px 10px 4px 4px; background: #f0eff8; overflow: hidden; }
.trend-bar { width: 100%; border-radius: 10px 10px 4px 4px; background: linear-gradient(180deg, #9f96e8, #675dbb); transition: height .3s ease; }
.trend-date { color: #9896aa; font-size: 11px; }
.shortcut-card { height: 100%; }
.shortcut-list { display: grid; gap: 8px; }
.shortcut { display: flex; align-items: center; gap: 12px; width: 100%; padding: 10px; background: #f8f7fd; color: #484364; border: 0; border-radius: 12px; cursor: pointer; text-align: left; }
.shortcut:hover { background: #eeebfa; }
.shortcut-icon { display: grid; place-items: center; flex: none; width: 36px; height: 36px; border-radius: 9px; background: #ede9fb; color: #695fbd; font-size: 17px; }
.shortcut-text { display: grid; gap: 4px; }.shortcut-text small { color: var(--admin-muted); }
.shortcut-arrow { margin-left: auto; }
@media (max-width: 1199px) { .dashboard-bottom { row-gap: 16px; } }
@media (max-width: 1090px) { .stats-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@media (max-width: 760px) { .dashboard-intro { padding: 23px; }.intro-mark { display: none; }.trend-chart { gap: 5px; padding-inline: 0; }.trend-track { max-width: 25px; } }
@media (max-width: 540px) { .stats-grid { gap: 9px; }.stat-content { align-items: flex-start; gap: 10px; }.stat-icon { width: 30px; height: 30px; border-radius: 9px; }.stat-icon .el-icon { font-size: 18px !important; }.stat-value { font-size: clamp(18px, 5vw, 25px); }.stat-helper { display: none; }.trend-column { min-width: 0; } }
</style>
