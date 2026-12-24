<script setup lang="ts">
import { reactive, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import type { FormInstance, FormRules } from 'element-plus'
import { ElMessage } from 'element-plus'
import { login } from '@/api/auth'
import { useAuthStore } from '@/stores/auth'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()

const formRef = ref<FormInstance>()
const loading = ref(false)

const form = reactive({
  email: '',
  password: '',
})

const rules: FormRules = {
  email: [
    { required: true, message: '请输入账号', trigger: 'blur' },
    { max: 255, message: '账号长度不能超过 255 个字符', trigger: 'blur' },
  ],
  password: [
    { required: true, message: '请输入密码', trigger: 'blur' },
    { min: 6, message: '密码至少 6 位', trigger: 'blur' },
  ],
}

async function handleSubmit() {
  const valid = await formRef.value?.validate().catch(() => false)
  if (!valid) {
    return
  }

  loading.value = true
  try {
    const result = await login({
      email: form.email,
      password: form.password,
    })
    auth.setAuth(result.token, result.admin)
    ElMessage.success('登录成功')

    const redirect = typeof route.query.redirect === 'string' ? route.query.redirect : '/dashboard'
    router.replace(redirect)
  } catch {
    // 错误已在拦截器中提示
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <div class="login-page">
    <div class="login-card">
      <div class="login-header">
        <div class="login-icon">☁</div>
        <p class="login-eyebrow">CLOUD COLLECTION</p>
        <h1>云屿集</h1>
        <p>管理工作台</p>
      </div>

      <el-form
        ref="formRef"
        :model="form"
        :rules="rules"
        size="large"
        @keyup.enter="handleSubmit"
      >
        <el-form-item prop="email">
          <el-input v-model="form.email" placeholder="管理员账号" autocomplete="username" />
        </el-form-item>
        <el-form-item prop="password">
          <el-input
            v-model="form.password"
            type="password"
            placeholder="密码"
            show-password
            autocomplete="current-password"
          />
        </el-form-item>
        <el-form-item>
          <el-button type="primary" class="login-btn" :loading="loading" @click="handleSubmit">
            登录
          </el-button>
        </el-form-item>
      </el-form>

      <p class="login-tip">使用管理员账号登录，继续管理云朵与用户内容</p>
    </div>
  </div>
</template>

<style scoped>
.login-page {
  min-height: 100vh;
  display: flex;
  align-items: center;
  justify-content: center;
  background:
    radial-gradient(ellipse at 12% 12%, rgba(223, 219, 255, .8), transparent 35%),
    radial-gradient(ellipse at 90% 86%, rgba(255, 238, 218, .72), transparent 32%),
    #f7f7fc;
  padding: 24px;
}

.login-card {
  width: 100%;
  max-width: 420px;
  background: #fff;
  border: 1px solid #eeedf5;
  border-radius: 22px;
  padding: 42px 38px 30px;
  box-shadow: 0 20px 60px rgba(65, 58, 119, .09);
}

.login-header {
  text-align: center;
  margin-bottom: 30px;
}

.login-icon {
  width: 62px;
  height: 62px;
  display: grid;
  place-items: center;
  margin: 0 auto 15px;
  border: 1px solid #e9e5fb;
  border-radius: 20px;
  background: linear-gradient(145deg, #f3f0ff, #faf8ff);
  color: #756bc3;
  font-size: 35px;
  line-height: 1;
}

.login-eyebrow { margin: 0 0 7px !important; color: #8e88bf !important; font-size: 9px !important; font-weight: 750; letter-spacing: 2px; }

.login-header h1 {
  margin: 0 0 8px;
  font-size: 22px;
  color: #39374f;
}

.login-header p {
  margin: 0;
  color: #89879c;
  font-size: 14px;
}

.login-btn {
  width: 100%;
}

.login-tip {
  margin: 13px 0 0;
  text-align: center;
  font-size: 11px;
  line-height: 1.5;
  color: #9290a3;
}

@media (max-width: 480px) {
  .login-page { padding: 18px; }
  .login-card { padding: 34px 24px 25px; border-radius: 19px; }
}
</style>
