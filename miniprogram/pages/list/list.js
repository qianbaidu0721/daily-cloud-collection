const api = require('../../utils/api');
const { ensureLogin } = require('../../utils/auth');
const { getMoodDisplay } = require('../../utils/constants');
const { MSG, showInfo } = require('../../utils/toast');
const { formatCardDate, getNavLayout } = require('../../utils/util');
const { syncTabBar, syncSocialFeatures } = require('../../utils/tabbar');
const { isPublicShareEnabled, isShareCardEnabled } = require('../../utils/features');
const { getVisibilityLabel } = require('../../utils/visibility');

Page({
  data: {
    statusBarHeight: 20,
    navBarHeight: 64,
    items: [],
    totalClouds: 0,
    page: 1,
    lastPage: 1,
    loading: false,
    loadingMore: false,
    showSkeleton: false,
    loadFailed: false,
    noMore: false,
    detailCloud: null,
    choosingShare: false,
    publicDraft: null,
    publicError: '',
    visibilityLoading: false,
    batchShareLoading: false,
    privateCount: 0,
    socialEnabled: false,
    shareCardEnabled: false,
  },

  onLoad() {
    this.setData(getNavLayout());
  },

  onShow() {
    syncTabBar(this, '/pages/list/list');
    syncSocialFeatures(this);
    const app = getApp();
    if (app.globalData.choosePlazaCloud) {
      delete app.globalData.choosePlazaCloud;
      this.setData({ choosingShare: true, detailCloud: null, publicDraft: null });
    }
    if (app.globalData.selectedCalendarCloud) {
      this.setData({ detailCloud: this.enrichItem(app.globalData.selectedCalendarCloud), choosingShare: false, publicDraft: null });
      delete app.globalData.selectedCalendarCloud;
    }
    this.resetAndLoad();
  },

  onPullDownRefresh() {
    this.resetAndLoad().finally(() => {
      wx.stopPullDownRefresh();
    });
  },

  onHide() {
    this.setData({ choosingShare: false });
  },

  onReachBottom() {
    if (!this.data.noMore && !this.data.loading && !this.data.loadingMore && !this.data.loadFailed) {
      this.loadList(this.data.page + 1, true);
    }
  },

  async resetAndLoad() {
    this.setData({
      items: [],
      totalClouds: 0,
      page: 1,
      lastPage: 1,
      noMore: false,
      loadFailed: false,
      showSkeleton: true,
    });
    await this.loadList(1);
  },

  enrichItem(item) {
    const moodDisplay = getMoodDisplay(item.mood);
    return {
      ...item,
      is_public: !!item.is_public,
      visibilityLabel: getVisibilityLabel(item),
      displayDate: formatCardDate(item.collect_date),
      moodLabel: moodDisplay.label,
      moodIcon: moodDisplay.value,
      publicMoodLabel: getMoodDisplay(item.public_mood || item.mood).label,
    };
  },

  countPrivateItems(items) {
    return items.filter((item) => !item.is_public).length;
  },

  async loadList(page = 1, isLoadMore = false) {
    if (this.data.loading || this.data.loadingMore) return;

    if (isLoadMore) {
      this.setData({ loadingMore: true, loadFailed: false });
    } else {
      this.setData({
        loading: true,
        loadFailed: false,
        showSkeleton: page === 1 && this.data.items.length === 0,
      });
    }

    try {
      await ensureLogin();
      const res = await api.getCloudList(page);
      const { items = [], pagination = {} } = res.data || {};
      const newItems = items.map((item) => this.enrichItem(item));
      const allItems = page === 1 ? newItems : [...this.data.items, ...newItems];
      const currentPage = pagination.current_page || page;
      const lastPage = pagination.last_page || 1;

      this.setData({
        items: allItems,
        totalClouds: pagination.total ?? allItems.length,
        page: currentPage,
        lastPage,
        noMore: currentPage >= lastPage,
        loading: false,
        loadingMore: false,
        showSkeleton: false,
        loadFailed: false,
        privateCount: this.countPrivateItems(allItems),
      });
    } catch (err) {
      console.error('加载列表失败', err);
      this.setData({
        loading: false,
        loadingMore: false,
        showSkeleton: false,
        loadFailed: true,
      });
    }
  },

  retryLoad() {
    if (this.data.items.length === 0) {
      this.resetAndLoad();
      return;
    }
    this.loadList(this.data.page + 1, true);
  },

  onCardTap(e) {
    const id = Number(e.detail?.id);
    const cloud = this.data.items.find((item) => item.id === id);
    if (cloud) {
      const choose = this.data.choosingShare && isPublicShareEnabled();
      this.setData({ detailCloud: cloud, choosingShare: false, publicDraft: null });
      if (choose) this.editPublic();
    }
  },

  previewImage(e) {
    const url = e.currentTarget.dataset.url;
    if (!url) return;
    const urls = this.data.items.map((item) => item.image_url).filter(Boolean);
    wx.previewImage({
      current: url,
      urls: urls.includes(url) ? urls : [url, ...urls],
    });
  },

  closeDetail() {
    if (!this.data.visibilityLoading) this.setData({ detailCloud: null, publicDraft: null });
  },

  cancelChoosing() {
    this.setData({ choosingShare: false });
  },

  editPublic() {
    const cloud = this.data.detailCloud;
    if (!cloud || !isPublicShareEnabled() || this.data.visibilityLoading) return;
    this.setData({
      publicDraft: { caption: cloud.public_caption || '', mood: cloud.public_mood || 0 },
      publicError: '',
    });
  },

  onPublicChange(e) {
    this.setData({ publicDraft: { ...this.data.publicDraft, ...e.detail }, publicError: '' });
  },

  cancelPublic() {
    if (!this.data.visibilityLoading) this.setData({ publicDraft: null, publicError: '' });
  },

  savePublic() {
    if (this.data.publicDraft) return this.saveVisibility(true);
  },

  makePrivate() {
    return this.saveVisibility(false);
  },

  async saveVisibility(nextPublic) {
    if (!isPublicShareEnabled()) return;
    const cloud = this.data.detailCloud;
    if (!cloud || this.data.visibilityLoading) return;

    const draft = nextPublic ? this.data.publicDraft : null;
    const fields = draft ? { caption: draft.caption.trim(), mood: draft.mood } : null;
    this.setData({ visibilityLoading: true, publicError: '' });

    try {
      const res = await api.updateCloudVisibility(cloud.id, nextPublic, fields);
      const updated = this.enrichItem(res.data);
      const items = this.data.items.map((item) => (
        item.id === cloud.id ? updated : item
      ));

      this.setData({
        items,
        detailCloud: this.data.detailCloud?.id === cloud.id ? updated : this.data.detailCloud,
        privateCount: this.countPrivateItems(items),
        visibilityLoading: false,
        publicDraft: null,
      });

      showInfo(nextPublic && updated.visibilityLabel === '已上广场' ? '已保存广场分享' : updated.visibilityLabel);
    } catch (err) {
      this.setData({ visibilityLoading: false, publicError: err.message || '保存失败，请重试' });
    }
  },

  batchShareAll() {
    if (!isPublicShareEnabled()) return;
    if (this.data.batchShareLoading || this.data.items.length === 0) return;

    wx.showModal({
      title: '一键共享',
      content: '共享所有符合条件的私有云朵？将展示照片、城市、云型和心情，之前保存的公开简介也会重新展示。私人备注仅自己可见。',
      confirmText: '全部共享',
      success: async (res) => {
        if (!res.confirm) return;

        this.setData({ batchShareLoading: true });
        try {
          const result = await api.batchShareClouds();
          const updatedCount = result.data?.updated_count || 0;

          showInfo(updatedCount > 0 ? `已更新 ${updatedCount} 朵云的公开设置` : (result.msg || MSG.UPDATE_SUCCESS));

          if (updatedCount > 0) {
            this.setData({ detailCloud: null });
            await this.resetAndLoad();
          }
        } catch (err) {
          console.error('一键共享失败', err);
        } finally {
          this.setData({ batchShareLoading: false });
        }
      },
    });
  },

  goCollect() {
    wx.switchTab({ url: '/pages/index/index' });
  },

  /** 进入分享卡片页 */
  goShareCard() {
    if (!isShareCardEnabled()) return;
    const cloudId = this.data.detailCloud?.id;
    if (!cloudId) return;
    this.setData({ detailCloud: null });
    wx.navigateTo({
      url: `/pages/share-card/share-card?cloud_id=${cloudId}&from=list`,
    });
  },

  noop() {},
});
