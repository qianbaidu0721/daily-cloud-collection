/** 云屿集 - 每日云彩收集小程序 */
const { ensureLogin } = require('./utils/auth');
const { loadFeatures } = require('./utils/features');

const TIMELINE_PREVIEW_SCENE = 1154;

App({
  globalData: {
    user: null,
    timelinePreview: false,
  },

  onLaunch({ scene } = {}) {
    this.globalData.timelinePreview = scene === TIMELINE_PREVIEW_SCENE;
    if (!this.globalData.timelinePreview) this.initApp();
  },

  onShow({ scene } = {}) {
    this.globalData.timelinePreview = scene === TIMELINE_PREVIEW_SCENE;
    if (!this.globalData.timelinePreview) loadFeatures(true);
  },

  async initApp() {
    try {
      await ensureLogin();
    } catch (err) {
      console.error('登录失败', err);
    }
  },
});
