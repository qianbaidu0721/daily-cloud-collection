<script setup lang="ts">
import { ref, onMounted } from 'vue'
import { ElMessage } from 'element-plus'
import { fetchSettings, updateSettings } from '@/api/system'

const loading = ref(false)
const saving = ref(false)
const socialEnabled = ref(true)
const settingsTableReady = ref(true)

async function loadSettings() {
  loading.value = true
  try {
    const data = await fetchSettings()
    socialEnabled.value = !!data.social_enabled
    settingsTableReady.value = data.settings_table_ready !== false
    if (!settingsTableReady.value) {
      ElMessage.warning('settings 表未就绪，请先在服务器执行 php artisan migrate')
    }
  } finally {
    loading.value = false
  }
}

async function onSocialChange(value: string | number | boolean) {
  const enabled = !!value
  if (!settingsTableReady.value) {
    socialEnabled.value = !enabled
    ElMessage.error('settings 表未就绪，无法保存，请先执行 php artisan migrate')
    return
  }

  saving.value = true
  try {
    const data = await updateSettings({ social_enabled: enabled })
    socialEnabled.value = !!data.social_enabled
    settingsTableReady.value = data.settings_table_ready !== false
    ElMessage.success(enabled ? '已开启广场与分享' : '已关闭广场与分享')
  } catch {
    socialEnabled.value = !enabled
  } finally {
    saving.value = false
  }
}

onMounted(() => {
  loadSettings()
})
</script>

<template>
  <div class="page-system" v-loading="loading">
    <div class="page-header">
      <h2>系统设置</h2>
      <p class="page-desc">管理对所有用户生效的功能开关。小程序重新进入前台时刷新功能配置。</p>
    </div>

    <el-alert
      v-if="!settingsTableReady"
      type="warning"
      :closable="false"
      show-icon
      title="数据库 settings 表未创建"
      description="请在服务器项目目录执行：php artisan migrate，然后刷新本页。"
      class="mb-alert"
    />

    <el-card shadow="never" class="setting-card">
      <template #header>
        <span>功能开关</span>
      </template>

      <div class="setting-row">
        <div class="setting-text">
          <div class="setting-title">广场与分享</div>
          <div class="setting-hint">
            关闭后会隐藏广场、公开共享和分享卡片入口。后端同时关闭公开共享和卡片生成接口，个人记录仍可使用。
          </div>
        </div>
        <el-switch
          v-model="socialEnabled"
          :disabled="saving || !settingsTableReady"
          inline-prompt
          active-text="开"
          inactive-text="关"
          @change="onSocialChange"
        />
      </div>
    </el-card>
  </div>
</template>

<style scoped>
.page-system {
  padding: 4px;
}

.page-header {
  margin-bottom: 20px;
}

.page-header h2 {
  margin: 0 0 8px;
  font-size: 20px;
  font-weight: 600;
  color: #1f2d3d;
}

.page-desc {
  margin: 0;
  font-size: 13px;
  color: #909399;
  line-height: 1.5;
}

.mb-alert {
  margin-bottom: 16px;
  max-width: 720px;
}

.setting-card {
  max-width: 720px;
  border-radius: 12px;
}

.setting-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 24px;
}

.setting-text {
  flex: 1;
  min-width: 0;
}

.setting-title {
  font-size: 15px;
  font-weight: 600;
  color: #303133;
  margin-bottom: 6px;
}

.setting-hint {
  font-size: 13px;
  color: #909399;
  line-height: 1.6;
}
</style>
