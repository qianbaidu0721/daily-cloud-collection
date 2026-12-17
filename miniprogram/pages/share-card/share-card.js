const api = require('../../utils/api');
const { ensureLogin } = require('../../utils/auth');
const { getMoodDisplay } = require('../../utils/constants');
const { saveCardToAlbum } = require('../../utils/share-card');
const { MSG, showFail } = require('../../utils/toast');
const { getVisibilityLabel } = require('../../utils/visibility');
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
    saving: false,
    loadFailed: false,
    visibilityLabel: '',
    cardUrl: '',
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
    this.setData({ loading: true, loadFailed: false });

    try {
      await ensureLogin();
      const res = await api.getCloudDetail(cloudId, { silent: true });
      const cloud = res.data;
      const moodDisplay = getMoodDisplay(cloud?.mood);

      this.setData({
        cloud,
        moodEmoji: moodDisplay.emoji,
        visibilityLabel: getVisibilityLabel(cloud),
        loading: false,
      });
    } catch (err) {
      console.error('加载云朵失败', err);
      this.setData({ cloud: null, loading: false, loadFailed: err.statusCode !== 404 });
    }
  },

  retryLoad() {
    this.loadCloud(this.data.cloudId);
  },

  async generateCard() {
    const { cloudId, generating } = this.data;
    if (!cloudId || generating) return;

    this.setData({ generating: true });
    try {
      const res = await api.generateCloudCard(cloudId, true);
      if (!res.data?.card_url) {
        showFail('卡片生成失败，请重试');
        return;
      }
      this.setData({ cardUrl: res.data.card_url });
    } catch (err) {
      showFail(err.message || MSG.LOAD_FAIL);
    } finally {
      this.setData({ generating: false });
    }
  },

  previewCard() {
    const url = this.data.cardUrl;
    if (url) wx.previewImage({ urls: [url], current: url });
  },

  async saveCard() {
    if (!this.data.cardUrl || this.data.saving) return;
    this.setData({ saving: true });
    try {
      await saveCardToAlbum(this.data.cardUrl);
    } finally {
      this.setData({ saving: false });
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
