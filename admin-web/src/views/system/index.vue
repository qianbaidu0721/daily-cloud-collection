<script setup lang="ts">
import { ref, onMounted } from 'vue'
import { ElMessage } from 'element-plus'
import { Refresh, Share } from '@element-plus/icons-vue'
import PageHeading from '@/components/PageHeading.vue'
import AiModelSettings from '@/components/AiModelSettings.vue'
import { fetchSettings, updateSettings } from '@/api/system'

const loading = ref(false)
const saving = ref(false)
const socialEnabled = ref(false)
const settingsTableReady = ref(true)
const loaded = ref(false)

async function loadSettings() {
  if (loading.value || saving.value) return
  loading.value = true
  loaded.value = false
  try {
    const data = await fetchSettings()
    socialEnabled.value = !!data.social_enabled
    settingsTableReady.value = data.settings_table_ready !== false
    loaded.value = true
  } catch {
    // 请求拦截器会提示失败原因，载入前禁用操作。
  } finally {
    loading.value = false
  }
}

async function onSocialChange(value: string | number | boolean) {
  const enabled = !!value
  if (saving.value || !loaded.value || !settingsTableReady.value) return

  saving.value = true
  try {
    const data = await updateSettings({ social_enabled: enabled })
    socialEnabled.value = !!data.social_enabled
    settingsTableReady.value = data.settings_table_ready !== false
    ElMessage.success(enabled ? '已开启广场与分享' : '已关闭广场与分享')
  } catch {
    // 保留服务器上最后确认的状态。
  } finally {
    saving.value = false
  }
}

onMounted(() => {
  loadSettings()
})
</script>

<template>
  <div class="admin-page page-system">
    <PageHeading title="系统设置" description="管理对所有用户生效的功能。小程序重新进入前台时会刷新配置。">
      <el-button :icon="Refresh" :loading="loading" :disabled="saving" @click="loadSettings">刷新状态</el-button>
    </PageHeading>

    <el-alert v-if="!loaded && !loading" title="配置读取失败，请刷新后重试。" type="error" :closable="false" show-icon class="mb-alert" />

    <el-alert
      v-if="loaded && !settingsTableReady"
      type="warning"
      :closable="false"
      show-icon
      title="数据库 settings 表未创建"
      description="请在服务器项目目录执行：php artisan migrate，然后刷新本页。"
      class="mb-alert"
    />

    <el-card shadow="never" class="setting-card" v-loading="loading">
      <template #header>
        <div class="panel-title"><div><h2>功能开关</h2><p>此处的设置会影响所有小程序用户。</p></div></div>
      </template>

      <div class="setting-row">
        <span class="setting-icon"><el-icon><Share /></el-icon></span>
        <div class="setting-text">
          <div class="setting-title">广场与分享</div>
          <div class="setting-hint">
            关闭后，广场、公开共享和分享卡片将不可用，个人记录仍可使用。
          </div>
        </div>
        <div class="setting-control">
          <el-switch
            :model-value="socialEnabled"
            :disabled="!loaded || loading || !settingsTableReady"
            :loading="saving"
            aria-label="广场与分享"
            @change="onSocialChange"
          />
          <small>{{ saving ? '正在保存' : !loaded ? '未读取' : socialEnabled ? '已开启' : '已关闭' }}</small>
        </div>
      </div>
    </el-card>
    <AiModelSettings />
  </div>
</template>

<style scoped>
.mb-alert {
  margin-bottom: 16px;
  max-width: 820px;
}

.setting-card {
  max-width: 820px;
}

.setting-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 14px;
}

.setting-text {
  flex: 1;
  min-width: 0;
}

.setting-title {
  font-size: 15px;
  font-weight: 600;
  color: #39374f;
  margin-bottom: 6px;
}

.setting-hint {
  font-size: 13px;
  color: var(--admin-muted);
  line-height: 1.6;
}
.setting-icon { display: grid; place-items: center; flex: none; width: 44px; height: 44px; border-radius: 13px; color: #695fbd; background: #f1effa; font-size: 20px; }
.setting-control { display: grid; justify-items: center; flex: none; color: var(--admin-muted); }
@media (max-width: 420px) { .setting-icon { display: none; } }
</style>
