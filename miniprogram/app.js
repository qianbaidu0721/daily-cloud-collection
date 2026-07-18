/** 云屿集 - 每日云彩收集小程序 */
const { ensureLogin } = require('./utils/auth');
const { loadFeatures, DEFAULT_FEATURES } = require('./utils/features');

App({
  globalData: {
    user: null,
    features: { ...DEFAULT_FEATURES },
  },

  onLaunch() {
    this.initApp();
  },

  async initApp() {
    try {
      await loadFeatures(true);
    } catch (err) {
      console.error('加载功能配置失败', err);
    }
    try {
      await ensureLogin();
    } catch (err) {
      console.error('登录失败', err);
    }
  },
});
