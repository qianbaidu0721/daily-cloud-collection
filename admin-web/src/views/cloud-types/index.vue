<script setup lang="ts">
import { ref, reactive, onMounted } from 'vue'
import type { FormInstance, FormRules } from 'element-plus'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Plus, Refresh } from '@element-plus/icons-vue'
import PageHeading from '@/components/PageHeading.vue'
import {
  fetchCloudTypes,
  createCloudType,
  updateCloudType,
  deleteCloudType,
  type CloudTypeItem,
  type CloudTypePayload,
} from '@/api/cloud-types'

const loading = ref(false)
const loadFailed = ref(false)
const saving = ref(false)
const workingId = ref<number | null>(null)
const list = ref<CloudTypeItem[]>([])
const dialogVisible = ref(false)
const isEdit = ref(false)
const editingId = ref<number | null>(null)
const formRef = ref<FormInstance>()

const form = reactive<CloudTypePayload>({
  name: '',
  code: '',
  description: '',
  icon: '',
  sort: 0,
  is_active: true,
})

const rules: FormRules = {
  name: [{ required: true, message: '请输入名称', trigger: 'blur' }],
  code: [{ required: true, message: '请输入编码', trigger: 'blur' }],
}

async function loadData() {
  loading.value = true
  loadFailed.value = false
  try {
    const data = await fetchCloudTypes()
    list.value = data.list
  } catch {
    loadFailed.value = true
  } finally {
    loading.value = false
  }
}

function resetForm() {
  form.name = ''
  form.code = ''
  form.description = ''
  form.icon = ''
  form.sort = 0
  form.is_active = true
}

function openCreate() {
  isEdit.value = false
  editingId.value = null
  resetForm()
  dialogVisible.value = true
}

function openEdit(row: CloudTypeItem) {
  isEdit.value = true
  editingId.value = row.id
  form.name = row.name
  form.code = row.code
  form.description = row.description || ''
  form.icon = row.icon || ''
  form.sort = row.sort
  form.is_active = row.is_active
  dialogVisible.value = true
}

async function handleSubmit() {
  if (saving.value) return
  const valid = await formRef.value?.validate().catch(() => false)
  if (!valid) {
    return
  }

  saving.value = true
  try {
    const payload: CloudTypePayload = {
      name: form.name,
      code: form.code,
      description: form.description || null,
      icon: form.icon || null,
      sort: form.sort,
      is_active: form.is_active,
    }

    if (isEdit.value && editingId.value !== null) {
      await updateCloudType(editingId.value, payload)
      ElMessage.success('更新成功')
    } else {
      await createCloudType(payload)
      ElMessage.success('创建成功')
    }

    dialogVisible.value = false
    await loadData()
  } catch {
    // 请求拦截器会提示失败原因，保留表单以便重试。
  } finally {
    saving.value = false
  }
}

async function handleDelete(row: CloudTypeItem) {
  const confirmed = await ElMessageBox.confirm(`确定删除云类型「${row.name}」吗？`, '删除云类型', {
    type: 'warning',
    confirmButtonText: '删除',
    cancelButtonText: '取消',
  }).catch(() => false)
  if (!confirmed) return

  await runRowAction(row.id, () => deleteCloudType(row.id), '删除成功')
}

async function toggleActive(row: CloudTypeItem) {
  await runRowAction(row.id, () => updateCloudType(row.id, { is_active: !row.is_active }), row.is_active ? '已禁用' : '已启用')
}

async function runRowAction(id: number, action: () => Promise<unknown>, message: string) {
  if (workingId.value !== null) return
  workingId.value = id
  try {
    await action()
    ElMessage.success(message)
    await loadData()
  } catch {
    // 请求拦截器会提示失败原因。
  } finally {
    workingId.value = null
  }
}

onMounted(loadData)
</script>

<template>
  <div class="admin-page">
  <PageHeading title="云类型管理" description="维护小程序可选的云型、显示名称和排序。">
    <el-button :icon="Refresh" :loading="loading" @click="loadData">刷新</el-button>
    <el-button type="primary" :icon="Plus" @click="openCreate">新增云类型</el-button>
  </PageHeading>
  <el-card shadow="never">
    <template #header>
      <div class="panel-title">
        <div><h2>云型目录</h2><p>停用后，用户无法在新记录中选择该云型。</p></div>
        <el-tag v-if="!loadFailed" type="info" effect="plain">共 {{ list.length }} 类</el-tag>
      </div>
    </template>

    <el-alert v-if="loadFailed && list.length" title="刷新失败，以下为上次加载的数据" type="warning" :closable="false" show-icon />
    <el-table v-loading="loading" :data="list" class="record-table" row-key="id" empty-text="还没有云类型">
      <template v-if="loadFailed" #empty>
        <span>云型目录加载失败</span>
        <el-button type="primary" link @click="loadData">重新加载</el-button>
      </template>
      <el-table-column prop="id" label="ID" width="70" />
      <el-table-column prop="name" label="名称" min-width="100" />
      <el-table-column prop="code" label="编码" min-width="100" />
      <el-table-column prop="description" label="描述" min-width="160">
        <template #default="{ row }">{{ row.description || '—' }}</template>
      </el-table-column>
      <el-table-column prop="sort" label="排序" width="80" />
      <el-table-column label="状态" width="90">
        <template #default="{ row }">
          <el-tag :type="row.is_active ? 'success' : 'info'" size="small">
            {{ row.is_active ? '启用' : '禁用' }}
          </el-tag>
        </template>
      </el-table-column>
      <el-table-column label="操作" width="200" fixed="right">
        <template #default="{ row }">
          <el-button type="primary" link @click="openEdit(row)">编辑</el-button>
          <el-button type="primary" link :disabled="workingId !== null" @click="toggleActive(row)">
            {{ row.is_active ? '禁用' : '启用' }}
          </el-button>
          <el-button type="danger" link :disabled="workingId !== null" @click="handleDelete(row)">删除</el-button>
        </template>
      </el-table-column>
    </el-table>
  </el-card>

  <el-dialog
    v-model="dialogVisible"
    :title="isEdit ? '编辑云类型' : '新增云类型'"
    width="480px"
    :close-on-click-modal="false"
    :close-on-press-escape="!saving"
    :show-close="!saving"
    destroy-on-close
  >
    <el-form ref="formRef" :model="form" :rules="rules" label-position="top" :disabled="saving" @submit.prevent="handleSubmit">
      <el-form-item label="名称" prop="name">
        <el-input v-model="form.name" placeholder="例如积云" />
      </el-form-item>
      <el-form-item label="编码" prop="code">
        <el-input v-model="form.code" placeholder="例如 cumulus" :disabled="isEdit" />
      </el-form-item>
      <el-form-item label="描述">
        <el-input v-model="form.description" type="textarea" :rows="2" />
      </el-form-item>
      <el-form-item label="图标">
        <el-input v-model="form.icon" placeholder="图标 URL，可选" />
      </el-form-item>
      <el-form-item label="排序">
        <el-input-number v-model="form.sort" :min="0" :max="65535" />
      </el-form-item>
      <el-form-item label="启用">
        <el-switch v-model="form.is_active" />
      </el-form-item>
    </el-form>

    <template #footer>
      <el-button :disabled="saving" @click="dialogVisible = false">取消</el-button>
      <el-button type="primary" :loading="saving" @click="handleSubmit">保存</el-button>
    </template>
  </el-dialog>
  </div>
</template>
