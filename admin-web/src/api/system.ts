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

export interface AiModelProvider {
  value: string
  label: string
  application_url: string
  api_key_configured: boolean
  api_key_preview: string
  models: Array<{ value: string; label: string }>
}

export interface AiModelSettings {
  provider: string
  model: string
  base_url: string
  api_key_configured: boolean
  api_key_preview: string
  application_url: string
  settings_table_ready: boolean
  providers: AiModelProvider[]
}

export function fetchAiModelSettings() {
  return getData<AiModelSettings>(request.get('/system/ai-settings'))
}

export function updateAiModelSettings(payload: { provider: string; model: string; api_key?: string }) {
  return getData<AiModelSettings>(request.post('/system/ai-settings', payload))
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
