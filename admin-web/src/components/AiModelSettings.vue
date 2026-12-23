<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { ElMessage } from 'element-plus'
import { Connection, Refresh, TopRight } from '@element-plus/icons-vue'
import { fetchAiModelSettings, updateAiModelSettings, type AiModelSettings } from '@/api/system'

const loading = ref(false)
const saving = ref(false)
const failed = ref(false)
const settings = ref<AiModelSettings | null>(null)
const form = reactive({ provider: '', model: '', apiKey: '' })
const selectedProvider = computed(() => settings.value?.providers.find(item => item.value === form.provider))
const activeProvider = computed(() => settings.value?.providers.find(item => item.value === settings.value?.provider))
const canEdit = computed(() => !!settings.value?.settings_table_ready && !loading.value && !saving.value && !failed.value)
const changed = computed(() => settings.value && (form.provider !== settings.value.provider
  || form.model.trim() !== settings.value.model || !!form.apiKey.trim()))

function applySettings(data: AiModelSettings) {
  settings.value = data
  form.provider = data.provider
  form.model = data.model
  form.apiKey = ''
}

async function loadSettings() {
  if (loading.value || saving.value) return
  loading.value = true
  failed.value = false
  try {
    applySettings(await fetchAiModelSettings())
  } catch {
    failed.value = true
  } finally {
    loading.value = false
  }
}

function changeProvider() {
  form.model = form.provider === settings.value?.provider
    ? settings.value.model
    : selectedProvider.value?.models[0]?.value || ''
  form.apiKey = ''
}

async function saveSettings() {
  if (!canEdit.value || !changed.value) return
  const model = form.model.trim()
  const apiKey = form.apiKey.trim()
  if (model.includes('://') || !/^[A-Za-z0-9][A-Za-z0-9._/:-]{0,127}$/.test(model)) {
    ElMessage.warning('请选择模型，或填写有效的模型 ID（最长 128 个字符）')
    return
  }
  if (apiKey && /\s/.test(apiKey)) {
    ElMessage.warning('API Key 中不能包含空白字符')
    return
  }
  if (!selectedProvider.value?.api_key_configured && !apiKey) {
    ElMessage.warning('首次使用此服务商，请填写对应平台的 API Key')
    return
  }
  saving.value = true
  try {
    applySettings(await updateAiModelSettings({ provider: form.provider, model, ...(apiKey ? { api_key: apiKey } : {}) }))
    ElMessage.success('模型配置已保存，下次识别立即生效')
  } catch {
    // 保存失败时保留输入，已生效信息沿用上次成功读取的配置。
  } finally {
    saving.value = false
  }
}

onMounted(loadSettings)
</script>

<template>
  <el-card class="ai-settings-card" shadow="never" v-loading="loading">
    <template #header>
      <div class="panel-title">
        <div><h2><el-icon><Connection /></el-icon> 云型识别大模型</h2><p>选择视觉模型服务商与模型，维护对应平台的 API Key。</p></div>
        <el-button :icon="Refresh" :loading="loading" :disabled="saving || !!changed" @click="loadSettings">刷新配置</el-button>
      </div>
    </template>

    <el-alert v-if="failed" type="error" :closable="false" show-icon title="模型配置读取失败" class="config-alert">
      <el-button type="primary" link @click="loadSettings">重新加载</el-button>
    </el-alert>
    <el-alert v-if="settings && !settings.settings_table_ready" type="warning" :closable="false" show-icon title="settings 表未创建，请执行数据库迁移后重试。" class="config-alert" />

    <div v-if="settings && !failed" class="active-config">
      <span class="active-dot" :class="{ 'active-dot--empty': !settings.api_key_configured }" />
      <div><strong>当前生效 · {{ activeProvider?.label }}</strong><span>{{ settings.model }}</span></div>
      <el-tag :type="settings.api_key_configured ? 'success' : 'warning'" effect="plain">{{ settings.api_key_configured ? '密钥已配置' : '待配置密钥' }}</el-tag>
    </div>

    <el-form label-position="top" :disabled="!canEdit" class="ai-form" @submit.prevent="saveSettings">
      <div class="model-fields">
        <el-form-item label="模型服务商">
          <el-select v-model="form.provider" aria-label="模型服务商" placeholder="选择服务商" @change="changeProvider">
            <el-option v-for="provider in settings?.providers || []" :key="provider.value" :label="provider.label" :value="provider.value" />
          </el-select>
        </el-form-item>
        <el-form-item label="视觉模型 / 模型 ID">
          <el-select v-model="form.model" filterable allow-create default-first-option aria-label="视觉模型或模型 ID" placeholder="选择预设或输入模型 ID">
            <el-option v-for="model in selectedProvider?.models || []" :key="model.value" :label="model.label" :value="model.value" />
          </el-select>
        </el-form-item>
      </div>
      <p class="form-help">可输入平台支持的其他视觉模型 ID。豆包也可填写控制台提供的 ep- 推理接入点 ID。模型是否可用以对应账号的开通状态为准。</p>

      <el-form-item label="API Key">
        <el-input v-model="form.apiKey" type="password" show-password autocomplete="new-password" :maxlength="2048" aria-label="模型 API Key" :placeholder="selectedProvider?.api_key_configured ? `已配置 ${selectedProvider.api_key_preview}，留空保留原密钥` : '填写当前服务商的 API Key'" />
      </el-form-item>
      <div class="key-help">
        <span>密钥加密保存，接口不会返回原文。各平台密钥独立保存。</span>
        <a v-if="selectedProvider" :href="selectedProvider.application_url" target="_blank" rel="noopener noreferrer">前往 {{ selectedProvider.label }} 申请 <el-icon><TopRight /></el-icon></a>
      </div>
      <div class="form-footer">
        <el-button type="primary" native-type="submit" :loading="saving" :disabled="!changed || !canEdit">保存模型配置</el-button>
        <span>保存后新识别请求使用所选平台，图片会发送至该平台，费用按平台规则计收。</span>
      </div>
    </el-form>

  </el-card>
</template>

<style scoped>
.ai-settings-card { max-width: 820px; margin-top: 22px; }
.panel-title h2 { display: flex; align-items: center; gap: 8px; }
.panel-title h2 .el-icon { color: #7568c8; font-size: 19px; }
.config-alert { margin-bottom: 18px; }
.active-config { display: flex; align-items: center; gap: 12px; margin-bottom: 24px; padding: 16px; border: 1px solid #eae7f5; border-radius: 13px; background: #faf9fd; }
.active-config > div { display: grid; flex: 1; min-width: 0; gap: 6px; }
.active-config strong { font-size: 13px; font-weight: 650; }
.active-config span { font-size: 12px; color: var(--admin-muted); overflow-wrap: anywhere; }
.active-dot { width: 8px; height: 8px; flex: none; border-radius: 50%; background: #55a17a; box-shadow: 0 0 0 4px #ebf5ee; }
.active-dot--empty { background: #c69045; box-shadow: 0 0 0 4px #fbf1e5; }
.model-fields { display: grid; grid-template-columns: 1fr 1fr; gap: 18px; }
.ai-form .el-select { width: 100%; }
.model-fields .el-form-item { margin-bottom: 8px; }
.form-help, .key-help, .form-footer > span { font-size: 12px; color: var(--admin-muted); line-height: 1.7; }
.form-help { margin: 0 0 22px; }
.key-help { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 8px; margin-top: -8px; }
a { display: inline-flex; align-items: center; gap: 4px; color: var(--el-color-primary); text-decoration: none; font-size: 12px; }
a:hover { text-decoration: underline; }
.form-footer { display: flex; align-items: flex-start; flex-wrap: wrap; gap: 12px; margin-top: 24px; }
.form-footer > span { flex: 1; min-width: 200px; }
@media (max-width: 540px) { .model-fields { grid-template-columns: 1fr; gap: 12px; } .active-config { flex-wrap: wrap; } .form-footer { flex-direction: column; } }
</style>
