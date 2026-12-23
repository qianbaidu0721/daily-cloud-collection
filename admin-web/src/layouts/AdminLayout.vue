<script setup lang="ts">
import { ref, computed, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ElMessage, ElMessageBox } from 'element-plus'
import { DataBoard, SwitchButton, User, Cloudy, Collection, Refresh, Setting, Menu, ArrowRight, Sunny } from '@element-plus/icons-vue'
import { useAuthStore } from '@/stores/auth'
import { logout } from '@/api/auth'
import { clearCache } from '@/api/system'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()

const clearingCache = ref(false)
const mobileNavOpen = ref(false)

const activeMenu = computed(() => `/${route.path.split('/')[1]}`)
const pageTitle = computed(() => String(route.meta.title || '管理后台'))
const adminName = computed(() => auth.admin?.name || auth.admin?.email || '管理员')

watch(() => route.fullPath, () => { mobileNavOpen.value = false })

const menuItems = [
  { path: '/dashboard', title: '仪表盘', icon: DataBoard },
  { path: '/users', title: '用户管理', icon: User },
  { path: '/clouds', title: '云朵管理', icon: Cloudy },
  { path: '/cloud-types', title: '云类型', icon: Collection },
  { path: '/system', title: '系统设置', icon: Setting },
]

async function handleClearCache() {
  if (clearingCache.value) return
  const confirmed = await ElMessageBox.confirm(
    '将清除路由、配置、应用与视图缓存，部署新代码后建议执行。确定继续吗？',
    '更新缓存',
    {
      type: 'info',
      confirmButtonText: '确定',
      cancelButtonText: '取消',
    },
  ).catch(() => false)
  if (!confirmed) return

  clearingCache.value = true
  try {
    const result = await clearCache()
    ElMessage.success(`缓存已更新（${result.cleared_at}）`)
  } catch {
    // 请求拦截器会提示失败原因。
  } finally {
    clearingCache.value = false
  }
}

async function handleLogout() {
  const confirmed = await ElMessageBox.confirm('确定退出登录吗？', '提示', {
    type: 'warning',
    confirmButtonText: '退出',
    cancelButtonText: '取消',
  }).catch(() => false)
  if (!confirmed) return

  try {
    await logout()
  } catch {
    // 后端未就绪时仍允许本地退出
  }

  auth.clearAuth()
  router.push({ name: 'Login' })
}
</script>

<template>
  <el-container class="admin-layout">
    <el-aside width="248px" class="admin-aside">
      <div class="brand">
        <span class="brand-icon"><el-icon><Cloudy /></el-icon></span>
        <span class="brand-wordmark"><strong>云屿集</strong><small>ADMIN STUDIO</small></span>
      </div>
      <el-menu
        :default-active="activeMenu"
        router
        background-color="transparent"
        text-color="#696C82"
        active-text-color="#554CAF"
      >
        <el-menu-item
          v-for="item in menuItems"
          :key="item.path"
          :index="item.path"
        >
          <el-icon><component :is="item.icon" /></el-icon>
          <span>{{ item.title }}</span>
        </el-menu-item>
      </el-menu>
      <div class="aside-footer">云屿集管理工作台</div>
    </el-aside>

    <el-container class="admin-content">
      <el-header class="admin-header">
        <div class="header-heading">
          <el-button class="mobile-menu" text aria-label="打开导航" @click="mobileNavOpen = true"><el-icon><Menu /></el-icon></el-button>
          <el-breadcrumb separator="/"><el-breadcrumb-item>工作台</el-breadcrumb-item><el-breadcrumb-item>{{ pageTitle }}</el-breadcrumb-item></el-breadcrumb>
          <div class="header-note"><el-icon><Sunny /></el-icon><span>让每一朵云，都有自己的故事</span></div>
        </div>
        <div class="header-actions">
          <el-button class="cache-button" aria-label="刷新缓存" :icon="Refresh" :loading="clearingCache" @click="handleClearCache">
            <span class="cache-label">刷新缓存</span>
          </el-button>
          <el-dropdown trigger="click" @command="handleLogout">
            <button class="account-pill" type="button" aria-label="管理员菜单">
              <el-avatar :size="34" class="account-avatar">{{ adminName.slice(0, 1).toUpperCase() }}</el-avatar>
              <span class="account-copy"><strong>{{ adminName }}</strong><small>管理员</small></span>
              <el-icon class="account-arrow"><ArrowRight /></el-icon>
            </button>
            <template #dropdown><el-dropdown-menu><el-dropdown-item command="logout"><el-icon><SwitchButton /></el-icon>退出登录</el-dropdown-item></el-dropdown-menu></template>
          </el-dropdown>
        </div>
      </el-header>

      <el-main class="admin-main">
        <router-view v-slot="{ Component, route: currentRoute }">
          <transition name="page-enter" mode="out-in"><component :is="Component" :key="currentRoute.path" /></transition>
        </router-view>
      </el-main>
    </el-container>
  </el-container>
  <el-drawer v-model="mobileNavOpen" direction="ltr" size="min(300px, 84vw)" title="管理导航" :with-header="false">
    <div class="mobile-brand"><span class="brand-icon"><el-icon><Cloudy /></el-icon></span><span class="brand-wordmark"><strong>云屿集</strong><small>ADMIN STUDIO</small></span></div>
    <el-menu :default-active="activeMenu" router @select="mobileNavOpen = false">
      <el-menu-item v-for="item in menuItems" :key="item.path" :index="item.path"><el-icon><component :is="item.icon" /></el-icon><span>{{ item.title }}</span></el-menu-item>
    </el-menu>
    <div class="drawer-footer">云屿集管理工作台</div>
  </el-drawer>
</template>

<style scoped>
.admin-layout { min-height: 100vh; }
.admin-aside { position: sticky; top: 0; height: 100dvh; background: #fff; display: flex; flex-direction: column; border-right: 1px solid #e9e8f2; z-index: 2; }
.admin-content { min-width: 0; }
.brand { height: 92px; display: flex; align-items: center; gap: 13px; padding: 0 25px; border-bottom: 1px solid #eeedf5; }
.brand-icon { width: 42px; height: 42px; display: grid; place-items: center; border-radius: 15px; background: linear-gradient(145deg, #7466d4, #a29ae8); color: #fff; font-size: 25px; box-shadow: 0 6px 14px rgba(103,93,186,.2); }
.brand-wordmark { display: grid; gap: 3px; color: #35334e; }
.brand-wordmark strong { font-size: 18px; font-weight: 750; letter-spacing: .3px; }
.brand-wordmark small { color: #9b99ac; font-size: 9px; font-weight: 700; letter-spacing: 1.8px; }
.aside-footer, .drawer-footer { margin: auto 20px 18px; padding: 13px 12px; display: flex; align-items: center; gap: 9px; border-radius: 12px; background: #f8f7fc; color: #86859b; font-size: 12px; }
.mobile-brand, .mobile-menu { display: none; }
:deep(.el-menu) { border-right: 0; padding: 19px 14px; }
:deep(.el-menu-item) { height: 50px; line-height: 50px; border-radius: 14px; margin: 5px 0; font-size: 14px; transition: background .18s, color .18s; }
:deep(.el-menu-item .el-icon) { font-size: 18px; }
:deep(.el-menu-item:hover) { background: #f7f6fc; color: #554caf; }
:deep(.el-menu-item.is-active) { background: linear-gradient(100deg, #efedfc, #f6f4ff); color: #554caf; font-weight: 650; }
:deep(.el-menu-item.is-active::before) { position: absolute; left: -14px; width: 3px; height: 22px; content: ''; border-radius: 0 4px 4px 0; background: #7365ce; }
.admin-header { position: sticky; top: 0; z-index: 3; height: 78px; display: flex; align-items: center; justify-content: space-between; gap: 16px; background: rgba(255,255,255,.92); border-bottom: 1px solid #eae9f2; backdrop-filter: blur(14px); }
.header-heading { min-width: 0; display: grid; gap: 8px; }
:deep(.el-breadcrumb__inner) { color: #77778d; font-size: 12px; font-weight: 500; }
:deep(.el-breadcrumb__item:last-child .el-breadcrumb__inner) { color: #37354f; font-size: 15px; font-weight: 700; }
.header-note { display: flex; align-items: center; gap: 5px; color: #9997ab; font-size: 11px; }
.header-note .el-icon { color: #b79b68; }
.header-actions { display: flex; align-items: center; gap: 17px; }
.cache-button { height: 37px; padding: 0 13px; border-color: #e9e7f2; color: #5f5e78; font-size: 12px; }
.account-pill { display: flex; align-items: center; gap: 9px; padding: 3px; border: 0; background: transparent; cursor: pointer; color: inherit; }
.account-avatar { background: #e9e5fb; color: #5b50a5; font-size: 14px; font-weight: 700; }
.account-copy { display: grid; gap: 2px; text-align: left; }
.account-copy strong { max-width: 150px; overflow: hidden; color: #46445e; font-size: 12px; text-overflow: ellipsis; white-space: nowrap; }
.account-copy small { color: #a09daf; font-size: 10px; }
.account-arrow { color: #9997ab; font-size: 13px; transform: rotate(90deg); }
.admin-main { min-width: 0; padding: 30px clamp(18px,3vw,38px) 42px; background: #f6f6fb; }
.page-enter-enter-active, .page-enter-leave-active { transition: opacity .13s ease, transform .13s ease; }
.page-enter-enter-from { opacity: 0; transform: translateY(5px); }
.page-enter-leave-to { opacity: 0; transform: translateY(-3px); }
@media (max-width: 860px) {
  .admin-aside { display: none; }
  .mobile-menu { display: inline-flex; margin-left: -9px; font-size: 19px; color: #494761; }
  .header-heading { display: flex; align-items: center; gap: 7px; }
  .header-note { display: none; }
  .mobile-brand { height: 78px; display: flex; align-items: center; gap: 13px; padding: 0 21px; border-bottom: 1px solid #eeedf5; }
}
@media (max-width: 540px) {
  .admin-header { height: 68px; padding: 0 12px; gap: 6px; }
  .header-actions { gap: 8px; }
  .cache-button { width: 36px; padding: 0; font-size: 16px; }
  .cache-button :deep(.el-icon) { margin: 0; }
  .cache-button :deep(.el-icon + span), .account-copy, .account-arrow { display: none; }
  .admin-main { padding: 19px 13px 30px; }
  :deep(.el-breadcrumb__item:last-child .el-breadcrumb__inner) { font-size: 14px; }
}
@media (prefers-reduced-motion: reduce) {
  .page-enter-enter-active, .page-enter-leave-active { transition: none; }
}
</style>
