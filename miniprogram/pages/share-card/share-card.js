const api = require('../../utils/api');
const { ensureLogin } = require('../../utils/auth');
const { getMoodDisplay } = require('../../utils/constants');
const { saveCardToAlbum } = require('../../utils/share-card');
const { MSG, showFail } = require('../../utils/toast');
const { getVisibilityLabel } = require('../../utils/visibility');
const { getNavLayout } = require('../../utils/util');
const { isShareCardEnabled, loadFeatures } = require('../../utils/features');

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
    socialEnabled: false,
    shareCardEnabled: false,
    featureChecked: false,
  },

  onLoad(options) {
    const layout = getNavLayout();
    const cloudId = Number(options.cloud_id);

    this.setData({
      ...layout,
      cloudId: cloudId || null,
    });
  },

  async onShow() {
    const features = await loadFeatures();
    const shareCardEnabled = features.share_card_enabled;
    this.setData({
      featureChecked: true,
      shareCardEnabled,
      socialEnabled: features.public_share_enabled,
    });
    if (!shareCardEnabled) {
      this.setData({ cloud: null, cardUrl: '', loading: false, loadFailed: false });
      return;
    }

    const { cloudId, cloud } = this.data;
    if (cloudId && !cloud) {
      await this.loadCloud(cloudId);
    } else {
      this.setData({ loading: false });
    }
  },

  async loadCloud(cloudId) {
    if (!isShareCardEnabled() || this._loadingCloud) return;
    this._loadingCloud = true;
    this.setData({ loading: true, loadFailed: false });

    try {
      await ensureLogin();
      const res = await api.getCloudDetail(cloudId, { silent: true });
      const cloud = res.data;
      if (!isShareCardEnabled()) {
        this.setData({ loading: false });
        return;
      }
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
    } finally {
      this._loadingCloud = false;
    }
  },

  retryLoad() {
    this.loadCloud(this.data.cloudId);
  },

  async generateCard() {
    const { cloudId, generating } = this.data;
    if (!isShareCardEnabled() || !cloudId || generating) return;

    this.setData({ generating: true });
    try {
      const res = await api.generateCloudCard(cloudId, true);
      if (!isShareCardEnabled()) return;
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
    if (!isShareCardEnabled()) return;
    const url = this.data.cardUrl;
    if (url) wx.previewImage({ urls: [url], current: url });
  },

  async saveCard() {
    if (!isShareCardEnabled() || !this.data.cardUrl || this.data.saving) return;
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
