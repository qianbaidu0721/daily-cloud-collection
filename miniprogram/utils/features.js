const { get } = require('./request');

const DEFAULT_FEATURES = {
  social_enabled: true,
  plaza_enabled: true,
  public_share_enabled: true,
};

let cached = null;
let loadingPromise = null;

function getFeatures() {
  return cached || { ...DEFAULT_FEATURES };
}

function isSocialEnabled() {
  return !!getFeatures().social_enabled;
}

/**
 * 拉取服务端功能开关（可重复调用，有缓存）
 */
function loadFeatures(force = false) {
  if (!force && cached) {
    return Promise.resolve(cached);
  }
  if (!force && loadingPromise) {
    return loadingPromise;
  }

  loadingPromise = get('/config', {}, { auth: false, loading: false })
    .then((res) => {
      const features = {
        ...DEFAULT_FEATURES,
        ...(res.data?.features || {}),
      };
      cached = features;
      try {
        const app = getApp();
        if (app?.globalData) {
          app.globalData.features = features;
        }
      } catch {
        // App 未就绪时忽略
      }
      return features;
    })
    .catch((err) => {
      console.warn('加载功能配置失败，使用默认值', err);
      if (!cached) {
        cached = { ...DEFAULT_FEATURES };
      }
      return cached;
    })
    .finally(() => {
      loadingPromise = null;
    });

  return loadingPromise;
}

module.exports = {
  DEFAULT_FEATURES,
  getFeatures,
  isSocialEnabled,
  loadFeatures,
};
