/** 云屿集 - 每日云彩收集小程序 */
const { ensureLogin } = require('./utils/auth');
const { loadFeatures } = require('./utils/features');

App({
  globalData: {
    user: null,
  },

  onLaunch() {
    this.initApp();
  },

  onShow() {
    loadFeatures(true);
  },

  async initApp() {
    try {
      await ensureLogin();
    } catch (err) {
      console.error('登录失败', err);
    }
  },
});
