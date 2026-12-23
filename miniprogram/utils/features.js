const { get } = require('./request');

const DEFAULT_FEATURES = {
  social_enabled: false,
  plaza_enabled: false,
  public_share_enabled: false,
  share_card_enabled: false,
};

let cached = null;
let loadingPromise = null;
let expiresAt = 0;

function getFeatures() {
  return cached || { ...DEFAULT_FEATURES };
}

function isPublicShareEnabled() {
  return getFeatures().public_share_enabled;
}

function isPlazaEnabled() {
  return getFeatures().plaza_enabled;
}

function isShareCardEnabled() {
  return getFeatures().share_card_enabled;
}

function setFeatures(payload) {
  const enabled = payload?.social_enabled === true;
  cached = {
    social_enabled: enabled,
    plaza_enabled: enabled && payload.plaza_enabled === true,
    public_share_enabled: enabled && payload.public_share_enabled === true,
    share_card_enabled: enabled && payload.share_card_enabled === true,
  };
  expiresAt = Date.now() + (payload ? 30000 : 5000);
  return cached;
}

/**
 * 同时只发送一次配置请求，失败时关闭相关功能。
 */
function loadFeatures(force = false) {
  if (loadingPromise) {
    return loadingPromise;
  }
  if (!force && cached && Date.now() < expiresAt) {
    return Promise.resolve(cached);
  }

  loadingPromise = get('/config', {}, { auth: false, loading: false, silent: true })
    .then((res) => setFeatures(res.data?.features))
    .catch((err) => {
      console.warn('加载功能配置失败，关闭广场与分享功能', err);
      return setFeatures();
    })
    .finally(() => {
      loadingPromise = null;
    });

  return loadingPromise;
}

module.exports = {
  getFeatures,
  isPublicShareEnabled,
  isPlazaEnabled,
  isShareCardEnabled,
  loadFeatures,
};
