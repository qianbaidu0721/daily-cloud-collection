const api = require('../../utils/api');
const { ensureLogin, getUser } = require('../../utils/auth');
const { getMoodDisplay } = require('../../utils/constants');
const { MSG, showInfo } = require('../../utils/toast');
const { formatDate, formatHeaderDate, getNavLayout } = require('../../utils/util');
const { syncTabBar, syncSocialFeatures } = require('../../utils/tabbar');
const { isShareCardEnabled } = require('../../utils/features');
const { getVisibilityLabel } = require('../../utils/visibility');

const TODAY_CACHE_KEY = 'today_cloud_cache';
const SLOW_LOAD_MS = 2000;
const SHARE_TITLE = '云屿集｜每天收集一朵云';
const SHARE_APP_MESSAGE_IMAGE = '/assets/share/app-message.jpg';
const SHARE_TIMELINE_IMAGE = '/assets/share/timeline.jpg';
const HOME_PATH = '/pages/index/index';

function getShareImage(packagePath) {
  try {
    // Make the bundled cover accessible to the native share panel as a local file.
    const fileSystem = wx.getFileSystemManager();
    const fileName = packagePath.split('/').pop();
    const localPath = `${wx.env.USER_DATA_PATH}/yunyujishare-${fileName}`;
    fileSystem.writeFileSync(localPath, fileSystem.readFileSync(packagePath));
    return localPath;
  } catch (err) {
    console.warn('准备分享封面失败', err);
    return packagePath;
  }
}

Page({
  data: {
    timelinePreview: false,
    dateHeader: '',
    statusBarHeight: 20,
    navContentHeight: 44,
    navPaddingRight: 100,
    isLoading: true,
    loadingSlow: false,
    pageReady: false,
    loadFailed: false,
    visibilityLabel: '',
    uploaded: false,
    isFirstTime: false,
    totalClouds: 0,
    monthDays: 31,
    todayCloud: null,
    moodEmoji: '☁️',
    moodDisplayLabel: '平静',
    socialEnabled: false,
    shareCardEnabled: false,
    profileNickname: '云朵旅人',
    profileAvatar: '',
    profileAvatarFailed: false,
  },

  onShow() {
    if (this.data.timelinePreview) return;
    syncTabBar(this, HOME_PATH);
    syncSocialFeatures(this);
    this.syncProfilePreview();
    this.initPage();
  },

  syncProfilePreview() {
    const user = getUser() || {};
    this.setData({
      profileNickname: user.nickname || '云朵旅人',
      profileAvatar: user.avatar || '',
      profileAvatarFailed: false,
    });
  },

  onProfileAvatarError() {
    this.setData({ profileAvatarFailed: true });
  },

  openProfile() {
    wx.navigateTo({ url: '/pages/profile/profile' });
  },

  onLoad() {
    if (getApp().globalData.timelinePreview) {
      this.setData({ timelinePreview: true });
      return;
    }
    this.setData(getNavLayout());
    wx.showShareMenu({ menus: ['shareAppMessage', 'shareTimeline'] });
  },

  onShareAppMessage() {
    return { title: SHARE_TITLE, path: HOME_PATH, imageUrl: getShareImage(SHARE_APP_MESSAGE_IMAGE) };
  },

  onShareTimeline() {
    return { title: SHARE_TITLE, query: '', imageUrl: getShareImage(SHARE_TIMELINE_IMAGE) };
  },

  onPullDownRefresh() {
    if (this.data.timelinePreview) return;
    this.initPage(true).finally(() => {
      wx.stopPullDownRefresh();
    });
  },

  onUnload() {
    this.clearSlowTimer();
  },

  clearSlowTimer() {
    if (this._slowTimer) {
      clearTimeout(this._slowTimer);
      this._slowTimer = null;
    }
  },

  startSlowTimer() {
    this.clearSlowTimer();
    this.setData({ loadingSlow: false });
    this._slowTimer = setTimeout(() => {
      if (this.data.isLoading) {
        this.setData({ loadingSlow: true });
      }
    }, SLOW_LOAD_MS);
  },

  async initPage(fromRefresh = false) {
    if (this._loadingToday) return;
    this._loadingToday = true;
    const cached = wx.getStorageSync(TODAY_CACHE_KEY);
    const hasCachedCloud = cached?.collect_date === formatDate();
    this.setData({
      dateHeader: formatHeaderDate(),
      monthDays: new Date(new Date().getFullYear(), new Date().getMonth() + 1, 0).getDate(),
      isLoading: !hasCachedCloud,
      pageReady: hasCachedCloud,
      loadFailed: false,
      loadingSlow: false,
    });
    this.startSlowTimer();

    if (hasCachedCloud) {
      this.applyTodayData(cached, true);
    }

    try {
      await ensureLogin();
      await this.loadTodayStatus(fromRefresh);
      this.loadTotalClouds();
    } catch (err) {
      console.error('初始化失败', err);
      this.setData({ loadFailed: true });
    } finally {
      this._loadingToday = false;
      this.clearSlowTimer();
      this.setData({ isLoading: false, pageReady: true });
    }
  },

  retryLoad() {
    this.initPage();
  },

  updateFirstTime(totalClouds) {
    this.setData({
      totalClouds,
      isFirstTime: !this.data.uploaded && totalClouds === 0,
    });
  },

  async loadTodayStatus(fromRefresh = false) {
    const res = await api.getTodayStatus({ silent: true });
    const { uploaded, cloud } = res.data || {};

    if (uploaded && cloud) {
      wx.setStorageSync(TODAY_CACHE_KEY, cloud);
      this.applyTodayData(cloud, true);
    } else {
      wx.removeStorageSync(TODAY_CACHE_KEY);
      this.setData({
        uploaded: false,
        todayCloud: null,
        moodEmoji: '☁️',
        moodDisplayLabel: '平静',
      });
    }

    if (fromRefresh) {
      showInfo(MSG.REFRESH_SUCCESS);
    }
  },

  async loadTotalClouds() {
    try {
      const res = await api.getCloudList(1, { silent: true });
      const total = res.data?.pagination?.total ?? 0;
      this.updateFirstTime(total);
    } catch {
      // 静默失败，不影响主流程
    }
  },

  applyTodayData(cloud, uploaded) {
    const moodDisplay = getMoodDisplay(cloud.mood);
    this.setData({
      uploaded: !!uploaded,
      todayCloud: cloud,
      visibilityLabel: getVisibilityLabel(cloud),
      moodEmoji: moodDisplay.emoji,
      moodDisplayLabel: moodDisplay.label,
      isFirstTime: false,
    });
  },

  startUpload() {
    wx.navigateTo({ url: '/pages/upload/upload' });
  },

  goToList() {
    wx.switchTab({ url: '/pages/list/list' });
  },

  goToCalendar() {
    wx.switchTab({ url: '/pages/calendar/calendar' });
  },

  previewTodayCloud() {
    const url = this.data.todayCloud?.image_url;
    if (!url) return;
    wx.previewImage({ current: url, urls: [url] });
  },

  /** 进入分享卡片页 */
  goShareCard() {
    if (!isShareCardEnabled()) return;
    const cloudId = this.data.todayCloud?.id;
    if (!cloudId) return;
    wx.navigateTo({
      url: `/pages/share-card/share-card?cloud_id=${cloudId}&from=index`,
    });
  },
});
