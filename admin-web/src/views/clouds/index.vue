<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { Refresh, Search } from '@element-plus/icons-vue'
import PageHeading from '@/components/PageHeading.vue'
import {
  fetchClouds,
  AUDIT_STATUS_LABELS,
  auditStatusLabel,
  auditStatusType,
  MOOD_OPTIONS,
  moodLabel,
  type CloudSummary,
  type CloudListQuery,
} from '@/api/clouds'
import { fetchCloudTypes, type CloudTypeItem } from '@/api/cloud-types'

const router = useRouter()
const route = useRoute()
const loading = ref(false)
const loadFailed = ref(false)
let requestId = 0
const list = ref<CloudSummary[]>([])
const cloudTypes = ref<CloudTypeItem[]>([])

function initialQuery() {
  const { keyword, visibility, audit, mood, type, date, page } = route.query
  const moodValue = Number(mood)
  const pageValue = Number(page)
  return {
    keyword: typeof keyword === 'string' ? keyword : '',
    is_public: (visibility === 'public' ? true : visibility === 'private' ? false : '') as boolean | '',
    sec_check_status: (typeof audit === 'string' && Object.hasOwn(AUDIT_STATUS_LABELS, audit) ? audit : '') as NonNullable<CloudListQuery['sec_check_status']> | '',
    mood: (MOOD_OPTIONS.some((item) => item.value === moodValue) ? moodValue : '') as number | '',
    cloud_type: typeof type === 'string' ? type : '',
    collect_date: typeof date === 'string' ? date : '',
    page: Number.isSafeInteger(pageValue) && pageValue > 0 ? pageValue : 1,
    per_page: 15,
  }
}
const query = reactive(initialQuery())
const total = ref(0)
const activeFilters = computed(() => {
  const { keyword, is_public, sec_check_status, mood, cloud_type, collect_date } = initialQuery()
  return [keyword, is_public !== '', sec_check_status, mood, cloud_type, collect_date].filter(Boolean).length
})
/* Default filters for an unfiltered view. */
const defaults = {
  keyword: '',
  is_public: '' as boolean | '',
  sec_check_status: '' as NonNullable<CloudListQuery['sec_check_status']> | '',
  mood: '' as number | '',
  cloud_type: '',
  collect_date: '',
  page: 1,
  per_page: 15,
}

async function loadCloudTypes() {
  try {
    const data = await fetchCloudTypes()
    cloudTypes.value = data.list
  } catch {
    cloudTypes.value = []
  }
}

async function loadData() {
  const currentRequest = ++requestId
  loading.value = true
  loadFailed.value = false
  try {
    const applied = initialQuery()
    const data = await fetchClouds({
      keyword: applied.keyword || undefined,
      is_public: applied.is_public === '' ? undefined : applied.is_public,
      sec_check_status: applied.sec_check_status || undefined,
      mood: applied.mood === '' ? undefined : applied.mood,
      cloud_type: applied.cloud_type || undefined,
      collect_date: applied.collect_date || undefined,
      page: applied.page,
      per_page: applied.per_page,
    })
    if (currentRequest !== requestId) return
    list.value = data.list
    total.value = data.pagination.total
  } catch {
    if (currentRequest !== requestId) return
    list.value = []
    total.value = 0
    loadFailed.value = true
  } finally {
    if (currentRequest === requestId) loading.value = false
  }
}

function applyFilters(page: number, filters = query) {
  const requested = {
    keyword: filters.keyword.trim() || undefined,
    visibility: filters.is_public === true ? 'public' : filters.is_public === false ? 'private' : undefined,
    audit: filters.sec_check_status || undefined,
    mood: filters.mood ? String(filters.mood) : undefined,
    type: filters.cloud_type || undefined,
    date: filters.collect_date || undefined,
    page: page > 1 ? String(page) : undefined,
  }
  if (router.resolve({ name: 'Clouds', query: requested }).fullPath === route.fullPath) void loadData()
  else void router.replace({ name: 'Clouds', query: requested })
}

function handleSearch() {
  applyFilters(1)
}

function handleReset() {
  Object.assign(query, defaults)
  applyFilters(1)
}

function goDetail(row: CloudSummary) {
  router.push({ name: 'CloudDetail', params: { id: row.id }, query: { from: route.fullPath } })
}

function goUser(row: CloudSummary) {
  router.push({ name: 'UserDetail', params: { id: row.user_id } })
}

void loadCloudTypes()
watch(() => route.query, () => {
  if (route.name !== 'Clouds') return
  Object.assign(query, initialQuery())
  void loadData()
}, { immediate: true })
</script>

<template>
  <div class="admin-page">
  <PageHeading title="云朵管理" description="查找收集记录，查看公开设置与图片审核状态。">
    <el-button :icon="Refresh" :loading="loading" @click="loadData">刷新</el-button>
  </PageHeading>
  <el-card shadow="never">
    <template #header>
      <div class="panel-title">
        <div><h2>云朵列表</h2><p>{{ activeFilters ? `已应用 ${activeFilters} 项筛选` : '查看全部收集记录' }}</p></div>
        <el-tag v-if="!loadFailed" type="info" effect="plain">共 {{ total }} 条</el-tag>
      </div>
    </template>

    <el-form label-position="top" class="filter-grid" @submit.prevent="handleSearch">
      <el-form-item label="关键词">
        <el-input
          v-model="query.keyword"
          placeholder="城市 / 备注 / 昵称"
          clearable
        />
      </el-form-item>
      <el-form-item label="公开设置">
        <el-select v-model="query.is_public" placeholder="全部" clearable :value-on-clear="''">
          <el-option label="公开" :value="true" />
          <el-option label="私密" :value="false" />
        </el-select>
      </el-form-item>
      <el-form-item label="图片审核">
        <el-select v-model="query.sec_check_status" placeholder="全部" clearable :value-on-clear="''">
          <el-option v-for="(label, status) in AUDIT_STATUS_LABELS" :key="status" :label="label" :value="status" />
        </el-select>
      </el-form-item>
      <el-form-item label="心情">
        <el-select v-model="query.mood" placeholder="全部" clearable :value-on-clear="''">
          <el-option
            v-for="item in MOOD_OPTIONS"
            :key="item.value"
            :label="item.label"
            :value="item.value"
          />
        </el-select>
      </el-form-item>
      <el-form-item label="云类型">
        <el-select v-model="query.cloud_type" placeholder="全部" clearable :value-on-clear="''">
          <el-option
            v-for="item in cloudTypes"
            :key="item.code"
            :label="item.name"
            :value="item.name"
          />
        </el-select>
      </el-form-item>
      <el-form-item label="日期">
        <el-date-picker
          v-model="query.collect_date"
          type="date"
          placeholder="选择日期"
          value-format="YYYY-MM-DD"
          clearable
        />
      </el-form-item>
      <div class="filter-actions">
        <el-button type="primary" :icon="Search" native-type="submit">搜索</el-button>
        <el-button native-type="button" @click="handleReset">重置</el-button>
      </div>
    </el-form>

    <el-table v-loading="loading" :data="list" row-key="id" class="record-table" empty-text="没有符合条件的云朵">
      <template v-if="loadFailed" #empty>
        <span>列表加载失败</span>
        <el-button type="primary" link @click="loadData">重新加载</el-button>
      </template>
      <el-table-column prop="id" label="ID" width="70" />
      <el-table-column label="缩略图" width="90">
        <template #default="{ row }">
          <el-image
            :src="row.image_url"
            :preview-src-list="[row.image_url]"
            fit="cover"
            class="record-image"
            preview-teleported
          />
        </template>
      </el-table-column>
      <el-table-column prop="collect_date" label="日期" width="110" />
      <el-table-column label="用户" min-width="100">
        <template #default="{ row }">
          <el-button type="primary" link @click="goUser(row)">
            {{ row.user_nickname || `#${row.user_id}` }}
          </el-button>
        </template>
      </el-table-column>
      <el-table-column label="心情" width="90">
        <template #default="{ row }">
          {{ row.mood_label || moodLabel(row.mood) }}
        </template>
      </el-table-column>
      <el-table-column prop="location_city" label="城市" min-width="90">
        <template #default="{ row }">{{ row.location_city || '—' }}</template>
      </el-table-column>
      <el-table-column prop="cloud_type" label="云类型" width="90">
        <template #default="{ row }">{{ row.cloud_type || '—' }}</template>
      </el-table-column>
      <el-table-column label="公开设置" width="100">
        <template #default="{ row }">
          <el-tag :type="row.is_public ? 'success' : 'info'" size="small">
            {{ row.is_public ? '公开' : '私密' }}
          </el-tag>
        </template>
      </el-table-column>
      <el-table-column label="图片审核" width="100">
        <template #default="{ row }">
          <el-tag :type="auditStatusType(row.sec_check_status)" effect="light" size="small">{{ auditStatusLabel(row.sec_check_status) }}</el-tag>
        </template>
      </el-table-column>
      <el-table-column label="操作" width="100" fixed="right">
        <template #default="{ row }">
          <el-button type="primary" link @click="goDetail(row)">详情</el-button>
        </template>
      </el-table-column>
    </el-table>

    <div v-if="!loadFailed && total > 0" class="pagination-wrap">
      <span>共 {{ total }} 条记录</span>
      <el-pagination
        :current-page="query.page"
        :page-size="query.per_page"
        :total="total"
        :pager-count="5"
        layout="prev, pager, next"
        @current-change="applyFilters($event, initialQuery())"
      />
    </div>
  </el-card>
  </div>
</template>
