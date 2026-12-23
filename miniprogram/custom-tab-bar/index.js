/**
 * 自定义 tabBar：可根据服务端开关隐藏「广场」
 */
const { isPlazaEnabled, loadFeatures } = require('../utils/features');

const ALL_TABS = [
  {
    pagePath: '/pages/index/index',
    text: '今日',
    iconPath: '/assets/icons/home.png',
    selectedIconPath: '/assets/icons/home-active.png',
  },
  {
    pagePath: '/pages/list/list',
    text: '云朵',
    iconPath: '/assets/icons/list.png',
    selectedIconPath: '/assets/icons/list-active.png',
  },
  {
    pagePath: '/pages/calendar/calendar',
    text: '日历',
    iconPath: '/assets/icons/calendar.png',
    selectedIconPath: '/assets/icons/calendar-active.png',
  },
  {
    pagePath: '/pages/plaza/plaza',
    text: '广场',
    iconPath: '/assets/icons/plaza.png',
    selectedIconPath: '/assets/icons/plaza-active.png',
    socialOnly: true,
  },
];

Component({
  data: {
    selected: 0,
    list: ALL_TABS.filter((item) => !item.socialOnly),
  },

  lifetimes: {
    attached() {
      this.refreshTabs();
    },
  },

  pageLifetimes: {
    show() {
      this.refreshTabs();
    },
  },

  methods: {
    async refreshTabs() {
      await loadFeatures();
      const list = ALL_TABS.filter((item) => !item.socialOnly || isPlazaEnabled());
      this.setData({ list });
    },

    setSelectedByPath(path) {
      const list = this.data.list || [];
      const idx = list.findIndex((item) => item.pagePath === path);
      if (idx >= 0) {
        this.setData({ selected: idx });
      }
    },

    onSwitch(e) {
      const path = e.currentTarget.dataset.path;
      const index = Number(e.currentTarget.dataset.index);
      if (!path || (this.data.list[index]?.socialOnly && !isPlazaEnabled())) return;
      this.setData({ selected: index });
      wx.switchTab({ url: path });
    },
  },
});
