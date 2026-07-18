const api = require('../../utils/api');
const { ensureLogin } = require('../../utils/auth');
const { getMoodDisplay } = require('../../utils/constants');
const { generateAndPreviewCard } = require('../../utils/share-card');
const { getNavLayout } = require('../../utils/util');
const { isSocialEnabled, loadFeatures } = require('../../utils/features');

Page({
  data: {
    statusBarHeight: 20,
    navContentHeight: 44,
    navPaddingRight: 100,
    cloudId: null,
    cloud: null,
    moodEmoji: '☁️',
    loading: true,
    generating: false,
    socialEnabled: true,
  },

  onLoad(options) {
    const layout = getNavLayout();
    const cloudId = Number(options.cloud_id);

    this.setData({
      ...layout,
      cloudId: cloudId || null,
      socialEnabled: isSocialEnabled(),
    });

    loadFeatures().then(() => {
      this.setData({ socialEnabled: isSocialEnabled() });
    });

    if (cloudId) {
      this.loadCloud(cloudId);
    } else {
      this.setData({ loading: false });
    }
  },

  async loadCloud(cloudId) {
    this.setData({ loading: true });

    try {
      await ensureLogin();
      const res = await api.getCloudDetail(cloudId);
      const cloud = res.data;
      const moodDisplay = getMoodDisplay(cloud?.mood);

      this.setData({
        cloud,
        moodEmoji: moodDisplay.emoji,
        loading: false,
      });
    } catch (err) {
      console.error('加载云朵失败', err);
      this.setData({ cloud: null, loading: false });
    }
  },

  async generateCard() {
    const { cloudId, generating } = this.data;
    if (!cloudId || generating) return;

    this.setData({ generating: true });
    try {
      await generateAndPreviewCard(cloudId, true);
    } finally {
      this.setData({ generating: false });
    }
  },

  onClose() {
    const pages = getCurrentPages();
    if (pages.length > 1) {
      wx.navigateBack();
      return;
    }
    wx.switchTab({ url: '/pages/index/index' });
  },
});
