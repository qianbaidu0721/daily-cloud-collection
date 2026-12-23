<script setup lang="ts">
import { reactive, ref, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { Refresh, Search, Cloudy } from '@element-plus/icons-vue'
import { fetchUsers, type UserSummary } from '@/api/users'
import PageHeading from '@/components/PageHeading.vue'

const router = useRouter()
const loading = ref(false)
const loadFailed = ref(false)
const list = ref<UserSummary[]>([])
let requestId = 0
let appliedKeyword = ''

const query = reactive({
  keyword: '',
  page: 1,
  per_page: 15,
})

const pagination = reactive({
  total: 0,
})

async function loadData() {
  const currentRequest = ++requestId
  loading.value = true
  loadFailed.value = false
  try {
    const data = await fetchUsers({
      keyword: appliedKeyword || undefined,
      page: query.page,
      per_page: query.per_page,
    })
    if (requestId !== currentRequest) return
    list.value = data.list
    pagination.total = data.pagination.total
  } catch {
    if (requestId !== currentRequest) return
    list.value = []
    pagination.total = 0
    loadFailed.value = true
  } finally {
    if (requestId === currentRequest) loading.value = false
  }
}

function handleSearch() {
  appliedKeyword = query.keyword.trim()
  query.page = 1
  loadData()
}

function handlePageChange(page: number) {
  query.page = page
  loadData()
}

function goDetail(row: UserSummary) {
  router.push({ name: 'UserDetail', params: { id: row.id } })
}

onMounted(loadData)
</script>

<template>
  <div class="admin-page">
  <PageHeading title="用户管理" description="展示用户当前设置的头像与昵称，未设置时使用云屿集默认资料。">
    <el-button :icon="Refresh" :loading="loading" @click="loadData">刷新</el-button>
  </PageHeading>
  <el-card shadow="never">
    <template #header>
      <div class="panel-title">
        <div><h2>用户列表</h2><p>按昵称或 OpenID 搜索</p></div>
        <el-tag v-if="!loadFailed" type="info" effect="plain">共 {{ pagination.total }} 位</el-tag>
      </div>
    </template>

    <el-form class="user-search" @submit.prevent="handleSearch">
      <el-input v-model="query.keyword" aria-label="昵称或 OpenID" placeholder="昵称 / OpenID" clearable @clear="handleSearch" />
      <el-button type="primary" :icon="Search" native-type="submit">搜索</el-button>
    </el-form>
    <el-table v-loading="loading" :data="list" class="record-table" row-key="id" empty-text="没有符合条件的用户">
      <template v-if="loadFailed" #empty>
        <span>用户列表加载失败</span>
        <el-button type="primary" link @click="loadData">重新加载</el-button>
      </template>
      <el-table-column prop="id" label="ID" width="80" />
      <el-table-column label="头像" width="80">
        <template #default="{ row }">
          <el-avatar :size="40" :src="row.avatar || undefined" :class="{ 'default-user-avatar': !row.avatar }">
            <el-icon v-if="!row.avatar"><Cloudy /></el-icon>
            <template v-else>{{ row.nickname?.[0] || '云' }}</template>
          </el-avatar>
        </template>
      </el-table-column>
      <el-table-column prop="nickname" label="昵称" min-width="120">
        <template #default="{ row }">
          {{ row.nickname || '云朵旅人' }}
        </template>
      </el-table-column>
      <el-table-column prop="openid" label="OpenID" min-width="185" show-overflow-tooltip />
      <el-table-column prop="total_days" label="累计天数" width="100" />
      <el-table-column label="操作" width="100" fixed="right">
        <template #default="{ row }">
          <el-button type="primary" link @click="goDetail(row)">详情</el-button>
        </template>
      </el-table-column>
    </el-table>

    <div v-if="!loadFailed && pagination.total > 0" class="pagination-wrap">
      <span>共 {{ pagination.total }} 位用户</span>
      <el-pagination
        v-model:current-page="query.page"
        :page-size="query.per_page"
        :total="pagination.total"
        :pager-count="5"
        layout="prev, pager, next"
        @current-change="handlePageChange"
      />
    </div>
  </el-card>
  </div>
</template>

<style scoped>
.user-search { display: flex; align-items: center; gap: 8px; max-width: 360px; margin-bottom: 16px; }
.default-user-avatar { background: linear-gradient(145deg, #eeeaff, #fff0e4); color: #7469c2; font-size: 19px; }
</style>
