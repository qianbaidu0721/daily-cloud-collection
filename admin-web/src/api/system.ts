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
}

export function clearCache() {
  return getData<ClearCacheResult>(request.post('/system/clear-cache'))
}

export function fetchSettings() {
  return getData<SystemSettings>(request.get('/system/settings'))
}

export function updateSettings(payload: SystemSettings) {
  return getData<SystemSettings>(request.put('/system/settings', payload))
}
