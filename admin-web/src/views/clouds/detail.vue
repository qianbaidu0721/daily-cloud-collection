<script setup lang="ts">
import { ref, reactive, onMounted, computed } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ElMessage, ElMessageBox } from 'element-plus'
import { ArrowLeft, Picture } from '@element-plus/icons-vue'
import PageHeading from '@/components/PageHeading.vue'
import {
  fetchCloud,
  updateCloud,
  deleteCloud,
  moodLabel,
  auditStatusLabel,
  auditStatusType,
  type CloudDetail,
} from '@/api/clouds'

const route = useRoute()
const router = useRouter()
const cloudId = computed(() => Number(route.params.id))

const loading = ref(false)
const saving = ref(false)
const deleting = ref(false)
const loadFailed = ref(false)
const missing = ref(false)
const cloud = ref<CloudDetail | null>(null)

const form = reactive({
  is_public: false,
  note: '',
})
const dirty = computed(() => cloud.value !== null
  && (form.is_public !== cloud.value.is_public || (form.note || null) !== (cloud.value.note || null)))

async function loadCloud() {
  loading.value = true
  loadFailed.value = false
  missing.value = false
  try {
    cloud.value = await fetchCloud(cloudId.value)
    form.is_public = cloud.value.is_public
    form.note = cloud.value.note || ''
  } catch (error) {
    missing.value = (error as { response?: { status?: number } })?.response?.status === 404
    loadFailed.value = true
  } finally {
    loading.value = false
  }
}

async function handleSave() {
  if (!dirty.value || saving.value || deleting.value) return
  saving.value = true
  try {
    cloud.value = await updateCloud(cloudId.value, {
      is_public: form.is_public,
      note: form.note || null,
    })
    form.is_public = cloud.value.is_public
    form.note = cloud.value.note ?? ''
    ElMessage.success('已保存云朵编辑')
  } catch {
    // 请求拦截器会提示失败原因，保留输入以便重试。
  } finally {
    saving.value = false
  }
}

async function handleDelete() {
  if (saving.value || deleting.value) return
  const confirmed = await ElMessageBox.confirm('删除后不可恢复，确定删除该云朵吗？', '删除云朵', {
    type: 'warning',
    confirmButtonText: '删除',
    cancelButtonText: '取消',
  }).catch(() => false)
  if (!confirmed) return

  deleting.value = true
  try {
    await deleteCloud(cloudId.value)
    ElMessage.success('已删除')
    await router.replace({ name: 'Clouds' })
  } catch {
    // 请求拦截器会提示失败原因。
  } finally {
    deleting.value = false
  }
}

function goBack() {
  const from = route.query.from
  if (typeof from === 'string' && /^\/(clouds(?:\?|$)|users\/\d+(?:\?|$))/.test(from)) void router.push(from)
  else void router.push({ name: 'Clouds' })
}

function goUser() {
  if (cloud.value?.user_id) {
    router.push({ name: 'UserDetail', params: { id: cloud.value.user_id } })
  }
}

onMounted(loadCloud)
</script>

<template>
  <div v-loading="loading" class="admin-page cloud-detail">
    <div class="detail-nav"><el-button link :icon="ArrowLeft" @click="goBack">返回列表</el-button></div>
    <PageHeading :title="`云朵详情 #${cloudId}`" description="预览照片、核对广场内容与管理这条收集记录。">
      <el-tag v-if="cloud" :type="cloud.is_public ? 'success' : 'info'" effect="plain">{{ cloud.is_public ? '已设为公开' : '私密' }}</el-tag>
      <el-tag v-if="cloud" :type="auditStatusType(cloud.sec_check_status)">{{ auditStatusLabel(cloud.sec_check_status) }}</el-tag>
    </PageHeading>
    <el-card v-if="loadFailed" shadow="never">
      <el-empty :description="missing ? '这条云朵记录不存在' : '云朵详情加载失败'">
        <el-button v-if="!missing" @click="loadCloud">重新加载</el-button>
        <el-button v-else @click="goBack">返回列表</el-button>
      </el-empty>
    </el-card>

    <template v-if="cloud && !loadFailed">
      <el-row :gutter="20" class="content-row">
        <el-col :xs="24" :lg="10">
          <el-card shadow="never">
            <template #header><div class="panel-title"><h2>照片预览</h2><p>点击查看原图</p></div></template>
            <el-image
              :src="cloud.image_url"
              :preview-src-list="[cloud.image_url]"
              fit="contain"
              class="cloud-image"
              preview-teleported
            >
              <template #error><div class="photo-error"><el-icon><Picture /></el-icon><span>照片暂时无法加载</span></div></template>
            </el-image>
          </el-card>
          <el-card shadow="never" class="edit-card">
            <template #header>广场内容</template>
            <dl class="plaza-fields">
              <div><dt>公开心情</dt><dd>{{ cloud.public_mood != null ? moodLabel(cloud.public_mood) : '沿用收藏心情' }}</dd></div>
              <div><dt>公开简介</dt><dd>{{ cloud.public_caption || '未填写公开简介' }}</dd></div>
            </dl>
            <p class="plaza-note">这里只展示用户填写的公开内容。公开设置和图片审核状态共同决定是否展示在广场。</p>
          </el-card>
        </el-col>

        <el-col :xs="24" :lg="14">
          <el-card shadow="never">
            <template #header>
              <span>基本信息</span>
            </template>

            <el-descriptions :column="1" border>
              <el-descriptions-item label="收集日期">{{ cloud.collect_date }}</el-descriptions-item>
              <el-descriptions-item label="收藏心情">
                {{ cloud.mood_label || moodLabel(cloud.mood) }}
              </el-descriptions-item>
              <el-descriptions-item label="城市">
                {{ cloud.location_city || '—' }}
              </el-descriptions-item>
              <el-descriptions-item label="坐标">
                <template v-if="cloud.location_lat && cloud.location_lng">
                  {{ cloud.location_lat }}, {{ cloud.location_lng }}
                </template>
                <template v-else>—</template>
              </el-descriptions-item>
              <el-descriptions-item label="云类型">{{ cloud.cloud_type || '—' }}</el-descriptions-item>
              <el-descriptions-item label="用户">
                <el-button v-if="cloud.user" type="primary" link @click="goUser">
                  {{ cloud.user.nickname || `#${cloud.user_id}` }}
                </el-button>
                <span v-else>—</span>
              </el-descriptions-item>
              <el-descriptions-item label="创建时间">{{ cloud.created_at || '—' }}</el-descriptions-item>
            </el-descriptions>
          </el-card>

          <el-card shadow="never" class="edit-card">
            <template #header>
              <span>编辑记录</span>
            </template>

            <el-form label-position="top" :disabled="saving || deleting" @submit.prevent="handleSave">
              <el-form-item label="公开设置">
                <el-switch v-model="form.is_public" aria-label="公开设置" active-text="公开" inactive-text="私密" />
              </el-form-item>
              <el-form-item label="私人备注">
                <el-input
                  v-model="form.note"
                  type="textarea"
                  :rows="3"
                  maxlength="500"
                  show-word-limit
                  placeholder="这段备注不会显示在广场"
                />
              </el-form-item>
              <el-form-item>
                <el-button type="primary" native-type="submit" :loading="saving" :disabled="!dirty || deleting">保存修改</el-button>
              </el-form-item>
            </el-form>
          </el-card>
          <el-card shadow="never" class="edit-card">
            <div class="panel-title"><div><h2>删除记录</h2><p>删除后无法恢复。</p></div>
              <el-button type="danger" plain :disabled="saving" :loading="deleting" @click="handleDelete">删除云朵</el-button>
            </div>
          </el-card>
        </el-col>
      </el-row>
    </template>
  </div>
</template>

<style scoped>
.cloud-detail { min-height: 220px; }

.content-row { row-gap: 16px; }

.cloud-image {
  width: 100%;
  height: clamp(210px, 42vw, 440px);
  max-height: 480px;
  border-radius: 12px;
  background: #f5f3fa;
}
.photo-error { height: 100%; display: grid; align-content: center; justify-items: center; gap: 8px; color: var(--admin-muted); font-size: 13px; }
.photo-error .el-icon { font-size: 25px; }
.plaza-fields { display: grid; gap: 16px; margin: 0; }
.plaza-fields dt { margin-bottom: 4px; color: var(--admin-muted); font-size: 12px; }
.plaza-fields dd { margin: 0; white-space: pre-wrap; overflow-wrap: anywhere; line-height: 1.55; }
.plaza-note { margin: 14px 0 0; color: var(--admin-muted); font-size: 12px; line-height: 1.5; }
.cloud-detail :deep(.el-descriptions__content) { overflow-wrap: anywhere; }

.edit-card {
  margin-top: 16px;
}
</style>
