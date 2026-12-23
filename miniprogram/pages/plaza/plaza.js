const api = require('../../utils/api');
const { ensureLogin } = require('../../utils/auth');
const { MOODS, getMoodDisplay } = require('../../utils/constants');
const { MSG, showInfo } = require('../../utils/toast');
const { formatCardDate, getNavLayout } = require('../../utils/util');
const { syncTabBar, guardPlazaPage } = require('../../utils/tabbar');
const { isPlazaEnabled, isPublicShareEnabled } = require('../../utils/features');

Page({
  data: {
    statusBarHeight: 20,
    navBarHeight: 64,
    plazaEnabled: false,
    canShare: false,
    filters: [{ value: 0, label: '全部' }, ...MOODS],
    selectedMood: 0,
    total: 0,
    items: [],
    page: 1,
    lastPage: 1,
    loading: false,
    loadingMore: false,
    showSkeleton: false,
    loadFailed: false,
    noMore: false,
    detailCloud: null,
  },

  onLoad() {
    this.setData(getNavLayout());
  },

  async onShow() {
    const fromPreview = this.previewing;
    this.previewing = false;
    if (!fromPreview) this.setData({ plazaEnabled: false, detailCloud: null });
    const ok = await guardPlazaPage();
    if (!ok) {
      this.setData({ plazaEnabled: false, detailCloud: null });
      return;
    }
    this.setData({ plazaEnabled: true, canShare: isPublicShareEnabled() });
    syncTabBar(this, '/pages/plaza/plaza');
    if (fromPreview) return;
    this.resetAndLoad();
  },

  onPullDownRefresh() {
    this.resetAndLoad().finally(() => {
      wx.stopPullDownRefresh();
    });
  },

  onReachBottom() {
    if (!this.data.noMore && !this.data.loading && !this.data.loadingMore && !this.data.loadFailed) {
      this.loadList(this.data.page + 1, true);
    }
  },

  selectMood(e) {
    const mood = Number(e.currentTarget.dataset.mood);
    if (mood === this.data.selectedMood) return;
    this.setData({ selectedMood: mood });
    this.resetAndLoad();
  },

  async resetAndLoad() {
    this.listVersion = (this.listVersion || 0) + 1;
    this.setData({
      items: [],
      total: 0,
      loading: false,
      loadingMore: false,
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
      displayDate: formatCardDate(item.collect_date),
      moodIcon: moodDisplay.value,
      caption: (item.public_caption || '').trim(),
      moodLabel: moodDisplay.label,
      authorLabel: item.author_label || '某位云友',
    };
  },

  async loadList(page = 1, isLoadMore = false) {
    if (!isPlazaEnabled()) return;
    if (this.data.loading || this.data.loadingMore) return;
    const version = this.listVersion;
    const mood = this.data.selectedMood;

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
      if (this.listVersion !== version) return;
      const res = await api.getPublicCloudList(page, mood);
      if (this.listVersion !== version) return;
      const { items = [], pagination = {} } = res.data || {};
      const newItems = items.map((item) => this.enrichItem(item));
      const allItems = page === 1 ? newItems : [...this.data.items, ...newItems];
      const currentPage = pagination.current_page || page;
      const lastPage = pagination.last_page || 1;

      this.setData({
        items: allItems,
        total: pagination.total ?? allItems.length,
        page: currentPage,
        lastPage,
        noMore: currentPage >= lastPage,
        loading: false,
        loadingMore: false,
        showSkeleton: false,
        loadFailed: false,
      });
    } catch (err) {
      if (this.listVersion !== version) return;
      console.error('加载广场失败', err);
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

  async onCardTap(e) {
    if (!isPlazaEnabled()) return;
    const id = Number(e.currentTarget.dataset.id);
    if (!id) return;

    const cached = this.data.items.find((item) => item.id === id);
    if (cached) {
      this.setData({ detailCloud: cached });
    }

    try {
      const res = await api.getPublicCloudDetail(id);
      if (res.data && this.data.detailCloud?.id === id && isPlazaEnabled()) {
        this.setData({ detailCloud: this.enrichItem(res.data) });
      }
    } catch (err) {
      if (this.data.detailCloud?.id !== id) return;
      if (err.statusCode === 404 || err.statusCode === 403) {
        this.closeDetail();
        this.resetAndLoad();
        showInfo('这朵云已不再公开');
        return;
      }
      showInfo(MSG.LOAD_FAIL);
    }
  },

  previewImage(e) {
    const url = e.currentTarget.dataset.url;
    if (!url) return;
    this.previewing = true;
    const urls = this.data.items.map((item) => item.image_url);
    wx.previewImage({
      current: url,
      urls: urls.length ? urls : [url],
      fail: () => { this.previewing = false; },
    });
  },

  closeDetail() {
    this.setData({ detailCloud: null });
  },

  chooseCloud() {
    if (!isPublicShareEnabled()) return;
    const app = getApp();
    app.globalData.choosePlazaCloud = true;
    wx.switchTab({
      url: '/pages/list/list',
      fail: () => { delete app.globalData.choosePlazaCloud; },
    });
  },

  imageFailed(e) {
    this.setData({ [`items[${e.currentTarget.dataset.index}].imageFailed`]: true });
  },

  retryImage(e) {
    const index = e.currentTarget.dataset.index;
    this.setData({ [`items[${index}].imageFailed`]: false });
  },

  noop() {},
});
