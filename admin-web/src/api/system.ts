import request, { getData } from './request'

export interface ClearCacheResult {
  cleared_at: string
  results: Record<
    string,
    {
      command: string
      success: boolean
      output: string
    }
  >
}

export interface SystemSettings {
  social_enabled: boolean
  settings_table_ready?: boolean
}

export function clearCache() {
  return getData<ClearCacheResult>(request.post('/system/clear-cache'))
}

export function fetchSettings() {
  return getData<SystemSettings>(request.get('/system/settings'))
}

export function updateSettings(payload: SystemSettings) {
  // 使用 POST，避免部分环境对 PUT 支持不佳
  return getData<SystemSettings>(request.post('/system/settings', payload))
}
